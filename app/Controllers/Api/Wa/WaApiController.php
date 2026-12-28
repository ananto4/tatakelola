<?php

namespace App\Controllers\Api\Wa;

use App\Libraries\AttendanceService;
use App\Libraries\AuditLog;
use App\Libraries\Delegations;
use App\Libraries\LeaveCalculator;
use App\Libraries\Notifier;
use App\Libraries\WaAutoReplyService;
use App\Libraries\WaMenuService;
use App\Libraries\WaSettingService;
use App\Models\EmployeeModel;
use App\Models\HelpdeskTicketModel;
use CodeIgniter\Controller;
use Config\Database;
use RuntimeException;
use Throwable;

/**
 * API WhatsApp bot — integrasi wa-client (whatsapp-client-2) dengan aplikasi.
 *
 * Tahap 1: identifikasi + menu + cek data (read-only).
 * Tahap 2: transaksi via chat — buat tiket helpdesk, pengajuan cuti, dan
 *   pengajuan izin keluar (SILK) lewat state machine percakapan di tabel
 *   wa_conversations (kunci nomor WA,
 *   kedaluwarsa 30 menit). Bot tetap pipa tipis: 1 pesan = 1 request
 *   {phone, text} -> {recognized, reply}.
 *
 * Auth Bearer token via filter 'waauth' (env wa.api.token), bukan sesi/CSRF.
 * Push keluar (status tiket, keputusan cuti) lewat WaPushService (env
 * wa.bot.url + wa.bot.token) — dipasang di hook controller panel, bukan di
 * sini.
 *
 * Validasi transaksi meniru alur panel (HelpdeskController::store dan
 * LeaveController::store) — sumber kebenaran tetap kedua controller itu.
 *
 * Jawaban otomatis kustom (tabel wa_auto_replies, dikelola di panel Pengaturan
 * WhatsApp) bersifat exact-match dan hanya dicocokkan setelah semua jalur bawaan
 * gagal: sesi aktif > pemicu transaksi > intent sistem/angka menu > aturan
 * kustom > menu default. Sesi kedaluwarsa (> TTL 30 menit) dihapus saat lookup
 * dan pegawai diberi tahu sekali melalui balasan berikutnya (pendingNotice).
 */
class WaApiController extends Controller
{
    /** Angka menu -> layanan. */
    private const MENU = [
        '1' => 'cuti',
        '2' => 'helpdesk',
        '3' => 'keluar',
        '4' => 'data',
    ];

    /** Langkah percakapan. */
    private const STEP_HD_TITLE    = 'hd_title';
    private const STEP_HD_CATEGORY = 'hd_category';
    private const STEP_HD_DESC     = 'hd_desc';
    private const STEP_CT_TYPE     = 'ct_type';
    private const STEP_CT_DATES    = 'ct_dates';
    private const STEP_CT_REASON   = 'ct_reason';
    private const STEP_CT_ADDRESS  = 'ct_address';
    private const STEP_EX_TYPE     = 'ex_type';
    private const STEP_EX_DATE     = 'ex_date';
    private const STEP_EX_TIME     = 'ex_time';
    private const STEP_EX_RETURN   = 'ex_return';
    private const STEP_EX_CATEGORY = 'ex_category';
    private const STEP_EX_REASON   = 'ex_reason';
    private const STEP_EX_DEST     = 'ex_dest';

    /** Pilihan jenis & kategori izin keluar (sama dengan OfficeExitPermitModel). */
    private const EX_TYPES = [
        'sementara'   => 'Keluar Sementara (kembali pada jam tertentu)',
        'pulang_awal' => 'Pulang Lebih Awal',
    ];
    private const EX_CATEGORIES = [
        'pribadi'     => 'Pribadi',
        'dinas_lokal' => 'Dinas Lokal',
        'lainnya'     => 'Lainnya',
    ];

    /** Umur percakapan (menit) — setelah itu diabaikan (lazy cleanup). */
    private const CONV_TTL_MIN = 30;

    /** Kata escape universal di tengah alur -> bersihkan percakapan, kembali ke menu. */
    private const ESCAPE_WORDS = ['batal', 'menu', 'bantuan', 'help', 'cancel'];

    /** Pemberitahuan sekali-tayang saat sesi kedaluwarsa — disisipkan json(). */
    private const NOTICE_EXPIRED = 'Sesi percakapan Anda sebelumnya telah berakhir (batas waktu 30 menit). Mulai lagi kapan saja — kirim salah satu perintah di bawah.';

    /** Antrean pemberitahuan (maks satu pesan); dikosongkan setelah dipakai json(). */
    private string $pendingNotice = '';

    public function message()
    {
        helper('whatsapp');

        // Master toggle modul (panel) — mati = tolak sopan (recognized=false).
        if (! WaSettingService::isEnabled()) {
            return $this->json(false, 'Modul WhatsApp sedang nonaktif. Hubungi administrator aplikasi.');
        }

        $input    = $this->request->getJSON(true);
        $input    = is_array($input) ? $input : [];
        $phoneRaw = (string) ($input['phone'] ?? '');
        $textRaw  = trim((string) ($input['text'] ?? ''));
        $text     = mb_strtolower($textRaw);

        $phone = normalize_whatsapp_number($phoneRaw);
        if ($phone === null) {
            return $this->json(false, 'Nomor WhatsApp tidak valid. Hubungi administrator untuk pendaftaran.');
        }

        $db       = Database::connect();
        $employee = $db->table('employees e')
            ->select('e.id, e.nip, e.full_name, e.front_title, e.back_title, e.employment_type, e.rank_grade, e.position_id, p.name AS position_name')
            ->join('positions p', 'p.id = e.position_id', 'left')
            ->where('e.whatsapp_number', $phone)
            ->where('e.is_active', 1)
            ->get()
            ->getRowArray();

        if (! $employee) {
            return $this->json(false, 'Nomor WhatsApp ini belum terdaftar sebagai pegawai. Hubungi administrator untuk mendaftarkan nomor Anda.');
        }

        $empId = (int) $employee['id'];

        // Percakapan aktif? (baris kedaluwarsa dibersihkan malas saat lookup)
        $conv = $this->activeConversation($phone);

        if ($conv !== null && in_array($text, self::ESCAPE_WORDS, true)) {
            $this->clearConversation($phone);

            return $this->json(true, $this->menuReply($employee));
        }

        if ($conv !== null) {
            return $this->handleStep($conv, $employee, $textRaw, $text);
        }

        // Pemicu transaksi (tanpa percakapan aktif) — dicek sebelum kata kunci
        // layanan agar 'ajukan cuti' tidak tersedot ke ringkasan cuti.
        if (preg_match('/buat\s+tiket|tiket\s+baru|\bbuat\b|lapor\s+kendala|aduan|keluh\s+kesah/', $text)) {
            return $this->startHelpdeskFlow($employee, $phone);
        }
        if (preg_match('/ajukan.*cuti|cuti.*baru|ajuan\s+cuti|pengajuan\s+cuti|mau\s+cuti|izin\s+cuti|pengin\s+cuti/', $text)) {
            return $this->startLeaveFlow($employee, $phone);
        }
        if (preg_match('/ajukan.*izin\s*keluar|izin\s*keluar.*baru|ajuan\s+izin\s+keluar|pengajuan\s+izin\s+keluar|mau\s+izin\s+keluar|buat\s+izin\s+keluar|ajukan\s+silk|silk\s+baru/', $text)) {
            return $this->startExitFlow($employee, $phone);
        }

        $service = $this->resolveService($text);

        // Menu kustom (nomor 5+) — dicek sebelum auto-reply kustom.
        // Angka murni (setelah spasi dihapus) yang >= 5 dicocokkan ke tabel
        // wa_menu_items; bila cocok, aksi link/text dieksekusi langsung.
        if ($service === null) {
            $compactInput = preg_replace('/\s+/', '', $text) ?? '';
            if (ctype_digit($compactInput)) {
                $customItem = WaMenuService::findByNumber((int) $compactInput);
                if ($customItem !== null) {
                    return $this->json(true, $this->customMenuReply($customItem));
                }
            }
        }

        // Jawaban otomatis kustom (exact-match ternormalisasi) — baru dicocokkan
        // bila TIDAK ada sesi aktif, pemicu transaksi, maupun intent/angka menu
        // bawaan yang cocok. Aturan tidak pernah menyela state machine (urutan
        // prioritas penuh: lihat docblock WaAutoReplyService).
        if ($service === null) {
            $rule = WaAutoReplyService::match($textRaw);

            if ($rule !== null) {
                return $this->json(true, (string) $rule['reply']);
            }
        }

        return match ($service) {
            'cuti'     => $this->json(true, $this->cutiReply($empId)),
            'helpdesk' => $this->json(true, $this->helpdeskReply($empId)),
            'keluar'   => $this->json(true, $this->exitPermitReply($empId)),
            'data'     => $this->json(true, $this->dataReply($employee)),
            default    => $this->json(true, $this->menuReply($employee)),
        };
    }

    // ==================================================================
    // State machine percakapan
    // ==================================================================

    private function handleStep(array $conv, array $employee, string $textRaw, string $text): mixed
    {
        $step    = (string) $conv['step'];
        $payload = json_decode((string) ($conv['payload'] ?? ''), true);
        $payload = is_array($payload) ? $payload : [];
        $phone   = (string) $conv['phone'];

        if ($text === '') {
            return $this->json(true, "Pesanan kosong. Lanjutkan jawaban Anda, atau kirim *batal* untuk membatalkan alur.");
        }

        return match ($step) {
            self::STEP_HD_TITLE    => $this->stepHdTitle($phone, $payload, $textRaw),
            self::STEP_HD_CATEGORY => $this->stepHdCategory($phone, $payload, $text),
            self::STEP_HD_DESC     => $this->stepHdDesc($phone, $payload, $textRaw, $employee),
            self::STEP_CT_TYPE     => $this->stepCtType($phone, $payload, $text),
            self::STEP_CT_DATES    => $this->stepCtDates($phone, $payload, $text),
            self::STEP_CT_REASON   => $this->stepCtReason($phone, $payload, $textRaw),
            self::STEP_CT_ADDRESS  => $this->stepCtAddress($phone, $payload, $textRaw, $employee),
            self::STEP_EX_TYPE     => $this->stepExType($phone, $payload, $text),
            self::STEP_EX_DATE     => $this->stepExDate($phone, $payload, $textRaw),
            self::STEP_EX_TIME     => $this->stepExTime($phone, $payload, $textRaw),
            self::STEP_EX_RETURN   => $this->stepExReturn($phone, $payload, $textRaw),
            self::STEP_EX_CATEGORY => $this->stepExCategory($phone, $payload, $text),
            self::STEP_EX_REASON   => $this->stepExReason($phone, $payload, $textRaw),
            self::STEP_EX_DEST     => $this->stepExDest($phone, $payload, $textRaw, $employee),
            default                => $this->json(true, $this->menuReply($employee)),
        };
    }

    // ------------------------------------------------------------------ helpdesk

    private function startHelpdeskFlow(array $employee, string $phone): mixed
    {
        // Tiket tertaut ke akun sistem (created_by = users.id) — wajib ada.
        $user = Database::connect()->table('users')
            ->select('id')
            ->where('employee_id', (int) $employee['id'])
            ->where('is_active', 1)
            ->get()
            ->getRowArray();

        if (! $user) {
            return $this->json(true, "Pengajuan tiket via chat memerlukan akun sistem aktif. Hubungi administrator/TIK untuk aktivasi akun, atau buat tiket melalui panel menu Helpdesk TI.");
        }

        $this->saveConversation($phone, self::STEP_HD_TITLE, ['emp_id' => (int) $employee['id']]);

        return $this->json(true, "Baik, kita buat tiket helpdesk baru.\n"
            . "Tulis *judul tiket* Anda (ringkas, maks 255 karakter).\n"
            . "(Kirim *batal* kapan saja untuk membatalkan.)");
    }

    private function stepHdTitle(string $phone, array $payload, string $textRaw): mixed
    {
        $title = trim($textRaw);
        if (mb_strlen($title) < 5) {
            return $this->json(true, "Judul terlalu pendek (minimal 5 karakter). Tulis ulang judul tiket.\n(Kirim *batal* untuk membatalkan.)");
        }
        if (mb_strlen($title) > 255) {
            $title = mb_substr($title, 0, 255);
        }

        $payload['title'] = $title;
        $this->saveConversation($phone, self::STEP_HD_CATEGORY, $payload);

        $lines = ['Judul tercatat: ' . $title, '', 'Pilih kategori — balas angka:'];
        foreach (array_keys(HelpdeskTicketModel::KATEGORI) as $i => $key) {
            $lines[] = ($i + 1) . '. ' . HelpdeskTicketModel::KATEGORI[$key];
        }
        $lines[] = "(Kirim *batal* untuk membatalkan.)";

        return $this->json(true, implode("\n", $lines));
    }

    private function stepHdCategory(string $phone, array $payload, string $text): mixed
    {
        $compact = preg_replace('/\s+/', '', $text) ?? '';
        $keys    = array_keys(HelpdeskTicketModel::KATEGORI);
        $cat     = null;

        if (ctype_digit($compact) && isset($keys[(int) $compact - 1])) {
            $cat = $keys[(int) $compact - 1];
        } else {
            foreach (HelpdeskTicketModel::KATEGORI as $key => $label) {
                if (str_contains($text, $key) || str_contains($text, mb_strtolower($label))) {
                    $cat = $key;
                    break;
                }
            }
        }

        if ($cat === null) {
            return $this->json(true, 'Kategori tidak dikenali. Balas angka 1-' . count($keys) . ' atau tulis nama kategori.\n(Kirim *batal* untuk membatalkan.)');
        }

        $payload['category'] = $cat;
        $this->saveConversation($phone, self::STEP_HD_DESC, $payload);

        return $this->json(true, "Kategori: " . HelpdeskTicketModel::KATEGORI[$cat] . ".\n"
            . "Tulis *deskripsi kendala* (maks 5000 karakter), atau kirim *lewati* jika tanpa deskripsi.\n"
            . "(Kirim *batal* untuk membatalkan.)");
    }

    private function stepHdDesc(string $phone, array $payload, string $textRaw, array $employee): mixed
    {
        $skip = ['lewati', 'lewat', '-', '--', 'tidak ada', 'nggak ada', 'kosong', 'none'];
        $desc = null;
        if (! in_array(trim($textRaw), $skip, true)) {
            $desc = mb_substr(trim($textRaw), 0, 5000);
            if ($desc === '') {
                $desc = null;
            }
        }

        $db     = Database::connect();
        $userId = (int) $db->table('users')
            ->select('id')
            ->where('employee_id', (int) $payload['emp_id'])
            ->where('is_active', 1)
            ->get()
            ->getRowArray()['id'] ?? 0;

        if ($userId <= 0) {
            $this->clearConversation($phone);

            return $this->json(true, 'Akun sistem Anda tidak ditemukan/tidak aktif — tiket tidak dapat dibuat. Hubungi administrator/TIK.');
        }

        try {
            $number = $this->nextTicketNumber();
        } catch (RuntimeException $e) {
            return $this->json(true, 'Gagal membuat nomor tiket — coba lagi sebentar atau kirim *batal*.');
        }

        $db->table('helpdesk_tickets')->insert([
            'ticket_number' => $number,
            'category'      => (string) $payload['category'],
            'title'         => (string) $payload['title'],
            'description'   => $desc,
            'priority'      => 'sedang',
            'status'        => HelpdeskTicketModel::STATUS_TERBUKA,
            'created_by'    => $userId,
            'updated_by'    => $userId,
        ]);
        $ticketId = (int) $db->insertID();

        AuditLog::record('helpdesk.create', 'helpdesk_ticket', $ticketId, [
            'ticket_number' => $number,
            'title'         => (string) $payload['title'],
            'priority'      => 'sedang',
            'via'           => 'whatsapp',
        ]);

        // Notifikasi inbox Pengelola TI (sama seperti alur panel).
        try {
            Notifier::notifyPermissionHolders(
                'helpdesk.manage',
                'helpdesk.new',
                'Tiket helpdesk baru: ' . $number,
                (string) $payload['title'] . ' — prioritas sedang oleh ' . $this->displayName($employee) . ' (via WhatsApp)',
                Notifier::relativePath(site_url('panel/helpdesk/' . $ticketId)),
                null,
                ['helpdesk_ticket_id' => $ticketId]
            );
        } catch (Throwable $e) {
            log_message('warning', 'WA helpdesk: notifikasi pengelola gagal: ' . $e->getMessage());
        }

        $this->clearConversation($phone);

        return $this->json(true, "Tiket *" . $number . "* berhasil dibuat.\n"
            . "Kategori: " . HelpdeskTicketModel::KATEGORI[(string) $payload['category']] . ".\n"
            . "Pengelola TI akan menindaklanjuti. Pantau lewat chat *helpdesk* atau panel Helpdesk TI.");
    }

    // ------------------------------------------------------------------ cuti

    private function startLeaveFlow(array $employee, string $phone): mixed
    {
        $types = $this->activeLeaveTypes();

        if ($types === []) {
            return $this->json(true, 'Belum ada jenis cuti aktif yang dapat diajukan via chat. Hubungi bagian umum/kepegawaian.');
        }

        $this->saveConversation($phone, self::STEP_CT_TYPE, ['emp_id' => (int) $employee['id']]);

        $lines = ['Pengajuan cuti — pilih jenis cuti (balas angka atau nama):'];
        foreach ($types as $i => $t) {
            $lines[] = ($i + 1) . '. ' . $t['name'] . (($t['code'] ?? '') !== '' ? ' (' . $t['code'] . ')' : '');
        }
        $lines[] = '';
        $lines[] = 'Catatan: jenis cuti yang mewajibkan lampiran dokumen diajukan melalui panel.';
        $lines[] = "(Kirim *batal* untuk membatalkan.)";

        return $this->json(true, implode("\n", $lines));
    }

    private function stepCtType(string $phone, array $payload, string $text): mixed
    {
        $types   = $this->activeLeaveTypes();
        $compact = preg_replace('/\s+/', '', $text) ?? '';
        $type    = null;

        if (ctype_digit($compact) && isset($types[(int) $compact - 1])) {
            $type = $types[(int) $compact - 1];
        } else {
            foreach ($types as $t) {
                $code = mb_strtolower((string) ($t['code'] ?? ''));
                if ($code !== '' && str_contains($text, $code)) {
                    $type = $t;
                    break;
                }
                if (str_contains($text, mb_strtolower((string) $t['name']))) {
                    $type = $t;
                    break;
                }
            }
        }

        if ($type === null) {
            return $this->json(true, "Jenis cuti tidak dikenali. Balas angka/nama jenis yang terdaftar.\n(Kirim *batal* untuk membatalkan.)");
        }

        $payload['type_id'] = (int) $type['id'];
        $this->saveConversation($phone, self::STEP_CT_DATES, $payload);

        return $this->json(true, "Jenis: " . $type['name'] . ".\n"
            . "Tulis rentang tanggal: *mulai s.d. selesai* (format YYYY-MM-DD).\n"
            . "Contoh: 2027-01-04 s.d. 2027-01-05\n"
            . "(Kirim *batal* untuk membatalkan.)");
    }

    private function stepCtDates(string $phone, array $payload, string $text): mixed
    {
        // kumpul tanggal: ISO dulu (ambil 2 pertama — tanggal sama untuk
        // cuti 1 hari VALID, jangan di-unique); fallback dd-mm/yyyy dll.
        $dates = [];
        if (preg_match_all('/\d{4}-\d{2}-\d{2}/', $text, $m) && count($m[0]) >= 2) {
            $dates = [$m[0][0], $m[0][1]];
        } elseif (preg_match_all('/\b\d{1,2}[-\/.]\d{1,2}[-\/.]\d{4}\b/', $text, $m2) && count($m2[0]) >= 2) {
            foreach ($m2[0] as $d) {
                $p      = preg_split('/[-\/.]/', $d) ?: [];
                if (count($p) === 3) {
                    $dates[] = $p[2] . '-' . str_pad($p[1], 2, '0', STR_PAD_LEFT) . '-' . str_pad($p[0], 2, '0', STR_PAD_LEFT);
                }
            }
        }

        if (count($dates) < 2) {
            return $this->json(true, "Format tanggal belum tepat. Tulis *tanggal mulai s.d. tanggal selesai* (YYYY-MM-DD).\nContoh: 2027-01-04 s.d. 2027-01-05\n(Kirim *batal* untuk membatalkan.)");
        }

        [$start, $end] = [$dates[0], $dates[1]];
        foreach ([$start, $end] as $d) {
            $dt = \DateTimeImmutable::createFromFormat('Y-m-d', $d);
            if ($dt === false || $dt->format('Y-m-d') !== $d) {
                return $this->json(true, "Tanggal tidak valid: {$d}. Gunakan format YYYY-MM-DD.\n(Kirim *batal* untuk membatalkan.)");
            }
        }
        if ($end < $start) {
            return $this->json(true, "Tanggal selesai tidak boleh lebih awal dari tanggal mulai. Tulis ulang rentang tanggal.\n(Kirim *batal* untuk membatalkan.)");
        }
        if ($start < date('Y-m-d')) {
            return $this->json(true, "Tanggal mulai tidak boleh di masa lalu. Mulai dari hari ini atau setelahnya.\n(Kirim *batal* untuk membatalkan.)");
        }

        $db   = Database::connect();
        $type = $db->table('leave_types')->where('id', (int) $payload['type_id'])->get()->getRowArray();
        if (! $type || ! (bool) $type['is_active']) {
            $this->clearConversation($phone);

            return $this->json(true, 'Jenis cuti tidak valid/tidak aktif. Ulangi dengan *ajukan cuti*.');
        }

        $calc = new LeaveCalculator();
        $days = ((bool) ($type['counts_working_days'] ?? true))
            ? $calc->countWorkingDays($start, $end)
            : $calc->countCalendarDays($start, $end);

        if ($days <= 0) {
            return $this->json(true, "Rentang tanggal itu tidak mengandung hari kerja efektif. Tulis rentang lain.\n(Kirim *batal* untuk membatalkan.)");
        }

        $maxDays = (int) ($type['max_duration_days'] ?? 0);
        if ($maxDays > 0 && $days > $maxDays) {
            return $this->json(true, "Jumlah hari ({$days}) melebihi batas maksimal {$type['name']} ({$maxDays} hari). Tulis rentang lebih pendek.\n(Kirim *batal* untuk membatalkan.)");
        }

        $isAnnual = (($type['code'] ?? '') === 'CT') || (bool) ($type['deducts_annual_quota'] ?? false);
        if ($isAnnual) {
            $year     = (int) substr($start, 0, 4);
            $holidays = $calc->getHolidayDates($year, (int) substr($end, 0, 4));
            foreach (['mulai' => $start, 'selesai' => $end] as $label => $d) {
                if ((int) date('N', strtotime($d)) >= 6 || isset($holidays[$d])) {
                    return $this->json(true, "Tanggal {$label} cuti tahunan tidak boleh jatuh pada Sabtu/Minggu/hari libur nasional. Tulis rentang lain.\n(Kirim *batal* untuk membatalkan.)");
                }
            }

            $avail = $calc->getAvailableAnnualBalance((int) $payload['emp_id'], $year, false);
            $sisa = (int) ($avail['total_rem'] ?? 0);
            if ($days > $sisa) {
                return $this->json(true, "Jumlah cuti ({$days} hari) melebihi sisa kuota tahunan Anda ({$sisa} hari). Tulis rentang lebih pendek.\n(Kirim *batal* untuk membatalkan.)");
            }
        }

        $payload['start']    = $start;
        $payload['end']      = $end;
        $payload['days']     = $days;
        $payload['is_annual'] = $isAnnual;
        $this->saveConversation($phone, self::STEP_CT_REASON, $payload);

        return $this->json(true, "Tanggal tercatat: {$start} s.d. {$end} ({$days} hari kerja).\n"
            . "Tulis *alasan cuti* (minimal 5 karakter).\n"
            . "(Kirim *batal* untuk membatalkan.)");
    }

    private function stepCtReason(string $phone, array $payload, string $textRaw): mixed
    {
        $reason = trim($textRaw);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 1000) {
            return $this->json(true, "Alasan harus 5-1000 karakter. Tulis ulang alasan cuti.\n(Kirim *batal* untuk membatalkan.)");
        }

        $payload['reason'] = $reason;
        $this->saveConversation($phone, self::STEP_CT_ADDRESS, $payload);

        return $this->json(true, "Alasan tercatat.\n"
            . "Tulis *alamat selama cuti* (tempat Anda berada; minimal 3 karakter).\n"
            . "(Kirim *batal* untuk membatalkan.)");
    }

    private function stepCtAddress(string $phone, array $payload, string $textRaw, array $employee): mixed
    {
        $address = trim($textRaw);
        if (mb_strlen($address) < 3 || mb_strlen($address) > 500) {
            return $this->json(true, "Alamat selama cuti harus 3-500 karakter. Tulis ulang alamat.\n(Kirim *batal* untuk membatalkan.)");
        }

        $payload['address'] = $address;
        $result             = $this->createLeaveRequest($payload, $employee);

        if (! $result['ok']) {
            return $this->json(true, "Gagal menyimpan pengajuan: {$result['error']}\n"
                . "Data percakapan masih tersimpan — coba ulangi jawaban terakhir, atau kirim *batal*.");
        }

        $this->clearConversation($phone);

        return $this->json(true, "Pengajuan cuti *" . $result['number'] . "* berhasil dikirim.\n"
            . $result['summary'] . "\n"
            . "Status: menunggu persetujuan atasan.\n"
            . "Pantau melalui panel menu Cuti — notifikasi juga dikirim ke atasan Anda.");
    }

    /**
     * Buat pengajuan cuti — meniru LeaveController::store (submit): validasi
     * akhir, potong kuota tahunan (FIFO) dalam transaksi, nomor CT-{tahun}-
     * {hex6}, snapshot jabatan/atasan, insert, notifikasi atasan/SDM.
     *
     * @return array{ok: bool, number?: string, summary?: string, error?: string}
     */
    private function createLeaveRequest(array $payload, array $employee): array
    {
        $db   = Database::connect();
        $calc = new LeaveCalculator();

        $empId    = (int) $payload['emp_id'];
        $start    = (string) $payload['start'];
        $end      = (string) $payload['end'];
        $days     = (int) $payload['days'];
        $year     = (int) substr($start, 0, 4);
        $isAnnual = (bool) $payload['is_annual'];

        $type = $db->table('leave_types')->where('id', (int) $payload['type_id'])->get()->getRowArray();
        if (! $type) {
            return ['ok' => false, 'error' => 'jenis cuti tidak ditemukan'];
        }

        $db->transStart();

        try {
            $deductions = ['n2' => 0, 'n1' => 0, 'n' => 0];

            if ($isAnnual) {
                $deduct = $calc->deductAnnualBalanceFifo($empId, $year, $days);
                if (! $deduct['ok']) {
                    $db->transRollback();

                    return ['ok' => false, 'error' => (string) ($deduct['message'] ?? 'saldo cuti tidak mencukupi')];
                }
                $deductions = $deduct['deductions'];
            }

            // Nomor pengajuan CT-{tahun}-{hex6} — meniru LeaveController::generateRequestNumber.
            $number = '';
            for ($i = 0; $i < 5; $i++) {
                $candidate = 'CT-' . $year . '-' . strtoupper(bin2hex(random_bytes(3)));
                if ($db->table('leave_requests')->where('request_number', $candidate)->countAllResults() === 0) {
                    $number = $candidate;
                    break;
                }
            }
            if ($number === '') {
                $db->transRollback();

                return ['ok' => false, 'error' => 'gagal membuat nomor pengajuan unik'];
            }

            $snap = $this->buildLeaveSnapshots($empId);

            $db->table('leave_requests')->insert([
                'request_number'                  => $number,
                'employee_id'                     => $empId,
                'leave_type_id'                   => (int) $type['id'],
                'leave_year'                      => $year,
                'deducted_two_years_ago'          => $deductions['n2'],
                'deducted_previous_year'          => $deductions['n1'],
                'deducted_current_year'           => $deductions['n'],
                'start_date'                      => $start,
                'end_date'                        => $end,
                'working_days_count'              => $days,
                'reason'                          => (string) $payload['reason'],
                'leave_address'                   => (string) $payload['address'],
                'phone_number'                    => null,
                'status'                          => 'pending_supervisor',
                'snapshot_position_name'          => $snap['position_name'],
                'snapshot_work_unit_name'         => $snap['work_unit_name'],
                'snapshot_rank_grade'             => $snap['rank_grade'],
                'snapshot_supervisor_employee_id' => $snap['supervisor_employee_id'],
                'snapshot_supervisor_name'        => $snap['supervisor_name'],
                'snapshot_supervisor_nip'         => $snap['supervisor_nip'],
                'snapshot_approver_employee_id'   => $snap['approver_employee_id'],
                'snapshot_approver_name'          => $snap['approver_name'],
                'snapshot_approver_nip'           => $snap['approver_nip'],
                'snapshot_approver_role_label'    => $snap['approver_role_label'],
                'submitted_at'                    => date('Y-m-d H:i:s'),
            ]);
            $reqId = (int) $db->insertID();

            $db->transComplete();

            if (! $db->transStatus()) {
                return ['ok' => false, 'error' => 'transaksi pengajuan gagal'];
            }

            // Notifikasi inbox (sama seperti panel): atasan langsung, jika
            // tidak ada fallback ke pemegang leave.verify. Kegagalan tidak
            // menggagalkan pengajuan.
            try {
                $url   = Notifier::relativePath(site_url('panel/persetujuan/' . $reqId));
                $nama  = $this->displayName($employee);
                $body  = $nama . ' mengajukan cuti (' . $type['name'] . ', ' . $days . ' hari kerja) via WhatsApp.';

                if (! empty($snap['supervisor_employee_id'])) {
                    Notifier::notifyEmployees(
                        [(int) $snap['supervisor_employee_id']],
                        'leave.submitted',
                        'Pengajuan cuti baru menunggu pertimbangan',
                        $body . ' Mohon pertimbangan Anda.',
                        $url,
                        null,
                        ['leave_request_id' => $reqId]
                    );
                } else {
                    Notifier::notifyPermissionHolders(
                        'leave.verify',
                        'leave.submitted',
                        'Pengajuan cuti baru menunggu verifikasi',
                        $body,
                        $url,
                        null,
                        ['leave_request_id' => $reqId]
                    );
                }
            } catch (Throwable $e) {
                log_message('warning', 'WA cuti: notifikasi submitted gagal: ' . $e->getMessage());
            }

            return [
                'ok'      => true,
                'number'  => $number,
                'summary' => $type['name'] . ', ' . $days . ' hari kerja, ' . $start . ' s.d. ' . $end . '.',
            ];
        } catch (Throwable $e) {
            log_message('error', 'WA cuti: createLeaveRequest gagal: ' . $e->getMessage());

            return ['ok' => false, 'error' => 'terjadi kesalahan — coba lagi sebentar'];
        }
    }

    /**
     * Snapshot pegawai/atasan — meniru LeaveController::buildSnapshots tanpa
     * pilihan manual (atasan diturunkan dari jabatan induk via Delegations;
     * approver null — diselesaikan alur persetujuan).
     */
    private function buildLeaveSnapshots(int $employeeId): array
    {
        $db     = Database::connect();
        $empRow = $db->table('employees e')
            ->select('e.*, p.name AS position_name, p.parent_position_id, wu.name AS work_unit_name')
            ->join('positions p', 'p.id = e.position_id', 'left')
            ->join('work_units wu', 'wu.id = p.work_unit_id', 'left')
            ->where('e.id', $employeeId)
            ->get()
            ->getRowArray();

        $supervisorRow = null;
        if (! empty($empRow['parent_position_id'])) {
            $supervisorRow = Delegations::holderOfPosition((int) $empRow['parent_position_id']);
        }

        $empModel = new EmployeeModel();

        return [
            'position_name'          => $empRow['position_name'] ?? 'Pegawai',
            'work_unit_name'         => $empRow['work_unit_name'] ?? 'Unit Kerja',
            'rank_grade'             => $empRow['rank_grade'] ?? null,
            'supervisor_employee_id' => $supervisorRow ? (int) $supervisorRow['id'] : null,
            'supervisor_name'        => $supervisorRow ? $empModel->formatDisplayName($supervisorRow) : null,
            'supervisor_nip'         => $supervisorRow['nip'] ?? null,
            'approver_employee_id'   => null,
            'approver_name'          => null,
            'approver_nip'           => null,
            'approver_role_label'    => null,
        ];
    }

    /** Jenis cuti aktif yang dapat diajukan via chat (yang butuh lampiran dikecualikan). */
    private function activeLeaveTypes(): array
    {
        $rows = Database::connect()->table('leave_types')
            ->select('id, code, name, counts_working_days, max_duration_days, requires_attachment, deducts_annual_quota')
            ->where('is_active', 1)
            ->orderBy('code', 'ASC')
            ->get()
            ->getResultArray();

        return array_values(array_filter(
            $rows,
            static fn (array $t): bool => ! ((bool) ($t['requires_attachment'] ?? false))
        ));
    }

    // ------------------------------------------------------------------ izin keluar (SILK)

    private function startExitFlow(array $employee, string $phone): mixed
    {
        $this->saveConversation($phone, self::STEP_EX_TYPE, ['emp_id' => (int) $employee['id']]);

        $lines = ['Pengajuan izin keluar (SILK) — pilih jenis (balas angka atau nama):'];
        $i = 1;
        foreach (self::EX_TYPES as $label) {
            $lines[] = $i . '. ' . $label;
            $i++;
        }
        $lines[] = '';
        $lines[] = '(Kirim *batal* untuk membatalkan.)';

        return $this->json(true, implode("\n", $lines));
    }

    private function stepExType(string $phone, array $payload, string $text): mixed
    {
        $compact = preg_replace('/\s+/', '', $text) ?? '';
        $keys    = array_keys(self::EX_TYPES);
        $type    = null;

        if (ctype_digit($compact) && isset($keys[(int) $compact - 1])) {
            $type = $keys[(int) $compact - 1];
        } else {
            foreach (self::EX_TYPES as $key => $label) {
                if (str_contains($text, $key) || str_contains($text, mb_strtolower($label))) {
                    $type = $key;
                    break;
                }
            }
            if ($type === null && str_contains($text, 'pulang')) {
                $type = 'pulang_awal';
            }
        }

        if ($type === null) {
            return $this->json(true, 'Jenis izin tidak dikenali. Balas angka 1-' . count($keys) . " (1 = sementara, 2 = pulang awal).\n(Kirim *batal* untuk membatalkan.)");
        }

        $payload['type'] = $type;
        $this->saveConversation($phone, self::STEP_EX_DATE, $payload);

        return $this->json(true, 'Jenis: ' . self::EX_TYPES[$type] . ".\n"
            . "Tulis *tanggal izin keluar* (format YYYY-MM-DD, hari ini atau setelahnya).\n"
            . "Contoh: " . date('Y-m-d') . "\n"
            . '(Kirim *batal* untuk membatalkan.)');
    }

    private function stepExDate(string $phone, array $payload, string $textRaw): mixed
    {
        if (! preg_match('/\d{4}-\d{2}-\d{2}/', $textRaw, $m)) {
            return $this->json(true, "Format tanggal belum tepat. Tulis tanggal YYYY-MM-DD.\n(Kirim *batal* untuk membatalkan.)");
        }

        $date = $m[0];
        $dt   = \DateTimeImmutable::createFromFormat('Y-m-d', $date);
        if ($dt === false || $dt->format('Y-m-d') !== $date) {
            return $this->json(true, "Tanggal tidak valid: {$date}. Gunakan format YYYY-MM-DD.\n(Kirim *batal* untuk membatalkan.)");
        }
        if ($date < date('Y-m-d')) {
            return $this->json(true, "Tanggal izin keluar tidak boleh di masa lalu. Tulis tanggal lain.\n(Kirim *batal* untuk membatalkan.)");
        }

        $payload['exit_date'] = $date;
        $this->saveConversation($phone, self::STEP_EX_TIME, $payload);

        return $this->json(true, "Tanggal tercatat: {$date}.\n"
            . "Tulis *jam keluar* (HH:MM). Contoh: 09:30\n"
            . '(Kirim *batal* untuk membatalkan.)');
    }

    private function stepExTime(string $phone, array $payload, string $textRaw): mixed
    {
        $time = $this->parseHourMinute($textRaw);
        if ($time === null) {
            return $this->json(true, "Jam belum tepat. Gunakan format HH:MM (00:00–23:59).\n(Kirim *batal* untuk membatalkan.)");
        }

        $payload['exit_time'] = $time;

        if (($payload['type'] ?? '') === 'sementara') {
            $this->saveConversation($phone, self::STEP_EX_RETURN, $payload);

            return $this->json(true, "Jam keluar tercatat: " . substr($time, 0, 5) . ".\n"
                . "Tulis *jam kembali rencana* (HH:MM), harus setelah jam keluar.\n"
                . "Contoh: 11:30\n"
                . '(Kirim *batal* untuk membatalkan.)');
        }

        $payload['expected_return_time'] = null;
        $this->saveConversation($phone, self::STEP_EX_CATEGORY, $payload);

        return $this->json(true, "Jam keluar tercatat: " . substr($time, 0, 5) . ".\n" . $this->exitCategoryPrompt());
    }

    private function stepExReturn(string $phone, array $payload, string $textRaw): mixed
    {
        $ret = $this->parseHourMinute($textRaw);
        if ($ret === null) {
            return $this->json(true, "Jam kembali belum tepat. Gunakan format HH:MM.\n(Kirim *batal* untuk membatalkan.)");
        }
        if ($ret <= (string) ($payload['exit_time'] ?? '')) {
            return $this->json(true, "Jam kembali rencana harus setelah jam keluar (" . substr((string) $payload['exit_time'], 0, 5) . ").\nTulis ulang jam kembali.\n(Kirim *batal* untuk membatalkan.)");
        }

        $payload['expected_return_time'] = $ret;
        $this->saveConversation($phone, self::STEP_EX_CATEGORY, $payload);

        return $this->json(true, "Jam kembali tercatat: " . substr($ret, 0, 5) . ".\n" . $this->exitCategoryPrompt());
    }

    private function exitCategoryPrompt(): string
    {
        $lines = ['Pilih kategori keperluan (balas angka atau nama):'];
        $i = 1;
        foreach (self::EX_CATEGORIES as $label) {
            $lines[] = $i . '. ' . $label;
            $i++;
        }
        $lines[] = '(Kirim *batal* untuk membatalkan.)';

        return implode("\n", $lines);
    }

    private function stepExCategory(string $phone, array $payload, string $text): mixed
    {
        $compact = preg_replace('/\s+/', '', $text) ?? '';
        $keys    = array_keys(self::EX_CATEGORIES);
        $cat     = null;

        if (ctype_digit($compact) && isset($keys[(int) $compact - 1])) {
            $cat = $keys[(int) $compact - 1];
        } else {
            foreach (self::EX_CATEGORIES as $key => $label) {
                if (str_contains($text, $key) || str_contains($text, mb_strtolower($label))) {
                    $cat = $key;
                    break;
                }
            }
            if ($cat === null && str_contains($text, 'dinas')) {
                $cat = 'dinas_lokal';
            }
        }

        if ($cat === null) {
            return $this->json(true, 'Kategori tidak dikenali. Balas angka 1-' . count($keys) . " atau tulis nama kategori.\n(Kirim *batal* untuk membatalkan.)");
        }

        $payload['category'] = $cat;
        $this->saveConversation($phone, self::STEP_EX_REASON, $payload);

        return $this->json(true, 'Kategori: ' . self::EX_CATEGORIES[$cat] . ".\n"
            . "Tulis *alasan / keperluan* izin keluar (5–1000 karakter).\n"
            . '(Kirim *batal* untuk membatalkan.)');
    }

    private function stepExReason(string $phone, array $payload, string $textRaw): mixed
    {
        $reason = trim($textRaw);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 1000) {
            return $this->json(true, "Alasan harus 5-1000 karakter. Tulis ulang alasan izin keluar.\n(Kirim *batal* untuk membatalkan.)");
        }

        $payload['reason'] = $reason;
        $this->saveConversation($phone, self::STEP_EX_DEST, $payload);

        return $this->json(true, "Alasan tercatat.\n"
            . "Tulis *tujuan / lokasi* (opsional — kirim *lewati* bila kosong).\n"
            . '(Kirim *batal* untuk membatalkan.)');
    }

    private function stepExDest(string $phone, array $payload, string $textRaw, array $employee): mixed
    {
        $skip = ['lewati', 'lewat', '-', '--', 'tidak ada', 'nggak ada', 'kosong', 'none'];
        $dest = null;
        if (! in_array(mb_strtolower(trim($textRaw)), $skip, true)) {
            $dest = mb_substr(trim($textRaw), 0, 255);
            if ($dest === '') {
                $dest = null;
            }
        }

        $payload['destination'] = $dest;
        $result                = $this->createExitPermit($payload, $employee);

        if (! $result['ok']) {
            return $this->json(true, "Gagal mengajukan izin keluar: {$result['error']}\n"
                . 'Data percakapan masih tersimpan — coba ulangi jawaban terakhir, atau kirim *batal*.');
        }

        $this->clearConversation($phone);

        return $this->json(true, "Pengajuan izin keluar berhasil dikirim.\n"
            . $result['summary'] . "\n"
            . "Status: menunggu persetujuan atasan.\n"
            . 'Pantau lewat chat *keluar* atau panel menu Izin Keluar.');
    }

    /** HH:MM atau HH:MM:SS -> 'HH:MM:SS'; null bila tidak valid. */
    private function parseHourMinute(string $raw): ?string
    {
        $v = trim($raw);
        if (preg_match('/\A([01]\d|2[0-3]):([0-5]\d)\z/', $v)) {
            return $v . ':00';
        }
        if (preg_match('/\A([01]\d|2[0-3]):([0-5]\d):([0-5]\d)\z/', $v)) {
            return $v;
        }

        return null;
    }

    /**
     * Simpan izin keluar langsung sebagai pending_supervisor — meniru
     * ExitPermitController::store(): cek cuti disetujui + tumpang-tindih izin
     * approved, snapshot pegawai/atasan (atasan dari struktur jabatan),
     * audit log, lalu notifikasi ke atasan snapshot / pemegang exitpermit.report.
     *
     * @return array{ok: bool, summary?: string, error?: string}
     */
    private function createExitPermit(array $payload, array $employee): array
    {
        $db     = Database::connect();
        $empId  = (int) $payload['emp_id'];
        $type   = (string) $payload['type'];
        $date   = (string) $payload['exit_date'];
        $exit   = (string) $payload['exit_time'];
        $ret    = $payload['expected_return_time'] ?? null;
        $reason = (string) $payload['reason'];
        $dest   = $payload['destination'] ?? null;
        $cat    = (string) $payload['category'];

        if (! in_array($type, array_keys(self::EX_TYPES), true)) {
            return ['ok' => false, 'error' => 'jenis izin tidak valid'];
        }
        if (! in_array($cat, array_keys(self::EX_CATEGORIES), true)) {
            return ['ok' => false, 'error' => 'kategori tidak valid'];
        }

        try {
            $leave = (new AttendanceService())->leaveStatusToday($empId, $date);
            if (! empty($leave['on_leave'])) {
                return ['ok' => false, 'error' => 'Anda sedang cuti disetujui pada tanggal tersebut — izin keluar tidak diperlukan'];
            }
            if ($this->overlapsApprovedExit($empId, $date, $exit, $ret)) {
                return ['ok' => false, 'error' => 'jendela waktu bertumpang-tindih dengan izin keluar lain yang sudah disetujui'];
            }

            $snap = $this->buildExitSnapshots($empId);

            $db->table('office_exit_permits')->insert([
                'employee_id'                     => $empId,
                'snapshot_employee_name'          => $snap['employee_name'],
                'snapshot_employee_nip'           => $snap['employee_nip'],
                'snapshot_position_name'          => $snap['position_name'],
                'snapshot_work_unit_name'         => $snap['work_unit_name'],
                'snapshot_supervisor_employee_id' => $snap['supervisor_employee_id'],
                'snapshot_supervisor_name'        => $snap['supervisor_name'],
                'snapshot_supervisor_nip'         => $snap['supervisor_nip'],
                'category'                        => $cat,
                'type'                            => $type,
                'reason'                          => $reason,
                'destination'                     => $dest,
                'exit_date'                       => $date,
                'exit_time'                       => $exit,
                'expected_return_time'            => $ret,
                'status'                          => 'pending_supervisor',
                'submitted_at'                    => date('Y-m-d H:i:s'),
            ]);
            $permitId = (int) $db->insertID();

            AuditLog::record('exitpermit.create', 'office_exit_permit', $permitId, [
                'employee_id' => $empId,
                'exit_date'   => $date,
                'via'         => 'whatsapp',
            ]);
            AuditLog::record('exitpermit.submit', 'office_exit_permit', $permitId, ['via' => 'whatsapp']);

            try {
                $url  = Notifier::relativePath(site_url('panel/izin-keluar/' . $permitId));
                $nama = $this->displayName($employee);
                $jam  = substr($exit, 0, 5) . ($ret ? ' s/d ' . substr((string) $ret, 0, 5) : ' (pulang awal)');
                $body = $nama . ' mengajukan izin keluar pada ' . $date . ' pukul ' . $jam . ' (via WhatsApp). Mohon keputusan Anda.';

                if ((int) ($snap['supervisor_employee_id'] ?? 0) > 0) {
                    Notifier::notifyEmployees(
                        [(int) $snap['supervisor_employee_id']],
                        'exitpermit.submitted',
                        'Izin keluar menunggu persetujuan',
                        $body,
                        $url,
                        null,
                        ['exit_permit_id' => $permitId]
                    );
                } else {
                    Notifier::notifyPermissionHolders(
                        'exitpermit.report',
                        'exitpermit.submitted',
                        'Izin keluar menunggu persetujuan',
                        $body . ' Mohon keputusan atasan terkait.',
                        $url,
                        null,
                        ['exit_permit_id' => $permitId]
                    );
                }
            } catch (Throwable $e) {
                log_message('warning', 'WA izin keluar: notifikasi submitted gagal: ' . $e->getMessage());
            }

            $summary = 'Tanggal: ' . $date . ', jam ' . substr($exit, 0, 5)
                . ($ret ? ' s.d. ' . substr((string) $ret, 0, 5) : ' (pulang awal)')
                . '. Jenis: ' . self::EX_TYPES[$type]
                . '. Kategori: ' . self::EX_CATEGORIES[$cat] . '.';

            return ['ok' => true, 'summary' => $summary];
        } catch (Throwable $e) {
            log_message('error', 'WA izin keluar: createExitPermit gagal: ' . $e->getMessage());

            return ['ok' => false, 'error' => 'terjadi kesalahan — coba lagi sebentar'];
        }
    }

    /** Snapshot pegawai + atasan (struktur jabatan via Delegations) — meniru ExitPermitController::buildSnapshots. */
    private function buildExitSnapshots(int $employeeId): array
    {
        $db     = Database::connect();
        $empRow = $db->table('employees e')
            ->select('e.id, e.nip, e.full_name, e.front_title, e.back_title, p.name AS position_name, p.parent_position_id, wu.name AS work_unit_name')
            ->join('positions p', 'p.id = e.position_id', 'left')
            ->join('work_units wu', 'wu.id = p.work_unit_id', 'left')
            ->where('e.id', $employeeId)
            ->get()
            ->getRowArray();

        $supervisorRow = null;
        if (! empty($empRow['parent_position_id'])) {
            $supervisorRow = Delegations::holderOfPosition((int) $empRow['parent_position_id']);
        }

        $empModel = new EmployeeModel();

        return [
            'employee_name'          => $empRow ? $empModel->formatDisplayName($empRow) : 'Pegawai',
            'employee_nip'           => $empRow['nip'] ?? null,
            'position_name'          => $empRow['position_name'] ?? null,
            'work_unit_name'         => $empRow['work_unit_name'] ?? null,
            'supervisor_employee_id' => $supervisorRow ? (int) $supervisorRow['id'] : null,
            'supervisor_name'        => $supervisorRow ? $empModel->formatDisplayName($supervisorRow) : null,
            'supervisor_nip'         => $supervisorRow['nip'] ?? null,
        ];
    }

    /** Cek tumpang-tindih dengan izin keluar approved lain (hari yang sama). */
    private function overlapsApprovedExit(int $employeeId, string $date, string $exitTime, ?string $returnTime): bool
    {
        $rows = Database::connect()->table('office_exit_permits')
            ->where('employee_id', $employeeId)
            ->where('exit_date', $date)
            ->where('status', 'approved')
            ->get()
            ->getResultArray();

        $a1 = strtotime($date . ' ' . $exitTime);
        $a2 = $returnTime ? strtotime($date . ' ' . $returnTime) : strtotime($date . ' 23:59:59');
        if ($a1 === false || $a2 === false) {
            return false;
        }

        foreach ($rows as $r) {
            $b1 = strtotime($date . ' ' . (string) $r['exit_time']);
            $b2 = ! empty($r['expected_return_time'])
                ? strtotime($date . ' ' . (string) $r['expected_return_time'])
                : strtotime($date . ' 23:59:59');
            if ($b1 === false || $b2 === false) {
                continue;
            }
            if ($a1 < $b2 && $b1 < $a2) {
                return true;
            }
        }

        return false;
    }

    /**
     * Nomor tiket HK-{tahun}-{urut4} — meniru HelpdeskController::nextTicketNumber
     * (counter per tahun; UNIQUE key sebagai jaring pengaman tabrakan).
     */
    private function nextTicketNumber(): string
    {
        $prefix = 'HK-' . date('Y') . '-';
        $db     = Database::connect();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $row = $db->query(
                "SELECT COALESCE(MAX(CAST(SUBSTRING(ticket_number, ?) AS UNSIGNED)), 0) AS mx
                   FROM helpdesk_tickets WHERE ticket_number LIKE ?",
                [(string) (strlen($prefix) + 1), $prefix . '%']
            )->getRowArray();
            $next   = (int) ($row['mx'] ?? 0) + 1;
            $number = $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);

            $taken = $db->table('helpdesk_tickets')->where('ticket_number', $number)->countAllResults();
            if ($taken === 0) {
                return $number;
            }
            usleep(50000);
        }

        throw new RuntimeException('Gagal membentuk nomor tiket.');
    }

    // ==================================================================
    // Percakapan: simpan/lookup/bersihkan
    // ==================================================================

    private function activeConversation(string $phone): ?array
    {
        $db = Database::connect();

        $row = $db->table('wa_conversations')
            ->where('phone', $phone)
            ->orderBy('id', 'DESC')
            ->get()
            ->getRowArray();

        if ($row === null) {
            return null;
        }

        // Kedaluwarsa lewat TTL: hapus (lazy cleanup seperti semula) SEKALIGUS
        // pasang pemberitahuan sekali-tayang — user tahu sesinya berakhir,
        // bukan dijawab menusuk tiba-tiba. Balasan berikutnya memancingnya
        // lewat json() (pendingNotice).
        if (strtotime((string) $row['expires_at']) < time()) {
            $db->table('wa_conversations')->where('id', (int) $row['id'])->delete();
            $this->pendingNotice = self::NOTICE_EXPIRED;

            return null;
        }

        return $row;
    }

    private function saveConversation(string $phone, string $step, array $payload): void
    {
        $db    = Database::connect();
        $now   = date('Y-m-d H:i:s');
        $exp   = date('Y-m-d H:i:s', time() + self::CONV_TTL_MIN * 60);
        $data  = [
            'step'       => $step,
            'payload'    => json_encode($payload, JSON_UNESCAPED_UNICODE),
            'expires_at' => $exp,
            'updated_at' => $now,
        ];

        $existing = $db->table('wa_conversations')->where('phone', $phone)->get()->getRowArray();
        if ($existing) {
            $db->table('wa_conversations')->where('id', (int) $existing['id'])->update($data);

            return;
        }

        $data['phone']      = $phone;
        $data['created_at'] = $now;
        $db->table('wa_conversations')->insert($data);
    }

    private function clearConversation(string $phone): void
    {
        Database::connect()->table('wa_conversations')->where('phone', $phone)->delete();
    }

    // ==================================================================
    // Kata kunci layanan (Tahap 1) + balasan
    // ==================================================================

    /** Petakan teks bebas/angka ke nama layanan; null = menu. */
    private function resolveService(string $text): ?string
    {
        $compact = preg_replace('/\s+/', '', $text) ?? '';

        if (isset(self::MENU[$compact])) {
            return self::MENU[$compact];
        }

        if (preg_match('/\bcuti\b|\blibur\b|annual|sisa cuti/', $text)) {
            return 'cuti';
        }
        if (preg_match('/help\s?desk|\btik\b|insiden|kendala|error|issue|gangguan/', $text)) {
            return 'helpdesk';
        }
        if (preg_match('/keluar|\bsilk\b|izin keluar|pulang|exit/', $text)) {
            return 'keluar';
        }
        if (preg_match('/\bdata\b|profil|profile|biodata|pegawai|identitas/', $text)) {
            return 'data';
        }

        return null;
    }

    private function cutiReply(int $empId): string
    {
        $calc = new LeaveCalculator();
        $year = (int) date('Y');
        $bal  = $calc->getAvailableAnnualBalance($empId, $year, false);

        if (! $bal['found']) {
            return "Sisa cuti tahunan {$year} belum tersedia (belum ada data saldo). "
                . 'Hubungi bagian umum/kepegawaian untuk verifikasi saldo cuti Anda.';
        }

        $lines = [
            "Sisa cuti tahunan {$year}:",
            '- Total: ' . (int) $bal['total_rem'] . ' hari',
            '- Tahun lalu (N-1): ' . (int) $bal['rem_n1'] . ' hari',
            '- Tahun ini (N): ' . (int) $bal['rem_n'] . ' hari',
        ];
        if ((int) $bal['rem_n2'] > 0) {
            $lines[] = '- Dua tahun lalu (N-2): ' . (int) $bal['rem_n2'] . ' hari';
        }
        $lines[] = '';
        $lines[] = 'Untuk mengajukan cuti, balas: *ajukan cuti*.';

        return implode("\n", $lines);
    }

    private function helpdeskReply(int $empId): string
    {
        $db   = Database::connect();
        $user = $db->table('users')->select('id')->where('employee_id', $empId)->where('is_active', 1)->get()->getRowArray();

        if (! $user) {
            return "Anda belum memiliki akun sistem aktif, sehingga belum ada tiket helpdesk. "
                . 'Hubungi administrator/TIK untuk aktivasi akun.';
        }

        $tickets = $db->table('helpdesk_tickets')
            ->select('ticket_number, title, status, priority')
            ->where('created_by', (int) $user['id'])
            ->whereIn('status', ['terbuka', 'diproses'])
            ->orderBy('created_at', 'DESC')
            ->limit(5)
            ->get()
            ->getResultArray();

        if ($tickets === []) {
            return "Tidak ada tiket helpdesk yang sedang berjalan untuk Anda.\n"
                . 'Untuk membuat tiket baru, balas: *buat tiket*.';
        }

        $lines = ['Tiket helpdesk Anda yang sedang berjalan:'];
        foreach ($tickets as $t) {
            $lines[] = '- ' . $t['ticket_number'] . ' — ' . $t['title'] . ' [' . $this->helpdeskStatusLabel((string) $t['status']) . ']';
        }
        $lines[] = '';
        $lines[] = 'Untuk membuat tiket baru, balas: *buat tiket*.';

        return implode("\n", $lines);
    }

    private function helpdeskStatusLabel(string $status): string
    {
        return [
            'terbuka'    => 'Terbuka',
            'diproses'   => 'Diproses',
            'selesai'    => 'Selesai',
            'ditutup'    => 'Ditutup',
            'dibatalkan' => 'Dibatalkan',
        ][$status] ?? ucfirst($status);
    }

    private function exitPermitReply(int $empId): string
    {
        $db = Database::connect();

        $permits = $db->table('office_exit_permits')
            ->select('exit_date, exit_time, status, category')
            ->where('employee_id', $empId)
            ->orderBy('exit_date', 'DESC')
            ->orderBy('id', 'DESC')
            ->limit(3)
            ->get()
            ->getResultArray();

        if ($permits === []) {
            return "Belum ada pengajuan izin keluar (SILK) atas nama Anda.\n"
                . 'Untuk mengajukan lewat chat, balas: *ajukan izin keluar*. '
                . 'Atau ajukan melalui panel menu Izin Keluar.';
        }

        $lines = ['Riwayat izin keluar (SILK) Anda:'];
        foreach ($permits as $p) {
            $waktu   = trim((string) $p['exit_date'] . ' ' . (string) ($p['exit_time'] ?? ''));
            $lines[] = '- ' . $waktu . ' — ' . $this->exitPermitStatusLabel((string) $p['status'])
                . ' (' . (($p['category'] ?? '') !== '' ? $p['category'] : '-') . ')';
        }

        $lines[] = '';
        $lines[] = 'Untuk mengajukan izin keluar baru, balas: *ajukan izin keluar*.';

        return implode("\n", $lines);
    }

    private function exitPermitStatusLabel(string $status): string
    {
        return [
            'draft'              => 'Draf',
            'pending_supervisor' => 'Menunggu persetujuan atasan',
            'approved'           => 'Disetujui',
            'rejected'           => 'Ditolak',
            'cancelled'          => 'Dibatalkan',
        ][$status] ?? ucfirst($status);
    }

    private function dataReply(array $employee): string
    {
        $name = trim(
            (string) (($employee['front_title'] ?? '') . ' ' . ($employee['full_name'] ?? '') . ' ' . ($employee['back_title'] ?? ''))
        );

        $lines = [
            'Data pegawai Anda:',
            '- Nama: ' . ($name !== '' ? $name : '-'),
            '- NIP: ' . ($employee['nip'] ?? '-'),
            '- Jabatan: ' . (($employee['position_name'] ?? '') !== '' ? $employee['position_name'] : '-'),
            '- Pangkal/Golongan: ' . (($employee['rank_grade'] ?? '') !== '' ? $employee['rank_grade'] : '-'),
            '- Status kepegawaian: ' . ($employee['employment_type'] ?? '-'),
        ];

        return implode("\n", $lines);
    }

    private function menuReply(array $employee): string
    {
        $fullName = trim((string) ($employee['full_name'] ?? ''));
        $first    = $fullName !== '' ? explode(' ', $fullName)[0] : '';
        $greeting = $first !== '' ? 'Halo ' . $first . '!' : 'Halo!';

        $menuText = $greeting . " Silakan balas dengan salah satu perintah berikut:\n"
            . "1. cuti — sisa cuti tahunan Anda\n"
            . "2. helpdesk — status tiket TI Anda\n"
            . "3. keluar — status izin keluar (SILK)\n"
            . "4. data — data profil pegawai\n";

        // Menu kustom (nomor 5+) dari tabel wa_menu_items
        foreach (WaMenuService::activeItems() as $item) {
            $menuText .= (int) $item['menu_number'] . '. ' . $item['label'] . "\n";
        }

        $menuText .= "\nTransaksi: ketik *buat tiket* (helpdesk), *ajukan cuti*, atau *ajukan izin keluar*.\n"
            . 'Ketik salah satu angka/kata kunci di atas.';

        return $menuText;
    }

    /** Balasan untuk item menu kustom (link atau text). */
    private function customMenuReply(array $item): string
    {
        if (($item['action_type'] ?? 'text') === 'link') {
            return $item['label'] . "\n" . $item['action_value'];
        }

        return (string) $item['action_value'];
    }

    private function displayName(array $employee): string
    {
        $name = trim(
            (string) (($employee['front_title'] ?? '') . ' ' . ($employee['full_name'] ?? '') . ' ' . ($employee['back_title'] ?? ''))
        );

        return $name !== '' ? $name : 'Pegawai';
    }

    private function json(bool $recognized, string $reply)
    {
        // Sisipkan pemberitahuan sekali-tayang (mis. sesi kedaluwarsa) di depan
        // balasan apa pun yang keluar berikutnya, lalu kosongkan antreannya.
        if ($this->pendingNotice !== '') {
            $reply             = $this->pendingNotice . "\n\n" . $reply;
            $this->pendingNotice = '';
        }

        return service('response')->setJSON([
            'recognized' => $recognized,
            'reply'      => $reply,
        ]);
    }
}
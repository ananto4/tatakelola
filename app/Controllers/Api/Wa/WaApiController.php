<?php

namespace App\Controllers\Api\Wa;

use App\Libraries\LeaveCalculator;
use CodeIgniter\Controller;
use Config\Database;

/**
 * API WhatsApp bot — integrasi wa-client (whatsapp-client-2) dengan aplikasi.
 *
 * Stateless: setiap pesan masuk dari bot = satu request JSON {phone, text}.
 * Auth Bearer token via filter 'waauth' (env wa.api.token), bukan sesi/CSRF.
 * Balasan selalu JSON {recognized: bool, reply: string} — bot tinggal meneruskan
 * `reply` ke pengirim via wa.send(). Tidak ada transaksi/tulis di Tahap 1
 * (hanya identifikasi + menu + cek data read-only).
 */
class WaApiController extends Controller
{
    /** Angka menu → layanan (pemetaan deterministik tanpa state percakapan). */
    private const MENU = [
        '1' => 'cuti',
        '2' => 'helpdesk',
        '3' => 'keluar',
        '4' => 'data',
    ];

    public function message()
    {
        helper('whatsapp');

        $input    = $this->request->getJSON(true);
        $input    = is_array($input) ? $input : [];
        $phoneRaw = (string) ($input['phone'] ?? '');
        $text     = mb_strtolower(trim((string) ($input['text'] ?? '')));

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

        $service = $this->resolveService($text);

        return match ($service) {
            'cuti'     => $this->json(true, $this->cutiReply((int) $employee['id'])),
            'helpdesk' => $this->json(true, $this->helpdeskReply((int) $employee['id'])),
            'keluar'   => $this->json(true, $this->exitPermitReply((int) $employee['id'])),
            'data'     => $this->json(true, $this->dataReply($employee)),
            default    => $this->json(true, $this->menuReply($employee)),
        };
    }

    /** Petakan teks bebas/angka ke nama layanan; null = menu. */
    private function resolveService(string $text): ?string
    {
        $compact = preg_replace('/\s+/', '', $text) ?? '';

        // Angka menu (1-4) — pemetaan deterministik tanpa state.
        if (isset(self::MENU[$compact])) {
            return self::MENU[$compact];
        }

        // Kata kunci (teks sudah di-lowercase).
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
        $lines[] = 'Pengajuan cuti melalui panel (menu Cuti).';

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
            return "Tidak ada tiket helpdesk yang sedang berjalan untuk Anda. "
                . 'Buat tiket baru melalui panel menu Helpdesk TI.';
        }

        $lines = ['Tiket helpdesk Anda yang sedang berjalan:'];
        foreach ($tickets as $t) {
            $lines[] = '- ' . $t['ticket_number'] . ' — ' . $t['title'] . ' [' . $this->helpdeskStatusLabel((string) $t['status']) . ']';
        }
        $lines[] = 'Pantau status melalui panel Helpdesk TI.';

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
            return "Belum ada pengajuan izin keluar (SILK) atas nama Anda. "
                . 'Ajukan melalui panel menu Surat Izin Keluar.';
        }

        $lines = ['Riwayat izin keluar (SILK) Anda:'];
        foreach ($permits as $p) {
            $waktu    = trim((string) $p['exit_date'] . ' ' . (string) ($p['exit_time'] ?? ''));
            $lines[]  = '- ' . $waktu . ' — ' . $this->exitPermitStatusLabel((string) $p['status'])
                . ' (' . (($p['category'] ?? '') !== '' ? $p['category'] : '-') . ')';
        }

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

        return $greeting . " Silakan balas dengan salah satu perintah berikut:\n"
            . "1. cuti — sisa cuti tahunan Anda\n"
            . "2. helpdesk — status tiket TI Anda\n"
            . "3. keluar — status izin keluar (SILK)\n"
            . "4. data — data profil pegawai\n\n"
            . 'Ketik salah satu angka atau kata kunci di atas.';
    }

    private function json(bool $recognized, string $reply)
    {
        return service('response')->setJSON([
            'recognized' => $recognized,
            'reply'      => $reply,
        ]);
    }
}

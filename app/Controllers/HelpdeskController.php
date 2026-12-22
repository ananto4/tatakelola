<?php

namespace App\Controllers;

use App\Libraries\AuditLog;
use App\Libraries\Notifier;
use App\Libraries\WaPushService;
use App\Models\HelpdeskTicketModel;
use App\Models\HelpdeskUpdateModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;
use Throwable;

/**
 * Panel Helpdesk / Insiden TI — tanpa approval berjenjang.
 *
 * Pemohon (semua pegawai, helpdesk.request) membuat tiket & hanya melihat
 * miliknya sendiri (scope created_by — pola ToDo); Pengelola TI
 * (helpdesk.manage, dicek ulang di controller karena filter route OR) melihat
 * semua antrean, men-set status/PIC/resolusi, dan membalas thread diskusi.
 *
 * Nomor tiket HK-{tahun}-{urut4} dibuat internal (counter per tahun, unik,
 * terkunci setelah dibuat). Notifikasi (Notifier existing): tiket baru →
 * pemegang helpdesk.manage; ditugaskan → akun PIC; selesai/ditutup → pemohon.
 */
class HelpdeskController extends Controller
{
    private const TITLE_MAX       = 255;
    private const DESCRIPTION_MAX = 5000;
    private const COMMENT_MAX     = 5000;
    private const RESOLUTION_MAX  = 20000;

    // ------------------------------------------------------------------ daftar

    public function index()
    {
        helper(['url', 'form']);

        $db      = Database::connect();
        $userId  = (int) (session()->get('user_id') ?? 0);
        $canDo   = can('helpdesk.manage');
        $keyword = trim((string) ($this->request->getGet('q') ?? ''));
        $status  = trim((string) ($this->request->getGet('status') ?? ''));
        $prio    = trim((string) ($this->request->getGet('priority') ?? ''));
        $kat     = trim((string) ($this->request->getGet('category') ?? ''));

        $builder = $db->table('helpdesk_tickets t')
            ->select('t.*, ea.full_name AS assigned_name, COALESCE(ce.full_name, eu.username) AS creator_name')
            ->join('employees ea', 'ea.id = t.assigned_employee_id', 'left')
            ->join('users eu', 'eu.id = t.created_by', 'left')
            ->join('employees ce', 'ce.id = eu.employee_id', 'left');

        if (! $canDo) {
            $builder->where('t.created_by', $userId);
        }
        if ($keyword !== '') {
            $builder->groupStart()
                ->like('t.ticket_number', $keyword)
                ->orLike('t.title', $keyword)
                ->groupEnd();
        }
        if (in_array($status, HelpdeskTicketModel::STATUSES, true)) {
            $builder->where('t.status', $status);
        }
        if (isset(HelpdeskTicketModel::PRIORITIES[$prio])) {
            $builder->where('t.priority', $prio);
        }
        if (isset(HelpdeskTicketModel::KATEGORI[$kat])) {
            $builder->where('t.category', $kat);
        }

        // Antrean: status belum-tuntas dulu (terbuka→diproses→…), lalu prioritas,
        // lalu tiket tertua lebih dulu. Ekspresi raw wajib escape=false.
        $tickets = $builder
            ->orderBy("FIELD(t.status,'terbuka','diproses','selesai','ditutup','dibatalkan')", '', false)
            ->orderBy("FIELD(t.priority,'tinggi','sedang','rendah')", '', false)
            ->orderBy('t.created_at', 'ASC')
            ->get()
            ->getResultArray();

        // Chip ringkas pada scope terlihat user (sendiri / semua).
        $chipBuilder = $db->table('helpdesk_tickets');
        if (! $canDo) {
            $chipBuilder->where('created_by', $userId);
        }
        $rows      = $chipBuilder->select('status, COUNT(*) AS n')->groupBy('status')->get()->getResultArray();
        $chips     = array_fill_keys(HelpdeskTicketModel::STATUSES, 0);
        $totalAll  = 0;
        foreach ($rows as $row) {
            $chips[(string) $row['status']] = (int) $row['n'];
            $totalAll += (int) $row['n'];
        }

        return view('panel/helpdesk/index', [
            'activeMenu'   => 'helpdesk',
            'tickets'      => $tickets,
            'chips'        => $chips,
            'totalAll'     => $totalAll,
            'keyword'      => $keyword,
            'statusFilter' => $status,
            'prioFilter'   => $prio,
            'katFilter'    => $kat,
            'kategories'   => HelpdeskTicketModel::KATEGORI,
            'priorities'   => HelpdeskTicketModel::PRIORITIES,
            'statusLabels' => HelpdeskTicketModel::STATUS_LABELS,
            'canManage'    => $canDo,
        ]);
    }

    // ------------------------------------------------------------------ form buat

    public function create()
    {
        helper(['url', 'form']);

        return view('panel/helpdesk/form', [
            'activeMenu' => 'helpdesk_create',
            'kategories' => HelpdeskTicketModel::KATEGORI,
            'priorities' => HelpdeskTicketModel::PRIORITIES,
        ]);
    }

    public function store()
    {
        helper(['url', 'form']);

        $data    = $this->payload();
        $message = $this->validatePayload($data);
        if ($message !== null) {
            return redirect()->back()->withInput()->with('error', $message);
        }

        $user = (int) (session()->get('user_id') ?? 0);
        $data['created_by'] = $user > 0 ? $user : null;
        $data['updated_by'] = $user > 0 ? $user : null;
        $data['ticket_number'] = $this->nextTicketNumber();

        $model = new HelpdeskTicketModel();
        $model->insert($data);
        $ticketId = (int) $model->getInsertID();

        AuditLog::record('helpdesk.create', 'helpdesk_ticket', $ticketId, [
            'ticket_number' => $data['ticket_number'],
            'title'         => $data['title'],
            'priority'      => $data['priority'],
        ]);

        $this->notifyManagers(
            'helpdesk.new',
            'Tiket helpdesk baru: ' . $data['ticket_number'],
            sprintf('%s — prioritas %s oleh %s', $data['title'], mb_strtolower(HelpdeskTicketModel::PRIORITIES[$data['priority']] ?? $data['priority']), (string) (session()->get('user_name') ?? 'pegawai')),
            $ticketId
        );

        return redirect()->to(site_url('panel/helpdesk/' . $ticketId))
            ->with('success', 'Tiket ' . $data['ticket_number'] . ' tercatat. Pengelola TI akan menindaklanjuti.');
    }

    // ------------------------------------------------------------------ detail

    public function show(int $id)
    {
        helper(['url', 'form']);
        $ticket = $this->findTicket($id);
        $this->guardAccess($ticket);

        $updates = (new HelpdeskUpdateModel())
            ->where('ticket_id', $id)
            ->orderBy('id', 'ASC')
            ->findAll();

        return view('panel/helpdesk/show', [
            'activeMenu'   => 'helpdesk',
            'ticket'       => $ticket,
            'updates'      => $updates,
            'isOwner'      => (int) ($ticket['created_by'] ?? 0) === (int) (session()->get('user_id') ?? 0),
            'canManage'    => can('helpdesk.manage'),
            'employees'    => $this->activeEmployees(),
            'kategories'   => HelpdeskTicketModel::KATEGORI,
            'priorities'   => HelpdeskTicketModel::PRIORITIES,
            'statusLabels' => HelpdeskTicketModel::STATUS_LABELS,
        ]);
    }

    // ------------------------------------------------------------------ aksi pengelola

    /** POST — setStatus/PIC/resolusi (khusus helpdesk.manage). */
    public function handle(int $id)
    {
        helper(['url', 'form']);
        if (! can('helpdesk.manage')) {
            return redirect()->back()->with('error', 'Hanya Pengelola TI yang dapat mengubah penanganan tiket.');
        }

        $ticket = $this->findTicket($id);

        $post     = $this->request;
        $status   = trim((string) $post->getPost('status'));
        $assignable = array_diff(HelpdeskTicketModel::STATUSES, [HelpdeskTicketModel::STATUS_DIBATALKAN]);
        if (! in_array($status, $assignable, true)) {
            return redirect()->back()->with('error', 'Status tidak valid (pembatalan hanya oleh pemohon).');
        }
        $picId = ((int) ($post->getPost('assigned_employee_id') ?? 0)) > 0 ? (int) $post->getPost('assigned_employee_id') : null;
        if ($picId !== null) {
            $valid = Database::connect()->table('employees')
                ->where('id', $picId)->where('is_active', 1)->countAllResults();
            if ($valid !== 1) {
                return redirect()->back()->with('error', 'PIC tidak valid atau tidak aktif.');
            }
        }
        $resolution = trim((string) $post->getPost('resolution'));
        if (mb_strlen($resolution) > self::RESOLUTION_MAX) {
            return redirect()->back()->with('error', 'Catatan resolusi terlalu panjang.');
        }

        $user = (int) (session()->get('user_id') ?? 0);
        $data = [
            'status'               => $status,
            'assigned_employee_id' => $picId,
            'resolution'           => $resolution !== '' ? $resolution : null,
            'updated_by'           => $user > 0 ? $user : null,
        ];

        // resolved_at: diisi saat transisi ke selesai/ditutup (waktu selesai
        // untuk laporan); dipertahankan bila sudah selesai sebelumnya (edit
        // PIC/resolusi tidak menggeser waktu); dikosongkan bila status
        // kembali ke terbuka/diproses.
        $doneStatuses = [HelpdeskTicketModel::STATUS_SELESAI, HelpdeskTicketModel::STATUS_DITUTUP];
        $wasDone      = in_array((string) $ticket['status'], $doneStatuses, true);
        $isDone       = in_array($status, $doneStatuses, true);
        if ($isDone && ! $wasDone) {
            $data['resolved_at'] = date('Y-m-d H:i:s');
        } elseif (! $isDone) {
            $data['resolved_at'] = null;
        }

        (new HelpdeskTicketModel())->update($id, $data);

        AuditLog::record('helpdesk.handle', 'helpdesk_ticket', $id, [
            'old_status' => (string) $ticket['status'],
            'new_status' => $status,
            'old_pic'    => $ticket['assigned_employee_id'],
            'new_pic'    => $picId,
        ]);

        // Notifikasi: penugasan ke PIC + penyelesaian ke pemohon.
        $oldPic = (int) ($ticket['assigned_employee_id'] ?? 0);
        if ($picId !== null && $picId !== $oldPic) {
            $picUserId = Notifier::userIdForEmployee($picId);
            if ($picUserId !== null && $picUserId > 0) {
                $this->safeNotify(static fn () => Notifier::notifyUser(
                    $picUserId,
                    'helpdesk.assigned',
                    'Tiket helpdesk ditugaskan kepada Anda',
                    $ticket['ticket_number'] . ' — ' . $ticket['title'],
                    site_url('panel/helpdesk/' . $id),
                    $user > 0 ? $user : null,
                    ['helpdesk_ticket_id' => $id]
                ));
            }
        }
        $wasOpen = HelpdeskTicketModel::isOpen((string) $ticket['status']);
        $nowDone = in_array($status, [HelpdeskTicketModel::STATUS_SELESAI, HelpdeskTicketModel::STATUS_DITUTUP], true);
        if ($wasOpen && $nowDone) {
            $creatorId = (int) ($ticket['created_by'] ?? 0);
            if ($creatorId > 0) {
                $this->safeNotify(static fn () => Notifier::notifyUser(
                    $creatorId,
                    'helpdesk.status',
                    'Tiket ' . $ticket['ticket_number'] . ' ' . mb_strtolower(HelpdeskTicketModel::STATUS_LABELS[$status]),
                    $ticket['title'] . ($resolution !== '' ? ' — ' . mb_strimwidth($resolution, 0, 120, '...') : ''),
                    site_url('panel/helpdesk/' . $id),
                    $user > 0 ? $user : null,
                    ['helpdesk_ticket_id' => $id]
                ));
            }
        }

        // Push WhatsApp (Tahap 2): pemohon diberi tahu perubahan status
        // tiket via WA bila nomornya terdaftar. WaPushService tidak
        // melempar exception — kegagalan push tidak menggagalkan aktivitas.
        $creatorUserId = (int) ($ticket['created_by'] ?? 0);
        if ($creatorUserId > 0) {
            $creatorRow   = Database::connect()->table('users')->select('employee_id')->where('id', $creatorUserId)->get()->getRowArray();
            $creatorEmpId = (int) ($creatorRow['employee_id'] ?? 0);
            if ($creatorEmpId > 0) {
                WaPushService::sendToEmployee(
                    $creatorEmpId,
                    'Tiket ' . (string) $ticket['ticket_number'] . ' — ' . (string) $ticket['title']
                        . ': status berubah ke ' . mb_strtolower((string) (HelpdeskTicketModel::STATUS_LABELS[$status] ?? $status)) . '.'
                );
            }
        }

        return redirect()->to(site_url('panel/helpdesk/' . $id))
            ->with('success', 'Penanganan tiket diperbarui: ' . HelpdeskTicketModel::STATUS_LABELS[$status] . '.');
    }

    /** POST — komentar thread (pemohon ATAU Pengelola). */
    public function comment(int $id)
    {
        helper(['url', 'form']);
        $ticket = $this->findTicket($id);
        $this->guardAccess($ticket);

        $message = trim((string) $this->request->getPost('message'));
        if ($message === '') {
            return redirect()->back()->with('error', 'Pesan komentar wajib diisi.');
        }
        if (mb_strlen($message) > self::COMMENT_MAX) {
            return redirect()->back()->with('error', 'Komentar terlalu panjang (maks ±' . self::COMMENT_MAX . ' karakter).');
        }

        $user = (int) (session()->get('user_id') ?? 0);
        (new HelpdeskUpdateModel())->insert([
            'ticket_id'      => $id,
            'author_user_id' => $user > 0 ? $user : null,
            'author_name'    => mb_substr((string) (session()->get('user_name') ?? ''), 0, 150) ?: null,
            'message'        => $message,
        ]);

        return redirect()->to(site_url('panel/helpdesk/' . $id))->with('success', 'Komentar terkirim.');
    }

    /** POST — pemohon membatalkan tiketnya selama masih Terbuka. */
    public function cancel(int $id)
    {
        helper(['url', 'form']);
        $ticket = $this->findTicket($id);

        $userId = (int) (session()->get('user_id') ?? 0);
        if ((int) ($ticket['created_by'] ?? 0) !== $userId) {
            return redirect()->back()->with('error', 'Hanya pemohon tiket yang dapat membatalkannya.');
        }
        if ((string) $ticket['status'] !== HelpdeskTicketModel::STATUS_TERBUKA) {
            return redirect()->back()->with('error', 'Hanya tiket berstatus Terbuka yang dapat dibatalkan.');
        }

        (new HelpdeskTicketModel())->update($id, [
            'status'     => HelpdeskTicketModel::STATUS_DIBATALKAN,
            'updated_by' => $userId > 0 ? $userId : null,
        ]);

        AuditLog::record('helpdesk.cancel', 'helpdesk_ticket', $id, ['ticket_number' => (string) $ticket['ticket_number']]);

        return redirect()->to(site_url('panel/helpdesk'))
            ->with('success', 'Tiket ' . $ticket['ticket_number'] . ' dibatalkan.');
    }

    // ------------------------------------------------------------------ internal

    /** @return array<string,mixed> */
    private function payload(): array
    {
        $post = $this->request;

        return [
            'title'       => trim((string) $post->getPost('title')),
            'category'    => trim((string) $post->getPost('category')),
            'description' => $this->nullIfEmpty($post->getPost('description')),
            'priority'    => isset(HelpdeskTicketModel::PRIORITIES[trim((string) $post->getPost('priority'))]) ? trim((string) $post->getPost('priority')) : 'sedang',
            'status'      => HelpdeskTicketModel::STATUS_TERBUKA,
        ];
    }

    private function validatePayload(array $data): ?string
    {
        if ($data['title'] === '') {
            return 'Judul tiket wajib diisi.';
        }
        if (mb_strlen($data['title']) > self::TITLE_MAX) {
            return 'Judul maksimal ' . self::TITLE_MAX . ' karakter.';
        }
        if (! isset(HelpdeskTicketModel::KATEGORI[$data['category']])) {
            return 'Kategori tidak valid.';
        }
        if ($data['description'] !== null && mb_strlen($data['description']) > self::DESCRIPTION_MAX) {
            return 'Deskripsi terlalu panjang (maks ±' . self::DESCRIPTION_MAX . ' karakter).';
        }

        return null;
    }

    /**
     * Nomor tiket HK-{tahun}-{urut4}: maksimum urut tahun berjalan + 1.
     * UNIQUE key sebagai jaring pengaman tabrakan konkuren (retry singkat).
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
            $next = (int) ($row['mx'] ?? 0) + 1;
            $number = $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);

            // Cek cepat bebas-tabrakan sebelum dipakai caller (insert tetap
            // dilindungi UNIQUE key di level DB).
            $taken = $db->table('helpdesk_tickets')->where('ticket_number', $number)->countAllResults();
            if ($taken === 0) {
                return $number;
            }
            usleep(50000);
        }

        throw PageNotFoundException::forPageNotFound('Gagal membentuk nomor tiket — coba lagi sesaat.');
    }

    private function findTicket(int $id): array
    {
        // Raw builder beralias eksplisit 't' — Model polos tidak memiliki
        // alias tabel sehingga select/join berprefix gagal (pelajaran SOP &
        // Register: Unknown table '<db>.t'). Tabel users TIDAK punya kolom
        // name: nama pemohon = COALESCE(nama pegawai tertaut, username).
        $ticket = Database::connect()->table('helpdesk_tickets t')
            ->select('t.*, ea.full_name AS assigned_name, COALESCE(ce.full_name, eu.username) AS creator_name')
            ->join('employees ea', 'ea.id = t.assigned_employee_id', 'left')
            ->join('users eu', 'eu.id = t.created_by', 'left')
            ->join('employees ce', 'ce.id = eu.employee_id', 'left')
            ->where('t.id', $id)
            ->get()
            ->getRowArray();
        if ($ticket === null) {
            throw PageNotFoundException::forPageNotFound('Tiket tidak ditemukan.');
        }

        return $ticket;
    }

    /** Akses: Pengelola selalu; selain itu hanya pemohon (404 bila bukan). */
    private function guardAccess(array $ticket): void
    {
        if (can('helpdesk.manage')) {
            return;
        }
        $userId = (int) (session()->get('user_id') ?? 0);
        if ((int) ($ticket['created_by'] ?? 0) !== $userId) {
            throw PageNotFoundException::forPageNotFound();
        }
    }

    private function notifyManagers(string $type, string $title, string $body, int $ticketId): void
    {
        $actor = (int) (session()->get('user_id') ?? 0);
        $this->safeNotify(static fn () => Notifier::notifyPermissionHolders(
            'helpdesk.manage',
            $type,
            $title,
            $body,
            site_url('panel/helpdesk/' . $ticketId),
            $actor > 0 ? $actor : null,
            ['helpdesk_ticket_id' => $ticketId]
        ));
    }

    /** Notifikasi tidak boleh menggagalkan aksi utama (pola SAKIP). */
    private function safeNotify(callable $fn): void
    {
        try {
            $fn();
        } catch (Throwable $e) {
            log_message('error', 'Notifikasi helpdesk gagal: ' . $e->getMessage());
        }
    }

    /** @return list<array{id:int|string,full_name:string}> */
    private function activeEmployees(): array
    {
        return Database::connect()->table('employees')
            ->select('id, full_name')
            ->where('is_active', 1)
            ->orderBy('full_name', 'ASC')
            ->get()
            ->getResultArray();
    }

    private function nullIfEmpty(mixed $value): ?string
    {
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
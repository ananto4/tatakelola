<?php

namespace App\Controllers;

use App\Libraries\AuditLog;
use App\Libraries\CronHeartbeat;
use App\Libraries\ReminderService;
use App\Libraries\ReminderTargets;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;
use Throwable;

/**
 * Panel CRUD jadwal pengingat notifikasi custom terjadwal.
 *
 * Satu permission reminder.manage (tanpa approval berjenjang):
 *  - Header jadwal: sasaran, jendela tanggal, pola pengulangan, status aktif.
 *  - Child pesan (reminder_messages): judul/body/target/override waktu per pesan.
 *  - Log kirim (reminder_send_logs): riwayat slot due idempoten.
 *  - Widget deteksi cron: heartbeat command reminder:dispatch & notifications:retry.
 *
 * Route grup `panel/pengingat` filter permission:reminder.manage.
 */
class ReminderController extends Controller
{
    private const AUDIENCE_TYPES  = [ReminderService::AUDIENCE_ALL, ReminderService::AUDIENCE_SELECTED];
    private const REPEAT_TYPES    = [
        ReminderService::REPEAT_NONE,
        ReminderService::REPEAT_DAILY,
        ReminderService::REPEAT_WEEKLY,
        ReminderService::REPEAT_MONTHLY,
        ReminderService::REPEAT_CUSTOM_DATES,
    ];
    private const TARGET_TYPES    = ['link', 'module'];

    public function index()
    {
        helper(['url', 'form']);

        $db      = Database::connect();
        $keyword = trim((string) ($this->request->getGet('q') ?? ''));
        $status  = trim((string) ($this->request->getGet('status') ?? ''));

        $builder = $db->table('reminder_schedules')->orderBy('is_active', 'DESC')->orderBy('id', 'ASC');
        if ($keyword !== '') {
            $builder->like('name', $keyword);
        }
        if ($status === '1' || $status === '0') {
            $builder->where('is_active', (int) $status);
        }
        $schedules = $builder->get()->getResultArray();

        $messageCounts = [];
        if ($schedules !== []) {
            $counts = $db->table('reminder_messages')
                ->select('schedule_id, COUNT(*) AS total')
                ->whereIn('schedule_id', array_map(static fn ($s) => (int) $s['id'], $schedules))
                ->groupBy('schedule_id')
                ->get()->getResultArray();
            foreach ($counts as $row) {
                $messageCounts[(int) $row['schedule_id']] = (int) $row['total'];
            }
        }

        return view('panel/reminders/index', [
            'title'         => 'Pengingat — Tata Kelola',
            'pageHeading'   => 'Jadwal Pengingat Notifikasi',
            'activeMenu'    => 'reminders',
            'schedules'     => $schedules,
            'messageCounts' => $messageCounts,
            'heartbeats'    => CronHeartbeat::allKnownStatus(),
            'filters'       => ['q' => $keyword, 'status' => $status],
        ]);
    }

    public function create()
    {
        helper(['url', 'form']);

        return view('panel/reminders/form', [
            'title'      => 'Tambah Jadwal Pengingat — Tata Kelola',
            'pageHeading' => 'Tambah Jadwal Pengingat',
            'activeMenu' => 'reminders',
            'mode'       => 'create',
            'schedule'   => null,
            'employees'  => $this->auditableEmployees(),
            'modules'    => ReminderTargets::moduleCodes(),
        ]);
    }

    public function store()
    {
        helper(['url', 'form']);

        $data    = $this->scheduleInput();
        $message = $this->validateSchedule($data);
        if ($message !== null) {
            return redirect()->back()->withInput()->with('error', $message);
        }

        $db   = Database::connect();
        $now  = date('Y-m-d H:i:s');
        $user = (int) (session()->get('user_id') ?? 0);

        try {
            $db->transStart();
            $db->table('reminder_schedules')->insert([
                'name'          => $data['name'],
                'audience_type' => $data['audience_type'],
                'audience_ids'  => $data['audience_ids'],
                'start_date'    => $data['start_date'],
                'end_date'      => $data['end_date'],
                'repeat_type'   => $data['repeat_type'],
                'week_days'     => $data['week_days'],
                'month_days'    => $data['month_days'],
                'specific_dates' => $data['specific_dates'],
                'is_active'     => $data['is_active'],
                'skip_holidays' => $data['skip_holidays'],
                'skip_leave'    => $data['skip_leave'],
                'skip_travel'   => $data['skip_travel'],
                'created_by'    => $user > 0 ? $user : null,
                'updated_by'    => $user > 0 ? $user : null,
                'created_at'    => $now,
                'updated_at'    => $now,
            ]);
            $scheduleId = (int) $db->insertID();

            foreach ($this->messageInputs() as $msg) {
                $db->table('reminder_messages')->insert($msg + [
                    'schedule_id' => $scheduleId,
                    'sequence'    => 0,
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ]);
            }
            // Renumber sequence child sesuai urutan input.
            $seq = 1;
            foreach ($db->table('reminder_messages')->where('schedule_id', $scheduleId)->orderBy('id', 'ASC')->get()->getResultArray() as $row) {
                $db->table('reminder_messages')->where('id', (int) $row['id'])->update(['sequence' => $seq++]);
            }
            $db->transComplete();

            if ($db->transStatus() === false) {
                throw new \RuntimeException('Transaksi gagal.');
            }
        } catch (Throwable $e) {
            log_message('error', 'Reminder store error: ' . $e->getMessage());

            return redirect()->back()->withInput()->with('error', 'Gagal menyimpan jadwal pengingat.');
        }

        AuditLog::record('reminder.schedule.create', 'reminder_schedule', $scheduleId, [
            'name' => $data['name'],
            'messages' => count($this->messageInputs()),
        ]);

        return redirect()->to(site_url('panel/pengingat/' . $scheduleId))
            ->with('success', 'Jadwal pengingat berhasil dibuat.');
    }

    public function edit(int $id)
    {
        helper(['url', 'form']);

        $schedule = $this->findSchedule($id);

        return view('panel/reminders/form', [
            'title'      => 'Edit Jadwal Pengingat — Tata Kelola',
            'pageHeading' => 'Edit Jadwal Pengingat',
            'activeMenu' => 'reminders',
            'mode'       => 'edit',
            'schedule'   => $schedule,
            'employees'  => $this->auditableEmployees(),
            'modules'    => ReminderTargets::moduleCodes(),
        ]);
    }

    public function update(int $id)
    {
        helper(['url', 'form']);

        $existing = $this->findSchedule($id);

        $data    = $this->scheduleInput();
        $message = $this->validateSchedule($data);
        if ($message !== null) {
            return redirect()->back()->withInput()->with('error', $message);
        }

        $db   = Database::connect();
        $user = (int) (session()->get('user_id') ?? 0);

        try {
            Database::connect()->table('reminder_schedules')->where('id', $id)->update([
                'name'           => $data['name'],
                'audience_type'  => $data['audience_type'],
                'audience_ids'   => $data['audience_ids'],
                'start_date'     => $data['start_date'],
                'end_date'       => $data['end_date'],
                'repeat_type'    => $data['repeat_type'],
                'week_days'      => $data['week_days'],
                'month_days'     => $data['month_days'],
                'specific_dates' => $data['specific_dates'],
                'is_active'      => $data['is_active'],
                'skip_holidays'  => $data['skip_holidays'],
                'skip_leave'     => $data['skip_leave'],
                'skip_travel'    => $data['skip_travel'],
                'updated_by'     => $user > 0 ? $user : null,
                'updated_at'     => date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $e) {
            log_message('error', 'Reminder update error: ' . $e->getMessage());

            return redirect()->back()->withInput()->with('error', 'Gagal memperbarui jadwal pengingat.');
        }

        AuditLog::record('reminder.schedule.update', 'reminder_schedule', $id, ['name' => $data['name']]);

        return redirect()->to(site_url('panel/pengingat/' . $id))
            ->with('success', 'Jadwal pengingat berhasil diperbarui.');
    }

    public function toggle(int $id)
    {
        $schedule = $this->findSchedule($id);
        $active   = empty($schedule['is_active']) ? 1 : 0;

        Database::connect()->table('reminder_schedules')->where('id', $id)->update([
            'is_active'  => $active,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        AuditLog::record($active === 1 ? 'reminder.schedule.activate' : 'reminder.schedule.deactivate', 'reminder_schedule', $id);

        return redirect()->to(site_url('panel/pengingat'))
            ->with('success', $active === 1 ? 'Jadwal diaktifkan.' : 'Jadwal dinonaktifkan.');
    }

    public function delete(int $id)
    {
        $this->findSchedule($id);

        try {
            Database::connect()->table('reminder_schedules')->where('id', $id)->delete();
        } catch (Throwable $e) {
            log_message('error', 'Reminder delete error: ' . $e->getMessage());

            return redirect()->to(site_url('panel/pengingat'))
                ->with('error', 'Gagal menghapus jadwal pengingat.');
        }

        AuditLog::record('reminder.schedule.delete', 'reminder_schedule', $id);

        return redirect()->to(site_url('panel/pengingat'))
            ->with('success', 'Jadwal pengingat beserta pesan dan log kirimnya dihapus.');
    }

    public function show(int $id)
    {
        helper(['url', 'form']);

        $db       = Database::connect();
        $schedule = $this->findSchedule($id);

        $messages = $db->table('reminder_messages')
            ->where('schedule_id', $id)
            ->orderBy('sequence', 'ASC')
            ->orderBy('id', 'ASC')
            ->get()->getResultArray();

        $logs = $db->table('reminder_send_logs l')
            ->select('l.*, m.title AS message_title')
            ->join('reminder_messages m', 'm.id = l.message_id', 'left')
            ->where('l.schedule_id', $id)
            ->orderBy('l.fired_at', 'DESC')
            ->orderBy('l.id', 'DESC')
            ->limit(100)
            ->get()->getResultArray();

        return view('panel/reminders/show', [
            'title'      => 'Detail Jadwal Pengingat — Tata Kelola',
            'pageHeading' => 'Detail Jadwal Pengingat',
            'activeMenu' => 'reminders',
            'schedule'   => $schedule,
            'messages'   => $messages,
            'logs'       => $logs,
            'heartbeats' => CronHeartbeat::allKnownStatus(),
            'modules'    => ReminderTargets::moduleCodes(),
            'employees'  => $this->auditableEmployees(),
        ]);
    }

    // ------------------------------------------------------------- child pesan

    public function storeMessage(int $id)
    {
        $this->findSchedule($id);

        $input   = $this->messageInput();
        $message = $this->validateMessage($input);
        if ($message !== null) {
            return redirect()->back()->withInput()->with('error', $message);
        }

        $db = Database::connect();
        $db->table('reminder_messages')->insert($input + [
            'schedule_id' => $id,
            'sequence'    => $this->nextSequence($id),
            'created_at'  => date('Y-m-d H:i:s'),
            'updated_at'  => date('Y-m-d H:i:s'),
        ]);

        AuditLog::record('reminder.message.create', 'reminder_schedule', $id, ['title' => $input['title']]);

        return redirect()->to(site_url('panel/pengingat/' . $id))
            ->with('success', 'Pesan pengingat ditambahkan.');
    }

    public function updateMessage(int $id, int $messageId)
    {
        $this->findSchedule($id);
        $existing = $this->findMessage($id, $messageId);

        $input   = $this->messageInput();
        $message = $this->validateMessage($input);
        if ($message !== null) {
            return redirect()->back()->withInput()->with('error', $message);
        }

        Database::connect()->table('reminder_messages')->where('id', $messageId)->update($input + ['updated_at' => date('Y-m-d H:i:s')]);

        AuditLog::record('reminder.message.update', 'reminder_schedule', $id, ['message_id' => $messageId, 'title' => $input['title']]);

        return redirect()->to(site_url('panel/pengingat/' . $id))
            ->with('success', 'Pesan pengingat diperbarui.');
    }

    public function toggleMessage(int $id, int $messageId)
    {
        $this->findSchedule($id);
        $existing = $this->findMessage($id, $messageId);
        $active   = empty($existing['is_active']) ? 1 : 0;

        Database::connect()->table('reminder_messages')->where('id', $messageId)->update([
            'is_active'  => $active,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        AuditLog::record($active === 1 ? 'reminder.message.activate' : 'reminder.message.deactivate', 'reminder_schedule', $id, ['message_id' => $messageId]);

        return redirect()->to(site_url('panel/pengingat/' . $id))
            ->with('success', $active === 1 ? 'Pesan diaktifkan.' : 'Pesan dinonaktifkan.');
    }

    public function deleteMessage(int $id, int $messageId)
    {
        $this->findSchedule($id);
        $this->findMessage($id, $messageId);

        try {
            Database::connect()->table('reminder_messages')->where('id', $messageId)->delete();
        } catch (Throwable $e) {
            log_message('error', 'Reminder message delete error: ' . $e->getMessage());

            return redirect()->to(site_url('panel/pengingat/' . $id))
                ->with('error', 'Gagal menghapus pesan pengingat.');
        }

        AuditLog::record('reminder.message.delete', 'reminder_schedule', $id, ['message_id' => $messageId]);

        return redirect()->to(site_url('panel/pengingat/' . $id))
            ->with('success', 'Pesan pengingat dihapus beserta log kirimnya.');
    }

    // ------------------------------------------------------------- input & validasi

    /** @return array<string,mixed> */
    private function scheduleInput(): array
    {
        $post         = $this->request;
        $audienceType = trim((string) $post->getPost('audience_type'));
        $repeatType   = trim((string) $post->getPost('repeat_type'));

        $audienceIds = null;
        if ($audienceType === ReminderService::AUDIENCE_SELECTED) {
            $raw = $post->getPost('audience_ids');
            $ids = is_array($raw) ? $raw : [];
            $clean = [];
            foreach ($ids as $id) {
                if (is_numeric($id) && (int) $id > 0) {
                    $clean[(int) $id] = true;
                }
            }
            $audienceIds = json_encode(array_keys($clean));
        }

        $weekDays  = $repeatType === ReminderService::REPEAT_WEEKLY ? $this->intList($post->getPost('week_days'), 1, 7) : null;
        $monthDays = $repeatType === ReminderService::REPEAT_MONTHLY ? $this->intList($post->getPost('month_days'), 1, 31) : null;
        $dateList  = $repeatType === ReminderService::REPEAT_CUSTOM_DATES ? $this->dateList($post->getPost('specific_dates')) : null;

        return [
            'name'           => trim((string) $post->getPost('name')),
            'audience_type'  => $audienceType,
            'audience_ids'   => $audienceIds,
            'start_date'     => $this->dateOrNull($post->getPost('start_date')),
            'end_date'       => $this->dateOrNull($post->getPost('end_date')),
            'repeat_type'    => $repeatType,
            'week_days'      => $weekDays === [] ? null : ($weekDays === null ? null : json_encode($weekDays)),
            'month_days'     => $monthDays === [] ? null : ($monthDays === null ? null : json_encode($monthDays)),
            'specific_dates' => $dateList === [] ? null : ($dateList === null ? null : json_encode($dateList)),
            'is_active'      => $post->getPost('is_active') ? 1 : 0,
            // Opsi lewati pengiriman (opsional, default 0 = tetap kirim).
            'skip_holidays'  => $post->getPost('skip_holidays') ? 1 : 0,
            'skip_leave'     => $post->getPost('skip_leave') ? 1 : 0,
            'skip_travel'    => $post->getPost('skip_travel') ? 1 : 0,
        ];
    }

    /**
     * Validasi header jadwal. Null = sah; string = alasan tolak.
     */
    private function validateSchedule(array $data): ?string
    {
        if ($data['name'] === '' || mb_strlen($data['name']) > 255) {
            return 'Nama jadwal wajib diisi maksimal 255 karakter.';
        }
        if (! in_array($data['audience_type'], self::AUDIENCE_TYPES, true)) {
            return 'Jenis sasaran tidak valid.';
        }
        if ($data['audience_type'] === ReminderService::AUDIENCE_SELECTED) {
            $ids = json_decode((string) $data['audience_ids'], true);
            if (! is_array($ids) || $ids === []) {
                return 'Pilih minimal satu pegawai sasaran.';
            }
        }
        if (! in_array($data['repeat_type'], self::REPEAT_TYPES, true)) {
            return 'Pola pengulangan tidak valid.';
        }
        if ($data['start_date'] !== null && $data['end_date'] !== null && $data['end_date'] < $data['start_date']) {
            return 'Tanggal akhir tidak boleh sebelum tanggal mulai.';
        }
        if ($data['repeat_type'] === ReminderService::REPEAT_NONE && $data['start_date'] === null) {
            return 'Pengulangan "sekali" wajib memiliki tanggal mulai.';
        }
        if ($data['repeat_type'] === ReminderService::REPEAT_WEEKLY && $data['week_days'] === null) {
            return 'Pengulangan mingguan wajib memilih minimal satu hari.';
        }
        if ($data['repeat_type'] === ReminderService::REPEAT_MONTHLY && $data['month_days'] === null) {
            return 'Pengulangan bulanan wajib memilih minimal satu tanggal.';
        }
        if ($data['repeat_type'] === ReminderService::REPEAT_CUSTOM_DATES && $data['specific_dates'] === null) {
            return 'Pengulangan tanggal tertentu wajib mengisi minimal satu tanggal.';
        }

        return null;
    }

    /** @return array<int,array<string,mixed>> Baris pesan dari form create. */
    private function messageInputs(): array
    {
        $rows = $this->request->getPost('messages');
        if (! is_array($rows)) {
            return [];
        }

        $out = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $title = trim((string) ($row['title'] ?? ''));
            if ($title === '') {
                continue; // Baris kosong diabaikan.
            }
            $out[] = $this->buildMessageRow($row);
        }

        return $out;
    }

    /** @return array<string,mixed> Satu pesan dari form child. */
    private function messageInput(): array
    {
        return $this->buildMessageRow($this->request);
    }

    /** @param array<string,mixed>|object $src */
    private function buildMessageRow(mixed $src): array
    {
        $get = static function (array|object $src, string $key): mixed {
            if ($src instanceof \CodeIgniter\HTTP\IncomingRequest) {
                return $src->getPost($key);
            }
            $row = (array) $src;
            if (isset($row[$key]) && is_array($row[$key])) {
                return $row[$key];
            }

            return $row['messages'][$key] ?? $row[$key] ?? null;
        };

        $title      = trim((string) $get($src, 'title'));
        $body       = trim((string) $get($src, 'body'));
        $targetType = trim((string) $get($src, 'target_type'));
        $targetVal  = trim((string) $get($src, 'target_value'));

        $timesRaw = $get($src, 'times');
        $times    = is_array($timesRaw) ? $timesRaw : preg_split('/[,\n]+/', (string) $timesRaw);
        $times    = array_values(array_filter(array_map(static fn ($t) => trim((string) $t), (array) $times), static fn ($t) => $t !== ''));

        $weekDays  = $this->intList($get($src, 'week_days'), 1, 7);
        $monthDays = $this->intList($get($src, 'month_days'), 1, 31);
        $dates     = $this->dateList($get($src, 'specific_dates'));

        return [
            'title'          => $title,
            'body'           => $body !== '' ? $body : null,
            'target_type'    => $targetType,
            'target_value'   => $targetVal !== '' ? $targetVal : null,
            'times'          => $times === [] ? null : json_encode(array_values(array_unique($times))),
            'week_days'      => $weekDays === [] ? null : ($weekDays === null ? null : json_encode($weekDays)),
            'month_days'     => $monthDays === [] ? null : ($monthDays === null ? null : json_encode($monthDays)),
            'specific_dates' => $dates === [] ? null : ($dates === null ? null : json_encode($dates)),
            'is_active'      => 1,
        ];
    }

    /**
     * Validasi child pesan. Null = sah; string = alasan tolak.
     */
    private function validateMessage(array $input): ?string
    {
        if ($input['title'] === '' || mb_strlen($input['title']) > 150) {
            return 'Judul pesan wajib diisi maksimal 150 karakter.';
        }
        if ($input['body'] !== null && mb_strlen($input['body']) > 500) {
            return 'Isi pesan maksimal 500 karakter.';
        }
        if (! in_array($input['target_type'], self::TARGET_TYPES, true)) {
            return 'Jenis target tidak valid.';
        }
        $targetError = ReminderTargets::validateTarget($input['target_type'], (string) $input['target_value']);
        if ($targetError !== null) {
            return 'Target: ' . $targetError;
        }
        $times = json_decode((string) $input['times'], true);
        if (! is_array($times) || $times === []) {
            return 'Waktu kirim wajib diisi (format HH:MM, pisahkan dengan koma).';
        }
        foreach ($times as $time) {
            if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $time) !== 1) {
                return 'Waktu kirim tidak valid: ' . $time . ' (format HH:MM).';
            }
        }

        return null;
    }

    // ------------------------------------------------------------- helper

    private function findSchedule(int $id): array
    {
        $row = Database::connect()->table('reminder_schedules')->where('id', $id)->get()->getRowArray();
        if (! $row) {
            throw PageNotFoundException::forPageNotFound('Jadwal pengingat tidak ditemukan.');
        }

        return $row;
    }

    private function findMessage(int $scheduleId, int $messageId): array
    {
        $row = Database::connect()->table('reminder_messages')
            ->where('id', $messageId)
            ->where('schedule_id', $scheduleId)
            ->get()->getRowArray();
        if (! $row) {
            throw PageNotFoundException::forPageNotFound('Pesan pengingat tidak ditemukan.');
        }

        return $row;
    }

    private function nextSequence(int $scheduleId): int
    {
        $max = Database::connect()->table('reminder_messages')
            ->selectMax('sequence')
            ->where('schedule_id', $scheduleId)
            ->get()->getRow()?->sequence;

        return ((int) $max) + 1;
    }

    /** Pegawai aktif yang punya akun aktif (kandidat sasaran terpilih). @return list<array<string,mixed>> */
    private function auditableEmployees(): array
    {
        return Database::connect()->table('employees e')
            ->select('e.id, e.full_name, e.system_role')
            ->join('users u', 'u.employee_id = e.id AND u.is_active = 1', 'inner')
            ->where('e.is_active', 1)
            ->orderBy('e.full_name', 'ASC')
            ->get()->getResultArray();
    }

    /**
     * Daftar integer dari input array/koma dengan rentang.
     * @return list<int>|null Null = tidak ada input sama sekali.
     */
    private function intList(mixed $raw, int $min, int $max): ?array
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        $items = is_array($raw) ? $raw : preg_split('/[,\n]+/', (string) $raw);
        $out   = [];
        foreach ((array) $items as $item) {
            $item = trim((string) $item);
            if ($item === '') {
                continue;
            }
            if (ctype_digit($item)) {
                $value = (int) $item;
                if ($value >= $min && $value <= $max) {
                    $out[$value] = true;
                }
            }
        }

        return array_keys($out) === [] ? [] : array_values(array_keys($out));
    }

    /**
     * Daftar tanggal Y-m-d dari input array/koma.
     * @return list<string>|null Null = tidak ada input sama sekali.
     */
    private function dateList(mixed $raw): ?array
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        $items = is_array($raw) ? $raw : preg_split('/[,\n]+/', (string) $raw);
        $out   = [];
        foreach ((array) $items as $item) {
            $item = trim((string) $item);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $item) === 1) {
                $out[$item] = true;
            }
        }

        return array_keys($out) === [] ? [] : array_values(array_keys($out));
    }

    private function dateOrNull(mixed $raw): ?string
    {
        $value = trim((string) $raw);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : null;
    }
}
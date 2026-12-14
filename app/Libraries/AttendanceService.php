<?php

namespace App\Libraries;

use App\Models\AttendanceParticipantModel;
use App\Models\AttendanceRecordModel;
use App\Models\AttendanceSessionModel;
use App\Models\EmployeeModel;
use Config\Database;
use Throwable;

/**
 * Logika inti modul Absensi.
 *
 * Konsep: Schedule (jadwal/template) -> Session (kejadian per tanggal) -> Participant -> Record.
 * Sesi dibuat lazy: template weekly menghasilkan sesi pada hari yang cocok,
 * template once menghasilkan sesi pada event_date.
 */
class AttendanceService
{
    public const KINDS = ['rapat', 'masuk_keluar', 'apel_pagi', 'apel_sore'];

    private $db;

    public function __construct()
    {
        $this->db = Database::connect();
    }

    /* ------------------------------------------------------------------
     | Pembuatan sesi & peserta
     * ------------------------------------------------------------------ */

    /**
     * Pastikan sesi untuk jadwal tertentu pada tanggal tertentu sudah ada.
     * Mengembalikan baris sesi, atau null bila jadwal tidak berlaku di tanggal itu.
     *
     * @return array<string,mixed>|null
     */
    public function ensureSession(array $schedule, string $date): ?array
    {
        if ((int) ($schedule['is_active'] ?? 1) !== 1) {
            return null;
        }

        $sessionModel = new AttendanceSessionModel();
        $existing     = $sessionModel->where('schedule_id', (int) $schedule['id'])
            ->where('session_date', $date)
            ->first();

        if ($existing !== null) {
            // Sesi geo-only yang masih draft dibuka otomatis saat jendela waktunya tercapai.
            $existing = $this->autoOpenGeoSession($schedule, $existing);
            return $existing;
        }

        if (! $this->scheduleRunsOn($schedule, $date)) {
            return null;
        }

        $openAt  = $date . ' ' . $this->normalizeTime((string) ($schedule['open_time'] ?: '00:00:00'));
        $closeAt = $date . ' ' . $this->normalizeTime((string) ($schedule['close_time'] ?: '23:59:59'));

        // Khusus metode geolokasi saja: tidak perlu PJ membuka sesi manual.
        // Sesi langsung "open" begitu dibuat di dalam jendela waktu (dibuat lazy saat halaman dibuka).
        $initialStatus = $this->shouldAutoOpen($schedule, $openAt, $closeAt) ? 'open' : 'draft';

        $this->db->transStart();

        try {
            $id = $sessionModel->insert([
                'schedule_id'  => (int) $schedule['id'],
                'session_date' => $date,
                'open_at'      => $openAt,
                'close_at'     => $closeAt,
                'status'       => $initialStatus,
            ], true);

            $this->generateParticipants($schedule, (int) $id);
            $this->db->transComplete();
        } catch (Throwable $e) {
            $this->db->transRollback();
            log_message('error', 'Attendance ensureSession gagal: ' . $e->getMessage());
            return null;
        }

        return $sessionModel->find($id);
    }

    public function scheduleRunsOn(array $schedule, string $date): bool
    {
        if (($schedule['schedule_mode'] ?? 'weekly') === 'once') {
            return ! empty($schedule['event_date']) && (string) $schedule['event_date'] === $date;
        }

        $days = $this->parseDays((string) ($schedule['days_of_week'] ?? ''));
        if ($days === []) {
            return false;
        }

        $isoDow = (int) date('N', strtotime($date)); // 1=Senin .. 7=Minggu

        return in_array($isoDow, $days, true);
    }

    /**
     * Apakah jadwal ini metode geolokasi saja (bukan QR / campuran)?
     */
    public function isGeoOnly(array $schedule): bool
    {
        return ($schedule['method'] ?? '') === 'geo';
    }

    /**
     * Sesi geo-only langsung terbuka di dalam jendela [open_at, close_at].
     * Di luar jendela tetap draft (halaman menampilkan "belum dibuka" sampai jam buka).
     */
    public function shouldAutoOpen(array $schedule, string $openAt, string $closeAt): bool
    {
        if (! $this->isGeoOnly($schedule)) {
            return false;
        }

        $now = time();

        return $now >= strtotime($openAt) && $now <= strtotime($closeAt);
    }

    /**
     * Sinkronkan status sesi geo-only yang sudah ada: draft -> open bila
     * sekarang sudah masuk jendela, open -> closed bila sudah lewat tutup.
     *
     * @param array<string,mixed> $session
     * @return array<string,mixed>
     */
    public function autoOpenGeoSession(array $schedule, array $session): array
    {
        if (! $this->isGeoOnly($schedule)) {
            return $session;
        }

        $status = (string) ($session['status'] ?? 'draft');
        $now    = time();
        $openTs = strtotime((string) $session['open_at']);
        $closeTs = strtotime((string) $session['close_at']);

        $newStatus = null;

        if ($status === 'draft' && $now >= $openTs && $now <= $closeTs) {
            $newStatus = 'open';
        } elseif ($status === 'open' && $now > $closeTs) {
            $newStatus = 'closed';
        }

        if ($newStatus === null) {
            return $session;
        }

        $update = ['status' => $newStatus];
        if ($newStatus === 'closed') {
            $update['closed_at'] = date('Y-m-d H:i:s');
        }

        (new AttendanceSessionModel())->update((int) $session['id'], $update);
        $session['status'] = $newStatus;
        if ($newStatus === 'closed') {
            $session['closed_at'] = $update['closed_at'];
        }

        return $session;
    }

    /**
     * Pastikan status sesi & jadwalnya konsisten dengan waktu sekarang.
     * Dipakai sebelum check-in/check-out agar sesi geo-only yang dibuat
     * sebelum jam buka tetap bisa dipakai tanpa klik manual PJ.
     *
     * @return array<string,mixed>|null baris sesi terbaru
     */
    public function syncSessionStatus(int $sessionId): ?array
    {
        $session = (new AttendanceSessionModel())->find($sessionId);
        if (! $session) {
            return null;
        }

        $schedule = $this->db->table('attendance_schedules')
            ->where('id', (int) $session['schedule_id'])
            ->get()
            ->getRowArray();

        if (! $schedule) {
            return $session;
        }

        return $this->autoOpenGeoSession($schedule, $session);
    }

    /**
     * Generate peserta sesi: pegawai aktif sesuai scope, dikecualikan yang
     * sedang cuti disetujui pada tanggal sesi.
     *
     * @return list<int> id pegawai yang ditambahkan
     */
    public function generateParticipants(array $schedule, int $sessionId): array
    {
        $session = (new AttendanceSessionModel())->find($sessionId);
        if (! $session) {
            return [];
        }

        $date       = (string) $session['session_date'];
        $employeeIds = $this->resolveEmployeeIds($schedule);

        // Kecualikan pegawai yang cutinya sudah approved dan mencakup tanggal sesi.
        $onLeave = $this->db->table('leave_requests')
            ->select('employee_id')
            ->where('status', 'approved')
            ->where('start_date <=', $date)
            ->where('end_date >=', $date)
            ->get()
            ->getResultArray();

        $leaveSet = [];
        foreach ($onLeave as $row) {
            $leaveSet[(int) $row['employee_id']] = true;
        }

        $employeeIds = array_values(array_filter(
            $employeeIds,
            static fn (int $id): bool => ! isset($leaveSet[$id])
        ));

        if ($employeeIds === []) {
            return [];
        }

        $model     = new AttendanceParticipantModel();
        $empModel  = new EmployeeModel();
        $added     = [];
        $now       = date('Y-m-d H:i:s');

        foreach ($employeeIds as $empId) {
            $emp = $empModel->find($empId);
            if (! $emp) {
                continue;
            }

            $exists = $model->where('session_id', $sessionId)->where('employee_id', $empId)->first();
            if ($exists !== null) {
                continue;
            }

            $model->insert([
                'session_id'         => $sessionId,
                'employee_id'        => $empId,
                'snapshot_full_name' => $empModel->formatDisplayName($emp),
                'snapshot_nip'       => $emp['nip'] ?? null,
                'created_at'         => $now,
                'updated_at'         => $now,
            ]);

            $added[] = $empId;
        }

        return $added;
    }

    /**
     * @return list<int>
     */
    public function resolveEmployeeIds(array $schedule): array
    {
        $scope = (string) ($schedule['scope_type'] ?? 'all');
        $ids   = $this->decodeScopeIds((string) ($schedule['scope_ids'] ?? ''));

        $builder = $this->db->table('employees')->select('id')->where('is_active', 1);

        if ($scope === 'employees' && $ids !== []) {
            $builder->whereIn('id', $ids);
        } elseif ($scope === 'work_units' && $ids !== []) {
            // Unit kerja dihubungkan lewat positions.work_unit_id.
            $builder->join('positions p', 'p.id = employees.position_id', 'left')
                ->whereIn('p.work_unit_id', $ids);
        }
        // scope 'all' (atau ids kosong) = semua pegawai aktif.

        $rows = $builder->get()->getResultArray();

        return array_map(static fn (array $r): int => (int) $r['id'], $rows);
    }

    /**
     * Ringkasan status cuti seorang pegawai pada tanggal tertentu.
     *
     * Dipakai Dashboard dan Absensi Saya agar pegawai memahami mengapa
     * jadwal absensi bisa tidak muncul: peserta yang sedang cuti disetujui
     * memang dikecualikan saat pembuatan sesi.
     *
     * @return array{on_leave:bool,has_pending:bool,approved:list<array<string,mixed>>,pending:list<array<string,mixed>>}
     */
    public function leaveStatusToday(int $employeeId, ?string $date = null): array
    {
        if ($employeeId <= 0) {
            return ['on_leave' => false, 'has_pending' => false, 'approved' => [], 'pending' => []];
        }

        $date ??= date('Y-m-d');

        $base = fn () => $this->db->table('leave_requests lr')
            ->select('lr.id, lr.request_number, lr.start_date, lr.end_date, lr.status, lt.name AS leave_type_name')
            ->join('leave_types lt', 'lt.id = lr.leave_type_id', 'left')
            ->where('lr.employee_id', $employeeId)
            ->where('lr.start_date <=', $date)
            ->where('lr.end_date >=', $date);

        $approved = $base()
            ->where('lr.status', 'approved')
            ->orderBy('lr.start_date', 'ASC')
            ->orderBy('lr.id', 'ASC')
            ->get()
            ->getResultArray();

        $pending = $base()
            ->whereIn('lr.status', ['pending_supervisor', 'pending_hr', 'pending_approver'])
            ->orderBy('lr.start_date', 'ASC')
            ->orderBy('lr.id', 'ASC')
            ->get()
            ->getResultArray();

        return [
            'on_leave'    => $approved !== [],
            'has_pending' => $pending !== [],
            'approved'    => $approved,
            'pending'     => $pending,
        ];
    }

    /**
     * Ringkasan status izin keluar kantor seorang pegawai pada tanggal tertentu.
     *
     * Dipakai Dashboard dan Absensi Saya. Izin keluar tidak mengeluarkan
     * pegawai dari peserta sesi; izin "pulang_awal" yang disetujui juga
     * dipakai untuk tidak menandai check-out sebagai pulang awal.
     *
     * @return array{has_approved:bool,has_pending:bool,has_early_leave:bool,approved:list<array<string,mixed>>,pending:list<array<string,mixed>>}
     */
    public function exitStatusToday(int $employeeId, ?string $date = null): array
    {
        $empty = ['has_approved' => false, 'has_pending' => false, 'has_early_leave' => false, 'approved' => [], 'pending' => []];
        if ($employeeId <= 0) {
            return $empty;
        }
        if (! $this->db->tableExists('office_exit_permits')) {
            return $empty;
        }

        $date ??= date('Y-m-d');

        $base = fn () => $this->db->table('office_exit_permits')
            ->select('id, permit_number, category, type, exit_date, exit_time, expected_return_time, status, destination, reason')
            ->where('employee_id', $employeeId)
            ->where('exit_date', $date);

        $approved = $base()->where('status', 'approved')
            ->orderBy('exit_time', 'ASC')->orderBy('id', 'ASC')
            ->get()->getResultArray();
        $pending = $base()->where('status', 'pending_supervisor')
            ->orderBy('exit_time', 'ASC')->orderBy('id', 'ASC')
            ->get()->getResultArray();

        $hasEarly = false;
        foreach ($approved as $row) {
            if ((string) ($row['type'] ?? '') === 'pulang_awal') {
                $hasEarly = true;
                break;
            }
        }

        return [
            'has_approved'    => $approved !== [],
            'has_pending'     => $pending !== [],
            'has_early_leave' => $hasEarly,
            'approved'        => $approved,
            'pending'         => $pending,
        ];
    }

    /* ------------------------------------------------------------------
     | QR token
     * ------------------------------------------------------------------ */

    /**
     * Buat/rotasi token QR untuk sesi. Mengembalikan token asli (plaintext);
     * yang disimpan di DB hanya hash-nya.
     */
    public function issueQrToken(int $sessionId): ?string
    {
        $sessionModel = new AttendanceSessionModel();
        $session      = $sessionModel->find($sessionId);
        if (! $session) {
            return null;
        }

        $schedule = $this->db->table('attendance_schedules')
            ->where('id', (int) $session['schedule_id'])
            ->get()
            ->getRowArray();

        $token    = bin2hex(random_bytes(24));
        $expires  = null;

        if (($schedule['qr_mode'] ?? 'static') === 'rotating') {
            $expires = date('Y-m-d H:i:s', time() + 60);
        }

        $sessionModel->update($sessionId, [
            'qr_token_hash'       => hash('sha256', $token),
            'qr_token_expires_at' => $expires,
        ]);

        return $token;
    }

    /**
     * Validasi token QR terhadap sesi. Untuk mode rotating token harus
     * di-issue ulang setiap 60 detik (layar PJ memanggil endpoints rotate).
     */
    public function validateQrToken(int $sessionId, string $token): bool
    {
        $token = trim($token);
        if ($token === '') {
            return false;
        }

        $session = (new AttendanceSessionModel())->find($sessionId);
        if (! $session || empty($session['qr_token_hash'])) {
            return false;
        }

        if (! empty($session['qr_token_expires_at'])
            && strtotime((string) $session['qr_token_expires_at']) < time()) {
            return false;
        }

        return hash_equals((string) $session['qr_token_hash'], hash('sha256', $token));
    }

    /* ------------------------------------------------------------------
     | Absen masuk / keluar
     * ------------------------------------------------------------------ */

    /**
     * Catat check-in.
     *
     * @param array{lat:?float,lng:?float,accuracy:?int,ip:?string} $geo
     * @return array{ok:bool,message:string,record_id:?int,status:?string}
     */
    public function checkIn(int $sessionId, int $employeeId, string $method, array $geo = []): array
    {
        return $this->recordAttendance($sessionId, $employeeId, 'in', $method, $geo);
    }

    /**
     * Catat check-out (hanya jenis masuk_keluar).
     *
     * @param array{lat:?float,lng:?float,accuracy:?int,ip:?string} $geo
     * @return array{ok:bool,message:string,record_id:?int,status:?string}
     */
    public function checkOut(int $sessionId, int $employeeId, string $method, array $geo = []): array
    {
        return $this->recordAttendance($sessionId, $employeeId, 'out', $method, $geo);
    }

    /**
     * @return array{ok:bool,message:string,record_id:?int,status:?string}
     */
    private function recordAttendance(int $sessionId, int $employeeId, string $direction, string $method, array $geo): array
    {
        $fail = static fn (string $msg): array => ['ok' => false, 'message' => $msg, 'record_id' => null, 'status' => null];

        $session = (new AttendanceSessionModel())->find($sessionId);
        if (! $session) {
            return $fail('Sesi absensi tidak ditemukan.');
        }

        $schedule = $this->db->table('attendance_schedules')
            ->where('id', (int) $session['schedule_id'])
            ->get()
            ->getRowArray();

        if (! $schedule) {
            return $fail('Jadwal absensi tidak ditemukan.');
        }

        // Sesi geo-only terbuka otomatis mengikuti jendela waktu (tanpa klik PJ).
        $session = $this->autoOpenGeoSession($schedule, $session);

        if (($session['status'] ?? '') !== 'open') {
            return $fail('Sesi absensi belum dibuka atau sudah ditutup oleh Penanggung Jawab.');
        }

        // Peserta wajib terdaftar pada sesi ini.
        $participant = (new AttendanceParticipantModel())
            ->where('session_id', $sessionId)
            ->where('employee_id', $employeeId)
            ->first();

        if ($participant === null) {
            return $fail('Anda tidak terdaftar sebagai peserta pada sesi ini.');
        }

        $now       = date('Y-m-d H:i:s');
        $nowTs     = time();
        $date      = (string) $session['session_date'];
        $isWorkday = ($schedule['kind'] ?? '') === 'masuk_keluar';

        // Jendela waktu check-in / check-out.
        if ($direction === 'in') {
            $from = $isWorkday && ! empty($schedule['checkin_from'])
                ? $date . ' ' . $this->normalizeTime((string) $schedule['checkin_from'])
                : (string) $session['open_at'];
            $until = $isWorkday && ! empty($schedule['checkin_until'])
                ? $date . ' ' . $this->normalizeTime((string) $schedule['checkin_until'])
                : (string) $session['close_at'];

            if ($nowTs < strtotime($from)) {
                return $fail('Absensi belum dibuka. Buka pada ' . date('H:i', strtotime($from)) . ' WIB.');
            }
            if ($nowTs > strtotime($until)) {
                return $fail('Waktu absensi sudah berakhir (sampai ' . date('H:i', strtotime($until)) . ').');
            }
        } else {
            if (! $isWorkday) {
                return $fail('Sesi ini hanya memiliki absen masuk, tidak ada absen keluar.');
            }

            $from = ! empty($schedule['checkout_from'])
                ? $date . ' ' . $this->normalizeTime((string) $schedule['checkout_from'])
                : $date . ' ' . $this->normalizeTime((string) ($schedule['expected_end'] ?? '15:00:00'));
            $until = ! empty($schedule['checkout_until'])
                ? $date . ' ' . $this->normalizeTime((string) $schedule['checkout_until'])
                : $date . ' ' . $this->normalizeTime((string) ($schedule['close_time'] ?? '23:59:59'));

            if ($nowTs < strtotime($from)) {
                return $fail('Absen keluar baru dibuka pukul ' . date('H:i', strtotime($from)) . '.');
            }
            if ($nowTs > strtotime($until)) {
                return $fail('Waktu absen keluar sudah berakhir (sampai ' . date('H:i', strtotime($until)) . ').');
            }
        }

        // Validasi geolokasi bila metode membutuhkannya.
        $requiredMethod = (string) ($schedule['method'] ?? 'geo');
        $needsGeo       = in_array($requiredMethod, ['geo', 'both'], true);
        $needsQr        = in_array($requiredMethod, ['qr', 'both'], true);

        $distance = null;
        if ($needsGeo) {
            $lat = $geo['lat'] ?? null;
            $lng = $geo['lng'] ?? null;

            if ($lat === null || $lng === null || $schedule['latitude'] === null || $schedule['longitude'] === null) {
                return $fail('Koordinat lokasi tidak tersedia. Izinkan akses lokasi pada browser Anda lalu coba lagi.');
            }

            $distance = (int) round($this->haversineMeters(
                (float) $schedule['latitude'],
                (float) $schedule['longitude'],
                (float) $lat,
                (float) $lng
            ));

            $radius = (int) ($schedule['radius_m'] ?: 100);
            if ($distance > $radius) {
                return $fail(sprintf(
                    'Anda berada ±%d meter dari lokasi (%s). Absen hanya diizinkan dalam radius %d meter.',
                    $distance,
                    $schedule['location_name'] ?: 'titik lokasi',
                    $radius
                ));
            }
        }

        $effectiveMethod = $needsGeo && $needsQr ? 'both' : ($needsQr ? 'qr' : 'geo');
        if ($method === 'manual') {
            $effectiveMethod = 'manual';
        }

        $recordModel = new AttendanceRecordModel();
        $existing    = $recordModel->where('session_id', $sessionId)->where('employee_id', $employeeId)->first();

        $this->db->transStart();

        try {
            if ($direction === 'in') {
                if ($existing !== null && ! empty($existing['checkin_at'])) {
                    $this->db->transRollback();
                    return $fail('Anda sudah absen masuk pada sesi ini.');
                }

                $status = $this->computeStatus($schedule, $now, null);

                $data = [
                    'session_id'          => $sessionId,
                    'employee_id'         => $employeeId,
                    'checkin_at'          => $now,
                    'checkin_method'      => $effectiveMethod,
                    'checkin_lat'         => $geo['lat'] ?? null,
                    'checkin_lng'         => $geo['lng'] ?? null,
                    'checkin_distance_m'  => $distance,
                    'checkin_accuracy_m'  => $geo['accuracy'] ?? null,
                    'checkin_ip'          => $geo['ip'] ?? null,
                    'status'              => $status,
                ];

                if ($existing !== null) {
                    $recordModel->update((int) $existing['id'], $data);
                    $recordId = (int) $existing['id'];
                } else {
                    $recordId = (int) $recordModel->insert($data, true);
                }
            } else {
                if ($existing === null || empty($existing['checkin_at'])) {
                    $this->db->transRollback();
                    return $fail('Anda belum absen masuk, tidak bisa absen keluar.');
                }
                if (! empty($existing['checkout_at'])) {
                    $this->db->transRollback();
                    return $fail('Anda sudah absen keluar pada sesi ini.');
                }

                $status = $this->computeStatus($schedule, (string) $existing['checkin_at'], $now);

                // Izin pulang awal yang disetujui: check-out lebih awal
                // dari jam pulang normal bukan pelanggaran.
                if (in_array($status, ['early_checkout', 'late_early'], true)) {
                    $today = substr($now, 0, 10);
                    $exit  = $this->exitStatusToday($employeeId, $today);
                    if (! empty($exit['has_early_leave'])) {
                        $status = $status === 'late_early' ? 'late' : 'present';
                    }
                }

                $recordModel->update((int) $existing['id'], [
                    'checkout_at'         => $now,
                    'checkout_method'     => $effectiveMethod,
                    'checkout_lat'        => $geo['lat'] ?? null,
                    'checkout_lng'        => $geo['lng'] ?? null,
                    'checkout_distance_m' => $distance,
                    'checkout_accuracy_m' => $geo['accuracy'] ?? null,
                    'checkout_ip'         => $geo['ip'] ?? null,
                    'status'              => $status,
                ]);
                $recordId = (int) $existing['id'];
            }

            $this->db->transComplete();

            if (! $this->db->transStatus()) {
                return $fail('Gagal menyimpan absensi. Silakan coba lagi.');
            }
        } catch (Throwable $e) {
            $this->db->transRollback();
            log_message('error', 'Attendance record gagal: ' . $e->getMessage());
            return $fail('Terjadi kesalahan saat menyimpan absensi.');
        }

        $status = $recordModel->find($recordId)['status'] ?? 'present';

        return [
            'ok'        => true,
            'message'   => $direction === 'in' ? 'Absen masuk berhasil dicatat.' : 'Absen keluar berhasil dicatat.',
            'record_id' => $recordId,
            'status'    => $status,
        ];
    }

    /**
     * Status untuk masuk_keluar: present / late / early_checkout / late_early.
     * Jenis lain selalu present (rapat & apel tidak mengenal terlambat/pulang awal).
     */
    private function computeStatus(array $schedule, ?string $checkinAt, ?string $checkoutAt): string
    {
        if (($schedule['kind'] ?? '') !== 'masuk_keluar') {
            return 'present';
        }

        $late  = false;
        $early = false;

        if ($checkinAt !== null && ! empty($schedule['expected_start'])) {
            $deadline = (int) ($schedule['late_after'] ?? 0) * 60;
            $limitTs  = strtotime(substr($checkinAt, 0, 10) . ' ' . $this->normalizeTime((string) $schedule['expected_start'])) + $deadline;
            if (strtotime($checkinAt) > $limitTs) {
                $late = true;
            }
        }

        if ($checkoutAt !== null && ! empty($schedule['expected_end'])) {
            $limitTs = strtotime(substr($checkoutAt, 0, 10) . ' ' . $this->normalizeTime((string) $schedule['expected_end']));
            if (strtotime($checkoutAt) < $limitTs) {
                $early = true;
            }
        }

        if ($late && $early) {
            return 'late_early';
        }
        if ($late) {
            return 'late';
        }
        if ($early) {
            return 'early_checkout';
        }

        return 'present';
    }

    /* ------------------------------------------------------------------
     | Utilitas
     * ------------------------------------------------------------------ */

    public function haversineMeters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earth = 6371000.0;
        $dLat  = deg2rad($lat2 - $lat1);
        $dLng  = deg2rad($lng2 - $lng1);
        $a     = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return $earth * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /**
     * @return list<int>
     */
    public function parseDays(string $csv): array
    {
        $days = [];
        foreach (explode(',', $csv) as $part) {
            $part = trim($part);
            if ($part !== '' && ctype_digit($part)) {
                $d = (int) $part;
                if ($d >= 1 && $d <= 7) {
                    $days[] = $d;
                }
            }
        }

        return array_values(array_unique($days));
    }

    /**
     * @return list<int>
     */
    public function decodeScopeIds(string $json): array
    {
        $json = trim($json);
        if ($json === '') {
            return [];
        }

        $decoded = json_decode($json, true);
        if (! is_array($decoded)) {
            return [];
        }

        return array_values(array_filter(array_map('intval', $decoded), static fn (int $v): bool => $v > 0));
    }

    private function normalizeTime(string $time): string
    {
        $time = trim($time);
        if (preg_match('/^\d{1,2}:\d{2}$/', $time)) {
            $time .= ':00';
        }

        return $time !== '' ? $time : '00:00:00';
    }

    /**
     * Apakah pegawai yang login adalah PJ sesi ini (atau admin)?
     */
    public function isPicForSession(array $session, ?int $employeeId): bool
    {
        if ($employeeId === null) {
            return false;
        }

        $schedule = $this->db->table('attendance_schedules')
            ->where('id', (int) $session['schedule_id'])
            ->get()
            ->getRowArray();

        if ($schedule && (int) ($schedule['pic_employee_id'] ?? 0) === $employeeId) {
            return true;
        }

        return can('attendance.schedule.manage');
    }
}

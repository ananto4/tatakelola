<?php

namespace App\Controllers;

use App\Libraries\AttendanceService;
use App\Libraries\AuditLog;
use App\Libraries\Notifier;
use App\Models\AttendanceParticipantModel;
use App\Models\AttendanceRecordModel;
use App\Models\AttendanceScheduleModel;
use App\Models\AttendanceSessionModel;
use App\Models\EmployeeModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;
use Throwable;

/**
 * Kelola jadwal & sesi absensi oleh admin SDM/PJ.
 * Route group dilindungi filter permission:attendance.schedule.manage
 * (untuk aksi per sesi: attendance.session.manage + cek PJ).
 */
class AttendanceAdminController extends Controller
{
    private ?AttendanceService $svc = null;

    private const KINDS  = ['rapat', 'masuk_keluar', 'apel_pagi', 'apel_sore'];
    private const METHODS = ['qr', 'geo', 'both'];
    private const QR_MODES = ['static', 'rotating'];
    private const SCOPES = ['all', 'work_units', 'employees'];

    public function __construct()
    {
        $this->svc = new AttendanceService();
    }

    private function svc(): AttendanceService
    {
        return $this->svc ??= new AttendanceService();
    }

    /* ------------------------------------------------------------------
     | Jadwal (template)
     * ------------------------------------------------------------------ */

    public function schedules()
    {
        helper(['url', 'form']);

        $db        = Database::connect();
        $schedules = (new AttendanceScheduleModel())->orderBy('name', 'ASC')->findAll();
        $empModel  = new EmployeeModel();

        foreach ($schedules as &$s) {
            $s['pic_name'] = null;
            if (! empty($s['pic_employee_id'])) {
                $pic = $empModel->find((int) $s['pic_employee_id']);
                $s['pic_name'] = $pic ? $empModel->formatDisplayName($pic) : null;
            }

            $todaySession = $this->svc()->ensureSession($s, date('Y-m-d'));
            $s['today_session_id'] = $todaySession ? (int) $todaySession['id'] : null;
            $s['today_session_status'] = $todaySession['status'] ?? null;

            // Sesi mendatang terdekat (untuk mode once di masa depan).
            $next = $db->table('attendance_sessions')
                ->where('schedule_id', (int) $s['id'])
                ->where('session_date >=', date('Y-m-d'))
                ->orderBy('session_date', 'ASC')
                ->get()
                ->getRowArray();
            $s['next_session_date'] = $next['session_date'] ?? null;
        }
        unset($s);

        return view('panel/attendance/schedules', [
            'title'        => 'Jadwal Absensi — Tata Kelola',
            'pageHeading'  => 'Jadwal Absensi',
            'activeMenu'   => 'attendance_schedules',
            'schedules'    => $schedules,
            'kindLabels'   => AttendanceScheduleModel::kindLabels(),
            'methodLabels' => AttendanceScheduleModel::methodLabels(),
            'dayLabels'    => AttendanceScheduleModel::dayLabels(),
        ]);
    }

    public function scheduleCreate()
    {
        helper(['url', 'form']);

        // Titik kantor dari Pengaturan Satker menjadi default lokasi
        // jadwal baru (tetap bisa diubah per jadwal di form).
        $office = function_exists('institution_location') ? institution_location() : ['latitude' => null, 'longitude' => null, 'location_name' => ''];

        return view('panel/attendance/schedule_form', [
            'title'       => 'Buat Jadwal Absensi — Tata Kelola',
            'pageHeading' => 'Buat Jadwal Absensi',
            'activeMenu'  => 'attendance_schedules',
            'mode'        => 'create',
            'schedule'    => ($office['latitude'] !== null && $office['longitude'] !== null) ? [
                'latitude'      => $office['latitude'],
                'longitude'     => $office['longitude'],
                'location_name' => $office['location_name'],
            ] : null,
            'employees'   => $this->activeEmployees(),
            'workUnits'   => $this->workUnits(),
            'kindLabels'  => AttendanceScheduleModel::kindLabels(),
            'dayLabels'   => AttendanceScheduleModel::dayLabels(),
        ]);
    }

    public function scheduleStore()
    {
        helper(['url', 'form']);

        $data = $this->validateScheduleInput();
        if ($data === null) {
            return redirect()->back()->withInput()->with('error', 'Periksa kembali isian jadwal absensi.');
        }

        $data['created_by'] = session()->get('user_id') ? (int) session()->get('user_id') : null;

        try {
            (new AttendanceScheduleModel())->insert($data);
        } catch (Throwable $e) {
            log_message('error', 'Attendance schedule store: ' . $e->getMessage());
            return redirect()->back()->withInput()->with('error', 'Gagal menyimpan jadwal absensi.');
        }

        AuditLog::record('attendance.schedule.create', 'attendance_schedule', null, ['name' => $data['name'], 'kind' => $data['kind']]);

        return redirect()->to(site_url('panel/absensi/jadwal'))
            ->with('success', 'Jadwal absensi berhasil dibuat.');
    }

    public function scheduleEdit(int $id)
    {
        helper(['url', 'form']);

        $schedule = (new AttendanceScheduleModel())->find($id);
        if (! $schedule) {
            throw PageNotFoundException::forPageNotFound('Jadwal absensi tidak ditemukan.');
        }

        return view('panel/attendance/schedule_form', [
            'title'       => 'Edit Jadwal Absensi — Tata Kelola',
            'pageHeading' => 'Edit Jadwal Absensi',
            'activeMenu'  => 'attendance_schedules',
            'mode'        => 'edit',
            'schedule'    => $schedule,
            'employees'   => $this->activeEmployees(),
            'workUnits'   => $this->workUnits(),
            'kindLabels'  => AttendanceScheduleModel::kindLabels(),
            'dayLabels'   => AttendanceScheduleModel::dayLabels(),
        ]);
    }

    public function scheduleUpdate(int $id)
    {
        helper(['url', 'form']);

        $model    = new AttendanceScheduleModel();
        $existing = $model->find($id);
        if (! $existing) {
            throw PageNotFoundException::forPageNotFound('Jadwal absensi tidak ditemukan.');
        }

        $data = $this->validateScheduleInput();
        if ($data === null) {
            return redirect()->back()->withInput()->with('error', 'Periksa kembali isian jadwal absensi.');
        }

        try {
            $model->update($id, $data);
        } catch (Throwable $e) {
            log_message('error', 'Attendance schedule update: ' . $e->getMessage());
            return redirect()->back()->withInput()->with('error', 'Gagal memperbarui jadwal absensi.');
        }

        AuditLog::record('attendance.schedule.update', 'attendance_schedule', $id, ['name' => $data['name']]);

        return redirect()->to(site_url('panel/absensi/jadwal'))
            ->with('success', 'Jadwal absensi berhasil diperbarui.');
    }

    public function scheduleDelete(int $id)
    {
        helper(['url']);

        $model    = new AttendanceScheduleModel();
        $existing = $model->find($id);
        if (! $existing) {
            return redirect()->to(site_url('panel/absensi/jadwal'))->with('error', 'Jadwal absensi tidak ditemukan.');
        }

        try {
            // Sesi ikut terhapus berkat FK CASCADE.
            $model->delete($id);
        } catch (Throwable $e) {
            log_message('error', 'Attendance schedule delete: ' . $e->getMessage());
            return redirect()->to(site_url('panel/absensi/jadwal'))->with('error', 'Gagal menghapus jadwal absensi.');
        }

        AuditLog::record('attendance.schedule.delete', 'attendance_schedule', $id, ['name' => $existing['name']]);

        return redirect()->to(site_url('panel/absensi/jadwal'))
            ->with('success', 'Jadwal absensi berhasil dihapus.');
    }

    private function validateScheduleInput(): ?array
    {
        $r = $this->request;

        $kind    = (string) $r->getPost('kind');
        $mode    = (string) $r->getPost('schedule_mode');
        $method  = (string) $r->getPost('method');
        $qrMode  = (string) $r->getPost('qr_mode');
        $scope   = (string) $r->getPost('scope_type');
        $eventDate = trim((string) $r->getPost('event_date'));
        $days    = $r->getPost('days_of_week');
        $days    = is_array($days) ? $days : [];
        $open    = trim((string) $r->getPost('open_time'));
        $close   = trim((string) $r->getPost('close_time'));
        $lat     = trim((string) $r->getPost('latitude'));
        $lng     = trim((string) $r->getPost('longitude'));
        $radius  = (int) ($r->getPost('radius_m') ?: 100);
        $pic     = $r->getPost('pic_employee_id') ? (int) $r->getPost('pic_employee_id') : null;
        $scopeIds = $r->getPost('scope_ids');
        $scopeIds = is_array($scopeIds) ? array_values(array_filter(array_map('intval', $scopeIds))) : [];

        $errors = [];

        if (! in_array($kind, self::KINDS, true)) {
            $errors[] = 'Jenis absensi tidak valid.';
        }
        if (! in_array($mode, ['once', 'weekly'], true)) {
            $errors[] = 'Mode jadwal tidak valid.';
        }
        if (! in_array($method, self::METHODS, true)) {
            $errors[] = 'Metode absen tidak valid.';
        }
        if (! in_array($qrMode, self::QR_MODES, true)) {
            $errors[] = 'Mode QR tidak valid.';
        }
        if (! in_array($scope, self::SCOPES, true)) {
            $errors[] = 'Peserta tidak valid.';
        }
        if ($mode === 'once' && ($eventDate === '' || ! strtotime($eventDate))) {
            $errors[] = 'Tanggal pelaksanaan wajib diisi untuk jadwal sekali.';
        }
        if ($mode === 'weekly' && $days === []) {
            $errors[] = 'Pilih minimal satu hari untuk jadwal mingguan.';
        }
        if ($open === '' || $close === '') {
            $errors[] = 'Jam buka dan jam tutup sesi wajib diisi.';
        }
        if (in_array($method, ['geo', 'both'], true) && ($lat === '' || $lng === '')) {
            $errors[] = 'Koordinat lokasi wajib diisi untuk metode geolokasi. Klik "Gunakan Lokasi Saya Sekarang" saat berada di lokasi.';
        }

        if ($errors !== []) {
            session()->setFlashdata('errors', $errors);
            return null;
        }

        $isWorkday = $kind === 'masuk_keluar';

        $timeOrNull = static function ($v): ?string {
            $v = trim((string) ($v ?? ''));
            return $v === '' ? null : $v;
        };

        return [
            'name'            => trim((string) $r->getPost('name')),
            'kind'            => $kind,
            'schedule_mode'   => $mode,
            'event_date'      => $mode === 'once' ? $eventDate : null,
            'days_of_week'    => $mode === 'weekly' ? implode(',', array_map('intval', $days)) : null,
            'open_time'       => $open,
            'close_time'      => $close,
            'checkin_from'    => $isWorkday ? $timeOrNull($r->getPost('checkin_from')) : null,
            'checkin_until'   => $isWorkday ? $timeOrNull($r->getPost('checkin_until')) : null,
            'checkout_from'   => $isWorkday ? $timeOrNull($r->getPost('checkout_from')) : null,
            'checkout_until'  => $isWorkday ? $timeOrNull($r->getPost('checkout_until')) : null,
            'expected_start'  => $isWorkday ? $timeOrNull($r->getPost('expected_start')) : null,
            'expected_end'    => $isWorkday ? $timeOrNull($r->getPost('expected_end')) : null,
            'late_after'      => $isWorkday ? (int) ($r->getPost('late_after') ?: 0) : 0,
            'location_name'   => trim((string) $r->getPost('location_name')) ?: null,
            'latitude'        => $lat === '' ? null : (float) $lat,
            'longitude'       => $lng === '' ? null : (float) $lng,
            'radius_m'        => max(10, min(5000, $radius)),
            'method'          => $method,
            'qr_mode'         => $qrMode,
            'scope_type'      => $scope,
            'scope_ids'       => $scope === 'all' ? null : json_encode($scopeIds),
            'pic_employee_id' => $pic,
            'is_active'       => $r->getPost('is_active') ? 1 : 0,
            'description'     => trim((string) $r->getPost('description')) ?: null,
        ];
    }

    /* ------------------------------------------------------------------
     | Sesi (layar PJ)
     * ------------------------------------------------------------------ */

    public function sessionShow(int $sessionId)
    {
        helper(['url', 'form']);

        $data = $this->sessionDetail($sessionId);
        if ($data === null) {
            throw PageNotFoundException::forPageNotFound('Sesi absensi tidak ditemukan.');
        }

        return view('panel/attendance/session', $data + [
            'title'       => 'Sesi Absensi — Tata Kelola',
            'pageHeading' => 'Sesi Absensi',
            'activeMenu'  => 'attendance_schedules',
        ]);
    }

    public function sessionOpen(int $sessionId)
    {
        helper(['url']);

        $session = (new AttendanceSessionModel())->find($sessionId);
        if (! $session) {
            return redirect()->back()->with('error', 'Sesi tidak ditemukan.');
        }

        if (! $this->canManageSession($session)) {
            return redirect()->back()->with('error', 'Hanya Penanggung Jawab sesi ini yang dapat membuka sesi.');
        }

        $token = $this->svc()->issueQrToken($sessionId);

        (new AttendanceSessionModel())->update($sessionId, [
            'status'    => 'open',
            'opened_by' => session()->get('user_id') ? (int) session()->get('user_id') : null,
        ]);

        AuditLog::record('attendance.session.open', 'attendance_session', $sessionId, []);

        // Beri tahu peserta sesi yang sudah dibuka (inbox; push bila opt-in).
        try {
            $this->notifySessionOpened($sessionId);
        } catch (Throwable $e) {
            log_message('warning', 'Notifikasi sesi dibuka gagal: ' . $e->getMessage());
        }

        return redirect()->to(site_url('panel/absensi/sesi/' . $sessionId))
            ->with('success', 'Sesi absensi dibuka' . ($token ? '.' : ' (tanpa QR).'));
    }

    public function sessionClose(int $sessionId)
    {
        helper(['url']);

        $session = (new AttendanceSessionModel())->find($sessionId);
        if (! $session) {
            return redirect()->back()->with('error', 'Sesi tidak ditemukan.');
        }

        if (! $this->canManageSession($session)) {
            return redirect()->back()->with('error', 'Hanya Penanggung Jawab sesi ini yang dapat menutup sesi.');
        }

        (new AttendanceSessionModel())->update($sessionId, [
            'status'    => 'closed',
            'closed_at' => date('Y-m-d H:i:s'),
        ]);

        AuditLog::record('attendance.session.close', 'attendance_session', $sessionId, []);

        return redirect()->to(site_url('panel/absensi/sesi/' . $sessionId))
            ->with('success', 'Sesi absensi ditutup.');
    }

    /**
     * Notifikasi "sesi dibuka" ke peserta sesi ini (inbox per akun).
     * Pegawai tanpa akun login dilewati oleh Notifier.
     */
    private function notifySessionOpened(int $sessionId): void
    {
        $session  = (new AttendanceSessionModel())->find($sessionId);
        if (! $session) {
            return;
        }

        $schedule = (new AttendanceScheduleModel())->find((int) $session['schedule_id']);
        $title    = trim((string) ($schedule['name'] ?? 'Sesi Absensi'));
        $date     = (string) ($session['session_date'] ?? date('Y-m-d'));
        $close    = (string) ($session['close_at'] ?? '');
        $closeTxt = $close !== '' ? ' sampai ' . substr($close, 11, 5) : '';
        $dateTxt  = $date !== '' ? date('d/m/Y', strtotime($date)) : '';

        $participants = (new AttendanceParticipantModel())
            ->where('session_id', $sessionId)
            ->findAll();
        $employeeIds = array_map(static fn ($p) => (int) $p['employee_id'], $participants);

        if ($employeeIds === []) {
            return;
        }

        $actorId = session()->get('user_id') ? (int) session()->get('user_id') : null;
        Notifier::notifyEmployees(
            $employeeIds,
            'attendance.session_opened',
            'Absensi dibuka: ' . $title,
            'Sesi absensi ' . $title . ($dateTxt !== '' ? ' (' . $dateTxt . ')' : '') . ' telah dibuka dan dapat diikuti'
                . $closeTxt . '. Silakan melakukan absensi.',
            Notifier::relativePath(site_url('panel/absensi')),
            $actorId,
            ['attendance_session_id' => (int) $sessionId]
        );
    }

    /**
     * Endpoint AJAX layar PJ: kembalikan URL QR terbaru.
     * Mode rotating di-refresh tiap 60 detik dari sisi browser.
     */
    public function sessionQr(int $sessionId)
    {
        helper(['url']);

        $session = (new AttendanceSessionModel())->find($sessionId);
        if (! $session) {
            return $this->response->setStatusCode(404)->setJSON(['ok' => false, 'message' => 'Sesi tidak ditemukan.']);
        }

        if (! $this->canManageSession($session)) {
            return $this->response->setStatusCode(403)->setJSON(['ok' => false, 'message' => 'Anda bukan Penanggung Jawab sesi ini.']);
        }

        $token = $this->svc()->issueQrToken($sessionId);
        if ($token === null) {
            return $this->response->setStatusCode(422)->setJSON(['ok' => false, 'message' => 'Gagal membuat kode QR.']);
        }

        return $this->response->setJSON([
            'ok'      => true,
            'token'   => $token,
            'url'     => site_url('panel/absensi/scan/' . $sessionId . '/' . $token),
            'expires' => date('Y-m-d H:i:s', time() + 60),
        ]);
    }

    /**
     * Endpoint AJAX layar PJ: daftar hadir terbaru (polling).
     */
    public function sessionParticipants(int $sessionId)
    {
        helper(['url']);

        $session = (new AttendanceSessionModel())->find($sessionId);
        if (! $session) {
            return $this->response->setStatusCode(404)->setJSON(['ok' => false, 'message' => 'Sesi tidak ditemukan.']);
        }

        if (! $this->canManageSession($session) && ! can('attendance.report.view')) {
            return $this->response->setStatusCode(403)->setJSON(['ok' => false, 'message' => 'Tidak berhak melihat sesi ini.']);
        }

        $rows = $this->participantRows($sessionId);

        return $this->response->setJSON(['ok' => true, 'participants' => $rows]);
    }

    /**
     * Catat kehadiran manual oleh PJ (wajib alasan).
     */
    public function sessionManual(int $sessionId)
    {
        helper(['url']);

        $session = (new AttendanceSessionModel())->find($sessionId);
        if (! $session) {
            return redirect()->back()->with('error', 'Sesi tidak ditemukan.');
        }

        if (! $this->canManageSession($session)) {
            return redirect()->back()->with('error', 'Hanya Penanggung Jawab yang dapat mencatat manual.');
        }

        $employeeId = (int) ($this->request->getPost('employee_id') ?? 0);
        $direction  = (string) ($this->request->getPost('direction') ?? 'in');
        $note       = trim((string) ($this->request->getPost('note') ?? ''));

        if ($employeeId <= 0 || mb_strlen($note) < 5) {
            return redirect()->back()->with('error', 'Pilih pegawai dan isi alasan pencatatan manual (minimal 5 karakter).');
        }

        $isParticipant = (new AttendanceParticipantModel())
            ->where('session_id', $sessionId)
            ->where('employee_id', $employeeId)
            ->first() !== null;

        if (! $isParticipant) {
            return redirect()->back()->with('error', 'Pegawai tersebut bukan peserta sesi ini.');
        }

        if ($direction === 'out') {
            $result = $this->svc()->checkOut($sessionId, $employeeId, 'manual', ['ip' => $this->request->getIPAddress()]);
        } else {
            $result = $this->svc()->checkIn($sessionId, $employeeId, 'manual', ['ip' => $this->request->getIPAddress()]);
        }

        if (! $result['ok']) {
            return redirect()->back()->with('error', $result['message']);
        }

        // Tandai catatan manual + PJ pencatat.
        (new AttendanceRecordModel())->update((int) $result['record_id'], [
            'manual_note' => $note,
            'manual_by'   => session()->get('user_id') ? (int) session()->get('user_id') : null,
        ]);

        AuditLog::record('attendance.manual', 'attendance_session', $sessionId, [
            'employee_id' => $employeeId,
            'direction'   => $direction,
            'note'        => $note,
        ]);

        return redirect()->to(site_url('panel/absensi/sesi/' . $sessionId))
            ->with('success', 'Kehadiran dicatat manual.');
    }

    /* ------------------------------------------------------------------
     | Rekap & export
     * ------------------------------------------------------------------ */

    public function report()
    {
        helper(['url', 'form']);

        $from  = trim((string) ($this->request->getGet('from') ?? date('Y-m-01')));
        $to    = trim((string) ($this->request->getGet('to') ?? date('Y-m-d')));
        $kind  = trim((string) ($this->request->getGet('kind') ?? ''));
        $empId = (int) ($this->request->getGet('employee_id') ?? 0);
        $schId = (int) ($this->request->getGet('schedule_id') ?? 0);

        if ($from === '' || ! strtotime($from)) {
            $from = date('Y-m-01');
        }
        if ($to === '' || ! strtotime($to)) {
            $to = date('Y-m-d');
        }
        if ($to < $from) {
            [$from, $to] = [$to, $from];
        }

        $schedules = $this->reportSchedules();
        // Jadwal tidak dikenal/nonaktif: abaikan filter (jangan kosongkan diam-diam).
        if ($schId > 0 && ! isset($schedules[$schId])) {
            $schId = 0;
        }

        $rows = $this->reportRows($from, $to, $kind, $empId, $schId);

        return view('panel/attendance/report', [
            'title'        => 'Rekap Absensi — Tata Kelola',
            'pageHeading'  => 'Rekap Absensi',
            'activeMenu'   => 'attendance_report',
            'rows'         => $rows,
            'from'         => $from,
            'to'           => $to,
            'kind'         => $kind,
            'employeeId'   => $empId,
            'scheduleId'   => $schId,
            'schedules'    => $schedules,
            'employees'    => $this->activeEmployees(),
            'kindLabels'   => AttendanceScheduleModel::kindLabels(),
            'statusLabels' => AttendanceRecordModel::statusLabels(),
        ]);
    }

    public function exportCsv()
    {
        helper(['url']);

        $from  = trim((string) ($this->request->getGet('from') ?? date('Y-m-01')));
        $to    = trim((string) ($this->request->getGet('to') ?? date('Y-m-d')));
        $kind  = trim((string) ($this->request->getGet('kind') ?? ''));
        $empId = (int) ($this->request->getGet('employee_id') ?? 0);
        $schId = (int) ($this->request->getGet('schedule_id') ?? 0);

        $rows = $this->reportRows($from, $to, $kind, $empId, $schId);

        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['Tanggal', 'Jenis', 'Jadwal', 'Nama Pegawai', 'NIP', 'Check-in', 'Check-out', 'Metode Masuk', 'Metode Keluar', 'Status', 'Jarak Masuk (m)', 'Jarak Keluar (m)', 'Catatan Manual'], ';');

        foreach ($rows as $r) {
            fputcsv($out, [
                $r['session_date'],
                AttendanceScheduleModel::kindLabels()[$r['kind']] ?? $r['kind'],
                $r['schedule_name'],
                $r['employee_name'],
                $r['nip'],
                $r['checkin_at'],
                $r['checkout_at'],
                $r['checkin_method'],
                $r['checkout_method'],
                AttendanceRecordModel::statusLabels()[$r['status']] ?? $r['status'],
                $r['checkin_distance_m'],
                $r['checkout_distance_m'],
                $r['manual_note'],
            ], ';');
        }

        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        $filename = 'rekap-absensi-' . $from . '-sd-' . $to . ($schId > 0 ? '-jadwal-' . $schId : '') . '.csv';

        return $this->response
            ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setBody("\xEF\xBB\xBF" . $csv);
    }

    public function exportPdf()
    {
        helper(['url']);

        $from  = trim((string) ($this->request->getGet('from') ?? date('Y-m-01')));
        $to    = trim((string) ($this->request->getGet('to') ?? date('Y-m-d')));
        $kind  = trim((string) ($this->request->getGet('kind') ?? ''));
        $empId = (int) ($this->request->getGet('employee_id') ?? 0);
        $schId = (int) ($this->request->getGet('schedule_id') ?? 0);

        if ($from === '' || ! strtotime($from)) {
            $from = date('Y-m-01');
        }
        if ($to === '' || ! strtotime($to)) {
            $to = date('Y-m-d');
        }

        $schedules = $this->reportSchedules();
        if ($schId > 0 && ! isset($schedules[$schId])) {
            $schId = 0;
        }

        // Mode per jadwal: satu jadwal terpilih -> daftar hadir lengkap
        // (termasuk alfa). Tanpa pilihan: rekap campuran seperti biasa.
        $grouped = $schId > 0;
        $rows = $grouped
            ? $this->scheduleReportRows($schId, $from, $to, $empId)
            : $this->reportRows($from, $to, $kind, $empId, 0);

        $kindLabel = 'Semua Jenis';
        if ($kind !== '' && isset(AttendanceScheduleModel::kindLabels()[$kind])) {
            $kindLabel = AttendanceScheduleModel::kindLabels()[$kind];
        }

        $scheduleLabel = 'Semua Jadwal';
        if ($schId > 0 && isset($schedules[$schId])) {
            $scheduleLabel = (string) $schedules[$schId]['name'];
        }

        $employeeLabel = 'Semua Pegawai';
        if ($empId > 0) {
            foreach ($this->activeEmployees() as $emp) {
                if ((int) $emp['id'] === $empId) {
                    $employeeLabel = (string) ($emp['display_name'] ?? ('Pegawai #' . $empId));
                    break;
                }
            }
        }

        // Identitas satker dari Pengaturan Satker (fallback aman bila kosong).
        $institutionName = 'Tata Kelola';
        $institutionAddress = '';
        try {
            if (function_exists('institution')) {
                $inst = institution();
                $n = trim((string) ($inst['institution_name'] ?? ''));
                if ($n !== '') {
                    $institutionName = $n;
                }
                $institutionAddress = trim((string) ($inst['address'] ?? ''));
            }
        } catch (Throwable) {
            // Tetap lanjut dengan fallback.
        }

        $pdf = new \App\Libraries\AttendanceReportPdf();
        $result = $pdf->render($rows, [
            'from' => $from,
            'to' => $to,
            'kindLabel' => $kindLabel,
            'employeeLabel' => $employeeLabel,
            'scheduleLabel' => $scheduleLabel,
            'groupedBySchedule' => $grouped,
        ], [
            'institutionName' => $institutionName,
            'institutionAddress' => $institutionAddress,
            'generatedAt' => date('d-m-Y H:i:s'),
            'paper' => 'A4 landscape',
        ]);

        $filename = 'laporan-absensi-' . $from . '-sd-' . $to . ($schId > 0 ? '-jadwal-' . $schId : '') . '.pdf';

        if (! $result['isPdf']) {
            // Dompdf tidak tersedia di hosting: halaman cetak browser.
            return $this->response
                ->setHeader('Content-Type', 'text/html; charset=UTF-8')
                ->setHeader('Cache-Control', 'private, no-store')
                ->setBody($result['output']);
        }

        return $this->response
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setBody($result['output']);
    }

    /* ------------------------------------------------------------------
     | Helper detail
     * ------------------------------------------------------------------ */

    private function canManageSession(array $session): bool
    {
        $employeeId = session()->get('employee_id') ? (int) session()->get('employee_id') : null;

        return $this->svc()->isPicForSession($session, $employeeId);
    }

    /**
     * @return array<string,mixed>|null
     */
    private function sessionDetail(int $sessionId): ?array
    {
        $db = Database::connect();

        $session = $db->table('attendance_sessions s')
            ->select('s.*, sch.name AS schedule_name, sch.kind, sch.method, sch.qr_mode, sch.location_name, sch.radius_m, sch.pic_employee_id, sch.expected_start, sch.expected_end')
            ->join('attendance_schedules sch', 'sch.id = s.schedule_id', 'inner')
            ->where('s.id', $sessionId)
            ->get()
            ->getRowArray();

        if (! $session) {
            return null;
        }

        $participants = $this->participantRows($sessionId);
        $present      = 0;
        $left         = 0;

        foreach ($participants as $p) {
            if (! empty($p['checkin_at'])) {
                $present++;
            }
            if (! empty($p['checkout_at'])) {
                $left++;
            }
        }

        return [
            'session'      => $session,
            'participants' => $participants,
            'total'        => count($participants),
            'present'      => $present,
            'left'         => $left,
            'statusLabels' => AttendanceRecordModel::statusLabels(),
            'csrf'         => csrf_token(),
            'canManage'    => $this->canManageSession($session),
        ];
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function participantRows(int $sessionId): array
    {
        $db = Database::connect();

        return $db->table('attendance_participants p')
            ->select('p.employee_id, p.snapshot_full_name, p.snapshot_nip, r.checkin_at, r.checkout_at, r.checkin_method, r.checkout_method, r.status, r.manual_note')
            ->join('attendance_records r', 'r.session_id = p.session_id AND r.employee_id = p.employee_id', 'left')
            ->where('p.session_id', $sessionId)
            ->orderBy('p.snapshot_full_name', 'ASC')
            ->get()
            ->getResultArray();
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function reportRows(string $from, string $to, string $kind, int $employeeId, int $scheduleId = 0): array
    {
        $db = Database::connect();

        $builder = $db->table('attendance_records r')
            ->select('s.session_date, sch.kind, sch.name AS schedule_name, p.snapshot_full_name AS employee_name, p.snapshot_nip AS nip, r.checkin_at, r.checkout_at, r.checkin_method, r.checkout_method, r.status, r.checkin_distance_m, r.checkout_distance_m, r.manual_note')
            ->join('attendance_sessions s', 's.id = r.session_id', 'inner')
            ->join('attendance_schedules sch', 'sch.id = s.schedule_id', 'inner')
            ->join('attendance_participants p', 'p.session_id = r.session_id AND p.employee_id = r.employee_id', 'left')
            ->where('s.session_date >=', $from)
            ->where('s.session_date <=', $to)
            ->orderBy('s.session_date', 'ASC')
            ->orderBy('p.snapshot_full_name', 'ASC');

        if ($kind !== '' && in_array($kind, self::KINDS, true)) {
            $builder->where('sch.kind', $kind);
        }
        if ($employeeId > 0) {
            $builder->where('r.employee_id', $employeeId);
        }
        if ($scheduleId > 0) {
            $builder->where('s.schedule_id', $scheduleId);
        }

        return $builder->get()->getResultArray();
    }

    /**
     * Daftar jadwal untuk dropdown filter rekap (id => baris).
     *
     * @return array<int,array<string,mixed>>
     */
    private function reportSchedules(): array
    {
        $rows = (new AttendanceScheduleModel())->orderBy('name', 'ASC')->findAll();
        $out  = [];
        foreach ($rows as $r) {
            $out[(int) $r['id']] = $r;
        }

        return $out;
    }

    /**
     * Baris laporan untuk SATU jadwal: semua peserta setiap sesi dalam
     * periode — yang absen (tanpa record) ikut sebagai status 'absent'
     * agar PDF per jadwal berfungsi sebagai daftar hadir lengkap.
     * Filter jenis tidak dipakai di mode ini (jadwal sudah menentukan jenis).
     *
     * @return list<array<string,mixed>>
     */
    private function scheduleReportRows(int $scheduleId, string $from, string $to, int $employeeId = 0): array
    {
        $db = Database::connect();

        $builder = $db->table('attendance_participants p')
            ->select('s.session_date, sch.kind, sch.name AS schedule_name, p.snapshot_full_name AS employee_name, p.snapshot_nip AS nip, r.checkin_at, r.checkout_at, r.checkin_method, r.checkout_method, r.status, r.checkin_distance_m, r.checkout_distance_m, r.manual_note')
            ->join('attendance_sessions s', 's.id = p.session_id', 'inner')
            ->join('attendance_schedules sch', 'sch.id = s.schedule_id', 'inner')
            ->join('attendance_records r', 'r.session_id = p.session_id AND r.employee_id = p.employee_id', 'left')
            ->where('s.schedule_id', $scheduleId)
            ->where('s.session_date >=', $from)
            ->where('s.session_date <=', $to)
            ->orderBy('s.session_date', 'ASC')
            ->orderBy('p.snapshot_full_name', 'ASC');

        if ($employeeId > 0) {
            $builder->where('p.employee_id', $employeeId);
        }

        $rows = $builder->get()->getResultArray();

        foreach ($rows as &$r) {
            if (($r['status'] ?? null) === null || $r['status'] === '') {
                $r['status'] = 'absent';
            }
        }
        unset($r);

        return $rows;
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function activeEmployees(): array
    {
        $rows     = $this->dbEmployees();
        $empModel = new EmployeeModel();

        foreach ($rows as &$r) {
            $r['display_name'] = $empModel->formatDisplayName($r);
        }
        unset($r);

        return $rows;
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function dbEmployees(): array
    {
        return Database::connect()->table('employees')
            ->select('id, nip, full_name, front_title, back_title')
            ->where('is_active', 1)
            ->orderBy('full_name', 'ASC')
            ->get()
            ->getResultArray();
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function workUnits(): array
    {
        return Database::connect()->table('work_units')
            ->select('id, name')
            ->orderBy('name', 'ASC')
            ->get()
            ->getResultArray();
    }
}

<?php

namespace App\Controllers;

use App\Libraries\AttendanceService;
use App\Libraries\AuditLog;
use App\Models\AttendanceRecordModel;
use App\Models\AttendanceScheduleModel;
use App\Models\AttendanceSessionModel;
use App\Models\EmployeeModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;
use Throwable;

/**
 * Halaman pegawai: "Absensi Saya", scan QR, check-in/check-out.
 * Semua route group ini dilindungi filter permission:attendance.checkin.
 */
class AttendanceController extends Controller
{
    private ?AttendanceService $svc = null;

    public function __construct()
    {
        // Dipakai pola helper standar CI4; service diinisialisasi lazy di method.
        $this->svc = new AttendanceService();
    }

    private function svc(): AttendanceService
    {
        return $this->svc ??= new AttendanceService();
    }

    /* ------------------------------------------------------------------
     | Halaman utama pegawai
     * ------------------------------------------------------------------ */

    public function index()
    {
        helper(['url', 'form']);

        $employeeId = $this->employeeId();
        if ($employeeId === null) {
            return redirect()->to(site_url('panel'))
                ->with('error', 'Akun Anda belum terhubung ke data pegawai.');
        }

        $today      = date('Y-m-d');
        $schedules  = $this->todaySchedulesFor($employeeId, $today);
        $histories  = $this->history($employeeId, 7);
        $leaveToday = $this->svc()->leaveStatusToday($employeeId, $today);
        $exitToday  = $this->svc()->exitStatusToday($employeeId, $today);

        return view('panel/attendance/mine', [
            'title'       => 'Absensi Saya — Tata Kelola',
            'pageHeading' => 'Absensi Saya',
            'activeMenu'  => 'attendance_mine',
            'today'       => $today,
            'schedules'   => $schedules,
            'histories'   => $histories,
            'leaveToday'  => $leaveToday,
            'exitToday'   => $exitToday,
            'statusLabels' => AttendanceRecordModel::statusLabels(),
            'serverNow'     => date('Y-m-d H:i:s'),
            'serverTimezone' => app_timezone(),
            'serverTimestamp' => time(),
        ]);
    }

    /**
     * Halaman pemindai QR di browser (getUserMedia + BarcodeDetector/jsQR fallback).
     * Untuk jadwal metode QR saja: tidak meminta GPS dan tidak ada validasi radius.
     */
    public function pindai(int $sessionId)
    {
        helper(['url', 'form']);

        $employeeId = $this->employeeId();
        if ($employeeId === null) {
            return redirect()->to(site_url('login'))
                ->with('error', 'Silakan masuk terlebih dahulu untuk melakukan absensi.');
        }

        $session = $this->sessionWithSchedule($sessionId);
        if (! $session) {
            throw PageNotFoundException::forPageNotFound('Sesi absensi tidak ditemukan.');
        }

        // Sinkronkan status (khusus geo-only tidak relevan di sini, tapi aman).
        $this->svc()->syncSessionStatus($sessionId);
        $session = $this->sessionWithSchedule($sessionId) ?? $session;

        return view('panel/attendance/pindai', [
            'title'       => 'Pindai QR Absensi — Tata Kelola',
            'pageHeading' => 'Pindai Kode QR',
            'activeMenu'  => 'attendance_mine',
            'session'     => $session,
            'csrf'        => csrf_token(),
        ]);
    }

    /**
     * Halaman tujuan setelah scan QR (dari kamera HP).
     * URL berisi session id + token; bila metode butuh geo, JS di view
     * akan mengambil koordinat lalu POST check-in.
     */
    public function scan(int $sessionId, string $token)
    {
        helper(['url', 'form']);

        $employeeId = $this->employeeId();
        if ($employeeId === null) {
            return redirect()->to(site_url('login'))
                ->with('error', 'Silakan masuk terlebih dahulu untuk melakukan absensi.');
        }

        $session = $this->sessionWithSchedule($sessionId);
        if (! $session) {
            throw PageNotFoundException::forPageNotFound('Sesi absensi tidak ditemukan.');
        }

        $qrOk = $this->svc()->validateQrToken($sessionId, rawurldecode($token));

        return view('panel/attendance/scan', [
            'title'       => 'Absen via Scan QR — Tata Kelola',
            'pageHeading' => 'Absen via Scan QR',
            'activeMenu'  => 'attendance_mine',
            'session'     => $session,
            'qrOk'        => $qrOk,
            'qrToken'     => rawurldecode($token),
            'csrf'        => csrf_token(),
        ]);
    }

    /* ------------------------------------------------------------------
     | AJAX check-in / check-out
     * ------------------------------------------------------------------ */

    public function checkin(int $sessionId)
    {
        helper(['url']);

        $employeeId = $this->employeeId();
        if ($employeeId === null) {
            return $this->json(false, 'Sesi berakhir. Silakan masuk kembali.', 401);
        }

        $session = $this->sessionWithSchedule($sessionId);
        if (! $session) {
            return $this->json(false, 'Sesi absensi tidak ditemukan.', 404);
        }

        $method = (string) ($session['method'] ?? 'geo');

        if (in_array($method, ['qr', 'both'], true)) {
            $token = (string) ($this->request->getPost('qr_token') ?? '');
            if (! $this->svc()->validateQrToken($sessionId, $token)) {
                return $this->json(false, 'Kode QR tidak valid atau sudah kedaluwarsa. Gunakan QR terbaru dari Penanggung Jawab.', 403);
            }
        }

        $geo = $this->readGeo();

        if ($method === 'qr') {
            $geo = ['lat' => null, 'lng' => null, 'accuracy' => null, 'ip' => $this->request->getIPAddress()];
        }

        $result = $this->svc()->checkIn($sessionId, $employeeId, $method, $geo);

        if ($result['ok']) {
            AuditLog::record('attendance.checkin', 'attendance_session', $sessionId, [
                'employee_id' => $employeeId,
                'method'      => $method,
                'status'      => $result['status'],
            ]);
        }

        return $this->json($result['ok'], $result['message'], $result['ok'] ? 200 : 422, [
            'status'   => $result['status'],
            'record_id' => $result['record_id'],
        ]);
    }

    public function checkout(int $sessionId)
    {
        helper(['url']);

        $employeeId = $this->employeeId();
        if ($employeeId === null) {
            return $this->json(false, 'Sesi berakhir. Silakan masuk kembali.', 401);
        }

        $session = $this->sessionWithSchedule($sessionId);
        if (! $session) {
            return $this->json(false, 'Sesi absensi tidak ditemukan.', 404);
        }

        $method = (string) ($session['method'] ?? 'geo');

        if (in_array($method, ['qr', 'both'], true)) {
            $token = (string) ($this->request->getPost('qr_token') ?? '');
            if (! $this->svc()->validateQrToken($sessionId, $token)) {
                return $this->json(false, 'Kode QR tidak valid atau sudah kedaluwarsa.', 403);
            }
        }

        $geo = $this->readGeo();

        if ($method === 'qr') {
            $geo = ['lat' => null, 'lng' => null, 'accuracy' => null, 'ip' => $this->request->getIPAddress()];
        }

        $result = $this->svc()->checkOut($sessionId, $employeeId, $method, $geo);

        if ($result['ok']) {
            AuditLog::record('attendance.checkout', 'attendance_session', $sessionId, [
                'employee_id' => $employeeId,
                'method'      => $method,
                'status'      => $result['status'],
            ]);
        }

        return $this->json($result['ok'], $result['message'], $result['ok'] ? 200 : 422, [
            'status'    => $result['status'],
            'record_id' => $result['record_id'],
        ]);
    }

    /* ------------------------------------------------------------------
     | Helper
     * ------------------------------------------------------------------ */

    private function employeeId(): ?int
    {
        $id = session()->get('employee_id');

        return $id ? (int) $id : null;
    }

    /**
     * Jadwal hari ini yang berlaku untuk pegawai ini (beserta sesi & record-nya).
     *
     * @return list<array<string,mixed>>
     */
    private function todaySchedulesFor(int $employeeId, string $date): array
    {
        $db        = Database::connect();
        $schedules = (new AttendanceScheduleModel())->where('is_active', 1)->findAll();
        $out       = [];

        foreach ($schedules as $schedule) {
            $session = $this->svc()->ensureSession($schedule, $date);
            if ($session === null) {
                continue;
            }

            $isParticipant = $db->table('attendance_participants')
                ->where('session_id', (int) $session['id'])
                ->where('employee_id', $employeeId)
                ->countAllResults() > 0;

            if (! $isParticipant) {
                continue;
            }

            $record = (new AttendanceRecordModel())
                ->where('session_id', (int) $session['id'])
                ->where('employee_id', $employeeId)
                ->first();

            $out[] = array_merge($schedule, [
                'session_id'   => (int) $session['id'],
                'session_date' => $session['session_date'],
                'session_status' => $session['status'],
                'open_at'      => $session['open_at'],
                'close_at'     => $session['close_at'],
                'record'       => $record,
            ]);
        }

        return $out;
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function history(int $employeeId, int $days): array
    {
        $db = Database::connect();

        return $db->table('attendance_records r')
            ->select('r.*, s.session_date, sch.name AS schedule_name, sch.kind')
            ->join('attendance_sessions s', 's.id = r.session_id', 'inner')
            ->join('attendance_schedules sch', 'sch.id = s.schedule_id', 'inner')
            ->where('r.employee_id', $employeeId)
            ->where('s.session_date >=', date('Y-m-d', strtotime("-{$days} days")))
            ->orderBy('s.session_date', 'DESC')
            ->orderBy('r.checkin_at', 'DESC')
            ->get()
            ->getResultArray();
    }

    /**
     * Baris sesi digabung kolom jadwal yang relevan.
     *
     * @return array<string,mixed>|null
     */
    private function sessionWithSchedule(int $sessionId): ?array
    {
        $row = Database::connect()->table('attendance_sessions s')
            ->select('s.*, sch.name AS schedule_name, sch.kind, sch.method, sch.qr_mode, sch.location_name, sch.latitude, sch.longitude, sch.radius_m, sch.pic_employee_id, sch.open_time, sch.close_time')
            ->join('attendance_schedules sch', 'sch.id = s.schedule_id', 'inner')
            ->where('s.id', $sessionId)
            ->get()
            ->getRowArray();

        return $row ?: null;
    }

    /**
     * @return array{lat:?float,lng:?float,accuracy:?int,ip:?string}
     */
    private function readGeo(): array
    {
        $lat = $this->request->getPost('lat');
        $lng = $this->request->getPost('lng');
        $acc = $this->request->getPost('accuracy');

        return [
            'lat'      => ($lat === null || $lat === '') ? null : (float) $lat,
            'lng'      => ($lng === null || $lng === '') ? null : (float) $lng,
            'accuracy' => ($acc === null || $acc === '') ? null : (int) $acc,
            'ip'       => $this->request->getIPAddress(),
        ];
    }

    private function json(bool $ok, string $message, int $code = 200, array $extra = [])
    {
        return $this->response
            ->setStatusCode($code)
            ->setJSON(array_merge(['ok' => $ok, 'message' => $message], $extra));
    }
}

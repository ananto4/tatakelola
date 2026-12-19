<?php

namespace App\Controllers;

use App\Libraries\AuditLog;
use App\Libraries\FcmClient;
use App\Libraries\Notifier;
use App\Models\EmployeeModel;
use App\Models\NotificationModel;
use App\Models\UserModel;
use CodeIgniter\Controller;
use Config\Database;
use Throwable;

/**
 * Halaman profil pengguna yang sedang login (panel/profil) — hanya data
 * milik sendiri:
 *  - Identitas akun: username, email, NIP, nama, peran, status aktif,
 *    login terakhir (waktu + IP), wajib ganti sandi.
 *  - Identitas pegawai (bila terhubung): jabatan, unit kerja, pangkat/
 *    golongan, status kepegawaian, atasan langsung, TMT, akhir kontrak (PPPK).
 *  - Perangkat push: daftar perangkat terdaftar (user_fcm_devices,
 *    multi-device) + status opt-in FCM
 *    (baca; pendaftaran/penghapusan tetap lewat halaman Notifikasi).
 *  - Ganti kata sandi sendiri (wajib sandi lama; min 8 karakter).
 *
 * Route di grup `panel` filter `auth` saja (pola sama dengan notifikasi).
 * Semua query selalu di-scope ke session user_id — tidak ada parameter
 * ID dari URL, sehingga tidak ada permukaan IDOR.
 */
class ProfileController extends Controller
{
    private const ROLE_LABELS = [
        'admin'       => 'Administrator',
        'hr_verifier' => 'Verifikator SDM',
        'approver'    => 'Pejabat Berwenang',
        'employee'    => 'Pegawai',
    ];

    /** Jeda minimal (detik) antar uji FCM per sesi. */
    private const FCM_TEST_COOLDOWN = 30;

    public function index()
    {
        helper(['url', 'form']);

        $userId = (int) (session()->get('user_id') ?? 0);
        if ($userId <= 0) {
            return redirect()->to(site_url('login'));
        }

        $db        = Database::connect();
        $userModel = new UserModel();
        $empModel  = new EmployeeModel();

        $user = $db->table('users u')
            ->select('u.id, u.employee_id, u.username, u.email, u.role, u.is_active,
                      u.must_change_password, u.last_login_at, u.last_login_ip,
                      u.created_at, u.updated_at')
            ->where('u.id', $userId)
            ->get()
            ->getRowArray();

        if (! $user) {
            return redirect()->to(site_url('login'))
                ->with('error', 'Sesi tidak valid. Silakan masuk kembali.');
        }

        // Diinisialisasi di luar blok agar selalu terdefinisi.
        $employee       = null;
        $supervisorName = '-';

        if (! empty($user['employee_id'])) {
            $employee = $db->table('employees e')
                ->select('e.id, e.position_id, e.nip, e.full_name, e.front_title, e.back_title,
                          e.employment_type, e.rank_grade, e.appointment_date,
                          e.contract_end_date, e.photo_path, e.system_role, e.is_active AS emp_is_active,
                          p.name AS position_name, wu.name AS work_unit_name')
                ->join('positions p', 'p.id = e.position_id', 'left')
                ->join('work_units wu', 'wu.id = p.work_unit_id', 'left')
                ->where('e.id', (int) $user['employee_id'])
                ->get()
                ->getRowArray();

            if ($employee && ! empty($employee['position_id'])) {
                $supervisorName = $this->resolveSupervisorName(
                    $db,
                    $empModel,
                    (int) $employee['position_id']
                );
            }
        }

        $roles = $userModel->getRoles($userId);
        if ($roles === [] && ! empty($user['role'])) {
            $roles = [strtolower((string) $user['role'])];
        }

        $displayName = $employee
            ? $empModel->formatDisplayName($employee)
            : (string) ($user['username'] ?? 'Pengguna');

        $unread = 0;
        try {
            $unread = (new NotificationModel())->unreadCount($userId);
        } catch (Throwable $e) {
            log_message('error', 'Hitung notifikasi profil gagal: ' . $e->getMessage());
        }

        // Perangkat push terdaftar (multi-device sejak migrasi 000073).
        // Token TIDAK ditampilkan di profil — kredensial perangkat cukup
        // diwakili label + waktu; pencabutan per perangkat ada di halaman
        // Notifikasi.
        $fcmDevices = $db->table('user_fcm_devices')
            ->select('id, device_label, platform, browser, os, last_seen_at, created_at')
            ->where('user_id', $userId)
            ->orderBy('last_seen_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->get()
            ->getResultArray();

        return view('panel/profile/index', [
            'title'           => 'Profil Saya — Tata Kelola',
            'pageHeading'     => 'Profil Saya',
            'activeMenu'      => 'profile',
            'user'            => $user,
            'employee'        => $employee,
            'displayName'     => $displayName,
            'roles'           => $roles,
            'roleLabels'      => self::ROLE_LABELS,
            'primaryRole'     => UserModel::primaryRole($roles),
            'fcmDevices'      => $fcmDevices,
            'fcmReady'        => FcmClient::configured(),
            'unreadCount'     => $unread,
            'mustChangePw'    => (bool) ($user['must_change_password'] ?? false),
            'isActive'        => (bool) ($user['is_active'] ?? false),
            'photoUrl'        => $this->employeePhotoUrl($employee),
            'supervisor_name' => $supervisorName,
        ]);
    }

    /**
     * Ganti kata sandi sendiri. Wajib sandi lama yang benar.
     */
    public function changePassword()
    {
        helper(['url', 'form']);

        $userId = (int) (session()->get('user_id') ?? 0);
        if ($userId <= 0) {
            return redirect()->to(site_url('login'));
        }

        $back = redirect()->to(site_url('panel/profil'));

        $rules = [
            'current_password' => 'required',
            'new_password'     => 'required|min_length[8]',
            'confirm_password' => 'required|matches[new_password]',
        ];

        if (! $this->validate($rules)) {
            return $back->withInput(['except' => ['current_password', 'new_password', 'confirm_password']])
                ->with('errors', $this->validator->getErrors());
        }

        $current = (string) $this->request->getPost('current_password');
        $new     = (string) $this->request->getPost('new_password');

        $userModel = new UserModel();
        $row       = $userModel->find($userId);
        if (! $row) {
            return redirect()->to(site_url('login'));
        }

        if (! $userModel->verifyPassword($current, (string) $row['password_hash'])) {
            return $back->with('error', 'Kata sandi saat ini salah.');
        }

        if ($userModel->verifyPassword($new, (string) $row['password_hash'])) {
            return $back->with('error', 'Kata sandi baru tidak boleh sama dengan kata sandi saat ini.');
        }

        $userModel->update($userId, [
            'password_hash'        => $userModel->setPassword($new),
            'must_change_password' => 0,
        ]);

        // Sesi lain tidak otomatis tercabut (tidak ada tabel sesi di DB);
        // sesi ini ditandai sudah tidak wajib ganti sandi.
        session()->set('must_change_pw', false);

        try {
            AuditLog::record('profile.password.change', 'user', $userId, []);
        } catch (Throwable $e) {
            log_message('warning', 'Audit ganti sandi gagal: ' . $e->getMessage());
        }

        return $back->with('success', 'Kata sandi berhasil diubah.');
    }

    /**
     * Kirim push uji FCM ke perangkat sendiri (hanya bila sudah opt-in).
     * Siapa pun yang login boleh menguji perangkatnya sendiri; target
     * selalu dari sesi — tidak ada parameter ID di URL (anti-IDOR).
     * Dibatasi jeda FCM_TEST_COOLDOWN detik per sesi.
     */
    public function testFcm()
    {
        helper(['url', 'form']);

        $userId = (int) (session()->get('user_id') ?? 0);
        if ($userId <= 0) {
            return redirect()->to(site_url('login'));
        }

        $back = redirect()->to(site_url('panel/profil'));

        $last = (int) (session()->get('fcm_test_last') ?? 0);
        $wait = self::FCM_TEST_COOLDOWN - (time() - $last);
        if ($wait > 0) {
            return $back->with('error', "Uji notifikasi baru saja dikirim. Coba lagi dalam {$wait} detik.");
        }
        session()->set('fcm_test_last', time());

        $status = Notifier::sendFcmTest($userId);

        try {
            AuditLog::record('profile.fcm_test', 'user', $userId, ['hasil' => $status]);
        } catch (Throwable $e) {
            log_message('warning', 'Audit uji FCM profil gagal: ' . $e->getMessage());
        }

        return match ($status) {
            'sent'           => $back->with('success', 'Uji notifikasi FCM terkirim ke perangkat ini. Bila tidak muncul, pastikan panel/browser tidak memblokir notifikasi lalu coba lagi.'),
            'invalid_token'  => $back->with('error', 'Token FCM perangkat ini sudah tidak valid dan telah dihapus dari akun. Aktifkan ulang push FCM dari halaman Notifikasi.'),
            'no_token'       => $back->with('error', 'Perangkat ini belum terdaftar untuk push FCM. Aktifkan dulu dari halaman Notifikasi.'),
            'not_configured' => $back->with('error', 'Pengiriman FCM dari server belum dikonfigurasi administrator.'),
            default          => $back->with('error', 'Uji notifikasi FCM gagal dikirim. Coba lagi beberapa saat atau hubungi administrator.'),
        };
    }

    /**
     * Cari nama atasan langsung: pegawai aktif pada jabatan induk
     * (positions.parent_position_id) dari jabatan pegawai ini.
     */
    private function resolveSupervisorName($db, EmployeeModel $empModel, int $positionId): string
    {
        if ($positionId <= 0) {
            return '-';
        }

        try {
            $pos = $db->table('positions')
                ->select('parent_position_id')
                ->where('id', $positionId)
                ->get()
                ->getRowArray();

            $parentId = (int) ($pos['parent_position_id'] ?? 0);
            if ($parentId <= 0) {
                return '-';
            }

            $supEmp = $db->table('employees')
                ->select('full_name, front_title, back_title')
                ->where('position_id', $parentId)
                ->where('is_active', 1)
                ->orderBy('full_name', 'ASC')
                ->limit(1)
                ->get()
                ->getRowArray();

            return $supEmp ? $empModel->formatDisplayName($supEmp) : '-';
        } catch (Throwable $e) {
            log_message('error', 'Cari atasan langsung gagal: ' . $e->getMessage());

            return '-';
        }
    }

    private function employeePhotoUrl(?array $employee): string
    {
        $path = trim((string) ($employee['photo_path'] ?? ''));
        if ($path === '') {
            return '';
        }
        // Foto pegawai tersimpan relatif terhadap FCPATH (public/).
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }
        helper('url');

        return base_url(ltrim($path, '/'));
    }
}
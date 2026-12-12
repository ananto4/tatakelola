<?php

namespace App\Controllers;

use App\Libraries\AuditLog;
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
 *    golongan, status kepegawaian, TMT, akhir kontrak (PPPK).
 *  - Perangkat push: onesignal_id tersimpan + status opt-in OneSignal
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

    public function index()
    {
        helper(['url', 'form']);

        $userId = (int) (session()->get('user_id') ?? 0);
        if ($userId <= 0) {
            return redirect()->to(site_url('login'));
        }

        $db       = Database::connect();
        $userModel = new UserModel();

        $user = $db->table('users u')
            ->select('u.id, u.employee_id, u.username, u.email, u.role, u.is_active,
                      u.must_change_password, u.onesignal_id, u.fcm_token, u.last_login_at, u.last_login_ip,
                      u.created_at, u.updated_at')
            ->where('u.id', $userId)
            ->get()
            ->getRowArray();

        if (! $user) {
            return redirect()->to(site_url('login'))
                ->with('error', 'Sesi tidak valid. Silakan masuk kembali.');
        }

        $employee = null;
        if (! empty($user['employee_id'])) {
            $employee = $db->table('employees e')
                ->select('e.id, e.nip, e.full_name, e.front_title, e.back_title,
                          e.employment_type, e.rank_grade, e.appointment_date,
                          e.contract_end_date, e.photo_path, e.system_role, e.is_active AS emp_is_active,
                          p.name AS position_name, wu.name AS work_unit_name')
                ->join('positions p', 'p.id = e.position_id', 'left')
                ->join('work_units wu', 'wu.id = p.work_unit_id', 'left')
                ->where('e.id', (int) $user['employee_id'])
                ->get()
                ->getRowArray();
        }

        $roles = $userModel->getRoles($userId);
        if ($roles === [] && ! empty($user['role'])) {
            $roles = [strtolower((string) $user['role'])];
        }

        $empModel = new EmployeeModel();
        $displayName = $employee
            ? $empModel->formatDisplayName($employee)
            : (string) ($user['username'] ?? 'Pengguna');

        $unread = 0;
        try {
            $unread = (new NotificationModel())->unreadCount($userId);
        } catch (Throwable $e) {
            log_message('error', 'Hitung notifikasi profil gagal: ' . $e->getMessage());
        }

        $onesignalId = trim((string) ($user['onesignal_id'] ?? ''));
        $fcmToken    = trim((string) ($user['fcm_token'] ?? ''));
        // Token FCM adalah kredensial perangkat — tampilkan ter-sensor
        // (12 karakter awal + …) agar tidak mudah disalahgunakan bila
        // screenshot profil tersebar; nilai penuh tetap di DB.
        $fcmTokenMask = $fcmToken !== ''
            ? mb_substr($fcmToken, 0, 12) . '… (' . strlen($fcmToken) . ' karakter)'
            : '';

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
            'onesignalId'     => $onesignalId,
            'onesignalReady'  => \App\Libraries\OneSignalClient::configured(),
            'fcmTokenMask'    => $fcmTokenMask,
            'fcmReady'        => \App\Libraries\FcmClient::configured(),
            'unreadCount'     => $unread,
            'mustChangePw'    => (bool) ($user['must_change_password'] ?? false),
            'isActive'        => (bool) ($user['is_active'] ?? false),
            'photoUrl'        => $this->employeePhotoUrl($employee),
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
        $row = $userModel->find($userId);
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
     */
    public function testFcm()
    {
        helper(['url', 'form']);

        $userId = (int) (session()->get('user_id') ?? 0);
        if ($userId <= 0) {
            return redirect()->to(site_url('login'));
        }

        $back   = redirect()->to(site_url('panel/profil'));
        $status = \App\Libraries\Notifier::sendFcmTest($userId);

        try {
            AuditLog::record('profile.fcm_test', 'user', $userId, ['hasil' => $status]);
        } catch (Throwable $e) {
            log_message('warning', 'Audit uji FCM profil gagal: ' . $e->getMessage());
        }

        return match ($status) {
            'sent'          => $back->with('success', 'Uji notifikasi FCM terkirim ke perangkat ini. Bila tidak muncul, pastikan panel/browser tidak memblokir notifikasi lalu coba lagi.'),
            'invalid_token' => $back->with('error', 'Token FCM perangkat ini sudah tidak valid dan telah dihapus dari akun. Aktifkan ulang push FCM dari halaman Notifikasi.'),
            'no_token'      => $back->with('error', 'Perangkat ini belum terdaftar untuk push FCM. Aktifkan dulu dari halaman Notifikasi.'),
            'not_configured' => $back->with('error', 'Pengiriman FCM dari server belum dikonfigurasi administrator.'),
            default         => $back->with('error', 'Uji notifikasi FCM gagal dikirim. Coba lagi beberapa saat atau hubungi administrator.'),
        };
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

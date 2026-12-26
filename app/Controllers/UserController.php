<?php

namespace App\Controllers;

use App\Models\EmployeeModel;
use App\Libraries\AccessGuard;
use App\Libraries\AuditLog;
use App\Models\RoleModel;
use App\Models\UserModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;
use Throwable;

class UserController extends Controller
{
    public function index()
    {
        helper(['url', 'form']);

        $db      = Database::connect();
        $keyword = trim((string) ($this->request->getGet('q') ?? ''));
        $role    = strtolower(trim((string) ($this->request->getGet('role') ?? '')));
        $status  = trim((string) ($this->request->getGet('status') ?? ''));

        $builder = $db->table('users u')
            ->select('u.id, u.employee_id, u.username, u.email, u.role, u.is_active, u.must_change_password, u.failed_login_attempts, u.locked_until, u.last_login_at, u.last_login_ip, e.nip, e.full_name, e.front_title, e.back_title')
            ->join('employees e', 'e.id = u.employee_id', 'left')
            ->orderBy('u.is_active', 'DESC')
            ->orderBy('u.username', 'ASC');

        if ($keyword !== '') {
            $builder->groupStart()
                ->like('u.username', $keyword)
                ->orLike('u.email', $keyword)
                ->orLike('e.nip', $keyword)
                ->orLike('e.full_name', $keyword)
            ->groupEnd();
        }

        $roleOptions = (new RoleModel())->options();
        if ($role !== '' && isset($roleOptions[$role])) {
            $builder->where(
                'EXISTS (SELECT 1 FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = u.id AND r.code = ' . $db->escape($role) . ')',
                null,
                false
            );
        }

        if ($status === '1' || $status === '0') {
            $builder->where('u.is_active', (int) $status);
        }

        $users    = $builder->get()->getResultArray();
        $empModel = new EmployeeModel();

        $rolesByUser = $this->loadRolesByUser(array_column($users, 'id'));

        // Jumlah perangkat push terdaftar per user (multi-device; sumber
        // kebenaran tabel user_fcm_devices sejak migrasi 000073).
        $deviceCounts = [];
        if ($users !== []) {
            $counts = $db->table('user_fcm_devices')
                ->select('user_id, COUNT(*) AS n')
                ->whereIn('user_id', array_column($users, 'id'))
                ->groupBy('user_id')
                ->get()
                ->getResultArray();
            foreach ($counts as $c) {
                $deviceCounts[(int) $c['user_id']] = (int) $c['n'];
            }
        }

        foreach ($users as &$u) {
            $u['employee_display_name'] = ! empty($u['full_name'])
                ? $empModel->formatDisplayName($u)
                : '-';
            $u['roles']            = $rolesByUser[(int) $u['id']] ?? [(string) $u['role']];
            $u['fcm_device_count'] = $deviceCounts[(int) $u['id']] ?? 0;
        }
        unset($u);

        return view('panel/users/index', [
            'title'       => 'Manajemen Akun User — Tata Kelola',
            'pageHeading' => 'Manajemen Akun Pengguna',
            'activeMenu'  => 'users',
            'users'       => $users,
            'roleOptions' => $roleOptions,
            'actorIsAdmin' => AccessGuard::actorIsAdmin(),
            'filters'     => [
                'q'      => $keyword,
                'role'   => $role,
                'status' => $status,
            ],
        ]);
    }

    public function create()
    {
        helper(['url', 'form']);

        return view('panel/users/form', [
            'title'       => 'Tambah Akun User — Tata Kelola',
            'pageHeading' => 'Tambah Akun Pengguna',
            'activeMenu'  => 'users',
            'mode'        => 'create',
            'user'        => null,
            'userRoles'   => [],
            'roleOptions' => (new RoleModel())->options(),
            'employees'   => $this->getAvailableEmployees(),
        ]);
    }

    public function store()
    {
        helper(['url', 'form']);

        $rules = [
            'username'             => 'required|alpha_dash|min_length[4]|max_length[100]|is_unique[users.username]',
            'email'                => 'permit_empty|valid_email|max_length[150]',
            'password'             => 'required|min_length[8]',
            'password_confirm'     => 'required|matches[password]',
            'employee_id'          => 'permit_empty|is_natural_no_zero',
            'roles'                => 'required',
            'roles.*'              => 'in_list[' . implode(',', array_keys((new RoleModel())->options())) . ']',
            'must_change_password' => 'permit_empty|in_list[0,1]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $empIdRaw   = trim((string) $this->request->getPost('employee_id'));
        $employeeId = $empIdRaw !== '' ? (int) $empIdRaw : null;

        $userModel = new UserModel();

        if ($employeeId !== null) {
            $empModelCheck = new EmployeeModel();
            if (! $empModelCheck->find($employeeId)) {
                return redirect()->back()->withInput()
                    ->with('error', 'Data pegawai yang dipilih tidak ditemukan.');
            }

            if ($userModel->where('employee_id', $employeeId)->first()) {
                return redirect()->back()->withInput()
                    ->with('error', 'Pegawai tersebut sudah memiliki akun login.');
            }
        }

        $requestedRoles = UserModel::sortRoles((array) $this->request->getPost('roles'));
        $roles          = AccessGuard::resolveRoles($requestedRoles, []);
        if ($roles !== $requestedRoles) {
            AccessGuard::denied('create_roles', null, ['diminta' => $requestedRoles, 'diberikan' => $roles]);
        }
        $role     = UserModel::primaryRole($roles);
        $isActive = $this->request->getPost('is_active') ? 1 : 0;

        $db = Database::connect();
        $db->transStart();

        try {
            $newUserId = (int) $userModel->insert([
                'employee_id'           => $employeeId,
                'username'              => trim((string) $this->request->getPost('username')),
                'email'                 => $this->nullIfEmpty($this->request->getPost('email')),
                'password_hash'         => $userModel->setPassword((string) $this->request->getPost('password')),
                'role'                  => $role,
                'is_active'             => $isActive,
                'must_change_password'  => $this->request->getPost('must_change_password') ? 1 : 0,
                'failed_login_attempts' => 0,
                'locked_until'          => null,
            ]);

            $userModel->syncRoles($newUserId, $roles);
            AuditLog::record('user.create', 'user', $newUserId, ['roles' => UserModel::sortRoles($roles)]);

            $db->transComplete();

            if (! $db->transStatus()) {
                throw new \RuntimeException('Transaksi pembuatan user gagal.');
            }
        } catch (Throwable $e) {
            log_message('error', 'User store error: ' . $e->getMessage());

            return redirect()->back()->withInput()
                ->with('error', 'Gagal menyimpan akun pengguna.');
        }

        return redirect()->to(site_url('panel/users'))
            ->with('success', 'Akun pengguna berhasil dibuat.');
    }

    public function edit(int $id)
    {
        helper(['url', 'form']);

        $userModel = new UserModel();
        $user      = $userModel->find($id);

        if (! $user) {
            throw PageNotFoundException::forPageNotFound('Akun pengguna tidak ditemukan.');
        }

        if (! AccessGuard::canManageUser($id)) {
            AccessGuard::denied('edit', $id);

            return redirect()->to(site_url('panel/users'))
                ->with('error', 'Akun ini memiliki peran di luar hak akses Anda. Hanya Administrator yang dapat mengelolanya.');
        }

        return view('panel/users/form', [
            'title'       => 'Edit Akun User — Tata Kelola',
            'pageHeading' => 'Edit Akun Pengguna',
            'activeMenu'  => 'users',
            'mode'        => 'edit',
            'user'        => $user,
            'userRoles'   => $userModel->getRoles($id) ?: [(string) $user['role']],
            'roleOptions' => (new RoleModel())->options(),
            'employees'   => $this->getAvailableEmployees($user['employee_id'] ? (int) $user['employee_id'] : null),
        ]);
    }

    public function update(int $id)
    {
        helper(['url', 'form']);

        $userModel = new UserModel();
        $existing  = $userModel->find($id);

        if (! $existing) {
            throw PageNotFoundException::forPageNotFound('Akun pengguna tidak ditemukan.');
        }

        if (! AccessGuard::canManageUser($id)) {
            AccessGuard::denied('update', $id);

            return redirect()->to(site_url('panel/users'))
                ->with('error', 'Akun ini memiliki peran di luar hak akses Anda. Hanya Administrator yang dapat mengelolanya.');
        }

        $rules = [
            'username'         => "required|alpha_dash|min_length[4]|max_length[100]|is_unique[users.username,id,{$id}]",
            'email'            => 'permit_empty|valid_email|max_length[150]',
            'password'         => 'permit_empty|min_length[8]',
            'password_confirm' => 'permit_empty|matches[password]',
            'employee_id'      => 'permit_empty|is_natural_no_zero',
            'roles'            => 'required',
            'roles.*'          => 'in_list[' . implode(',', array_keys((new RoleModel())->options())) . ']',
        ];

        $newPass = (string) $this->request->getPost('password');
        if ($newPass !== '') {
            $rules['password_confirm'] = 'required|matches[password]';
        }

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $empIdRaw   = trim((string) $this->request->getPost('employee_id'));
        $employeeId = $empIdRaw !== '' ? (int) $empIdRaw : null;

        if ($employeeId !== null) {
            $empModelCheck = new EmployeeModel();
            if (! $empModelCheck->find($employeeId)) {
                return redirect()->back()->withInput()
                    ->with('error', 'Data pegawai yang dipilih tidak ditemukan.');
            }

            $duplicateEmp = $userModel
                ->where('employee_id', $employeeId)
                ->where('id !=', $id)
                ->first();

            if ($duplicateEmp) {
                return redirect()->back()->withInput()
                    ->with('error', 'Pegawai tersebut sudah terhubung ke akun lain.');
            }
        }

        $requestedRoles = UserModel::sortRoles((array) $this->request->getPost('roles'));
        $currentRoles   = $userModel->getRoles($id) ?: [(string) $existing['role']];
        $roles          = AccessGuard::resolveRoles($requestedRoles, $currentRoles);
        $rolesAdjusted  = $roles !== $requestedRoles;
        if ($rolesAdjusted) {
            AccessGuard::denied('update_roles', $id, ['diminta' => $requestedRoles, 'diterapkan' => $roles]);
        }
        $role     = UserModel::primaryRole($roles);
        $isActive = $this->request->getPost('is_active') ? 1 : 0;

        if ((int) session()->get('user_id') === $id && $isActive === 0) {
            return redirect()->back()->withInput()
                ->with('error', 'Anda tidak dapat menonaktifkan akun yang sedang digunakan.');
        }

        // Cegah admin mengunci diri sendiri dengan melepas role admin
        if ((int) session()->get('user_id') === $id
            && in_array('admin', $userModel->getRoles($id), true)
            && ! in_array('admin', $roles, true)
        ) {
            return redirect()->back()->withInput()
                ->with('error', 'Anda tidak dapat melepas role Admin dari akun yang sedang digunakan.');
        }

        $updateData = [
            'employee_id'          => $employeeId,
            'username'             => trim((string) $this->request->getPost('username')),
            'email'                => $this->nullIfEmpty($this->request->getPost('email')),
            'role'                 => $role,
            'is_active'            => $isActive,
            'must_change_password' => $this->request->getPost('must_change_password') ? 1 : 0,
        ];

        if ($this->request->getPost('unlock_account')) {
            $updateData['failed_login_attempts'] = 0;
            $updateData['locked_until']          = null;
        }

        if ($newPass !== '') {
            $updateData['password_hash'] = $userModel->setPassword($newPass);
        }

        $db = Database::connect();
        $db->transStart();

        try {
            $rolesBefore = $userModel->getRoles($id);
            $userModel->update($id, $updateData);
            $userModel->syncRoles($id, $roles);

            $db->transComplete();

            if (! $db->transStatus()) {
                throw new \RuntimeException('Transaksi pembaruan user gagal.');
            }

            if ($rolesBefore !== UserModel::sortRoles($roles)) {
                AuditLog::record('user.roles', 'user', $id, ['dari' => $rolesBefore, 'menjadi' => UserModel::sortRoles($roles)]);
            }
        } catch (Throwable $e) {
            log_message('error', 'User update error: ' . $e->getMessage());

            return redirect()->back()->withInput()
                ->with('error', 'Gagal memperbarui akun pengguna.');
        }

        return redirect()->to(site_url('panel/users'))
            ->with('success', 'Akun pengguna berhasil diperbarui.' . ($rolesAdjusted ? ' Sebagian perubahan peran tidak diterapkan karena melebihi hak akses Anda.' : ''));
    }

    public function delete(int $id)
    {
        if ((int) session()->get('user_id') === $id) {
            return redirect()->to(site_url('panel/users'))
                ->with('error', 'Anda tidak dapat menghapus akun yang sedang login.');
        }

        $userModel = new UserModel();
        $existing  = $userModel->find($id);

        if (! $existing) {
            return redirect()->to(site_url('panel/users'))
                ->with('error', 'Akun pengguna tidak ditemukan.');
        }

        if (! AccessGuard::canManageUser($id)) {
            AccessGuard::denied('delete', $id);

            return redirect()->to(site_url('panel/users'))
                ->with('error', 'Akun ini memiliki peran di luar hak akses Anda. Hanya Administrator yang dapat mengelolanya.');
        }

        try {
            $userModel->delete($id);
        } catch (Throwable $e) {
            $userModel->update($id, ['is_active' => 0]);

            return redirect()->to(site_url('panel/users'))
                ->with('success', 'Akun berelasi dengan data lain sehingga statusnya diubah menjadi Nonaktif.');
        }

        return redirect()->to(site_url('panel/users'))
            ->with('success', 'Akun pengguna berhasil dihapus.');
    }

    /**
     * Kirim push uji FCM ke akun target (hanya di grup permission user.manage
     * + AccessGuard::canManageUser). Tombol hanya tampil bila target sudah
     * punya fcm_token.
     */
    public function testFcm(int $id)
    {
        helper(['url', 'form']);

        $userModel = new UserModel();
        $existing  = $userModel->find($id);

        if (! $existing) {
            throw PageNotFoundException::forPageNotFound('Akun pengguna tidak ditemukan.');
        }

        if (! AccessGuard::canManageUser($id)) {
            AccessGuard::denied('fcm_test', $id);

            return redirect()->to(site_url('panel/users'))
                ->with('error', 'Akun ini memiliki peran di luar hak akses Anda. Hanya Administrator yang dapat mengelolanya.');
        }

        $status = \App\Libraries\Notifier::sendFcmTest($id);

        try {
            AuditLog::record('user.fcm_test', 'user', $id, ['hasil' => $status]);
        } catch (Throwable $e) {
            log_message('warning', 'Audit uji FCM akun gagal: ' . $e->getMessage());
        }

        $back = redirect()->to(site_url('panel/users'));

        return match ($status) {
            'sent'          => $back->with('success', 'Uji notifikasi FCM terkirim ke perangkat akun ' . (string) ($existing['username'] ?? $id) . '.'),
            'invalid_token' => $back->with('error', 'Token FCM akun ' . (string) ($existing['username'] ?? $id) . ' sudah tidak valid dan telah dihapus. Minta pengguna mengaktifkan ulang push FCM.'),
            'no_token'      => $back->with('error', 'Akun ini belum terdaftar untuk push FCM.'),
            'not_configured' => $back->with('error', 'Pengiriman FCM dari server belum dikonfigurasi administrator.'),
            default         => $back->with('error', 'Uji notifikasi FCM gagal dikirim. Coba lagi beberapa saat.'),
        };
    }

    /**
     * Uji FCM melalui jalur cron: buat notifikasi berstatus pending (tanpa
     * push sinkron), lalu jalankan command cron `notifications:retry` untuk
     * memproses antrean. Hasil push dibaca dari baris notifikasi yang dibuat.
     */
    public function testFcmCron(int $id)
    {
        helper(['url', 'form']);

        $userModel = new UserModel();
        $existing  = $userModel->find($id);

        if (! $existing) {
            throw PageNotFoundException::forPageNotFound('Akun pengguna tidak ditemukan.');
        }

        if (! AccessGuard::canManageUser($id)) {
            AccessGuard::denied('fcm_test_cron', $id);

            return redirect()->to(site_url('panel/users'))
                ->with('error', 'Akun ini memiliki peran di luar hak akses Anda. Hanya Administrator yang dapat mengelolanya.');
        }

        $back     = redirect()->to(site_url('panel/users'));
        $username = (string) ($existing['username'] ?? $id);

        if (! \App\Libraries\FcmClient::configured()) {
            return $back->with('error', 'Pengiriman FCM dari server belum dikonfigurasi administrator.');
        }

        $db = Database::connect();
        $deviceCount = (int) $db->table('user_fcm_devices')->where('user_id', $id)->countAllResults();
        if ($deviceCount <= 0) {
            return $back->with('error', 'Akun ' . $username . ' belum terdaftar untuk push FCM.');
        }

        // 1) Buat notifikasi pending — sengaja TANPA push sinkron agar
        //    pemrosesan sepenuhnya lewat command cron notifications:retry.
        $now = date('Y-m-d H:i:s');
        $db->table('notifications')->insert([
            'user_id'         => $id,
            'type'            => 'fcm_cron_test',
            'title'           => 'Uji FCM via Cron',
            'body'            => 'Pesan uji FCM melalui jalur cron (notifications:retry) dari panel Tata Kelola (' . date('d/m/Y H:i') . '). Abaikan bila tidak melakukan pengujian.',
            'url'             => 'panel/notifikasi',
            'is_read'         => 0,
            'push_status'     => 'pending',
            'push_attempts'   => 0,
            'push_last_error' => null,
            'push_sent_at'    => null,
            'created_at'      => $now,
            'updated_at'      => $now,
        ]);
        $notificationId = (int) $db->insertID();

        // 2) Jalankan command cron yang sama dengan yang dipanggil cron
        //    eksternal: `php spark notifications:retry --limit=...`.
        $output = '';
        try {
            $output = (string) command('notifications:retry --limit=500');
        } catch (Throwable $e) {
            log_message('warning', 'Uji FCM cron: command gagal: ' . $e->getMessage());
        }

        // 3) Baca hasil push pada baris notifikasi yang dibuat.
        $row = $db->table('notifications')->where('id', $notificationId)->get()->getRowArray();
        $status = (string) ($row['push_status'] ?? 'pending');
        $attempts = (int) ($row['push_attempts'] ?? 0);
        $lastError = (string) ($row['push_last_error'] ?? '');

        try {
            AuditLog::record('user.fcm_test_cron', 'user', $id, [
                'hasil'         => $status,
                'attempts'      => $attempts,
                'notification_id' => $notificationId,
            ]);
        } catch (Throwable $e) {
            log_message('warning', 'Audit uji FCM cron akun gagal: ' . $e->getMessage());
        }

        return match ($status) {
            'sent'          => $back->with('success', 'Uji FCM via cron terkirim ke perangkat akun ' . $username . ' (notifikasi #' . $notificationId . ').'),
            'invalid_token' => $back->with('error', 'Token FCM akun ' . $username . ' tidak valid dan telah dihapus. Minta pengguna mengaktifkan ulang push FCM.'),
            'no_token'      => $back->with('error', 'Akun ' . $username . ' belum mendaftarkan perangkat push FCM.'),
            'not_configured' => $back->with('error', 'Pengiriman FCM dari server belum dikonfigurasi administrator.'),
            'pending'       => $back->with('error', 'Uji FCM via cron masih pending — command cron belum memproses notifikasi #' . $notificationId . '.'),
            default         => $back->with('error', 'Uji FCM via cron gagal' . ($lastError !== '' ? ': ' . $lastError : '') . '.'),
        };
    }

    private function getAvailableEmployees(?int $includeEmployeeId = null): array
    {
        $db = Database::connect();

        $subQuery = $db->table('users')
            ->select('employee_id')
            ->where('employee_id IS NOT NULL');

        if ($includeEmployeeId !== null) {
            $subQuery->where('employee_id !=', $includeEmployeeId);
        }

        $takenIds = array_column($subQuery->get()->getResultArray(), 'employee_id');

        $builder = $db->table('employees')
            ->select('id, nip, full_name, front_title, back_title')
            ->orderBy('full_name', 'ASC');

        if ($takenIds !== []) {
            $builder->whereNotIn('id', $takenIds);
        }

        $rows     = $builder->get()->getResultArray();
        $empModel = new EmployeeModel();

        foreach ($rows as &$row) {
            $row['display_name'] = $empModel->formatDisplayName($row);
        }
        unset($row);

        return $rows;
    }

    /**
     * @param list<int|string> $userIds
     * @return array<int, list<string>>
     */
    private function loadRolesByUser(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $rows = Database::connect()->table('user_roles ur')
            ->select('ur.user_id, r.code AS role')
            ->join('roles r', 'r.id = ur.role_id')
            ->whereIn('ur.user_id', $userIds)
            ->get()
            ->getResultArray();

        $map = [];
        foreach ($rows as $r) {
            $map[(int) $r['user_id']][] = $r['role'];
        }
        foreach ($map as $uid => $list) {
            $map[$uid] = UserModel::sortRoles($list);
        }

        return $map;
    }

    private function nullIfEmpty(mixed $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed === '' ? null : $trimmed;
    }
}
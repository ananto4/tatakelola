<?php

namespace App\Controllers;

use App\Models\EmployeeModel;
use App\Libraries\SessionAccess;
use App\Models\UserModel;
use CodeIgniter\Controller;
use Config\Database;

class Auth extends Controller
{
    private const MAX_ATTEMPTS   = 5;
    private const LOCK_MINUTES   = 15;

    public function loginForm()
    {
        helper(['url', 'form']);

        if (session()->get('is_logged_in')) {
            return redirect()->to(site_url('panel'));
        }

        return view('auth/login');
    }

    public function login()
    {
        helper(['url', 'form']);

        $loginId  = trim((string) $this->request->getPost('username'));
        $password = (string) $this->request->getPost('password');

        if ($loginId === '' || $password === '') {
            return redirect()->back()->withInput()
                ->with('error', 'NIP/Username dan kata sandi wajib diisi.');
        }

        $db = Database::connect();

        // Cari user berdasarkan username atau NIP pegawai terkait
        $row = $db->table('users u')
            ->select('u.*, e.id AS emp_id, e.nip, e.full_name, e.front_title, e.back_title, e.employment_type, e.position_id, e.rank_grade, p.name AS position_name, wu.name AS work_unit_name')
            ->join('employees e', 'e.id = u.employee_id', 'left')
            ->join('positions p', 'p.id = e.position_id', 'left')
            ->join('work_units wu', 'wu.id = p.work_unit_id', 'left')
            ->groupStart()
                ->where('u.username', $loginId)
                ->orWhere('e.nip', $loginId)
            ->groupEnd()
            ->get()
            ->getRowArray();

        $userModel = new UserModel();
        $now       = date('Y-m-d H:i:s');

        if (! $row) {
            return redirect()->back()->withInput()
                ->with('error', 'Akun tidak ditemukan atau kredensial tidak valid.');
        }

        if (! (bool) $row['is_active']) {
            return redirect()->back()->withInput()
                ->with('error', 'Akun Anda sedang nonaktif. Hubungi administrator.');
        }

        if (! empty($row['locked_until']) && strtotime((string) $row['locked_until']) > time()) {
            return redirect()->back()->withInput()
                ->with('error', 'Akun terkunci sementara akibat beberapa kali gagal masuk. Coba lagi pada ' . $row['locked_until'] . '.');
        }

        if (! password_verify($password, (string) $row['password_hash'])) {
            $attempts = (int) ($row['failed_login_attempts'] ?? 0) + 1;
            $update   = ['failed_login_attempts' => $attempts];

            if ($attempts >= self::MAX_ATTEMPTS) {
                $update['locked_until']          = date('Y-m-d H:i:s', time() + (self::LOCK_MINUTES * 60));
                $update['failed_login_attempts'] = 0;
            }

            $userModel->update((int) $row['id'], $update);

            return redirect()->back()->withInput()
                ->with('error', 'NIP/Username atau kata sandi salah.');
        }

        // Reset counter gagal login & catat waktu/IP login terakhir
        $userModel->update((int) $row['id'], [
            'failed_login_attempts' => 0,
            'locked_until'          => null,
            'last_login_at'         => $now,
            'last_login_ip'         => $this->request->getIPAddress(),
        ]);

        $empModel    = new EmployeeModel();
        $displayName = $row['full_name']
            ? $empModel->formatDisplayName($row)
            : (string) $row['username'];

        // Role & permission (jatuh ke users.role bila tabel RBAC belum tersedia)
        $access = SessionAccess::load((int) $row['id'], (string) $row['role']);

        $session = session();
        $session->regenerate();
        $session->set([
            'is_logged_in'    => true,
            'user_id'         => (int) $row['id'],
            'employee_id'     => $row['emp_id'] ? (int) $row['emp_id'] : null,
            'nip'             => $row['nip'] ?? null,
            'user_name'       => $displayName,
            'user_role'       => $access['primary'],
            'user_roles'      => $access['roles'],
            'user_permissions' => $access['permissions'],
            'access_stamp'    => $access['stamp'],
            'employment_type' => $row['employment_type'] ?? null,
            'position_id'     => $row['position_id'] ? (int) $row['position_id'] : null,
            'position_name'   => $row['position_name'] ?? null,
            'work_unit_name'  => $row['work_unit_name'] ?? null,
            'must_change_pw'  => (bool) ($row['must_change_password'] ?? false),
        ]);

        $intended = (string) ($session->get('intended_url') ?? '');
        $session->remove('intended_url');

        if ($intended !== '' && str_starts_with($intended, site_url())) {
            return redirect()->to($intended);
        }

        return redirect()->to(site_url('panel'));
    }

    public function logout()
    {
        $session = session();
        $session->remove([
            'is_logged_in',
            'user_id',
            'employee_id',
            'nip',
            'user_name',
            'user_role',
            'user_roles',
            'user_permissions',
            'access_stamp',
            'employment_type',
            'position_id',
            'position_name',
            'work_unit_name',
            'must_change_pw',
        ]);
        $session->regenerate(true);

        return redirect()->to(site_url('login'))
            ->with('success', 'Anda telah keluar dari sesi aplikasi.');
    }
}
<?php

namespace App\Controllers;

use App\Models\EmployeeModel;
use App\Libraries\AccessGuard;
use App\Libraries\AuditLog;
use App\Libraries\EmployeeApiImportService;
use App\Models\UserModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;
use Throwable;

class EmployeeController extends Controller
{
    public function index()
    {
        helper(['url', 'form']);

        $db      = Database::connect();
        $keyword = trim((string) ($this->request->getGet('q') ?? ''));
        $type    = strtoupper(trim((string) ($this->request->getGet('type') ?? '')));
        $status  = trim((string) ($this->request->getGet('status') ?? ''));

        $builder = $db->table('employees e')
            ->select('e.*, p.name AS position_name, p.code AS position_code, wu.name AS work_unit_name, u.id AS user_id, u.username')
            ->join('positions p', 'p.id = e.position_id', 'left')
            ->join('work_units wu', 'wu.id = p.work_unit_id', 'left')
            ->join('users u', 'u.employee_id = e.id', 'left')
            ->orderBy('e.is_active', 'DESC')
            ->orderBy('e.full_name', 'ASC');

        if ($keyword !== '') {
            $builder->groupStart()
                ->like('e.nip', $keyword)
                ->orLike('e.full_name', $keyword)
                ->orLike('p.name', $keyword)
                ->orLike('wu.name', $keyword)
            ->groupEnd();
        }

        if (in_array($type, ['PNS', 'PPPK'], true)) {
            $builder->where('e.employment_type', $type);
        }

        if ($status === '1' || $status === '0') {
            $builder->where('e.is_active', (int) $status);
        }

        $employees = $builder->get()->getResultArray();
        $empModel  = new EmployeeModel();

        foreach ($employees as &$emp) {
            $emp['display_name'] = $empModel->formatDisplayName($emp);
        }
        unset($emp);

        return view('panel/employees/index', [
            'title'       => 'Data Pegawai — Tata Kelola',
            'pageHeading' => 'Manajemen Data Pegawai',
            'activeMenu'  => 'employees',
            'employees'   => $employees,
            'filters'     => [
                'q'      => $keyword,
                'type'   => $type,
                'status' => $status,
            ],
            // Tombol "Import dari API" hanya aktif bila URL API diisi admin
            // satker di Pengaturan (institution_settings.employee_api_url).
            // Nilai URL/token tidak diteruskan ke view daftar pegawai.
            'apiImportEnabled' => trim((string) (institution('employee_api_url') ?? '')) !== '',
        ]);
    }

    /**
     * Impor pegawai dari API SIMTEPA (URL dari Pengaturan Satker).
     * NIP yang sudah ada di-skip (tidak ditimpa); lihat EmployeeApiImportService.
     */
    public function importFromApi()
    {
        helper(['url', 'form']);

        $url = trim((string) (institution('employee_api_url') ?? ''));
        if ($url === '') {
            return redirect()->to(site_url('panel/pegawai'))
                ->with('error', 'Import dari API belum aktif. Isi URL API data pegawai terlebih dahulu di menu Pengaturan Satker.');
        }

        $result = (new EmployeeApiImportService())->importFromUrl($url);

        AuditLog::record('employee.import_api', 'employee', null, [
            'ok'       => (bool) ($result['ok'] ?? false),
            'total'    => (int) ($result['total'] ?? 0),
            'inserted' => (int) ($result['inserted'] ?? 0),
            'skipped'  => (int) ($result['skipped'] ?? 0),
            'invalid'  => (int) ($result['invalid'] ?? 0),
        ]);

        if (! ($result['ok'] ?? false)) {
            return redirect()->to(site_url('panel/pegawai'))
                ->with('error', (string) ($result['message'] ?? 'Impor dari API gagal.'));
        }

        $message = sprintf(
            'Impor selesai: %d pegawai baru dari %d baris API; %d dilewati karena NIP sudah ada; %d baris tidak valid.',
            (int) $result['inserted'],
            (int) $result['total'],
            (int) $result['skipped'],
            (int) $result['invalid'],
        );

        return redirect()->to(site_url('panel/pegawai'))
            ->with('success', $message)
            ->with('importReport', $result);
    }

    public function create()
    {
        helper(['url', 'form']);

        return view('panel/employees/form', [
            'title'       => 'Tambah Pegawai — Tata Kelola',
            'pageHeading' => 'Tambah Data Pegawai',
            'activeMenu'  => 'employees',
            'mode'        => 'create',
            'employee'    => null,
            'positions'   => $this->getActivePositions(),
        ]);
    }

    public function store()
    {
        helper(['url', 'form']);

        $rules = [
            'nip'               => 'required|min_length[8]|max_length[30]|is_unique[employees.nip]',
            'full_name'         => 'required|min_length[2]|max_length[255]',
            'front_title'       => 'permit_empty|max_length[50]',
            'back_title'        => 'permit_empty|max_length[100]',
            'employment_type'   => 'required|in_list[PNS,PPPK]',
            'position_id'       => 'permit_empty|is_natural_no_zero',
            'rank_grade'        => 'permit_empty|max_length[100]',
            'appointment_date'  => 'required|valid_date[Y-m-d]',
            'contract_end_date' => 'permit_empty|valid_date[Y-m-d]',
            'system_role'       => 'required|in_list[employee,hr_verifier,approver,admin]',
        ];

        $createAccount = (bool) $this->request->getPost('create_user_account');
        if ($createAccount) {
            $rules['username'] = 'required|alpha_dash|min_length[4]|max_length[100]|is_unique[users.username]';
            $rules['email']    = 'permit_empty|valid_email|max_length[150]';
            $rules['password'] = 'required|min_length[8]';
        }

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $whatsappRaw    = trim((string) $this->request->getPost('whatsapp_number'));
        $whatsappNumber = null;
        if ($whatsappRaw !== '') {
            $whatsappNumber = normalize_whatsapp_number($whatsappRaw);
            if ($whatsappNumber === null) {
                return redirect()->back()->withInput()
                    ->with('error', 'Nomor WhatsApp tidak valid. Gunakan format 08xx atau 628xx (10-15 digit).');
            }
        }

        $photoPath = $this->handlePhotoUpload();
        if ($photoPath === false) {
            return redirect()->back()->withInput()
                ->with('error', 'Gagal mengunggah foto profil. Pastikan format JPG/PNG/WebP maksimal 2 MB.');
        }

        $empType         = (string) $this->request->getPost('employment_type');
        $contractEndDate = trim((string) $this->request->getPost('contract_end_date'));
        $positionId      = trim((string) $this->request->getPost('position_id'));
        $systemRole      = (string) $this->request->getPost('system_role');

        if (! AccessGuard::canGrantRole($systemRole)) {
            AccessGuard::denied('employee_create_role', null, ['peran' => $systemRole]);

            return redirect()->back()->withInput()
                ->with('error', 'Anda tidak berwenang memberikan peran tersebut. Pilih peran lain, atau minta Administrator.');
        }

        $db = Database::connect();
        $db->transStart();

        try {
            $empModel = new EmployeeModel();
            $empId    = $empModel->insert([
                'nip'               => trim((string) $this->request->getPost('nip')),
                'full_name'         => trim((string) $this->request->getPost('full_name')),
                'front_title'       => $this->nullIfEmpty($this->request->getPost('front_title')),
                'back_title'        => $this->nullIfEmpty($this->request->getPost('back_title')),
                'employment_type'   => $empType,
                'position_id'       => $positionId !== '' ? (int) $positionId : null,
                'rank_grade'        => $this->nullIfEmpty($this->request->getPost('rank_grade')),
                'appointment_date'  => (string) $this->request->getPost('appointment_date'),
                'contract_end_date' => ($empType === 'PPPK' && $contractEndDate !== '') ? $contractEndDate : null,
                'photo_path'        => $photoPath,
                'system_role'       => $systemRole,
                'is_active'         => $this->request->getPost('is_active') ? 1 : 0,
                'whatsapp_number'   => $whatsappNumber,
            ], true);

            if ($createAccount && $empId) {
                $userModel = new UserModel();
                $newUserId = (int) $userModel->insert([
                    'employee_id'           => (int) $empId,
                    'username'              => trim((string) $this->request->getPost('username')),
                    'email'                 => $this->nullIfEmpty($this->request->getPost('email')),
                    'password_hash'         => password_hash((string) $this->request->getPost('password'), PASSWORD_DEFAULT),
                    'role'                  => $systemRole,
                    'is_active'             => $this->request->getPost('is_active') ? 1 : 0,
                    'must_change_password'  => 1,
                    'failed_login_attempts' => 0,
                ]);
                $userModel->syncRoles($newUserId, [$systemRole]);
            }

            $db->transComplete();

            if (! $db->transStatus()) {
                throw new \RuntimeException('Transaksi penyimpanan pegawai gagal.');
            }
        } catch (Throwable $e) {
            log_message('error', 'Employee store error: ' . $e->getMessage());

            return redirect()->back()->withInput()
                ->with('error', 'Terjadi kesalahan saat menyimpan data pegawai.');
        }

        return redirect()->to(site_url('panel/pegawai'))
            ->with('success', 'Data pegawai berhasil ditambahkan.');
    }

    public function edit(int $id)
    {
        helper(['url', 'form']);

        $db       = Database::connect();
        $employee = $db->table('employees e')
            ->select('e.*, u.id AS user_id, u.username, u.email AS user_email, u.is_active AS user_is_active')
            ->join('users u', 'u.employee_id = e.id', 'left')
            ->where('e.id', $id)
            ->get()
            ->getRowArray();

        if (! $employee) {
            throw PageNotFoundException::forPageNotFound('Data pegawai tidak ditemukan.');
        }

        return view('panel/employees/form', [
            'title'       => 'Edit Pegawai — Tata Kelola',
            'pageHeading' => 'Edit Data Pegawai',
            'activeMenu'  => 'employees',
            'mode'        => 'edit',
            'employee'    => $employee,
            'positions'   => $this->getActivePositions(),
        ]);
    }

    public function update(int $id)
    {
        helper(['url', 'form']);

        $empModel = new EmployeeModel();
        $existing = $empModel->find($id);
        if (! $existing) {
            throw PageNotFoundException::forPageNotFound('Data pegawai tidak ditemukan.');
        }

        $rules = [
            'nip'               => "required|min_length[8]|max_length[30]|is_unique[employees.nip,id,{$id}]",
            'full_name'         => 'required|min_length[2]|max_length[255]',
            'front_title'       => 'permit_empty|max_length[50]',
            'back_title'        => 'permit_empty|max_length[100]',
            'employment_type'   => 'required|in_list[PNS,PPPK]',
            'position_id'       => 'permit_empty|is_natural_no_zero',
            'rank_grade'        => 'permit_empty|max_length[100]',
            'appointment_date'  => 'required|valid_date[Y-m-d]',
            'contract_end_date' => 'permit_empty|valid_date[Y-m-d]',
            'system_role'       => 'required|in_list[employee,hr_verifier,approver,admin]',
        ];

        $userModel        = new UserModel();
        $existingUser     = $userModel->where('employee_id', $id)->first();
        $createOrEditUser = (bool) $this->request->getPost('create_user_account') || $existingUser !== null;

        if ($createOrEditUser) {
            $userIdIgnore      = $existingUser ? (int) $existingUser['id'] : 0;
            $rules['username'] = "required|alpha_dash|min_length[4]|max_length[100]|is_unique[users.username,id,{$userIdIgnore}]";
            $rules['email']    = 'permit_empty|valid_email|max_length[150]';
            $rules['password'] = $existingUser ? 'permit_empty|min_length[8]' : 'required|min_length[8]';
        }

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $whatsappRaw    = trim((string) $this->request->getPost('whatsapp_number'));
        $whatsappNumber = null;
        if ($whatsappRaw !== '') {
            $whatsappNumber = normalize_whatsapp_number($whatsappRaw);
            if ($whatsappNumber === null) {
                return redirect()->back()->withInput()
                    ->with('error', 'Nomor WhatsApp tidak valid. Gunakan format 08xx atau 628xx (10-15 digit).');
            }
        }

        $newPhotoPath = $this->handlePhotoUpload($existing['photo_path'] ?? null);
        if ($newPhotoPath === false) {
            return redirect()->back()->withInput()
                ->with('error', 'Gagal mengunggah foto profil. Pastikan format JPG/PNG/WebP maksimal 2 MB.');
        }

        $empType         = (string) $this->request->getPost('employment_type');
        $contractEndDate = trim((string) $this->request->getPost('contract_end_date'));
        $positionId      = trim((string) $this->request->getPost('position_id'));
        $systemRole      = (string) $this->request->getPost('system_role');
        $isActive        = $this->request->getPost('is_active') ? 1 : 0;

        // Akun berperan di luar hak pelaku hanya boleh diubah Administrator: data pegawai tetap boleh
        // diedit, tetapi username, email, kata sandi, peran, dan status akun tidak disentuh.
        $accountLocked = $existingUser !== null
            && ! AccessGuard::canManageUser((int) $existingUser['id']);

        if ($accountLocked) {
            // Catat hanya bila ada upaya mengubah data akun, bukan setiap penyuntingan data pegawai
            $attempted = (string) $this->request->getPost('password') !== ''
                || trim((string) $this->request->getPost('username')) !== (string) $existingUser['username']
                || $systemRole !== (string) $existingUser['role'];
            if ($attempted) {
                AccessGuard::denied('employee_update_admin_account', (int) $existingUser['id']);
            }

            $systemRole = (string) $existingUser['role'];
            $isActive   = (int) ($existing['is_active'] ?? 1);
        } else {
            $currentRole = (string) ($existingUser['role'] ?? $existing['system_role'] ?? 'employee');
            if ($systemRole !== $currentRole
                && (! AccessGuard::canGrantRole($systemRole) || ! AccessGuard::canGrantRole($currentRole))
            ) {
                AccessGuard::denied('employee_update_role', $existingUser['id'] ?? null, ['dari' => $currentRole, 'ke' => $systemRole]);

                return redirect()->back()->withInput()
                    ->with('error', 'Anda tidak berwenang mengubah peran tersebut. Minta Administrator.');
            }
        }

        $db = Database::connect();
        $db->transStart();

        try {
            $empModel->update($id, [
                'nip'               => trim((string) $this->request->getPost('nip')),
                'full_name'         => trim((string) $this->request->getPost('full_name')),
                'front_title'       => $this->nullIfEmpty($this->request->getPost('front_title')),
                'back_title'        => $this->nullIfEmpty($this->request->getPost('back_title')),
                'employment_type'   => $empType,
                'position_id'       => $positionId !== '' ? (int) $positionId : null,
                'rank_grade'        => $this->nullIfEmpty($this->request->getPost('rank_grade')),
                'appointment_date'  => (string) $this->request->getPost('appointment_date'),
                'contract_end_date' => ($empType === 'PPPK' && $contractEndDate !== '') ? $contractEndDate : null,
                'photo_path'        => $newPhotoPath,
                'system_role'       => $systemRole,
                'is_active'         => $isActive,
                'whatsapp_number'   => $whatsappNumber,
            ]);

            if ($accountLocked) {
                // akun Administrator: tidak diubah
            } elseif ($existingUser) {
                $userUpdate = [
                    'username'  => trim((string) $this->request->getPost('username')),
                    'email'     => $this->nullIfEmpty($this->request->getPost('email')),
                    'role'      => $systemRole,
                    'is_active' => $isActive,
                ];

                $newPass = (string) $this->request->getPost('password');
                if ($newPass !== '') {
                    $userUpdate['password_hash']        = password_hash($newPass, PASSWORD_DEFAULT);
                    $userUpdate['must_change_password'] = 1;
                }

                $userModel->update((int) $existingUser['id'], $userUpdate);

                // Form ini hanya punya satu pilihan role: ganti role utama lama dengan yang baru,
                // role tambahan lain milik akun tetap dipertahankan.
                if ((string) $existingUser['role'] !== $systemRole) {
                    $userModel->replaceRole((int) $existingUser['id'], (string) $existingUser['role'], $systemRole);
                }
            } elseif ((bool) $this->request->getPost('create_user_account')) {
                $newUserId = (int) $userModel->insert([
                    'employee_id'           => $id,
                    'username'              => trim((string) $this->request->getPost('username')),
                    'email'                 => $this->nullIfEmpty($this->request->getPost('email')),
                    'password_hash'         => password_hash((string) $this->request->getPost('password'), PASSWORD_DEFAULT),
                    'role'                  => $systemRole,
                    'is_active'             => $isActive,
                    'must_change_password'  => 1,
                    'failed_login_attempts' => 0,
                ]);
                $userModel->syncRoles($newUserId, [$systemRole]);
            }

            $db->transComplete();

            if (! $db->transStatus()) {
                throw new \RuntimeException('Transaksi pembaruan pegawai gagal.');
            }
        } catch (Throwable $e) {
            log_message('error', 'Employee update error: ' . $e->getMessage());

            return redirect()->back()->withInput()
                ->with('error', 'Terjadi kesalahan saat memperbarui data pegawai.');
        }

        return redirect()->to(site_url('panel/pegawai'))
            ->with('success', 'Data pegawai berhasil diperbarui.' . ($accountLocked ? ' Data akun (username, kata sandi, peran, status) tidak diubah karena peran akun ini di luar hak akses Anda.' : ''));
    }

    public function delete(int $id)
    {
        $empModel = new EmployeeModel();
        $existing = $empModel->find($id);

        if (! $existing) {
            return redirect()->to(site_url('panel/pegawai'))
                ->with('error', 'Data pegawai tidak ditemukan.');
        }

        if ((int) session()->get('employee_id') === $id) {
            return redirect()->to(site_url('panel/pegawai'))
                ->with('error', 'Anda tidak dapat menghapus data pegawai akun yang sedang login.');
        }

        $linkedUser = (new UserModel())->where('employee_id', $id)->first();
        if ($linkedUser && ! AccessGuard::canManageUser((int) $linkedUser['id'])) {
            AccessGuard::denied('employee_delete_admin', (int) $linkedUser['id']);

            return redirect()->to(site_url('panel/pegawai'))
                ->with('error', 'Akun pegawai ini memiliki peran di luar hak akses Anda. Hanya Administrator yang dapat menghapusnya.');
        }

        try {
            $empModel->delete($id);

            if (! empty($existing['photo_path'])) {
                $fullPhoto = FCPATH . ltrim((string) $existing['photo_path'], '/');
                if (is_file($fullPhoto)) {
                    @unlink($fullPhoto);
                }
            }
        } catch (Throwable $e) {
            $empModel->update($id, ['is_active' => 0]);

            $userModel = new UserModel();
            $user      = $userModel->where('employee_id', $id)->first();
            if ($user) {
                $userModel->update((int) $user['id'], ['is_active' => 0]);
            }

            return redirect()->to(site_url('panel/pegawai'))
                ->with('success', 'Pegawai memiliki riwayat transaksi cuti/jabatan sehingga statusnya diubah menjadi Nonaktif.');
        }

        return redirect()->to(site_url('panel/pegawai'))
            ->with('success', 'Data pegawai berhasil dihapus.');
    }

    private function getActivePositions(): array
    {
        $db = Database::connect();

        return $db->table('positions p')
            ->select('p.id, p.code, p.name, wu.name AS work_unit_name')
            ->join('work_units wu', 'wu.id = p.work_unit_id', 'left')
            ->where('p.is_active', 1)
            ->orderBy('wu.name', 'ASC')
            ->orderBy('p.display_order', 'ASC')
            ->orderBy('p.name', 'ASC')
            ->get()
            ->getResultArray();
    }

    private function nullIfEmpty(mixed $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @return string|null|false Path relatif dari public/ atau null jika tidak upload, false jika tidak valid
     */
    private function handlePhotoUpload(?string $currentPath = null): string|null|false
    {
        $file = $this->request->getFile('photo');
        if (! $file || $file->getError() === UPLOAD_ERR_NO_FILE) {
            return $currentPath;
        }

        if (! $file->isValid() || $file->hasMoved()) {
            return false;
        }

        $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
        if (! in_array($file->getMimeType(), $allowedMimes, true) || $file->getSizeByUnit('kb') > 2048) {
            return false;
        }

        $targetDir = FCPATH . 'uploads/employees';
        if (! is_dir($targetDir)) {
            @mkdir($targetDir, 0755, true);
        }

        $newName = $file->getRandomName();
        $file->move($targetDir, $newName);

        if ($currentPath) {
            $oldFull = FCPATH . ltrim($currentPath, '/');
            if (is_file($oldFull)) {
                @unlink($oldFull);
            }
        }

        return 'uploads/employees/' . $newName;
    }
}
<?php

namespace App\Controllers;

use App\Libraries\AuditLog;
use App\Models\RoleModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;
use Throwable;

/**
 * Kelola peran dan matriks permission. Dibatasi permission role.manage.
 *
 * Aturan:
 *  - Peran sistem (employee, hr_verifier, approver, admin): kode tetap, tidak bisa dihapus.
 *  - Peran admin selalu memegang semua permission dan tidak bisa diubah matriksnya.
 *  - Pengguna non-admin hanya boleh memberikan permission yang ia miliki sendiri
 *    (mencegah role.manage dipakai untuk menaikkan hak akses sendiri).
 */
class RoleController extends Controller
{
    public function index()
    {
        helper(['url']);

        $db   = Database::connect();
        $rows = $db->query(
            'SELECT r.*,
                    (SELECT COUNT(*) FROM user_roles ur WHERE ur.role_id = r.id) AS user_count,
                    (SELECT COUNT(*) FROM role_permissions rp WHERE rp.role_id = r.id) AS permission_count
               FROM roles r
              ORDER BY r.is_system DESC, r.name ASC'
        )->getResultArray();

        $totalPermissions = (int) $db->table('permissions')->countAllResults();

        return view('panel/roles/index', [
            'title'            => 'Peran & Hak Akses — Tata Kelola',
            'pageHeading'      => 'Peran & Hak Akses',
            'activeMenu'       => 'roles',
            'roles'            => $rows,
            'totalPermissions' => $totalPermissions,
        ]);
    }

    public function create()
    {
        helper(['url', 'form']);

        return view('panel/roles/form', $this->formData('create', null));
    }

    public function store()
    {
        helper(['url', 'form']);

        $rules = [
            'code'        => 'required|regex_match[/^[a-z][a-z0-9_]{2,49}$/]|is_unique[roles.code]',
            'name'        => 'required|min_length[3]|max_length[100]',
            'description' => 'permit_empty|max_length[255]',
        ];
        $messages = [
            'code' => [
                'regex_match' => 'Kode peran hanya huruf kecil, angka, dan garis bawah (3–50 karakter, diawali huruf).',
                'is_unique'   => 'Kode peran sudah dipakai.',
            ],
        ];

        if (! $this->validate($rules, $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $db      = Database::connect();
        $granted = $this->grantablePermissions($this->postedCodes(), []);
        $now     = date('Y-m-d H:i:s');

        $db->transStart();

        try {
            $roleId = (int) (new RoleModel())->insert([
                'code'        => (string) $this->request->getPost('code'),
                'name'        => trim((string) $this->request->getPost('name')),
                'description' => trim((string) $this->request->getPost('description')) ?: null,
                'is_system'   => 0,
            ]);

            $this->writePermissions($roleId, $granted, $now);
            AuditLog::record('role.create', 'role', $roleId, [
                'kode'        => (string) $this->request->getPost('code'),
                'permissions' => $granted,
            ]);

            $db->transComplete();

            if (! $db->transStatus()) {
                throw new \RuntimeException('Transaksi gagal.');
            }
        } catch (Throwable $e) {
            log_message('error', 'Role create error: ' . $e->getMessage());

            return redirect()->back()->withInput()->with('error', 'Gagal membuat peran.');
        }

        return redirect()->to(site_url('panel/peran'))->with('success', 'Peran berhasil dibuat.');
    }

    public function edit(int $id)
    {
        helper(['url', 'form']);

        $role = (new RoleModel())->find($id);
        if (! $role) {
            throw PageNotFoundException::forPageNotFound('Peran tidak ditemukan.');
        }

        return view('panel/roles/form', $this->formData('edit', $role));
    }

    public function update(int $id)
    {
        helper(['url', 'form']);

        $model = new RoleModel();
        $role  = $model->find($id);
        if (! $role) {
            return redirect()->to(site_url('panel/peran'))->with('error', 'Peran tidak ditemukan.');
        }

        $rules = [
            'name'        => 'required|min_length[3]|max_length[100]',
            'description' => 'permit_empty|max_length[255]',
        ];
        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $db  = Database::connect();
        $now = date('Y-m-d H:i:s');

        $db->transStart();

        try {
            $model->update($id, [
                'name'        => trim((string) $this->request->getPost('name')),
                'description' => trim((string) $this->request->getPost('description')) ?: null,
            ]);

            $changes = [];
            if ($role['code'] !== 'admin') { // matriks peran admin tidak diubah
                $current = $this->currentCodes($id);
                $final   = $this->grantablePermissions($this->postedCodes(), $current);
                $added   = array_values(array_diff($final, $current));
                $removed = array_values(array_diff($current, $final));

                if ($added !== [] || $removed !== []) {
                    $this->writePermissions($id, $final, $now);
                    $changes = ['ditambah' => $added, 'dicabut' => $removed];
                }
            }

            if ((string) $role['name'] !== trim((string) $this->request->getPost('name'))) {
                $changes['nama'] = ['dari' => $role['name'], 'menjadi' => trim((string) $this->request->getPost('name'))];
            }

            if ($changes !== []) {
                AuditLog::record('role.update', 'role', $id, ['kode' => $role['code']] + $changes);
            }

            $db->transComplete();

            if (! $db->transStatus()) {
                throw new \RuntimeException('Transaksi gagal.');
            }
        } catch (Throwable $e) {
            log_message('error', 'Role update error: ' . $e->getMessage());

            return redirect()->back()->withInput()->with('error', 'Gagal menyimpan peran.');
        }

        return redirect()->to(site_url('panel/peran'))->with('success', 'Peran berhasil disimpan. Perubahan hak akses berlaku pada permintaan berikutnya.');
    }

    public function delete(int $id)
    {
        helper(['url']);

        $model = new RoleModel();
        $role  = $model->find($id);
        if (! $role) {
            return redirect()->to(site_url('panel/peran'))->with('error', 'Peran tidak ditemukan.');
        }

        if ((int) $role['is_system'] === 1) {
            return redirect()->to(site_url('panel/peran'))->with('error', 'Peran sistem tidak dapat dihapus.');
        }

        $users = (int) Database::connect()->table('user_roles')->where('role_id', $id)->countAllResults();
        if ($users > 0) {
            return redirect()->to(site_url('panel/peran'))
                ->with('error', "Peran masih dipakai {$users} akun. Lepaskan peran dari akun tersebut terlebih dahulu.");
        }

        $model->delete($id);
        AuditLog::record('role.delete', 'role', $id, ['kode' => $role['code'], 'nama' => $role['name']]);

        return redirect()->to(site_url('panel/peran'))->with('success', 'Peran dihapus.');
    }

    // ------------------------------------------------------------------

    /**
     * @return array<string,mixed>
     */
    private function formData(string $mode, ?array $role): array
    {
        $db = Database::connect();

        $permissions = $db->table('permissions')->orderBy('module', 'ASC')->orderBy('code', 'ASC')->get()->getResultArray();
        $byModule    = [];
        foreach ($permissions as $p) {
            $byModule[$p['module']][] = $p;
        }

        $checked = $role ? $this->currentCodes((int) $role['id']) : [];
        if ($role && $role['code'] === 'admin') {
            $checked = array_column($permissions, 'code'); // admin selalu memegang semua
        }

        return [
            'title'       => ($mode === 'edit' ? 'Atur Peran' : 'Tambah Peran') . ' — Tata Kelola',
            'pageHeading' => $mode === 'edit' ? 'Atur Peran & Hak Akses' : 'Tambah Peran',
            'activeMenu'  => 'roles',
            'mode'        => $mode,
            'role'        => $role,
            'byModule'    => $byModule,
            'checked'     => $checked,
            'isAdminRole' => $role && $role['code'] === 'admin',
            'actorIsAdmin' => in_array('admin', user_roles(), true),
        ];
    }

    /**
     * @return list<string>
     */
    private function postedCodes(): array
    {
        $posted = $this->request->getPost('permissions');

        return is_array($posted) ? array_values(array_unique(array_map('strval', $posted))) : [];
    }

    /**
     * @return list<string>
     */
    private function currentCodes(int $roleId): array
    {
        $rows = Database::connect()->table('role_permissions rp')
            ->select('p.code')
            ->join('permissions p', 'p.id = rp.permission_id')
            ->where('rp.role_id', $roleId)
            ->get()
            ->getResultArray();

        return array_column($rows, 'code');
    }

    /**
     * Permission yang boleh disimpan: hanya yang dikenal, dan (untuk non-admin) hanya yang
     * dimiliki pelaku sendiri. Permission yang tidak dimiliki pelaku dan sudah ada di peran
     * dipertahankan apa adanya.
     *
     * @param list<string> $posted
     * @param list<string> $current
     * @return list<string>
     */
    private function grantablePermissions(array $posted, array $current): array
    {
        $known  = array_column(Database::connect()->table('permissions')->select('code')->get()->getResultArray(), 'code');
        $posted = array_values(array_intersect($posted, $known));

        if (in_array('admin', user_roles(), true)) {
            return $posted;
        }

        $heldByActor = array_values(array_filter($posted, static fn ($c) => can($c)));
        $kept        = array_values(array_filter($current, static fn ($c) => ! can($c)));

        return array_values(array_unique(array_merge($heldByActor, $kept)));
    }

    /**
     * @param list<string> $codes
     */
    private function writePermissions(int $roleId, array $codes, string $now): void
    {
        $db = Database::connect();
        $db->table('role_permissions')->where('role_id', $roleId)->delete();

        if ($codes !== []) {
            $ids = $db->table('permissions')->select('id')->whereIn('code', $codes)->get()->getResultArray();
            foreach ($ids as $r) {
                $db->table('role_permissions')->insert(['role_id' => $roleId, 'permission_id' => (int) $r['id']]);
            }
        }

        // Memicu penyegaran hak akses pengguna (lihat SessionAccess::stamp)
        $db->table('roles')->where('id', $roleId)->update(['updated_at' => $now]);
    }
}
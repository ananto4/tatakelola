<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

/**
 * Seed instalasi pertama: akun administrator + setting awal dari wizard,
 * jenis cuti baku, dan unit/jabatan sistem minimal.
 *
 * Parameter diterima dari InstallerService::runMigrationsAndSeed($payload)
 * melalui Seeder::setParams(). Idempotent: aman dipanggil ulang saat
 * proses instalasi dilanjutkan setelah gagal di tengah.
 *
 * SENGAJA tidak membuat akun bawaan UserSeeder (admin/Admin@2026, sdm):
 * kredensial produksi hanya berasal dari form instalasi.
 */
class InstallSeeder extends Seeder
{
    /** @var array<string,mixed> Payload instalasi (diisi InstallerService). */
    public array $installParams = [];

    public function __construct(\Config\Database $config, ?\CodeIgniter\Database\BaseConnection $db = null, array $params = [])
    {
        parent::__construct($config, $db);
        $this->installParams = $params;
    }

    public function run()
    {
        $params = $this->installParams;

        $this->seedSysUnitAndPosition();
        $this->seedLeaveTypes();
        $this->seedAdmin($params);
        $this->seedInstitution($params);
    }

    private function seedSysUnitAndPosition(): void
    {
        $now = date('Y-m-d H:i:s');

        $unit = $this->db->table('work_units')->where('code', 'SATKER_UTAMA')->get()->getRowArray();
        if (! $unit) {
            $this->db->table('work_units')->insert([
                'parent_work_unit_id' => null,
                'code'                => 'SATKER_UTAMA',
                'name'                => 'Satuan Kerja Utama',
                'is_active'           => 1,
                'created_at'          => $now,
                'updated_at'          => $now,
            ]);
            $unitId = (int) $this->db->insertID();
        } else {
            $unitId = (int) $unit['id'];
        }

        $pos = $this->db->table('positions')->where('code', 'ADMIN_SYS')->get()->getRowArray();
        if (! $pos) {
            $this->db->table('positions')->insert([
                'parent_position_id'          => null,
                'work_unit_id'                => $unitId,
                'code'                        => 'ADMIN_SYS',
                'name'                        => 'Administrator Sistem',
                'echelon_level'               => null,
                'is_unit_head'                => 1,
                'is_delegated_leave_approver' => 0,
                'display_order'               => 1,
                'orgchart_template'           => null,
                'orgchart_tags'               => null,
                'is_active'                   => 1,
                'created_at'                  => $now,
                'updated_at'                  => $now,
            ]);
        }
    }

    private function seedLeaveTypes(): void
    {
        $this->call('LeaveTypeSeeder');
    }

    /** @param array<string,mixed> $p */
    private function seedAdmin(array $p): void
    {
        $now      = date('Y-m-d H:i:s');
        $username = trim((string) ($p['admin_username'] ?? 'admin'));
        $email    = trim((string) ($p['admin_email'] ?? ''));
        $name     = trim((string) ($p['admin_name'] ?? 'Administrator'));
        $nip      = trim((string) ($p['admin_nip'] ?? ''));
        $password = (string) ($p['admin_password'] ?? '');

        if ($username === '' || $password === '') {
            throw new \RuntimeException('Data administrator instalasi tidak lengkap.');
        }

        $pos = $this->db->table('positions')->where('code', 'ADMIN_SYS')->get()->getRowArray();
        if (! $pos) {
            throw new \RuntimeException('Jabatan sistem ADMIN_SYS belum tersedia.');
        }

        // Pegawai administrator (unik per username/NIP bila diisi).
        $empQuery = $this->db->table('employees')->where('system_role', 'admin');
        $empRow   = $empQuery->get()->getRowArray();
        if (! $empRow && $nip !== '') {
            $empRow = $this->db->table('employees')->where('nip', $nip)->get()->getRowArray();
        }

        if (! $empRow) {
            $this->db->table('employees')->insert([
                'nip'               => $nip !== '' ? $nip : 'ADMIN-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8)),
                'full_name'         => $name,
                'front_title'       => null,
                'back_title'        => null,
                'employment_type'   => 'PNS',
                'position_id'       => (int) $pos['id'],
                'rank_grade'        => null,
                'appointment_date'  => date('Y-m-d'),
                'contract_end_date' => null,
                'photo_path'        => null,
                'system_role'       => 'admin',
                'is_active'         => 1,
                'created_at'        => $now,
                'updated_at'        => $now,
            ]);
            $empId = (int) $this->db->insertID();
        } else {
            $empId = (int) $empRow['id'];
        }

        $userRow = $this->db->table('users')
            ->where('username', $username)
            ->orWhere('employee_id', $empId)
            ->get()
            ->getRowArray();

        if (! $userRow) {
            $this->db->table('users')->insert([
                'employee_id'           => $empId,
                'username'              => $username,
                'email'                 => $email !== '' ? $email : null,
                'password_hash'         => password_hash($password, PASSWORD_DEFAULT),
                'role'                  => 'admin',
                'is_active'             => 1,
                'must_change_password'  => 1,
                'failed_login_attempts' => 0,
                'locked_until'          => null,
                'last_login_at'         => null,
                'last_login_ip'         => null,
                'remember_token_hash'   => null,
                'created_at'            => $now,
                'updated_at'            => $now,
            ]);
            $userId = (int) $this->db->insertID();
        } else {
            $userId = (int) $userRow['id'];
        }

        $this->db->query(
            'INSERT IGNORE INTO user_roles (user_id, role_id, created_at) SELECT ?, id, ? FROM roles WHERE code = ?',
            [$userId, $now, 'admin']
        );
    }

    /** @param array<string,mixed> $p */
    private function seedInstitution(array $p): void
    {
        $now  = date('Y-m-d H:i:s');
        $inst = trim((string) ($p['institution_name'] ?? ''));
        if ($inst === '') {
            return;
        }

        $existing = $this->db->table('institution_settings')
            ->where('is_active', 1)
            ->orderBy('id', 'DESC')
            ->get()
            ->getRowArray();

        $row = [
            'institution_name' => $inst,
            'app_name'         => trim((string) ($p['app_name'] ?? '')) ?: 'Tata Kelola',
            'app_short_name'   => 'TK',
            'app_tagline'      => 'Sistem Manajemen Kepegawaian',
            'address'          => trim((string) ($p['address'] ?? '')) ?: null,
            'city'             => trim((string) ($p['city'] ?? '')) ?: null,
            'ppk_employee_id'  => null,
            'decree_number'    => null,
            'effective_from'   => date('Y-m-d'),
            'effective_to'     => null,
            'is_active'        => 1,
            'updated_at'       => $now,
        ];

        if (! $existing) {
            $row['created_at'] = $now;
            $this->db->table('institution_settings')->insert($row);
        } else {
            $this->db->table('institution_settings')
                ->where('id', (int) $existing['id'])
                ->update($row);
        }
    }
}

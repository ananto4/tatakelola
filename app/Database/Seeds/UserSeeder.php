<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class UserSeeder extends Seeder
{
    public function run()
    {
        $now = date('Y-m-d H:i:s');

        // 1. Pastikan unit kerja dasar tersedia
        $unitCode = 'SATKER_UTAMA';
        $unitRow  = $this->db->table('work_units')
            ->where('code', $unitCode)
            ->get()
            ->getRowArray();

        if (! $unitRow) {
            $this->db->table('work_units')->insert([
                'parent_work_unit_id' => null,
                'code'                => $unitCode,
                'name'                => 'Satuan Kerja Utama',
                'is_active'           => 1,
                'created_at'          => $now,
                'updated_at'          => $now,
            ]);
            $unitId = (int) $this->db->insertID();
        } else {
            $unitId = (int) $unitRow['id'];
        }

        // 2. Pastikan jabatan dasar tersedia
        $posCode = 'ADMIN_SYS';
        $posRow  = $this->db->table('positions')
            ->where('code', $posCode)
            ->get()
            ->getRowArray();

        if (! $posRow) {
            $this->db->table('positions')->insert([
                'parent_position_id'          => null,
                'work_unit_id'                => $unitId,
                'code'                        => $posCode,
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
            $posId = (int) $this->db->insertID();
        } else {
            $posId = (int) $posRow['id'];
        }

        // 3. Daftar akun awal (bisa disesuaikan NIP, nama, email, dan role)
        $seedAccounts = [
            [
                'nip'                  => '199001012020011001',
                'full_name'            => 'Administrator Tata Kelola',
                'front_title'          => null,
                'back_title'           => 'S.Kom.',
                'employment_type'      => 'PNS',
                'rank_grade'           => 'Penata Muda Tk. I / III/b',
                'appointment_date'     => '2020-01-01',
                'system_role'          => 'admin',
                'username'             => 'admin',
                'email'                => 'admin@example.go.id',
                'password'             => 'Admin@2026',
                'role'                 => 'admin',
                'must_change_password' => 1,
            ],
            [
                'nip'                  => '199105052021012002',
                'full_name'            => 'Verifikator Kepegawaian',
                'front_title'          => null,
                'back_title'           => 'S.AP.',
                'employment_type'      => 'PNS',
                'rank_grade'           => 'Penata Muda / III/a',
                'appointment_date'     => '2021-01-01',
                'system_role'          => 'hr_verifier',
                'username'             => 'sdm',
                'email'                => 'sdm@example.go.id',
                'password'             => 'Sdm@2026',
                'role'                 => 'hr_verifier',
                'must_change_password' => 1,
            ],
        ];

        foreach ($seedAccounts as $acc) {
            $empRow = $this->db->table('employees')
                ->where('nip', $acc['nip'])
                ->get()
                ->getRowArray();

            if (! $empRow) {
                $this->db->table('employees')->insert([
                    'nip'               => $acc['nip'],
                    'full_name'         => $acc['full_name'],
                    'front_title'       => $acc['front_title'],
                    'back_title'        => $acc['back_title'],
                    'employment_type'   => $acc['employment_type'],
                    'position_id'       => $posId,
                    'rank_grade'        => $acc['rank_grade'],
                    'appointment_date'  => $acc['appointment_date'],
                    'contract_end_date' => null,
                    'photo_path'        => null,
                    'system_role'       => $acc['system_role'],
                    'is_active'         => 1,
                    'created_at'        => $now,
                    'updated_at'        => $now,
                ]);
                $empId = (int) $this->db->insertID();
            } else {
                $empId = (int) $empRow['id'];
            }

            $userRow = $this->db->table('users')
                ->where('username', $acc['username'])
                ->orWhere('employee_id', $empId)
                ->get()
                ->getRowArray();

            if (! $userRow) {
                $this->db->table('users')->insert([
                    'employee_id'           => $empId,
                    'username'              => $acc['username'],
                    'email'                 => $acc['email'],
                    'password_hash'         => password_hash($acc['password'], PASSWORD_DEFAULT),
                    'role'                  => $acc['role'],
                    'is_active'             => 1,
                    'must_change_password'  => $acc['must_change_password'],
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

            // Pastikan role akun ada di tabel user_roles (multi-role)
            $this->db->query(
                'INSERT IGNORE INTO user_roles (user_id, role_id, created_at) SELECT ?, id, ? FROM roles WHERE code = ?',
                [$userId, $now, $acc['role']]
            );
        }
    }
}
<?php

namespace App\Database\Migrations;

use App\Libraries\PermissionSync;
use CodeIgniter\Database\Migration;

/**
 * RBAC: roles, permissions, role_permissions; user_roles beralih dari ENUM ke role_id.
 * Empat peran lama dipertahankan sebagai peran sistem. Permission bawaan diisi dari
 * Config\Permissions agar perilaku akses sama seperti sebelumnya.
 */
class CreateRolesAndPermissions extends Migration
{
    public function up()
    {
        $now = date('Y-m-d H:i:s');

        // ---- roles
        if (! $this->db->tableExists('roles')) {
            $this->forge->addField([
                'id'          => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
                'code'        => ['type' => 'VARCHAR', 'constraint' => 50],
                'name'        => ['type' => 'VARCHAR', 'constraint' => 100],
                'description' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'is_system'   => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
                'created_at'  => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at'  => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey('code', 'uq_roles_code');
            $this->forge->createTable('roles');
        }

        foreach ([
            ['employee', 'Pegawai', 'Pegawai biasa: mengajukan dan melihat cuti sendiri.'],
            ['hr_verifier', 'Verifikator SDM', 'Memverifikasi pengajuan, mengelola saldo, data pegawai, dan jenis cuti.'],
            ['approver', 'Pejabat Berwenang', 'Memutuskan pengajuan pada tahap akhir.'],
            ['admin', 'Administrator', 'Akses penuh ke seluruh fitur.'],
        ] as [$code, $name, $desc]) {
            $this->db->query(
                'INSERT IGNORE INTO roles (code, name, description, is_system, created_at, updated_at) VALUES (?, ?, ?, 1, ?, ?)',
                [$code, $name, $desc, $now, $now]
            );
        }

        // ---- permissions
        if (! $this->db->tableExists('permissions')) {
            $this->forge->addField([
                'id'          => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
                'code'        => ['type' => 'VARCHAR', 'constraint' => 100],
                'module'      => ['type' => 'VARCHAR', 'constraint' => 50],
                'description' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'created_at'  => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey('code', 'uq_permissions_code');
            $this->forge->createTable('permissions');
        }

        // ---- role_permissions
        if (! $this->db->tableExists('role_permissions')) {
            $this->forge->addField([
                'role_id'       => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
                'permission_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
            ]);
            $this->forge->addKey(['role_id', 'permission_id'], true);
            $this->forge->addForeignKey('role_id', 'roles', 'id', 'CASCADE', 'CASCADE', 'fk_rp_role');
            $this->forge->addForeignKey('permission_id', 'permissions', 'id', 'CASCADE', 'CASCADE', 'fk_rp_permission');
            $this->forge->createTable('role_permissions');
        }

        // ---- user_roles: kolom ENUM `role` → `role_id`
        if ($this->db->fieldExists('role', 'user_roles')) {
            if (! $this->db->fieldExists('role_id', 'user_roles')) {
                $this->db->query('ALTER TABLE user_roles ADD COLUMN role_id BIGINT(20) UNSIGNED NULL AFTER user_id');
            }

            $this->db->query('UPDATE user_roles ur JOIN roles r ON r.code = ur.role SET ur.role_id = r.id');
            $this->db->query('DELETE FROM user_roles WHERE role_id IS NULL');
            $this->db->query('ALTER TABLE user_roles MODIFY role_id BIGINT(20) UNSIGNED NOT NULL');

            // Unique baru lebih dulu (FK user_id butuh indeks), baru indeks lama dibuang
            $this->db->query('ALTER TABLE user_roles ADD UNIQUE KEY uq_user_roles_user_role (user_id, role_id)');
            $this->db->query('ALTER TABLE user_roles ADD CONSTRAINT fk_user_roles_role FOREIGN KEY (role_id) REFERENCES roles (id) ON DELETE CASCADE ON UPDATE CASCADE');

            foreach ($this->db->getIndexData('user_roles') as $idx) {
                if (in_array('role', (array) $idx->fields, true) && $idx->name !== 'PRIMARY') {
                    $this->db->query('ALTER TABLE user_roles DROP INDEX `' . $idx->name . '`');
                }
            }

            $this->db->query('ALTER TABLE user_roles DROP COLUMN role');
        }

        // ---- isi permission bawaan dari katalog
        (new PermissionSync())->sync();
    }

    public function down()
    {
        if ($this->db->fieldExists('role_id', 'user_roles') && ! $this->db->fieldExists('role', 'user_roles')) {
            $this->db->query("ALTER TABLE user_roles ADD COLUMN role ENUM('employee','hr_verifier','approver','admin') NULL AFTER user_id");
            $this->db->query('UPDATE user_roles ur JOIN roles r ON r.id = ur.role_id SET ur.role = r.code');
            $this->db->query('DELETE FROM user_roles WHERE role IS NULL');
            $this->db->query("ALTER TABLE user_roles MODIFY role ENUM('employee','hr_verifier','approver','admin') NOT NULL");
            $this->db->query('ALTER TABLE user_roles ADD UNIQUE KEY uq_user_roles_user_role_enum (user_id, role)');
            $this->db->query('ALTER TABLE user_roles DROP FOREIGN KEY fk_user_roles_role');
            $this->db->query('ALTER TABLE user_roles DROP INDEX uq_user_roles_user_role');
            $this->db->query('ALTER TABLE user_roles DROP COLUMN role_id');
        }

        $this->forge->dropTable('role_permissions', true);
        $this->forge->dropTable('permissions', true);
        $this->forge->dropTable('roles', true);
    }
}
<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Satu akun dapat memiliki beberapa role.
 * users.role tetap ada sebagai "role utama" (role tertinggi) agar kompatibel.
 */
class CreateUserRolesTable extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'constraint'     => 20,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'user_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
            ],
            'role' => [
                'type'       => 'ENUM',
                'constraint' => ['employee', 'hr_verifier', 'approver', 'admin'],
            ],
            'created_at' => [
                'type' => 'TIMESTAMP',
                'null' => true,
            ],
        ]);

        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['user_id', 'role']);
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE', 'fk_user_roles_user');
        $this->forge->createTable('user_roles');

        // Salin role tunggal yang sudah ada
        $this->db->query('INSERT IGNORE INTO user_roles (user_id, role, created_at) SELECT id, role, NOW() FROM users');
    }

    public function down()
    {
        $this->forge->dropTable('user_roles', true);
    }
}
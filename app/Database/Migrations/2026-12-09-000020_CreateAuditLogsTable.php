<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Jejak audit perubahan sensitif (peran, permission, hak akses pengguna).
 * Tanpa foreign key ke users agar riwayat tetap ada setelah akun dihapus.
 */
class CreateAuditLogsTable extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'            => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
            'actor_user_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'actor_name'    => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
            'action'        => ['type' => 'VARCHAR', 'constraint' => 60],
            'target_type'   => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'target_id'     => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'details'       => ['type' => 'TEXT', 'null' => true],
            'ip_address'    => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
            'created_at'    => ['type' => 'TIMESTAMP', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('created_at');
        $this->forge->addKey('action');
        $this->forge->createTable('audit_logs', true);
    }

    public function down()
    {
        $this->forge->dropTable('audit_logs', true);
    }
}
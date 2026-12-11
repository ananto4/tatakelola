<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreatePermitVerificationLogsTable extends Migration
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
            'leave_permit_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'null'       => true,
                'comment'    => 'NULL jika token tidak ditemukan',
            ],
            'queried_token' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
            ],
            'verified_at' => [
                'type' => 'TIMESTAMP',
            ],
            'ip_address' => [
                'type'       => 'VARCHAR',
                'constraint' => 45,
                'null'       => true,
            ],
            'user_agent' => [
                'type' => 'TEXT',
                'null'       => true,
            ],
            'verification_result' => [
                'type'       => 'ENUM',
                'constraint' => ['VALID', 'REVOKED', 'NOT_FOUND'],
            ],
            'created_at' => [
                'type' => 'TIMESTAMP',
                'null' => true,
            ],
        ]);

        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('leave_permit_id', 'leave_permits', 'id', 'CASCADE', 'SET NULL', 'fk_verification_logs_permit');
        $this->forge->createTable('permit_verification_logs');
    }

    public function down()
    {
        $this->forge->dropTable('permit_verification_logs', true);
    }
}
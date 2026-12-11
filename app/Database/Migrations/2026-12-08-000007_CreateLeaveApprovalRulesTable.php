<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateLeaveApprovalRulesTable extends Migration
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
            'leave_type_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'null'       => true,
                'comment'    => 'NULL berarti berlaku untuk semua jenis cuti',
            ],
            'employment_type' => [
                'type'       => 'ENUM',
                'constraint' => ['PNS', 'PPPK', 'ALL'],
                'default'    => 'ALL',
            ],
            'is_abroad' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 0,
                'comment'    => 'TRUE jika pelaksanaan cuti di luar negeri (wajib ke PPK)',
            ],
            'min_days' => [
                'type'       => 'INT',
                'constraint' => 10,
                'unsigned'   => true,
                'default'    => 0,
            ],
            'max_days' => [
                'type'       => 'INT',
                'constraint' => 10,
                'unsigned'   => true,
                'null'       => true,
                'comment'    => 'NULL berarti tanpa batas atas hari',
            ],
            'approver_target' => [
                'type'       => 'ENUM',
                'constraint' => ['PPK', 'WORK_UNIT_HEAD', 'DELEGATED_APPROVER', 'DIRECT_SUPERVISOR', 'SPECIFIC_POSITION'],
            ],
            'specific_position_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'null'       => true,
                'comment'    => 'Diisi jika approver_target = SPECIFIC_POSITION',
            ],
            'priority' => [
                'type'       => 'INT',
                'constraint' => 10,
                'unsigned'   => true,
                'default'    => 100,
                'comment'    => 'Angka lebih kecil dievaluasi lebih dulu',
            ],
            'is_active' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 1,
            ],
            'created_at' => [
                'type' => 'TIMESTAMP',
                'null' => true,
            ],
            'updated_at' => [
                'type' => 'TIMESTAMP',
                'null' => true,
            ],
        ]);

        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('leave_type_id', 'leave_types', 'id', 'CASCADE', 'CASCADE', 'fk_approval_rules_leave_type');
        $this->forge->addForeignKey('specific_position_id', 'positions', 'id', 'CASCADE', 'SET NULL', 'fk_approval_rules_position');
        $this->forge->createTable('leave_approval_rules');
    }

    public function down()
    {
        $this->forge->dropTable('leave_approval_rules', true);
    }
}
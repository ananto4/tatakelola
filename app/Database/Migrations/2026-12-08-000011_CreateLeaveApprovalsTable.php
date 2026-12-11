<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateLeaveApprovalsTable extends Migration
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
            'leave_request_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
            ],
            'actor_employee_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'comment'    => 'Pegawai yang memproses tahapan ini',
            ],
            'stage' => [
                'type'       => 'ENUM',
                'constraint' => ['SUPERVISOR', 'HR_VERIFIER', 'FINAL_APPROVER'],
            ],
            'decision' => [
                'type'       => 'ENUM',
                'constraint' => ['APPROVED', 'REVISION_NEEDED', 'POSTPONED', 'REJECTED'],
            ],
            'notes' => [
                'type'    => 'TEXT',
                'null'    => true,
                'comment' => 'Catatan pertimbangan atasan/SDM/PyB',
            ],
            'acted_at' => [
                'type' => 'TIMESTAMP',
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
        $this->forge->addForeignKey('leave_request_id', 'leave_requests', 'id', 'CASCADE', 'CASCADE', 'fk_leave_approvals_request');
        $this->forge->addForeignKey('actor_employee_id', 'employees', 'id', 'CASCADE', 'RESTRICT', 'fk_leave_approvals_actor');
        $this->forge->createTable('leave_approvals');
    }

    public function down()
    {
        $this->forge->dropTable('leave_approvals', true);
    }
}
<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Pembatalan / pemendekan cuti yang sudah disetujui.
 * Satu baris = satu permohonan; data pengajuan asli tidak ditimpa tanpa jejak.
 */
class CreateLeaveAdjustmentsTable extends Migration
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
            'employee_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'comment'    => 'Pemohon (pemilik cuti)',
            ],
            'type' => [
                'type'       => 'ENUM',
                'constraint' => ['cancel', 'shorten'],
            ],
            'original_end_date' => [
                'type' => 'DATE',
            ],
            'actual_end_date' => [
                'type'    => 'DATE',
                'null'    => true,
                'comment' => 'Hari terakhir cuti yang benar-benar dijalankan (khusus shorten)',
            ],
            'original_days' => [
                'type'       => 'SMALLINT',
                'constraint' => 5,
                'unsigned'   => true,
            ],
            'used_days' => [
                'type'       => 'SMALLINT',
                'constraint' => 5,
                'unsigned'   => true,
                'default'    => 0,
            ],
            'refund_days' => [
                'type'       => 'SMALLINT',
                'constraint' => 5,
                'unsigned'   => true,
                'default'    => 0,
                'comment'    => 'original_days - used_days',
            ],
            'reason' => [
                'type' => 'TEXT',
            ],
            'status' => [
                'type'       => 'ENUM',
                'constraint' => ['pending', 'approved', 'rejected'],
                'default'    => 'pending',
            ],
            'decided_by_employee_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'null'       => true,
            ],
            'decision_notes' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'decided_at' => [
                'type' => 'TIMESTAMP',
                'null' => true,
            ],
            'refunded_two_years_ago' => [
                'type' => 'TINYINT', 'constraint' => 3, 'unsigned' => true, 'default' => 0,
            ],
            'refunded_previous_year' => [
                'type' => 'TINYINT', 'constraint' => 3, 'unsigned' => true, 'default' => 0,
            ],
            'refunded_current_year' => [
                'type' => 'TINYINT', 'constraint' => 3, 'unsigned' => true, 'default' => 0,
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
        $this->forge->addKey(['leave_request_id', 'status']);
        $this->forge->addForeignKey('leave_request_id', 'leave_requests', 'id', 'CASCADE', 'CASCADE', 'fk_leave_adj_request');
        $this->forge->addForeignKey('employee_id', 'employees', 'id', 'CASCADE', 'RESTRICT', 'fk_leave_adj_employee');
        $this->forge->addForeignKey('decided_by_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_leave_adj_decider');
        $this->forge->createTable('leave_adjustments');
    }

    public function down()
    {
        $this->forge->dropTable('leave_adjustments', true);
    }
}
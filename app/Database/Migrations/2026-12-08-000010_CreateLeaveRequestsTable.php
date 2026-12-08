<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateLeaveRequestsTable extends Migration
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
            'request_number' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'unique'     => true,
                'comment'    => 'Nomor registrasi pengajuan',
            ],
            'employee_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'comment'    => 'Pemohon cuti',
            ],
            'leave_type_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
            ],
            'start_date' => [
                'type' => 'DATE',
            ],
            'end_date' => [
                'type' => 'DATE',
            ],
            'working_days_count' => [
                'type'       => 'SMALLINT',
                'constraint' => 5,
                'unsigned'   => true,
                'comment'    => 'Durasi hari kerja efektif (exclude weekend & holidays)',
            ],
            'is_abroad' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 0,
            ],
            'destination_address' => [
                'type' => 'TEXT',
            ],
            'emergency_contact' => [
                'type'       => 'VARCHAR',
                'constraint' => 50,
            ],
            'reason' => [
                'type' => 'TEXT',
            ],
            'snapshot_applicant_position_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'null'       => true,
            ],
            'snapshot_supervisor_employee_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'null'       => true,
                'comment'    => 'Pejabat atasan langsung dari positions.parent_position_id',
            ],
            'snapshot_approver_employee_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'comment'    => 'Pejabat Berwenang (PyB) final hasil rule resolver + Plt/Plh',
            ],
            'deducted_two_years_ago' => [
                'type'       => 'TINYINT',
                'constraint' => 3,
                'unsigned'   => true,
                'default'    => 0,
            ],
            'deducted_previous_year' => [
                'type'       => 'TINYINT',
                'constraint' => 3,
                'unsigned'   => true,
                'default'    => 0,
            ],
            'deducted_current_year' => [
                'type'       => 'TINYINT',
                'constraint' => 3,
                'unsigned'   => true,
                'default'    => 0,
            ],
            'status' => [
                'type'       => 'ENUM',
                'constraint' => [
                    'draft',
                    'pending_supervisor',
                    'revision_needed',
                    'postponed',
                    'pending_hr',
                    'pending_approver',
                    'approved',
                    'rejected',
                    'cancelled',
                ],
                'default' => 'draft',
            ],
            'submitted_at' => [
                'type' => 'TIMESTAMP',
                'null' => true,
            ],
            'completed_at' => [
                'type' => 'TIMESTAMP',
                'null' => true,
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
        $this->forge->addForeignKey('employee_id', 'employees', 'id', 'CASCADE', 'RESTRICT', 'fk_leave_requests_employee');
        $this->forge->addForeignKey('leave_type_id', 'leave_types', 'id', 'CASCADE', 'RESTRICT', 'fk_leave_requests_leave_type');
        $this->forge->addForeignKey('snapshot_applicant_position_id', 'positions', 'id', 'CASCADE', 'SET NULL', 'fk_leave_requests_app_pos');
        $this->forge->addForeignKey('snapshot_supervisor_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_leave_requests_supervisor');
        $this->forge->addForeignKey('snapshot_approver_employee_id', 'employees', 'id', 'CASCADE', 'RESTRICT', 'fk_leave_requests_approver');
        $this->forge->createTable('leave_requests');
    }

    public function down()
    {
        $this->forge->dropTable('leave_requests', true);
    }
}
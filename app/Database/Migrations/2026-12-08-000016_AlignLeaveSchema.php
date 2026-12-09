<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Menyelaraskan skema dengan kolom yang dipakai Controller/View.
 * Idempoten: kolom yang sudah ada dilewati.
 */
class AlignLeaveSchema extends Migration
{
    public function up()
    {
        // leave_types
        $this->addIfMissing('leave_types', [
            'description' => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true, 'after' => 'name'],
            'counts_working_days' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1, 'after' => 'deducts_annual_quota'],
        ]);

        // leave_requests
        $this->addIfMissing('leave_requests', [
            'leave_year'                   => ['type' => 'SMALLINT', 'constraint' => 5, 'unsigned' => true, 'null' => true, 'after' => 'leave_type_id'],
            'leave_address'                => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
            'phone_number'                 => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
            'snapshot_position_name'       => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'snapshot_work_unit_name'      => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'snapshot_rank_grade'          => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'snapshot_supervisor_name'     => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'snapshot_supervisor_nip'      => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
            'snapshot_approver_name'       => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'snapshot_approver_nip'        => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
            'snapshot_approver_role_label' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
        ]);

        // Isi leave_year untuk data lama
        $this->db->query('UPDATE leave_requests SET leave_year = YEAR(start_date) WHERE leave_year IS NULL');

        // Pejabat berwenang boleh kosong saat draft
        $this->db->query('ALTER TABLE leave_requests MODIFY snapshot_approver_employee_id BIGINT(20) UNSIGNED NULL');
    }

    public function down()
    {
        foreach (['description', 'counts_working_days'] as $c) {
            if ($this->db->fieldExists($c, 'leave_types')) {
                $this->forge->dropColumn('leave_types', $c);
            }
        }
        foreach ([
            'leave_year', 'leave_address', 'phone_number', 'snapshot_position_name',
            'snapshot_work_unit_name', 'snapshot_rank_grade', 'snapshot_supervisor_name',
            'snapshot_supervisor_nip', 'snapshot_approver_name', 'snapshot_approver_nip',
            'snapshot_approver_role_label',
        ] as $c) {
            if ($this->db->fieldExists($c, 'leave_requests')) {
                $this->forge->dropColumn('leave_requests', $c);
            }
        }
    }

    private function addIfMissing(string $table, array $fields): void
    {
        $toAdd = [];
        foreach ($fields as $name => $def) {
            if (! $this->db->fieldExists($name, $table)) {
                $toAdd[$name] = $def;
            }
        }
        if ($toAdd !== []) {
            $this->forge->addColumn($table, $toAdd);
        }
    }
}
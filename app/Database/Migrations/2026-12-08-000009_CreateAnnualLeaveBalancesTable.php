<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateAnnualLeaveBalancesTable extends Migration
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
            'employee_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
            ],
            'leave_year' => [
                'type'       => 'YEAR',
                'constraint' => 4,
                'comment'    => 'Tahun berjalan (N)',
            ],
            'current_year_quota' => [
                'type'       => 'TINYINT',
                'constraint' => 3,
                'unsigned'   => true,
                'default'    => 12,
                'comment'    => 'Kuota cuti tahun berjalan (N)',
            ],
            'previous_year_remaining' => [
                'type'       => 'TINYINT',
                'constraint' => 3,
                'unsigned'   => true,
                'default'    => 0,
                'comment'    => 'Sisa tahun lalu (N-1): maks 6 hari (normal) atau 12 hari (ditangguhkan)',
            ],
            'two_years_ago_remaining' => [
                'type'       => 'TINYINT',
                'constraint' => 3,
                'unsigned'   => true,
                'default'    => 0,
                'comment'    => 'Sisa 2 tahun lalu (N-2): hanya terisi jika ditangguhkan',
            ],
            'is_prev_year_postponed' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 0,
                'comment'    => 'TRUE jika sisa N-1 berasal dari penangguhan dinas',
            ],
            'is_two_years_ago_postponed' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 0,
                'comment'    => 'TRUE jika sisa N-2 berasal dari penangguhan dinas berlanjut',
            ],
            'used_current_year' => [
                'type'       => 'TINYINT',
                'constraint' => 3,
                'unsigned'   => true,
                'default'    => 0,
            ],
            'used_previous_year' => [
                'type'       => 'TINYINT',
                'constraint' => 3,
                'unsigned'   => true,
                'default'    => 0,
            ],
            'used_two_years_ago' => [
                'type'       => 'TINYINT',
                'constraint' => 3,
                'unsigned'   => true,
                'default'    => 0,
            ],
            'max_annual_usage_cap' => [
                'type'       => 'TINYINT',
                'constraint' => 3,
                'unsigned'   => true,
                'default'    => 24,
                'comment'    => 'Plafon maksimal cuti tahunan yang boleh diambil dalam 1 tahun (24 hari)',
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
        $this->forge->addUniqueKey(['employee_id', 'leave_year'], 'uq_employee_leave_year');
        $this->forge->addForeignKey('employee_id', 'employees', 'id', 'CASCADE', 'CASCADE', 'fk_balances_employee');
        $this->forge->createTable('annual_leave_balances');
    }

    public function down()
    {
        $this->forge->dropTable('annual_leave_balances', true);
    }
}
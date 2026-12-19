<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Menghubungkan kolom pelaku (created_by, approved_by, changed_by) ke employees.id.
 * Pelaku diambil dari session('employee_id'), konsisten dengan EmployeeController.
 */
class AddActorForeignKeysToAnjabAbkTables extends Migration
{
    /** @var list<array{0:string,1:string,2:string}> tabel, kolom, nama FK */
    private array $foreignKeys = [
        ['job_analyses', 'created_by', 'fk_job_analyses_created_by'],
        ['job_analyses', 'approved_by', 'fk_job_analyses_approved_by'],
        ['workload_periods', 'created_by', 'fk_workload_periods_created_by'],
        ['workload_periods', 'approved_by', 'fk_workload_periods_approved_by'],
        ['status_histories', 'changed_by', 'fk_status_histories_changed_by'],
    ];

    public function up()
    {
        $prefix = $this->db->DBPrefix;

        foreach ($this->foreignKeys as [$table, $column, $name]) {
            $this->db->query(
                "ALTER TABLE `{$prefix}{$table}` ADD CONSTRAINT `{$name}` "
                . "FOREIGN KEY (`{$column}`) REFERENCES `{$prefix}employees` (`id`) "
                . 'ON UPDATE CASCADE ON DELETE SET NULL'
            );
        }
    }

    public function down()
    {
        $prefix = $this->db->DBPrefix;

        foreach ($this->foreignKeys as [$table, $column, $name]) {
            $this->db->query("ALTER TABLE `{$prefix}{$table}` DROP FOREIGN KEY `{$name}`");
        }
    }
}

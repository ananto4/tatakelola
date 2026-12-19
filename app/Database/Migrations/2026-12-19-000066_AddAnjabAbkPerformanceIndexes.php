<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Menambahkan index yang dibutuhkan untuk query filter & lookup
 * di modul Analisis Jabatan (Anjab) dan Analisis Beban Kerja (ABK).
 */
class AddAnjabAbkPerformanceIndexes extends Migration
{
    private array $indexes = [
        ['job_analyses', 'status', 'idx_job_analyses_status'],
        ['workload_positions', 'job_analysis_id', 'idx_wl_positions_analysis'],
        ['workload_details', 'job_analysis_task_id', 'idx_wl_details_task'],
    ];

    public function up()
    {
        $prefix = $this->db->DBPrefix;

        foreach ($this->indexes as [$table, $column, $name]) {
            $tableName = $prefix . $table;
            
            // Cek apakah index sudah ada (escape manual karena information_schema)
            $escapedTable = $this->db->escape($tableName, true);
            $escapedName  = $this->db->escape($name, true);
            
            $checkSql = "SELECT COUNT(*) AS cnt FROM information_schema.STATISTICS "
                . "WHERE TABLE_SCHEMA = DATABASE() "
                . "AND TABLE_NAME = {$escapedTable} "
                . "AND INDEX_NAME = {$escapedName}";
            
            $result = $this->db->query($checkSql)->getRowArray();

            if ((int) ($result['cnt'] ?? 0) === 0) {
                $this->db->query(
                    "CREATE INDEX `{$name}` ON `{$tableName}` (`{$column}`)"
                );
            }
        }
    }

    public function down()
    {
        $prefix = $this->db->DBPrefix;

        foreach ($this->indexes as [$table, $column, $name]) {
            $this->db->query("DROP INDEX `{$name}` ON `{$prefix}{$table}`");
        }
    }
}

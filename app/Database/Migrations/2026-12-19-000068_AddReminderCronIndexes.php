<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Index pendukung tick scheduler modul Pengingat + deteksi cron.
 *
 * Dispatch berjalan tiap menit dari cron; filter jadwal/message aktif
 * dan jendela tanggal harus pakai index agar tick tidak full-scan.
 */
class AddReminderCronIndexes extends Migration
{
    private array $indexes = [
        ['reminder_schedules', ['is_active'], 'idx_reminder_schedules_active'],
        ['reminder_schedules', ['start_date'], 'idx_reminder_schedules_start'],
        ['reminder_schedules', ['end_date'], 'idx_reminder_schedules_end'],
        ['reminder_schedules', ['repeat_type'], 'idx_reminder_schedules_repeat'],
        ['reminder_messages', ['schedule_id', 'sequence'], 'idx_reminder_messages_schedule_seq'],
        ['reminder_messages', ['is_active'], 'idx_reminder_messages_active'],
        ['reminder_send_logs', ['due_key'], 'idx_reminder_send_logs_due_key'],
        ['command_heartbeats', ['last_run_at'], 'idx_command_heartbeats_last_run'],
    ];

    public function up()
    {
        $prefix = $this->db->DBPrefix;

        foreach ($this->indexes as [$table, $columns, $name]) {
            $tableName = $prefix . $table;
            $escapedTable = $this->db->escape($tableName, true);
            $escapedName  = $this->db->escape($name, true);

            $checkSql = 'SELECT COUNT(*) AS cnt FROM information_schema.STATISTICS '
                . 'WHERE TABLE_SCHEMA = DATABASE() '
                . "AND TABLE_NAME = {$escapedTable} "
                . "AND INDEX_NAME = {$escapedName}";

            $result = $this->db->query($checkSql)->getRowArray();

            if ((int) ($result['cnt'] ?? 0) === 0) {
                $columnsSql = implode(', ', array_map(
                    static fn (string $column): string => "`{$column}`",
                    $columns
                ));
                $this->db->query("CREATE INDEX `{$name}` ON `{$tableName}` ({$columnsSql})");
            }
        }
    }

    public function down()
    {
        $prefix = $this->db->DBPrefix;

        foreach ($this->indexes as [$table, $columns, $name]) {
            $this->db->query("DROP INDEX `{$name}` ON `{$prefix}{$table}`");
        }
    }
}

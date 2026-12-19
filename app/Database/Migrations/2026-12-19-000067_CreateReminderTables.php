<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Modul Pengingat Notifikasi Custom FCM Terjadwal.
 *
 * - reminder_schedules: header jadwal sasaran/jendela/status
 * - reminder_messages: child notifikasi custom per jadwal dengan urutan,
 *   pesan, target, dan override pengulangan sendiri
 * - reminder_send_logs: satu baris per slot due agar dispatch idempoten
 *   walaupun cron tumpang tindih
 * - command_heartbeats: deteksi cron set/berjalan lewat heartbeat tiap
 *   tick command scheduler
 */
class CreateReminderTables extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('reminder_schedules')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'name' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                ],
                'audience_type' => [
                    'type'       => 'ENUM',
                    'constraint' => ['all_pegawai', 'selected_pegawai'],
                    'default'    => 'all_pegawai',
                ],
                'audience_ids' => [
                    'type' => 'JSON',
                    'null' => true,
                ],
                'start_date' => [
                    'type' => 'DATE',
                    'null' => true,
                ],
                'end_date' => [
                    'type' => 'DATE',
                    'null' => true,
                ],
                'repeat_type' => [
                    'type'       => 'ENUM',
                    'constraint' => ['none', 'daily', 'weekly', 'monthly', 'custom_dates'],
                    'default'    => 'none',
                ],
                'week_days' => [
                    'type' => 'JSON',
                    'null' => true,
                ],
                'month_days' => [
                    'type' => 'JSON',
                    'null' => true,
                ],
                'specific_dates' => [
                    'type' => 'JSON',
                    'null' => true,
                ],
                'is_active' => [
                    'type'       => 'TINYINT',
                    'constraint' => 1,
                    'default'    => 1,
                ],
                'created_by' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                ],
                'updated_by' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                ],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->createTable('reminder_schedules', true);
        }

        if (! $this->db->tableExists('reminder_messages')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'schedule_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                ],
                'sequence' => [
                    'type'       => 'INT',
                    'constraint' => 10,
                    'unsigned'   => true,
                    'default'    => 0,
                ],
                'title' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 150,
                ],
                'body' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 500,
                    'null'       => true,
                ],
                'target_type' => [
                    'type'       => 'ENUM',
                    'constraint' => ['link', 'module'],
                    'default'    => 'link',
                ],
                'target_value' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 500,
                    'null'       => true,
                ],
                'week_days' => [
                    'type' => 'JSON',
                    'null' => true,
                ],
                'month_days' => [
                    'type' => 'JSON',
                    'null' => true,
                ],
                'specific_dates' => [
                    'type' => 'JSON',
                    'null' => true,
                ],
                'times' => [
                    'type' => 'JSON',
                    'null' => true,
                ],
                'is_active' => [
                    'type'       => 'TINYINT',
                    'constraint' => 1,
                    'default'    => 1,
                ],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey('schedule_id', false, false, 'idx_reminder_messages_schedule');
            $this->forge->addForeignKey('schedule_id', 'reminder_schedules', 'id', 'CASCADE', 'CASCADE', 'fk_reminder_messages_schedule');
            $this->forge->createTable('reminder_messages', true);
        }

        if (! $this->db->tableExists('reminder_send_logs')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'schedule_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                ],
                'message_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                ],
                'due_key' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 100,
                ],
                'fired_at' => [
                    'type' => 'TIMESTAMP',
                    'null' => true,
                ],
                'recipient_count' => [
                    'type'       => 'INT',
                    'constraint' => 10,
                    'unsigned'   => true,
                    'default'    => 0,
                ],
                'sent_count' => [
                    'type'       => 'INT',
                    'constraint' => 10,
                    'unsigned'   => true,
                    'default'    => 0,
                ],
                'status' => [
                    'type'       => 'ENUM',
                    'constraint' => ['sent', 'partial', 'failed', 'skipped'],
                    'default'    => 'sent',
                ],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey(['schedule_id', 'message_id', 'due_key'], 'uq_reminder_send_logs_slot');
            $this->forge->addForeignKey('schedule_id', 'reminder_schedules', 'id', 'CASCADE', 'CASCADE', 'fk_reminder_send_logs_schedule');
            $this->forge->addForeignKey('message_id', 'reminder_messages', 'id', 'CASCADE', 'CASCADE', 'fk_reminder_send_logs_message');
            $this->forge->createTable('reminder_send_logs', true);
        }

        if (! $this->db->tableExists('command_heartbeats')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'command' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 100,
                ],
                'expected_interval_seconds' => [
                    'type'       => 'INT',
                    'constraint' => 10,
                    'unsigned'   => true,
                    'default'    => 60,
                ],
                'last_run_at' => [
                    'type' => 'TIMESTAMP',
                    'null' => true,
                ],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey('command', 'uq_command_heartbeats_command');
            $this->forge->createTable('command_heartbeats', true);
        }
    }

    public function down()
    {
        $this->forge->dropTable('command_heartbeats', true);
        $this->forge->dropTable('reminder_send_logs', true);
        $this->forge->dropTable('reminder_messages', true);
        $this->forge->dropTable('reminder_schedules', true);
    }
}

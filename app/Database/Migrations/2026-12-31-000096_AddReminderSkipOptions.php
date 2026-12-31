<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Opsi lewati pengiriman pengingat (semua opsional, default nonaktif):
 *  - reminder_schedules.skip_holidays : jangan kiriim bila tanggal jatuh pada
 *    hari libur (tabel holidays, termasuk cuti bersama).
 *  - reminder_schedules.skip_leave    : jangan kirim ke pegawai yang sedang
 *    cuti disetujui (leave_requests approved) pada tanggal tersebut.
 *  - reminder_schedules.skip_travel   : jangan kirim ke pegawai yang sedang
 *    dinas luar (peserta Surat Tugas travel_orders/travel_participants yang
 *    masa tugasnya mencakup tanggal tersebut).
 *
 * Log kirim ditambah skip_reason ('holiday') dan skipped_count (jumlah
 * penerima yang dilewati karena cuti/dinas luar) agar pengecualian terlihat
 * di riwayat Log Kirim.
 */
class AddReminderSkipOptions extends Migration
{
    public function up(): void
    {
        if ($this->db->tableExists('reminder_schedules')) {
            $fields = [];
            foreach (['skip_holidays', 'skip_leave', 'skip_travel'] as $col) {
                if (! $this->db->fieldExists($col, 'reminder_schedules')) {
                    $fields[$col] = [
                        'type'       => 'TINYINT',
                        'constraint' => 1,
                        'default'    => 0,
                    ];
                }
            }
            if ($fields !== []) {
                $this->forge->addColumn('reminder_schedules', $fields);
            }
        }

        if ($this->db->tableExists('reminder_send_logs')) {
            $fields = [];
            if (! $this->db->fieldExists('skip_reason', 'reminder_send_logs')) {
                $fields['skip_reason'] = [
                    'type'       => 'VARCHAR',
                    'constraint' => 50,
                    'null'       => true,
                    'comment'    => 'holiday = seluruh penerima dilewati karena hari libur',
                ];
            }
            if (! $this->db->fieldExists('skipped_count', 'reminder_send_logs')) {
                $fields['skipped_count'] = [
                    'type'       => 'INT',
                    'constraint' => 10,
                    'unsigned'   => true,
                    'default'    => 0,
                    'comment'    => 'Jumlah penerima dilewati karena cuti / dinas luar',
                ];
            }
            if ($fields !== []) {
                $this->forge->addColumn('reminder_send_logs', $fields);
            }
        }
    }

    public function down(): void
    {
        foreach (['skip_holidays', 'skip_leave', 'skip_travel'] as $col) {
            if ($this->db->tableExists('reminder_schedules') && $this->db->fieldExists($col, 'reminder_schedules')) {
                $this->forge->dropColumn('reminder_schedules', $col);
            }
        }
        foreach (['skip_reason', 'skipped_count'] as $col) {
            if ($this->db->tableExists('reminder_send_logs') && $this->db->fieldExists($col, 'reminder_send_logs')) {
                $this->forge->dropColumn('reminder_send_logs', $col);
            }
        }
    }
}

<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateAttendanceSessionsTable extends Migration
{
    public function up()
    {
        if ($this->db->tableExists('attendance_sessions')) {
            return;
        }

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
            'session_date' => [
                'type' => 'DATE',
            ],
            'open_at' => [
                'type' => 'DATETIME',
            ],
            'close_at' => [
                'type' => 'DATETIME',
            ],
            // Hanya hash yang disimpan di DB; token asli hanya ditampilkan di layar PJ.
            'qr_token_hash' => [
                'type'       => 'CHAR',
                'constraint' => 64,
                'null'       => true,
            ],
            'qr_token_expires_at' => [
                'type' => 'DATETIME',
                'null' => true,
                'comment' => 'Untuk mode rotating: batas token saat ini (60 detik)',
            ],
            'status' => [
                'type'       => 'ENUM',
                'constraint' => ['draft', 'open', 'closed'],
                'default'    => 'draft',
            ],
            'opened_by' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'null'       => true,
            ],
            'closed_at' => [
                'type' => 'DATETIME',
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
        $this->forge->addUniqueKey(['schedule_id', 'session_date'], 'uq_att_session_sched_date');
        $this->forge->addKey(['session_date', 'status'], false, false, 'idx_att_session_date_status');
        $this->forge->addForeignKey('schedule_id', 'attendance_schedules', 'id', 'CASCADE', 'CASCADE', 'fk_att_session_schedule');
        $this->forge->createTable('attendance_sessions');
    }

    public function down()
    {
        $this->forge->dropTable('attendance_sessions', true);
    }
}

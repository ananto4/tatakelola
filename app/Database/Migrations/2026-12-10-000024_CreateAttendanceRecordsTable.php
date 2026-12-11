<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateAttendanceRecordsTable extends Migration
{
    public function up()
    {
        if ($this->db->tableExists('attendance_records')) {
            return;
        }

        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'constraint'     => 20,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'session_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
            ],
            'employee_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
            ],
            'checkin_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'checkout_at' => [
                'type' => 'DATETIME',
                'null' => true,
                'comment' => 'Hanya untuk jenis masuk_keluar',
            ],
            'checkin_method' => [
                'type'       => 'ENUM',
                'constraint' => ['qr', 'geo', 'both', 'manual'],
                'null'       => true,
            ],
            'checkout_method' => [
                'type'       => 'ENUM',
                'constraint' => ['qr', 'geo', 'both', 'manual'],
                'null'       => true,
            ],
            'checkin_lat' => [
                'type'       => 'DECIMAL',
                'constraint' => '10,7',
                'null'       => true,
            ],
            'checkin_lng' => [
                'type'       => 'DECIMAL',
                'constraint' => '10,7',
                'null'       => true,
            ],
            'checkout_lat' => [
                'type'       => 'DECIMAL',
                'constraint' => '10,7',
                'null'       => true,
            ],
            'checkout_lng' => [
                'type'       => 'DECIMAL',
                'constraint' => '10,7',
                'null'       => true,
            ],
            'checkin_distance_m' => [
                'type'       => 'INT',
                'constraint' => 7,
                'unsigned'   => true,
                'null'       => true,
                'comment' => 'Jarak check-in dari titik lokasi (meter)',
            ],
            'checkout_distance_m' => [
                'type'       => 'INT',
                'constraint' => 7,
                'unsigned'   => true,
                'null'       => true,
            ],
            'checkin_accuracy_m' => [
                'type'       => 'INT',
                'constraint' => 7,
                'unsigned'   => true,
                'null'       => true,
            ],
            'checkout_accuracy_m' => [
                'type'       => 'INT',
                'constraint' => 7,
                'unsigned'   => true,
                'null'       => true,
            ],
            'checkin_ip' => [
                'type'       => 'VARCHAR',
                'constraint' => 45,
                'null'       => true,
            ],
            'checkout_ip' => [
                'type'       => 'VARCHAR',
                'constraint' => 45,
                'null'       => true,
            ],
            // present tepat waktu; late melampaui toleransi; early_checkout pulang awal.
            'status' => [
                'type'       => 'ENUM',
                'constraint' => ['present', 'late', 'early_checkout', 'late_early'],
                'default'    => 'present',
            ],
            'manual_note' => [
                'type'  => 'TEXT',
                'null'  => true,
                'comment' => 'Alasan koreksi manual oleh PJ (wajib bila method manual)',
            ],
            'manual_by' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'null'       => true,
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
        // Satu record per peserta per sesi: anti absen ganda.
        $this->forge->addUniqueKey(['session_id', 'employee_id'], 'uq_att_record_session_emp');
        $this->forge->addForeignKey('session_id', 'attendance_sessions', 'id', 'CASCADE', 'CASCADE', 'fk_att_record_session');
        $this->forge->addForeignKey('employee_id', 'employees', 'id', 'CASCADE', 'RESTRICT', 'fk_att_record_employee');
        $this->forge->createTable('attendance_records');
    }

    public function down()
    {
        $this->forge->dropTable('attendance_records', true);
    }
}

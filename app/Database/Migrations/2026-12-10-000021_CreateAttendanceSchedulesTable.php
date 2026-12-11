<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateAttendanceSchedulesTable extends Migration
{
    public function up()
    {
        if ($this->db->tableExists('attendance_schedules')) {
            return;
        }

        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'constraint'     => 20,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'name' => [
                'type'       => 'VARCHAR',
                'constraint' => 150,
            ],
            'kind' => [
                'type'       => 'ENUM',
                'constraint' => ['rapat', 'masuk_keluar', 'apel_pagi', 'apel_sore'],
                'comment'    => 'Jenis sesi absensi',
            ],
            'schedule_mode' => [
                'type'       => 'ENUM',
                'constraint' => ['once', 'weekly'],
                'default'    => 'weekly',
                'comment'    => 'once = sekali (rapat); weekly = hari ditentukan',
            ],
            'event_date' => [
                'type'  => 'DATE',
                'null'  => true,
                'comment' => 'Tanggal khusus untuk mode once',
            ],
            'days_of_week' => [
                'type'    => 'VARCHAR',
                'constraint' => 64,
                'null'    => true,
                'comment' => 'Daftar hari ISO 1..7 (1=Senin) dipisah koma, untuk mode weekly',
            ],
            'open_time' => [
                'type' => 'TIME',
                'comment' => 'Jam mulai sesi dibuka',
            ],
            'close_time' => [
                'type' => 'TIME',
                'comment' => 'Jam batas absen masuk/rapat/apel selesai',
            ],
            'checkin_from' => [
                'type' => 'TIME',
                'null' => true,
                'comment' => 'Khusus masuk_keluar: jam mulai check-in diizinkan',
            ],
            'checkin_until' => [
                'type' => 'TIME',
                'null' => true,
                'comment' => 'Khusus masuk_keluar: jam akhir check-in diizinkan',
            ],
            'checkout_from' => [
                'type' => 'TIME',
                'null' => true,
                'comment' => 'Khusus masuk_keluar: jam mulai check-out diizinkan',
            ],
            'checkout_until' => [
                'type' => 'TIME',
                'null' => true,
                'comment' => 'Khusus masuk_keluar: jam akhir check-out diizinkan',
            ],
            'expected_start' => [
                'type' => 'TIME',
                'null' => true,
                'comment' => 'Jam yang diharapkan untuk tanda Terlambat (masuk_keluar)',
            ],
            'expected_end' => [
                'type' => 'TIME',
                'null' => true,
                'comment' => 'Jam yang diharapkan untuk tanda Pulang Awal (masuk_keluar)',
            ],
            'late_after' => [
                'type'    => 'SMALLINT',
                'constraint' => 5,
                'unsigned'   => true,
                'default'    => 0,
                'comment' => 'Toleransi menit setelah expected_start sebelum Terlambat',
            ],
            'location_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 200,
                'null'       => true,
            ],
            'latitude' => [
                'type'       => 'DECIMAL',
                'constraint' => '10,7',
                'null'       => true,
            ],
            'longitude' => [
                'type'       => 'DECIMAL',
                'constraint' => '10,7',
                'null'       => true,
            ],
            'radius_m' => [
                'type'       => 'INT',
                'constraint' => 6,
                'unsigned'   => true,
                'default'    => 100,
                'comment' => 'Radius izin absen (meter), default 100',
            ],
            'method' => [
                'type'       => 'ENUM',
                'constraint' => ['qr', 'geo', 'both'],
                'default'    => 'geo',
                'comment' => 'qr = scan saja; geo = lokasi saja; both = wajib keduanya',
            ],
            'qr_mode' => [
                'type'       => 'ENUM',
                'constraint' => ['static', 'rotating'],
                'default'    => 'static',
                'comment' => 'static = token tetap selama sesi; rotating = ganti tiap 60 detik',
            ],
            'scope_type' => [
                'type'       => 'ENUM',
                'constraint' => ['all', 'work_units', 'employees'],
                'default'    => 'all',
                'comment' => 'all = semua pegawai aktif; work_units = per unit kerja; employees = pilihan manual',
            ],
            'scope_ids' => [
                'type'  => 'TEXT',
                'null'  => true,
                'comment' => 'JSON daftar id unit kerja atau id pegawai (sesuai scope_type)',
            ],
            'pic_employee_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'null'       => true,
                'comment' => 'Penanggung jawab absen (PJ)',
            ],
            'is_active' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 1,
            ],
            'description' => [
                'type'  => 'TEXT',
                'null'  => true,
            ],
            'created_by' => [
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
        $this->forge->addKey(['kind', 'is_active'], false, false, 'idx_att_sched_kind_active');
        $this->forge->addForeignKey('pic_employee_id', 'employees', 'id', 'SET NULL', 'SET NULL', 'fk_att_sched_pic');
        $this->forge->createTable('attendance_schedules');
    }

    public function down()
    {
        $this->forge->dropTable('attendance_schedules', true);
    }
}

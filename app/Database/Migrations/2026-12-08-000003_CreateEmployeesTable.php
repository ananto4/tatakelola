<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateEmployeesTable extends Migration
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
            'nip' => [
                'type'       => 'VARCHAR',
                'constraint' => 30,
                'unique'     => true,
                'comment'    => 'Nomor Induk Pegawai (PNS atau PPPK)',
            ],
            'full_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'comment'    => 'Nama lengkap tanpa gelar',
            ],
            'front_title' => [
                'type'       => 'VARCHAR',
                'constraint' => 50,
                'null'       => true,
                'comment'    => 'Gelar depan',
            ],
            'back_title' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'null'       => true,
                'comment'    => 'Gelar belakang',
            ],
            'employment_type' => [
                'type'       => 'ENUM',
                'constraint' => ['PNS', 'PPPK'],
                'comment'    => 'Menentukan jenis cuti yang berhak diajukan dan aturan akumulasi',
            ],
            'position_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'null'       => true,
                'comment'    => 'Jabatan aktif pegawai saat ini (relasi ke positions.id)',
            ],
            'rank_grade' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'null'       => true,
                'comment'    => 'Pangkat dan golongan ruang',
            ],
            'appointment_date' => [
                'type'    => 'DATE',
                'comment' => 'TMT CPNS/PNS atau TMT PPPK untuk validasi syarat masa kerja cuti',
            ],
            'contract_end_date' => [
                'type'    => 'DATE',
                'null'    => true,
                'comment' => 'Tanggal berakhir masa perjanjian kerja (khusus PPPK)',
            ],
            'photo_path' => [
                'type'       => 'VARCHAR',
                'constraint' => 500,
                'null'       => true,
                'comment'    => 'Path foto profil untuk node img di Balkan OrgChartJS',
            ],
            'system_role' => [
                'type'       => 'ENUM',
                'constraint' => ['employee', 'hr_verifier', 'approver', 'admin'],
                'default'    => 'employee',
            ],
            'is_active' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 1,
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
        $this->forge->addForeignKey('position_id', 'positions', 'id', 'CASCADE', 'SET NULL', 'fk_employees_position');
        $this->forge->createTable('employees');
    }

    public function down()
    {
        $this->forge->dropTable('employees', true);
    }
}
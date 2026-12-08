<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateLeaveTypesTable extends Migration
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
            'code' => [
                'type'       => 'VARCHAR',
                'constraint' => 30,
                'unique'     => true,
                'comment'    => 'CT=Tahunan, CB=Besar, CS=Sakit, CM=Melahirkan, CAP=Alasan Penting, CLTN=Luar Tanggungan Negara, CHJ=Ibadah Haji PPPK',
            ],
            'name' => [
                'type'       => 'VARCHAR',
                'constraint' => 150,
            ],
            'applicable_to' => [
                'type'       => 'ENUM',
                'constraint' => ['PNS', 'PPPK', 'BOTH'],
                'default'    => 'BOTH',
            ],
            'min_tenure_months' => [
                'type'       => 'INT',
                'constraint' => 10,
                'unsigned'   => true,
                'default'    => 0,
                'comment'    => 'Syarat masa kerja minimal (12 bln untuk CT, 60 bln untuk CB/CLTN)',
            ],
            'max_duration_days' => [
                'type'       => 'INT',
                'constraint' => 10,
                'unsigned'   => true,
                'null'       => true,
                'comment'    => 'Batas maksimal durasi sesuai regulasi BKN',
            ],
            'deducts_annual_quota' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 0,
                'comment'    => 'TRUE hanya untuk jenis cuti yang memotong annual_leave_balances',
            ],
            'blocks_current_year_annual_leave' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 0,
                'comment'    => 'TRUE untuk Cuti Besar (menggugurkan hak CT tahun berjalan)',
            ],
            'requires_attachment' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 0,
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
        $this->forge->createTable('leave_types');
    }

    public function down()
    {
        $this->forge->dropTable('leave_types', true);
    }
}
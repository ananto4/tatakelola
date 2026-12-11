<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreatePositionsTable extends Migration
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
            'parent_position_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'null'       => true,
                'comment'    => 'Mapped ke pid pada Balkan OrgChartJS (atasan struktural langsung)',
            ],
            'work_unit_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'comment'    => 'Unit kerja tempat jabatan berada',
            ],
            'code' => [
                'type'       => 'VARCHAR',
                'constraint' => 50,
                'unique'     => true,
                'comment'    => 'Kode unik jabatan, misal: KPA, PAN, SEK, KASUBAG_UMUM',
            ],
            'name' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'comment'    => 'Nama jabatan (ditampilkan sebagai title pada OrgChartJS)',
            ],
            'echelon_level' => [
                'type'       => 'VARCHAR',
                'constraint' => 50,
                'null'       => true,
                'comment'    => 'Eselon atau jenjang jabatan (Eselon II.a, III.a, IV.a, JF, Pelaksana)',
            ],
            'is_unit_head' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 0,
                'comment'    => 'TRUE jika jabatan ini adalah pimpinan tertinggi unit kerja',
            ],
            'is_delegated_leave_approver' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 0,
                'comment'    => 'TRUE jika jabatan ini menerima delegasi PyB di unitnya',
            ],
            'display_order' => [
                'type'       => 'INT',
                'constraint' => 10,
                'unsigned'   => true,
                'default'    => 0,
                'comment'    => 'Urutan horizontal antar-node setingkat di OrgChartJS',
            ],
            'orgchart_template' => [
                'type'       => 'VARCHAR',
                'constraint' => 50,
                'null'       => true,
                'comment'    => 'Override template Balkan OrgChartJS (olivia, ula, ana, dll)',
            ],
            'orgchart_tags' => [
                'type'    => 'JSON',
                'null'    => true,
                'comment' => 'Array tag Balkan OrgChartJS, misal: ["assistant", "approver"]',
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
        $this->forge->addForeignKey('parent_position_id', 'positions', 'id', 'CASCADE', 'SET NULL', 'fk_positions_parent');
        $this->forge->addForeignKey('work_unit_id', 'work_units', 'id', 'CASCADE', 'RESTRICT', 'fk_positions_work_unit');
        $this->forge->createTable('positions');
    }

    public function down()
    {
        $this->forge->dropTable('positions', true);
    }
}
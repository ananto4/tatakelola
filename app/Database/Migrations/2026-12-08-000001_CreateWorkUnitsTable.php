<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateWorkUnitsTable extends Migration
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
            'parent_work_unit_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'null'       => true,
                'comment'    => 'Parent unit kerja untuk hierarki organisasi',
            ],
            'code' => [
                'type'       => 'VARCHAR',
                'constraint' => 50,
                'unique'     => true,
                'comment'    => 'Kode unik unit/satuan kerja',
            ],
            'name' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'comment'    => 'Nama unit kerja atau satuan kerja',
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
        $this->forge->addForeignKey('parent_work_unit_id', 'work_units', 'id', 'CASCADE', 'SET NULL', 'fk_work_units_parent');
        $this->forge->createTable('work_units');
    }

    public function down()
    {
        $this->forge->dropTable('work_units', true);
    }
}
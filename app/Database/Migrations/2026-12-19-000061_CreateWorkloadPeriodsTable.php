<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateWorkloadPeriodsTable extends Migration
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
            'work_unit_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'comment'    => 'Unit kerja yang dihitung ABK-nya',
            ],
            'year' => [
                'type'       => 'SMALLINT',
                'constraint' => 4,
                'unsigned'   => true,
            ],
            'effective_minutes_per_year' => [
                'type'       => 'INT',
                'constraint' => 10,
                'unsigned'   => true,
                'default'    => 75000,
                'comment'    => 'Waktu kerja efektif per tahun (default 1.250 jam = 75.000 menit)',
            ],
            'allowance_percent' => [
                'type'       => 'DECIMAL',
                'constraint' => '5,2',
                'default'    => 0,
                'comment'    => 'Faktor kelonggaran (%), 0 jika tidak dipakai',
            ],
            'status' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'default'    => 'draft',
                'comment'    => 'draft | submitted | verified | approved | archived',
            ],
            'created_by' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'null'       => true,
            ],
            'approved_by' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'null'       => true,
            ],
            'approved_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
            'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
        ]);

        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['work_unit_id', 'year'], 'uq_workload_periods_unit_year');
        $this->forge->addForeignKey('work_unit_id', 'work_units', 'id', 'CASCADE', 'RESTRICT', 'fk_workload_periods_unit');
        $this->forge->createTable('workload_periods');
    }

    public function down()
    {
        $this->forge->dropTable('workload_periods', true);
    }
}

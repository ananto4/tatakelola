<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddJobAttributesToPositionsTable extends Migration
{
    public function up()
    {
        $this->forge->addColumn('positions', [
            'job_type' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'default'    => 'struktural',
                'after'      => 'echelon_level',
                'comment'    => 'struktural | fungsional | pelaksana',
            ],
            'job_class' => [
                'type'       => 'TINYINT',
                'constraint' => 3,
                'unsigned'   => true,
                'null'       => true,
                'after'      => 'job_type',
                'comment'    => 'Kelas jabatan hasil evaluasi jabatan (opsional)',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('positions', ['job_type', 'job_class']);
    }
}

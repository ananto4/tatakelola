<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateJobAnalysisEnvironmentsTable extends Migration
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
            'job_analysis_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
            ],
            'aspect' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'comment'    => 'Tempat kerja, suhu, udara, ruangan, letak, suara, getaran',
            ],
            'condition' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
            ],
            'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
            'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
        ]);

        $this->forge->addKey('id', true);
        $this->forge->addKey('job_analysis_id');
        $this->forge->addForeignKey('job_analysis_id', 'job_analyses', 'id', 'CASCADE', 'CASCADE', 'fk_ja_env_analysis');
        $this->forge->createTable('job_analysis_environments');
    }

    public function down()
    {
        $this->forge->dropTable('job_analysis_environments', true);
    }
}

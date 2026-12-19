<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateJobAnalysisTaskStepsTable extends Migration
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
            'job_analysis_task_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
            ],
            'sort_order' => [
                'type'       => 'INT',
                'constraint' => 10,
                'unsigned'   => true,
                'default'    => 0,
            ],
            'description' => [
                'type'    => 'TEXT',
                'comment' => 'Tahapan penyelesaian tugas',
            ],
            'duration_minutes' => [
                'type'       => 'DECIMAL',
                'constraint' => '10,2',
                'default'    => 0,
            ],
            'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
            'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
        ]);

        $this->forge->addKey('id', true);
        $this->forge->addKey('job_analysis_task_id');
        $this->forge->addForeignKey('job_analysis_task_id', 'job_analysis_tasks', 'id', 'CASCADE', 'CASCADE', 'fk_ja_steps_task');
        $this->forge->createTable('job_analysis_task_steps');
    }

    public function down()
    {
        $this->forge->dropTable('job_analysis_task_steps', true);
    }
}

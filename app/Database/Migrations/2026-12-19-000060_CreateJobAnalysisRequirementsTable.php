<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateJobAnalysisRequirementsTable extends Migration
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
            'category' => [
                'type'       => 'VARCHAR',
                'constraint' => 40,
                'comment'    => 'formal_education | min_rank | experience | leadership_training | technical_training | knowledge | skill | aptitude | temperament | interest | physical_effort | physical_condition | job_function',
            ],
            'description' => [
                'type' => 'TEXT',
            ],
            'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
            'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
        ]);

        $this->forge->addKey('id', true);
        $this->forge->addKey(['job_analysis_id', 'category'], false, false, 'idx_ja_req_category');
        $this->forge->addForeignKey('job_analysis_id', 'job_analyses', 'id', 'CASCADE', 'CASCADE', 'fk_ja_req_analysis');
        $this->forge->createTable('job_analysis_requirements');
    }

    public function down()
    {
        $this->forge->dropTable('job_analysis_requirements', true);
    }
}

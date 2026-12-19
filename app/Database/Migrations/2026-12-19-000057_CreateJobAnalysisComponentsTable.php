<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateJobAnalysisComponentsTable extends Migration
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
            'type' => [
                'type'       => 'VARCHAR',
                'constraint' => 30,
                'comment'    => 'work_material | work_tool | responsibility | authority | hazard',
            ],
            'description' => [
                'type'    => 'TEXT',
                'comment' => 'Nama bahan/perangkat, uraian tanggung jawab, wewenang, atau risiko',
            ],
            'purpose' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
                'comment'    => 'Penggunaan (bahan/perangkat kerja) atau penyebab (risiko bahaya)',
            ],
            'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
            'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
        ]);

        $this->forge->addKey('id', true);
        $this->forge->addKey(['job_analysis_id', 'type'], false, false, 'idx_ja_components_type');
        $this->forge->addForeignKey('job_analysis_id', 'job_analyses', 'id', 'CASCADE', 'CASCADE', 'fk_ja_components_analysis');
        $this->forge->createTable('job_analysis_components');
    }

    public function down()
    {
        $this->forge->dropTable('job_analysis_components', true);
    }
}

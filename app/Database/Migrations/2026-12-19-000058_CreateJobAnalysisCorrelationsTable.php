<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateJobAnalysisCorrelationsTable extends Migration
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
            'related_position_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'null'       => true,
                'comment'    => 'Jabatan terkait (jika ada di tabel positions)',
            ],
            'related_party' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
                'comment'    => 'Instansi/pihak eksternal jika bukan jabatan internal',
            ],
            'regarding' => [
                'type'    => 'TEXT',
                'null'    => true,
                'comment' => 'Dalam hal apa korelasi terjadi',
            ],
            'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
            'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
        ]);

        $this->forge->addKey('id', true);
        $this->forge->addKey('job_analysis_id');
        $this->forge->addForeignKey('job_analysis_id', 'job_analyses', 'id', 'CASCADE', 'CASCADE', 'fk_ja_corr_analysis');
        $this->forge->addForeignKey('related_position_id', 'positions', 'id', 'CASCADE', 'SET NULL', 'fk_ja_corr_position');
        $this->forge->createTable('job_analysis_correlations');
    }

    public function down()
    {
        $this->forge->dropTable('job_analysis_correlations', true);
    }
}

<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateJobAnalysisTasksTable extends Migration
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
            'sort_order' => [
                'type'       => 'INT',
                'constraint' => 10,
                'unsigned'   => true,
                'default'    => 0,
            ],
            'description' => [
                'type'    => 'TEXT',
                'comment' => 'Uraian tugas',
            ],
            'output_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
                'comment'    => 'Hasil kerja',
            ],
            'output_unit' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'null'       => true,
                'comment'    => 'Satuan hasil, misal: dokumen, laporan, berkas',
            ],
            'annual_output_volume' => [
                'type'       => 'DECIMAL',
                'constraint' => '12,2',
                'default'    => 0,
                'comment'    => 'Jumlah hasil per tahun (default volume untuk ABK)',
            ],
            'completion_time_minutes' => [
                'type'       => 'DECIMAL',
                'constraint' => '10,2',
                'default'    => 0,
                'comment'    => 'Waktu penyelesaian per satuan hasil (norma waktu), menit',
            ],
            'is_main_task' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 1,
                'comment'    => '1 = tugas pokok, 0 = tugas tambahan',
            ],
            'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
            'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
        ]);

        $this->forge->addKey('id', true);
        $this->forge->addKey('job_analysis_id');
        $this->forge->addForeignKey('job_analysis_id', 'job_analyses', 'id', 'CASCADE', 'CASCADE', 'fk_ja_tasks_analysis');
        $this->forge->createTable('job_analysis_tasks');
    }

    public function down()
    {
        $this->forge->dropTable('job_analysis_tasks', true);
    }
}

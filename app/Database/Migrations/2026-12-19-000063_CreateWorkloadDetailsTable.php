<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateWorkloadDetailsTable extends Migration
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
            'workload_position_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
            ],
            'job_analysis_task_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
            ],
            'volume' => [
                'type'       => 'DECIMAL',
                'constraint' => '12,2',
                'default'    => 0,
                'comment'    => 'Volume kerja per tahun',
            ],
            'time_norm_minutes' => [
                'type'       => 'DECIMAL',
                'constraint' => '10,2',
                'default'    => 0,
                'comment'    => 'Norma waktu per satuan hasil, menit',
            ],
            'workload_minutes' => [
                'type'       => 'DECIMAL',
                'constraint' => '14,2',
                'default'    => 0,
                'comment'    => 'volume × time_norm_minutes',
            ],
            'data_source' => [
                'type'       => 'VARCHAR',
                'constraint' => 30,
                'null'       => true,
                'comment'    => 'sampling | daily_log | estimate | historical',
            ],
            'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
            'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
        ]);

        $this->forge->addKey('id', true);
        $this->forge->addKey('workload_position_id');
        $this->forge->addForeignKey('workload_position_id', 'workload_positions', 'id', 'CASCADE', 'CASCADE', 'fk_wl_details_position');
        $this->forge->addForeignKey('job_analysis_task_id', 'job_analysis_tasks', 'id', 'CASCADE', 'RESTRICT', 'fk_wl_details_task');
        $this->forge->createTable('workload_details');
    }

    public function down()
    {
        $this->forge->dropTable('workload_details', true);
    }
}

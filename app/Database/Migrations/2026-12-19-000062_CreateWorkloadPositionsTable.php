<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateWorkloadPositionsTable extends Migration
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
            'workload_period_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
            ],
            'position_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
            ],
            'job_analysis_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'comment'    => 'Versi anjab yang dipakai pada perhitungan ini',
            ],
            'total_workload_minutes' => [
                'type'       => 'DECIMAL',
                'constraint' => '14,2',
                'default'    => 0,
                'comment'    => 'Σ beban kerja semua tugas',
            ],
            'required_headcount' => [
                'type'       => 'DECIMAL',
                'constraint' => '8,2',
                'default'    => 0,
                'comment'    => 'Kebutuhan pegawai (belum dibulatkan)',
            ],
            'rounded_headcount' => [
                'type'       => 'INT',
                'constraint' => 10,
                'unsigned'   => true,
                'default'    => 0,
                'comment'    => 'Kebutuhan setelah pembulatan',
            ],
            'existing_headcount' => [
                'type'       => 'INT',
                'constraint' => 10,
                'unsigned'   => true,
                'default'    => 0,
                'comment'    => 'Jumlah pegawai eksisting (input manual / hasil sinkron modul kepegawaian)',
            ],
            'gap' => [
                'type'       => 'INT',
                'constraint' => 11,
                'default'    => 0,
                'comment'    => 'rounded_headcount - existing_headcount (positif = kurang, negatif = lebih)',
            ],
            'recommendation' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'null'       => true,
                'comment'    => 'kurang | cukup | lebih',
            ],
            'notes' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
            'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
        ]);

        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['workload_period_id', 'position_id'], 'uq_workload_positions_period_position');
        $this->forge->addForeignKey('workload_period_id', 'workload_periods', 'id', 'CASCADE', 'CASCADE', 'fk_wl_positions_period');
        $this->forge->addForeignKey('position_id', 'positions', 'id', 'CASCADE', 'RESTRICT', 'fk_wl_positions_position');
        $this->forge->addForeignKey('job_analysis_id', 'job_analyses', 'id', 'CASCADE', 'RESTRICT', 'fk_wl_positions_analysis');
        $this->forge->createTable('workload_positions');
    }

    public function down()
    {
        $this->forge->dropTable('workload_positions', true);
    }
}

<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateJobAnalysesTable extends Migration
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
            'position_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'comment'    => 'Jabatan yang dianalisis',
            ],
            'version' => [
                'type'       => 'INT',
                'constraint' => 10,
                'unsigned'   => true,
                'default'    => 1,
                'comment'    => 'Versi anjab; jangan timpa data lama, buat versi baru',
            ],
            'year' => [
                'type'       => 'SMALLINT',
                'constraint' => 4,
                'unsigned'   => true,
            ],
            'job_summary' => [
                'type'    => 'TEXT',
                'null'    => true,
                'comment' => 'Ikhtisar jabatan',
            ],
            'status' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'default'    => 'draft',
                'comment'    => 'draft | submitted | verified | approved | archived',
            ],
            'effective_date' => [
                'type' => 'DATE',
                'null' => true,
            ],
            'created_by' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'null'       => true,
                'comment'    => 'ID pengguna pembuat (sesuaikan FK dengan tabel users Anda)',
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
        $this->forge->addUniqueKey(['position_id', 'version'], 'uq_job_analyses_position_version');
        $this->forge->addKey(['position_id', 'status'], false, false, 'idx_job_analyses_position_status');
        $this->forge->addForeignKey('position_id', 'positions', 'id', 'CASCADE', 'RESTRICT', 'fk_job_analyses_position');
        $this->forge->createTable('job_analyses');
    }

    public function down()
    {
        $this->forge->dropTable('job_analyses', true);
    }
}

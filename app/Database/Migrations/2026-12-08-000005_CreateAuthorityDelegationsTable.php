<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateAuthorityDelegationsTable extends Migration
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
            'original_position_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'comment'    => 'Jabatan definitif yang sedang berhalangan/kosong',
            ],
            'acting_employee_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'comment'    => 'Pegawai yang ditunjuk sebagai Plt, Plh, atau penerima delegasi',
            ],
            'acting_type' => [
                'type'       => 'ENUM',
                'constraint' => ['PLT', 'PLH', 'DELEGATION'],
            ],
            'start_date' => [
                'type' => 'DATE',
            ],
            'end_date' => [
                'type' => 'DATE',
            ],
            'decree_number' => [
                'type'       => 'VARCHAR',
                'constraint' => 150,
                'null'       => true,
                'comment'    => 'Nomor surat perintah/SK Plt atau Plh',
            ],
            'is_active' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 1,
            ],
            'created_at' => [
                'type' => 'TIMESTAMP',
                'null' => true,
            ],
            'updated_at' => [
                'type' => 'TIMESTAMP',
                'null' => true,
            ],
        ]);

        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('original_position_id', 'positions', 'id', 'CASCADE', 'RESTRICT', 'fk_delegations_position');
        $this->forge->addForeignKey('acting_employee_id', 'employees', 'id', 'CASCADE', 'RESTRICT', 'fk_delegations_acting_employee');
        $this->forge->createTable('authority_delegations');
    }

    public function down()
    {
        $this->forge->dropTable('authority_delegations', true);
    }
}
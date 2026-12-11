<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AllowNullPpkInInstitutionSettings extends Migration
{
    public function up()
    {
        $this->forge->modifyColumn('institution_settings', [
            'ppk_employee_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'null'       => true,
            ],
        ]);
    }

    public function down()
    {
        // Kembalikan NOT NULL hanya bila tidak ada baris dengan PPK kosong.
        $count = $this->db->table('institution_settings')->where('ppk_employee_id', null)->countAllResults();
        if ($count === 0) {
            $this->forge->modifyColumn('institution_settings', [
                'ppk_employee_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => false,
                ],
            ]);
        }
    }
}

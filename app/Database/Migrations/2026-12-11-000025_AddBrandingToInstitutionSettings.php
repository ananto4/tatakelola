<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddBrandingToInstitutionSettings extends Migration
{
    public function up()
    {
        $fields = [
            'app_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 150,
                'default'    => 'Tata Kelola',
                'comment'    => 'Nama aplikasi (sidebar, login, judul)',
                'after'      => 'institution_name',
            ],
            'app_short_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 50,
                'default'    => 'TK',
                'comment'    => 'Singkatan untuk monogram brand',
                'after'      => 'app_name',
            ],
            'app_tagline' => [
                'type'       => 'VARCHAR',
                'constraint' => 200,
                'default'    => 'Sistem Manajemen Kepegawaian',
                'comment'    => 'Subjudul di bawah nama aplikasi',
                'after'      => 'app_short_name',
            ],
            'address' => [
                'type'  => 'TEXT',
                'null'  => true,
                'comment' => 'Alamat resmi satuan kerja',
            ],
            'city' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'null'       => true,
                'comment'    => 'Kota untuk kop Formulir Cuti (pengganti leave.formCity)',
                'after'      => 'address',
            ],
            'phone' => [
                'type'       => 'VARCHAR',
                'constraint' => 50,
                'null'       => true,
            ],
            'email' => [
                'type'       => 'VARCHAR',
                'constraint' => 150,
                'null'       => true,
            ],
            'logo_path' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
                'comment'    => 'Path logo di writable/uploads/branding/ (nama acak)',
            ],
        ];

        foreach ($fields as $name => $definition) {
            if (! $this->db->fieldExists($name, 'institution_settings')) {
                $this->forge->addColumn('institution_settings', [$name => $definition]);
            }
        }
    }

    public function down()
    {
        foreach (['app_name', 'app_short_name', 'app_tagline', 'address', 'city', 'phone', 'email', 'logo_path'] as $name) {
            if ($this->db->fieldExists($name, 'institution_settings')) {
                $this->forge->dropColumn('institution_settings', $name);
            }
        }
    }
}

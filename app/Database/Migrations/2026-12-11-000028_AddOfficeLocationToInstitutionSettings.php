<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddOfficeLocationToInstitutionSettings extends Migration
{
    public function up()
    {
        $fields = [
            'latitude' => [
                'type'       => 'FLOAT',
                'constraint' => [10, 7],
                'null'       => true,
                'comment'    => 'Latitude titik kantor (default jadwal absensi)',
                'after'      => 'city',
            ],
            'longitude' => [
                'type'       => 'FLOAT',
                'constraint' => [10, 7],
                'null'       => true,
                'comment'    => 'Longitude titik kantor (default jadwal absensi)',
                'after'      => 'latitude',
            ],
            'location_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
                'comment'    => 'Nama lokasi kantor (default jadwal absensi)',
                'after'      => 'longitude',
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
        foreach (['latitude', 'longitude', 'location_name'] as $name) {
            if ($this->db->fieldExists($name, 'institution_settings')) {
                $this->forge->dropColumn('institution_settings', $name);
            }
        }
    }
}

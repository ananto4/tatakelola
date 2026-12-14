<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Pengaturan Satker — URL API data pegawai eksternal (v1.0.65).
 *
 * employee_api_url: tautan API/share data pegawai SIMTEPA diisi admin satker
 * di menu Pengaturan (mis. https://simtepa.mahkamahagung.go.id/share/data_pegawai/absen/{token}).
 * Bila kosong, tombol "Import dari API" di menu Data Pegawai nonaktif dan
 * endpoint import menolak jalan (tidak ada URL cadangan di kode).
 * URL dianggap rahasia sesi satker (token di path): tidak pernah ditampilkan
 * di luar Pengaturan & tidak ditulis ke audit log apa adanya.
 */
class AddEmployeeApiUrlToInstitutionSettings extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('institution_settings')) {
            return;
        }

        $fields = $this->db->getFieldNames('institution_settings');

        if (! in_array('employee_api_url', $fields, true)) {
            $this->forge->addColumn('institution_settings', [
                'employee_api_url' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 500,
                    'null'       => true,
                    'comment'    => 'URL API/share data pegawai eksternal (SIMTEPA); kosong = import nonaktif',
                ],
            ]);
        }
    }

    public function down()
    {
        if (! $this->db->tableExists('institution_settings')) {
            return;
        }

        $fields = $this->db->getFieldNames('institution_settings');
        if (in_array('employee_api_url', $fields, true)) {
            $this->forge->dropColumn('institution_settings', 'employee_api_url');
        }
    }
}

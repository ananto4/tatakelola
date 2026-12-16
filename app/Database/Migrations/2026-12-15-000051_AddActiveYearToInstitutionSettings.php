<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Pengaturan Satker — Tahun Aktif (v1.0.85).
 *
 * active_year: tahun berjalan satker yang dipakai sebagai NILAI BAWAAAN
 * filter tahun di Dashboard, Hari Libur, Saldo Cuti Tahunan, dan SAKIP
 * (bukan pengunci: pengguna tetap bisa memilih tahun lain per halaman).
 *
 *  - NULL/0/kosong = belum diatur → helper active_year() memakai tahun
 *    kalender berjalan (perilaku lama sebelum fitur ini ada).
 *  - Rentang sah divalidasi aplikasi 2000–2099 (controller Pengaturan).
 *
 * Tanpa tabel modul tahun terpisah: satu kolom di institution_settings
 * cukup, mengikuti pola employee_api_url (000046) & kop (000045).
 */
class AddActiveYearToInstitutionSettings extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('institution_settings')) {
            return;
        }

        $fields = $this->db->getFieldNames('institution_settings');

        if (! in_array('active_year', $fields, true)) {
            $this->forge->addColumn('institution_settings', [
                'active_year' => [
                    'type'       => 'YEAR',
                    'null'       => true,
                    'comment'    => 'Tahun aktif satker (bawaan filter tahun Dashboard/Libur/Saldo/SAKIP); NULL = tahun kalender berjalan',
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
        if (in_array('active_year', $fields, true)) {
            $this->forge->dropColumn('institution_settings', 'active_year');
        }
    }
}

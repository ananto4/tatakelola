<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Pengaturan Satker — Unit Induk di atas satker (v1.0.91).
 *
 * parent_unit_n1_name: nama unit satu tingkat di atas satker (eselon n+1).
 * parent_unit_n2_name: nama unit dua tingkat di atas satker (eselon n+2).
 *
 * Keduanya TEKS BEBAS opsional (nullable), BUKAN relasi ke work_units:
 * unit induk berada di luar satker (mis. satker Pengadilan Agama →
 * Pengadilan Tinggi Agama → Mahkamah Agung). Hierarki internal satker
 * tetap memakai work_units.parent_work_unit_id seperti sebelumnya.
 *
 * Dipakai hanya untuk pelabelan kop dokumen (di atas nama satker,
 * urutan n+2 → n+1 → satker) dan placeholder template DOCX; tidak
 * memengaruhi logika aplikasi mana pun. Kosong = kop seperti semula.
 */
class AddParentUnitsToInstitutionSettings extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('institution_settings')) {
            return;
        }

        $fields = $this->db->getFieldNames('institution_settings');

        if (! in_array('parent_unit_n1_name', $fields, true)) {
            $this->forge->addColumn('institution_settings', [
                'parent_unit_n1_name' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'null'       => true,
                    'comment'    => 'Nama unit induk satu tingkat di atas satker (eselon n+1); teks bebas opsional untuk kop',
                ],
            ]);
        }

        if (! in_array('parent_unit_n2_name', $fields, true)) {
            $this->forge->addColumn('institution_settings', [
                'parent_unit_n2_name' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'null'       => true,
                    'comment'    => 'Nama unit induk dua tingkat di atas satker (eselon n+2); teks bebas opsional untuk kop',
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

        foreach (['parent_unit_n1_name', 'parent_unit_n2_name'] as $col) {
            if (in_array($col, $fields, true)) {
                $this->forge->dropColumn('institution_settings', $col);
            }
        }
    }
}

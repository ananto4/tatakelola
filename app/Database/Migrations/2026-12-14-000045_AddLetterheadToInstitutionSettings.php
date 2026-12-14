<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Pengaturan Satker — kop dokumen hybrid (v1.0.64).
 *
 * - letterhead_mode: 'text' (default, kop teks+logo seperti sebelumnya)
 *   atau 'image' (gambar kop penuh diunggah satker).
 * - letterhead_path: berkas di writable/uploads/letterheads/;
 *   hanya dipakai bila mode 'image'. Fallback: mode text selalu aman
 *   bila berkas hilang/rusak.
 */
class AddLetterheadToInstitutionSettings extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('institution_settings')) {
            return;
        }

        $fields = $this->db->getFieldNames('institution_settings');

        if (! in_array('letterhead_mode', $fields, true)) {
            $this->forge->addColumn('institution_settings', [
                'letterhead_mode' => [
                    'type'       => 'ENUM',
                    'constraint' => ['text', 'image'],
                    'default'    => 'text',
                    'comment'    => 'text = kop teks+logo; image = gambar kop penuh',
                ],
            ]);
        }

        if (! in_array('letterhead_path', $fields, true)) {
            $this->forge->addColumn('institution_settings', [
                'letterhead_path' => [
                    'type'    => 'VARCHAR',
                    'constraint' => 255,
                    'null'    => true,
                    'comment' => 'Berkas kop image (writable/uploads/letterheads/)',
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
        foreach (['letterhead_mode', 'letterhead_path'] as $col) {
            if (in_array($col, $fields, true)) {
                $this->forge->dropColumn('institution_settings', $col);
            }
        }
    }
}

<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Izin Keluar Kantor — hapus penomoran (keputusan produk).
 *
 * Izin keluar tidak memakai nomor surat: kolom penomoran dari migrasi
 * 000042 di-drop. Kolom lain (permits & metadata) tidak berubah.
 */
class DropExitPermitNumberColumns extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('office_exit_permits')) {
            return;
        }

        foreach (['permit_number', 'number_mode', 'number_pattern_id', 'number_year', 'number_sequence_no', 'number_issue_id', 'segments_snapshot'] as $col) {
            if ($this->db->getFieldNames('office_exit_permits') && in_array($col, $this->db->getFieldNames('office_exit_permits'), true)) {
                $this->forge->dropColumn('office_exit_permits', $col);
            }
        }
    }

    public function down()
    {
        // Tidak dipulihkan: penomoran izin keluar memang dihapus permanen.
    }
}

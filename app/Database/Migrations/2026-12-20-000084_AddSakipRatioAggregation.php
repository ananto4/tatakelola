<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * IKU rasio / re-agregasi dua komponen.
 *
 * Indikator rasio (mis. "persentase perkara diselesaikan tepat waktu")
 * tidak bisa dijumlah/dirata-ratakan dari persentase bulanan — nilai
 * periode harus dihitung ulang dari komponen: Σpembilang / Σpenyebut.
 *
 * Setelah migrasi ini:
 * - kolom `component_value` (nullable) pada sakip_achievements = komponen
 *   kedua per bulan (pembilang); `realization_value` berperan sebagai
 *   penyebut untuk metode 'ratio';
 * - metode agregasi baru 'ratio' pada target IKU (enum diperluas via
 *   ALTER — MySQL enum constraint).
 */
class AddSakipRatioAggregation extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('sakip_achievements', [
            'component_value' => [
                'type'       => 'DECIMAL',
                'constraint' => '15,4',
                'null'       => true,
                'after'      => 'realization_value',
                'comment'    => 'Komponen kedua (pembilang) untuk IKU metode ratio; null bila bukan rasio',
            ],
        ]);

        // Perluas enum aggregation_snapshot target + agregasi master IKU.
        $this->db->query('ALTER TABLE sakip_indicator_targets MODIFY COLUMN aggregation_snapshot ENUM(\'sum\',\'average\',\'latest\',\'ratio\') NOT NULL DEFAULT \'sum\'');
        $this->db->query('ALTER TABLE sakip_indicators MODIFY COLUMN aggregation_method ENUM(\'sum\',\'average\',\'latest\',\'ratio\') NOT NULL DEFAULT \'sum\'');
    }

    public function down(): void
    {
        $this->db->query('ALTER TABLE sakip_indicator_targets MODIFY COLUMN aggregation_snapshot ENUM(\'sum\',\'average\',\'latest\') NOT NULL DEFAULT \'sum\'');
        $this->db->query('ALTER TABLE sakip_indicators MODIFY COLUMN aggregation_method ENUM(\'sum\',\'average\',\'latest\') NOT NULL DEFAULT \'sum\'');
        $this->forge->dropColumn('sakip_achievements', 'component_value');
    }
}
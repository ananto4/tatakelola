<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Revisi Perjanjian Kinerja dalam tahun yang sama.
 *
 * Sebelum revisi ini, PK hanya satu per tahun (unique key `year`) dan target
 * terkunci setelah aktif — revisi di tengah tahun (Revisi 1 → 2 → 3) tidak
 * mungkin. Setelah migrasi ini:
 * - kolom `revision` (default 1) pada sakip_performance_agreements;
 * - unique `year` diganti unique (year, revision) — banyak revisi per tahun;
 * - revisi baru dibuat via duplikasi (draft); aktivasi revisi baru menutup
 *   revisi lama secara otomatis (logika di controller).
 */
class AddSakipAgreementRevision extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('sakip_performance_agreements', [
            'revision' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'default'    => 1,
                'after'      => 'year',
                'comment'    => 'Nomor revisi dalam tahun yang sama (1, 2, 3, ...)',
            ],
        ]);

        // Ganti unique year → unique (year, revision) via SQL langsung
        // (pola indeks majemuk lebih andal daripada forge di sini).
        $this->db->query('ALTER TABLE sakip_performance_agreements DROP INDEX uq_sakip_agreements_year');
        $this->db->query('ALTER TABLE sakip_performance_agreements ADD UNIQUE KEY uq_sakip_agreements_year_revision (year, revision)');
    }

    public function down(): void
    {
        $this->db->query('ALTER TABLE sakip_performance_agreements DROP INDEX uq_sakip_agreements_year_revision');
        $this->db->query('ALTER TABLE sakip_performance_agreements ADD UNIQUE KEY uq_sakip_agreements_year (year)');
        $this->forge->dropColumn('sakip_performance_agreements', 'revision');
    }
}
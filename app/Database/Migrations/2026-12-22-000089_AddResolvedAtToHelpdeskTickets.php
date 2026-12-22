<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Kolom resolved_at pada helpdesk_tickets — waktu transisi tiket ke
 * "selesai"/"ditutup" (diisi HelpdeskController::handle; dikosongkan lagi
 * bila status kembali terbuka/diproses). Dipakai laporan Helpdesk
 * (bulanan/triwulanan/tahunan) untuk rata-rata waktu penyelesaian akurat.
 *
 * Backfill: tiket yang sudah selesai/ditutup memakai updated_at sebagai
 * approx (kolom waktu selesai terpisah baru ada sejak migrasi ini).
 */
class AddResolvedAtToHelpdeskTickets extends Migration
{
    public function up(): void
    {
        if (! $this->db->fieldExists('resolved_at', 'helpdesk_tickets')) {
            $this->forge->addColumn('helpdesk_tickets', [
                'resolved_at' => [
                    'type'    => 'TIMESTAMP',
                    'null'    => true,
                    'comment' => 'Waktu tiket selesai/ditutup; NULL = belum selesai',
                ],
            ]);
        }

        // Backfill dari updated_at utk tiket selesai lama (approx sejarah).
        $this->db->query(
            "UPDATE helpdesk_tickets
                SET resolved_at = updated_at
              WHERE status IN ('selesai','ditutup')
                AND resolved_at IS NULL
                AND updated_at IS NOT NULL"
        );
    }

    public function down(): void
    {
        if ($this->db->fieldExists('resolved_at', 'helpdesk_tickets')) {
            $this->forge->dropColumn('helpdesk_tickets', 'resolved_at');
        }
    }
}
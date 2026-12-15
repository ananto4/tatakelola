<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Surat Tugas — rincian kegiatan, biaya, dan tembusan untuk Word (v1.0.84).
 *
 * Kolom baru di travel_orders (semua opsional/nullable; dokumen lama tetap
 * tercetak dengan fallback dari tanggal & tujuan yang sudah ada):
 *  - event_date  DATE          hari/tanggal acara; kosong = tanggal berangkat
 *  - event_time  VARCHAR(100)  waktu acara (teks bebas, mis. "08.00 WITA s.d. selesai")
 *  - event_place VARCHAR(255)  tempat acara; kosong = tempat tujuan perjalanan
 *  - event_name  VARCHAR(255)  nama acara/kegiatan
 *  - budget_text VARCHAR(500)  sumber pembiayaan ("dibebankan pada ...")
 *  - carbon_copy TEXT          tembusan, satu penerima per baris
 *
 * Dipakai TravelDocumentDocx::buildTravelOrder(): blok "Hari/Tanggal, Waktu,
 * Tempat, Acara", kalimat biaya, dan blok Tembusan sesudah tanda tangan.
 */
class AddEventDetailsToTravelOrders extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('travel_orders')) {
            return;
        }

        $fields = $this->db->getFieldNames('travel_orders');
        $new    = [];

        if (! in_array('event_date', $fields, true)) {
            $new['event_date'] = [
                'type'    => 'DATE',
                'null'    => true,
                'comment' => 'Hari/tanggal acara pada ST; kosong = tanggal berangkat',
            ];
        }
        if (! in_array('event_time', $fields, true)) {
            $new['event_time'] = [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'null'       => true,
                'comment'    => 'Waktu acara (teks bebas)',
            ];
        }
        if (! in_array('event_place', $fields, true)) {
            $new['event_place'] = [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
                'comment'    => 'Tempat acara; kosong = tempat tujuan perjalanan',
            ];
        }
        if (! in_array('event_name', $fields, true)) {
            $new['event_name'] = [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
                'comment'    => 'Nama acara/kegiatan',
            ];
        }
        if (! in_array('budget_text', $fields, true)) {
            $new['budget_text'] = [
                'type'       => 'VARCHAR',
                'constraint' => 500,
                'null'       => true,
                'comment'    => 'Sumber pembiayaan perjalanan ("dibebankan pada ...")',
            ];
        }
        if (! in_array('carbon_copy', $fields, true)) {
            $new['carbon_copy'] = [
                'type'    => 'TEXT',
                'null'    => true,
                'comment' => 'Tembusan ST, satu penerima per baris',
            ];
        }

        if ($new !== []) {
            $this->forge->addColumn('travel_orders', $new);
        }
    }

    public function down()
    {
        if (! $this->db->tableExists('travel_orders')) {
            return;
        }

        $fields = $this->db->getFieldNames('travel_orders');
        foreach (['event_date', 'event_time', 'event_place', 'event_name', 'budget_text', 'carbon_copy'] as $col) {
            if (in_array($col, $fields, true)) {
                $this->forge->dropColumn('travel_orders', $col);
            }
        }
    }
}

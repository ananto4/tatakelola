<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Surat Tugas & SPPD (tanpa approval) — hanya untuk pencetakan Word.
 *
 * - travel_orders: satu induk perjalanan. Nomor ST manual dan unik;
 *   terkunci sesudah terisi (ditegakkan controller, bukan trigger).
 *   Tujuan, masa tugas, dasar, maksud, alat angkut, dan penandatangan
 *   disimpan sebagai snapshot agar dokumen yang sudah tercetak tidak
 *   berubah walau data induk berubah kemudian.
 * - travel_participants: peserta ST (banyak orang). Snapshot identitas
 *   pegawai saat ST diterbitkan.
 * - sppds: satu SPPD per peserta. Nomor SPPD manual unik dan terkunci;
 *   komponen biaya hanya angka manual petugas (aplikasi tidak menghitung
 *   hak menurut standar biaya).
 */
class CreateTravelTables extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('travel_orders')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'st_number' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 100,
                    'null'       => true,
                    'unique'     => true,
                    'comment'    => 'Nomor Surat Tugas (manual, terkunci setelah terisi)',
                ],
                'st_date' => ['type' => 'DATE', 'null' => true],
                'legal_basis' => [
                    'type' => 'TEXT',
                    'null' => true,
                    'comment' => 'Dasar penugasan (SE/undangan/disposisi)',
                ],
                'purpose' => [
                    'type' => 'TEXT',
                    'comment' => 'Maksud/uraian tugas',
                ],
                'origin_text' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'comment'    => 'Tempat berangkat',
                ],
                'destination_text' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'comment'    => 'Tempat tujuan',
                ],
                'departure_date' => ['type' => 'DATE'],
                'return_date' => ['type' => 'DATE'],
                'transport_text' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'null'       => true,
                    'comment'    => 'Alat angkut yang digunakan',
                ],
                'vehicle_asset_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                    'comment'    => 'Kendaraan BMN terkait (snapshot detail tetap disimpan)',
                ],
                'vehicle_detail_snapshot' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'null'       => true,
                    'comment'    => 'Nama + nopol kendaraan saat ST diterbitkan',
                ],
                // Penandatangan ST (snapshot; dipilih manual per dokumen)
                'st_signature_employee_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                ],
                'st_signature_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'st_signature_nip' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
                'st_signature_position' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'notes' => ['type' => 'TEXT', 'null' => true],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['departure_date', 'return_date'], false, false, 'idx_travel_dates');
            $this->forge->addForeignKey('vehicle_asset_id', 'bmn_assets', 'id', 'CASCADE', 'SET NULL', 'fk_travel_vehicle');
            $this->forge->addForeignKey('st_signature_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_travel_st_signatory');
            $this->forge->createTable('travel_orders');
        }

        if (! $this->db->tableExists('travel_participants')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'travel_order_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                ],
                'employee_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                ],
                'sequence_no' => [
                    'type'       => 'INT',
                    'constraint' => 11,
                    'unsigned'   => true,
                    'default'    => 1,
                ],
                // Snapshot identitas saat diterbitkan
                'employee_full_name' => ['type' => 'VARCHAR', 'constraint' => 255],
                'employee_nip' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
                'employee_rank_grade' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
                'employee_position_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'employee_work_unit_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey(['travel_order_id', 'employee_id'], 'uq_travel_participant');
            $this->forge->addKey(['travel_order_id', 'sequence_no'], false, false, 'idx_travel_part_order_seq');
            $this->forge->addForeignKey('travel_order_id', 'travel_orders', 'id', 'CASCADE', 'CASCADE', 'fk_travel_part_order');
            $this->forge->addForeignKey('employee_id', 'employees', 'id', 'CASCADE', 'RESTRICT', 'fk_travel_part_employee');
            $this->forge->createTable('travel_participants');
        }

        if (! $this->db->tableExists('sppds')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'travel_order_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                ],
                'participant_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                ],
                'employee_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                ],
                'sppd_number' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 100,
                    'null'       => true,
                    'unique'     => true,
                    'comment'    => 'Nomor SPPD (manual, terkunci setelah terisi)',
                ],
                'sppd_date' => ['type' => 'DATE', 'null' => true],
                // Snapshot perjalanan dari ST
                'origin_text' => ['type' => 'VARCHAR', 'constraint' => 255],
                'destination_text' => ['type' => 'VARCHAR', 'constraint' => 255],
                'departure_date' => ['type' => 'DATE'],
                'return_date' => ['type' => 'DATE'],
                'transport_text' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'purpose' => ['type' => 'TEXT'],
                'allowance_level' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 100,
                    'null'       => true,
                    'comment'    => 'Tingkat biaya perjalanan dinas (teks bebas)',
                ],
                'companion_text' => [
                    'type'       => 'TEXT',
                    'null'       => true,
                    'comment'    => 'Pengikut yang diperkenankan membawa (opsional)',
                ],
                // Komponen biaya manual (tanpa hitung hak; total = jumlah komponen)
                'cost_daily' => ['type' => 'DECIMAL', 'constraint' => [15, 2], 'null' => true],
                'cost_lodging' => ['type' => 'DECIMAL', 'constraint' => [15, 2], 'null' => true],
                'cost_transport' => ['type' => 'DECIMAL', 'constraint' => [15, 2], 'null' => true],
                'cost_other' => ['type' => 'DECIMAL', 'constraint' => [15, 2], 'null' => true],
                'cost_notes' => ['type' => 'TEXT', 'null' => true],
                // Penandatangan SPPD (snapshot; dipilih manual per dokumen)
                'sppd_signature_employee_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                ],
                'sppd_signature_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'sppd_signature_nip' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
                'sppd_signature_position' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'notes' => ['type' => 'TEXT', 'null' => true],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey(['travel_order_id', 'participant_id'], 'uq_sppd_participant');
            $this->forge->addForeignKey('travel_order_id', 'travel_orders', 'id', 'CASCADE', 'CASCADE', 'fk_sppd_order');
            $this->forge->addForeignKey('participant_id', 'travel_participants', 'id', 'CASCADE', 'CASCADE', 'fk_sppd_participant');
            $this->forge->addForeignKey('employee_id', 'employees', 'id', 'CASCADE', 'RESTRICT', 'fk_sppd_employee');
            $this->forge->addForeignKey('sppd_signature_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_sppd_signatory');
            $this->forge->createTable('sppds');
        }
    }

    public function down()
    {
        $this->forge->dropTable('sppds', true);
        $this->forge->dropTable('travel_participants', true);
        $this->forge->dropTable('travel_orders', true);
    }
}

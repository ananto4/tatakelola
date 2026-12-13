<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Transaksi & dokumen BMN: riwayat perawatan, SK pengguna + BAST,
 * dan log verifikasi QR publik.
 *
 * - bmn_maintenances: satu baris per kejadian perawatan/pemeriksaan.
 * - bmn_assignments: satu baris per penugasan pengguna (SK). Tanpa
 *   approval: petugas menerbitkan SK (nomor manual terkunci) lalu
 *   BAST penyerahan, dan BAST pengembalian saat dikembalikan.
 *   Snapshot nama/NIP/jabatan pengguna + nama aset/kode disimpan
 *   agar dokumen tetap benar walau data induk berubah kemudian.
 * - bmn_verify_logs: setiap scan QR publik tercatat (pola sama dengan
 *   permit_verification_logs). Token tidak ditemukan tetap dicatat
 *   dengan asset_id NULL.
 */
class CreateBmnTransactionsTables extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('bmn_maintenances')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'asset_id' => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                ],
                'maintained_date' => [
                    'type' => 'DATE',
                ],
                'type' => [
                    'type'       => 'ENUM',
                    'constraint' => ['periodic', 'repair', 'inspection', 'cleaning', 'other'],
                    'default'    => 'periodic',
                    'comment'    => 'Berkala / perbaikan / pemeriksaan / pembersihan / lain',
                ],
                'description' => [
                    'type' => 'TEXT',
                ],
                'technician' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 150,
                    'null'       => true,
                    'comment'    => 'Pelaksana perawatan (nama bebas)',
                ],
                'cost' => [
                    'type'       => 'DECIMAL',
                    'constraint' => [15, 2],
                    'null'       => true,
                ],
                'next_due_date' => [
                    'type'  => 'DATE',
                    'null'  => true,
                    'comment' => 'Jadwal perawatan berikutnya (opsional)',
                ],
                'notes' => [
                    'type' => 'TEXT',
                    'null' => true,
                ],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['asset_id', 'maintained_date'], false, false, 'idx_bmn_maint_asset_date');
            $this->forge->addForeignKey('asset_id', 'bmn_assets', 'id', 'CASCADE', 'CASCADE', 'fk_bmn_maint_asset');
            $this->forge->createTable('bmn_maintenances');
        }

        if (! $this->db->tableExists('bmn_assignments')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'asset_id' => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                ],
                'user_employee_id' => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                    'comment'  => 'Pengguna BMN (employees.id)',
                ],
                'status' => [
                    'type'       => 'ENUM',
                    'constraint' => ['active', 'returned'],
                    'default'    => 'active',
                ],
                // Snapshot pengguna & aset (kebenaran dokumen)
                'user_full_name' => ['type' => 'VARCHAR', 'constraint' => 255],
                'user_nip'       => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
                'user_position_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'user_work_unit_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'asset_name_snapshot' => ['type' => 'VARCHAR', 'constraint' => 255],
                'asset_code_snapshot' => ['type' => 'VARCHAR', 'constraint' => 100],
                'asset_detail_snapshot' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true, 'comment' => 'Serial/nopol ringkas untuk dokumen'],
                'room_name_snapshot' => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
                // SK pengguna (nomor manual, terkunci sesudah disimpan)
                'sk_number' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 100,
                    'null'       => true,
                    'unique'     => true,
                    'comment'    => 'Nomor SK pengguna, diinput petugas dan terkunci',
                ],
                'sk_date' => ['type' => 'DATE', 'null' => true],
                'sk_signatory_employee_id' => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                    'null'     => true,
                    'comment'  => 'PPK penandatangan SK (employees.id)',
                ],
                'sk_signatory_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'sk_signatory_nip' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
                'sk_signatory_position_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                // BAST penyerahan
                'handover_number' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 100,
                    'null'       => true,
                    'unique'     => true,
                    'comment'    => 'Nomor BAST penyerahan (laptop/kendaraan)',
                ],
                'handover_date' => ['type' => 'DATE', 'null' => true],
                'handover_condition' => ['type' => 'TEXT', 'null' => true, 'comment' => 'Kondisi/kelengkapan saat serah'],
                'handover_notes' => ['type' => 'TEXT', 'null' => true],
                'handover_by_employee_id' => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                    'null'     => true,
                    'comment'  => 'Petugas penyerah',
                ],
                'handover_by_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                // BAST pengembalian
                'return_number' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 100,
                    'null'       => true,
                    'unique'     => true,
                    'comment'    => 'Nomor BAST pengembalian',
                ],
                'return_date' => ['type' => 'DATE', 'null' => true],
                'return_condition' => ['type' => 'TEXT', 'null' => true, 'comment' => 'Kondisi/kelengkapan saat kembali'],
                'return_notes' => ['type' => 'TEXT', 'null' => true],
                'returned_by_employee_id' => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                    'null'     => true,
                    'comment'  => 'Petugas penerima kembali',
                ],
                'returned_by_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'notes' => ['type' => 'TEXT', 'null' => true],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['asset_id', 'status'], false, false, 'idx_bmn_assign_asset_status');
            $this->forge->addKey('user_employee_id', false, false, 'idx_bmn_assign_user');
            $this->forge->addForeignKey('asset_id', 'bmn_assets', 'id', 'CASCADE', 'CASCADE', 'fk_bmn_assign_asset');
            $this->forge->addForeignKey('user_employee_id', 'employees', 'id', 'CASCADE', 'RESTRICT', 'fk_bmn_assign_user');
            $this->forge->addForeignKey('sk_signatory_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_bmn_assign_signatory');
            $this->forge->addForeignKey('handover_by_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_bmn_assign_handover_by');
            $this->forge->addForeignKey('returned_by_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_bmn_assign_return_by');
            $this->forge->createTable('bmn_assignments');
        }

        if (! $this->db->tableExists('bmn_verify_logs')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'asset_id' => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                    'null'     => true,
                    'comment'  => 'NULL jika token tidak ditemukan',
                ],
                'queried_token' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 100,
                ],
                'verified_at' => ['type' => 'TIMESTAMP'],
                'ip_address' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 45,
                    'null'       => true,
                ],
                'user_agent' => [
                    'type' => 'TEXT',
                    'null' => true,
                ],
                'verification_result' => [
                    'type'       => 'ENUM',
                    'constraint' => ['VALID', 'NOT_FOUND'],
                ],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey('verified_at');
            $this->forge->addForeignKey('asset_id', 'bmn_assets', 'id', 'CASCADE', 'SET NULL', 'fk_bmn_verify_asset');
            $this->forge->createTable('bmn_verify_logs');
        }
    }

    public function down()
    {
        $this->forge->dropTable('bmn_verify_logs', true);
        $this->forge->dropTable('bmn_assignments', true);
        $this->forge->dropTable('bmn_maintenances', true);
    }
}

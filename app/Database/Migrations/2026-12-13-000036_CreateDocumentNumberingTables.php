<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Fondasi penomoran dokumen generik (tanpa approval).
 *
 * - document_number_patterns: pola nomor memakai token kurawal, mis.
 *   {seq}/{satker}/{klasifikasi}/{bulan_romawi}/{tahun}. Token segmen
 *   memakai nama segmen bebas (huruf kecil, angka, garis bawah).
 * - document_number_segments: nilai segmen per pola, mis. kode satker.
 * - document_number_counters: urut terakhir per pola per tahun.
 *   UNIQUE(pattern_id, year); dinaikkan hanya oleh service dalam
 *   transaksi dengan kunci baris. Counter tidak pernah diturunkan,
 *   termasuk saat dokumen pemilik nomor dihapus.
 * - document_number_issues: log nomor yang sudah diterbitkan.
 *   UNIQUE(pattern_id, year, sequence_no) dan UNIQUE(number_text)
 *   menjamin nomor final tidak dobel; snapshot pola/segmen disimpan
 *   agar dokumen lama tetap benar walau pola berubah kemudian.
 */
class CreateDocumentNumberingTables extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('document_number_patterns')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'code' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 100,
                    'unique'     => true,
                    'comment'    => 'Kode pola unik, mis. surat_keluar_utama',
                ],
                'name' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'comment'    => 'Nama pola untuk petugas',
                ],
                'template' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 500,
                    'comment'    => 'Template token, mis. {seq}/{satker}/{tahun}',
                ],
                'document_type' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 100,
                    'null'       => true,
                    'comment'    => 'Jenis dokumen pemakai pola (opsional, bebas)',
                ],
                'notes' => ['type' => 'TEXT', 'null' => true],
                'is_active' => [
                    'type'       => 'TINYINT',
                    'constraint' => 1,
                    'default'    => 1,
                ],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->createTable('document_number_patterns');
        }

        if (! $this->db->tableExists('document_number_segments')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'pattern_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                ],
                'segment_code' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 80,
                    'comment'    => 'Nama segmen pada pola, mis. satker',
                ],
                'value_code' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 150,
                    'comment'    => 'Kode yang dicetak, mis. 4210',
                ],
                'value_name' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'null'       => true,
                    'comment'    => 'Nama nilai untuk dropdown petugas',
                ],
                'is_active' => [
                    'type'       => 'TINYINT',
                    'constraint' => 1,
                    'default'    => 1,
                ],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey(['pattern_id', 'segment_code', 'value_code'], 'uq_docnum_segment_value');
            $this->forge->addKey(['pattern_id', 'segment_code'], false, false, 'idx_docnum_segment_pattern');
            $this->forge->addForeignKey('pattern_id', 'document_number_patterns', 'id', 'CASCADE', 'CASCADE', 'fk_docnum_segments_pattern');
            $this->forge->createTable('document_number_segments');
        }

        if (! $this->db->tableExists('document_number_counters')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'pattern_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                ],
                'year' => [
                    'type'       => 'INT',
                    'constraint' => 11,
                    'unsigned'   => true,
                    'comment'    => 'Tahun counter (tahun tanggal dokumen)',
                ],
                'last_sequence' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'default'    => 0,
                    'comment'    => 'Urut terakhir yang sudah diterbitkan',
                ],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey(['pattern_id', 'year'], 'uq_docnum_counter_pattern_year');
            $this->forge->addForeignKey('pattern_id', 'document_number_patterns', 'id', 'CASCADE', 'CASCADE', 'fk_docnum_counter_pattern');
            $this->forge->createTable('document_number_counters');
        }

        if (! $this->db->tableExists('document_number_issues')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'pattern_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                ],
                'year' => [
                    'type'       => 'INT',
                    'constraint' => 11,
                    'unsigned'   => true,
                ],
                'sequence_no' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                ],
                'number_text' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 500,
                    'unique'     => true,
                    'comment'    => 'Nomor final yang sudah diterbitkan',
                ],
                'document_date' => ['type' => 'DATE'],
                'pattern_snapshot' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 500,
                    'comment'    => 'Template pola saat nomor diterbitkan',
                ],
                'segments_snapshot' => [
                    'type' => 'TEXT',
                    'null' => true,
                    'comment' => 'JSON nilai segmen saat diterbitkan',
                ],
                'document_ref_type' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 100,
                    'null'       => true,
                    'comment'    => 'Jenis dokumen pemilik nomor (bebas)',
                ],
                'document_ref_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                    'comment'    => 'ID dokumen pemilik nomor (bebas)',
                ],
                'issued_by_user_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                ],
                'issued_by_name' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'null'       => true,
                ],
                'issued_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey(['pattern_id', 'year', 'sequence_no'], 'uq_docnum_issue_sequence');
            $this->forge->addForeignKey('pattern_id', 'document_number_patterns', 'id', 'CASCADE', 'RESTRICT', 'fk_docnum_issues_pattern');
            $this->forge->createTable('document_number_issues');
        }
    }

    public function down()
    {
        $this->forge->dropTable('document_number_issues', true);
        $this->forge->dropTable('document_number_counters', true);
        $this->forge->dropTable('document_number_segments', true);
        $this->forge->dropTable('document_number_patterns', true);
    }
}

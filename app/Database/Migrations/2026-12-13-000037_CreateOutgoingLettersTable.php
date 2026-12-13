<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Surat Keluar (tanpa approval) — pencatatan surat keluar satker.
 *
 * Alur: draft (belum bernomor, dapat diedit) -> terbitkan: nomor
 * dirakit oleh DocumentNumberService dari pola penomoran terpilih +
 * nilai segmen {klasifikasi} dkk, disimpan ke number_text dan
 * terkunci. Nomor yang sudah terbit tidak pernah diubah/diubah ulang
 * walau suratnya dihapus (counter + log issues tidak diturunkan).
 *
 * - outgoing_letters: satu baris per surat. Status hanya
 *   'draft' | 'issued'. number_pattern_id + snapshot segmen disimpan
 *   agar nomor lama tetap benar walau pola/segmen berubah kemudian.
 * - Penandatangan snapshot (dipilih manual per surat, pola sama
 *   dengan Surat Tugas) dan pemohon (petugas pencatat, snapshot).
 */
class CreateOutgoingLettersTable extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('outgoing_letters')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'letter_date' => ['type' => 'DATE', 'comment' => 'Tanggal surat (tahunnya menentukan tahun counter nomor)'],
                'number_pattern_id' => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                    'null'     => true,
                    'comment'  => 'Pola penomoran yang dipakai saat terbit',
                ],
                'number_text' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 500,
                    'null'       => true,
                    'unique'     => true,
                    'comment'    => 'Nomor final dari DocumentNumberService (terkunci setelah terbit)',
                ],
                'number_year' => [
                    'type'     => 'INT',
                    'constraint' => 11,
                    'unsigned' => true,
                    'null'     => true,
                ],
                'number_sequence_no' => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                    'null'     => true,
                ],
                'number_issue_id' => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                    'null'     => true,
                    'comment'  => 'Baris log document_number_issues pemilik nomor',
                ],
                'segments_snapshot' => [
                    'type'    => 'TEXT',
                    'null'    => true,
                    'comment' => 'JSON nilai segmen saat nomor diterbitkan',
                ],
                'status' => [
                    'type'       => 'ENUM',
                    'constraint' => ['draft', 'issued'],
                    'default'    => 'draft',
                    'comment'    => 'draft = belum bernomor; issued = nomor final terkunci',
                ],
                'subject' => ['type' => 'VARCHAR', 'constraint' => 255, 'comment' => 'Perihal surat'],
                'destination_text' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'comment'    => 'Tujuan surat (instansi/orang, teks bebas)',
                ],
                'classification_code' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 150,
                    'null'       => true,
                    'comment'    => 'Kode klasifikasi yang dicetak pada nomor (snapshot segmen)',
                ],
                'summary' => ['type' => 'TEXT', 'null' => true, 'comment' => 'Isi ringkas surat'],
                'legal_basis' => ['type' => 'TEXT', 'null' => true],
                'attachment_note' => [
                    'type'    => 'VARCHAR',
                    'constraint' => 255,
                    'null'    => true,
                    'comment' => 'Keterangan lampiran tercetak (mis. 1 berkas)',
                ],
                'notes' => ['type' => 'TEXT', 'null' => true, 'comment' => 'Catatan internal petugas'],
                // Penandatangan (snapshot; dipilih manual per surat)
                'signature_employee_id' => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                    'null'     => true,
                ],
                'signature_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'signature_nip' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
                'signature_position' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                // Pembuat draft (snapshot)
                'created_by_employee_id' => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                    'null'     => true,
                ],
                'created_by_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'issued_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'issued_by_user_id' => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                    'null'     => true,
                ],
                'issued_by_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['status', 'letter_date'], false, false, 'idx_outgoing_status_date');
            $this->forge->addUniqueKey(['number_pattern_id', 'number_year', 'number_sequence_no'], 'uq_outgoing_pattern_year_seq');
            $this->forge->addForeignKey('number_pattern_id', 'document_number_patterns', 'id', 'CASCADE', 'SET NULL', 'fk_outgoing_pattern');
            $this->forge->addForeignKey('number_issue_id', 'document_number_issues', 'id', 'CASCADE', 'SET NULL', 'fk_outgoing_issue');
            $this->forge->addForeignKey('signature_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_outgoing_signatory');
            $this->forge->addForeignKey('created_by_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_outgoing_creator');
            $this->forge->createTable('outgoing_letters');
        }
    }

    public function down()
    {
        $this->forge->dropTable('outgoing_letters', true);
    }
}

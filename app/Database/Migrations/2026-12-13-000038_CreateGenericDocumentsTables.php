<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Modul generik Dokumen & SK (tanpa approval).
 *
 * Satu modul untuk semua dokumen tahunan (SK Tim SAKIP, Reviu SAKIP,
 * Pengelola Keuangan, Tim Perpustakaan, BAST, dst.) — bukan modul per
 * jenis:
 *
 * - document_templates: jenis dokumen. Menyimpan pola penomoran
 *   default (opsional), penandatangan default (opsional), masa
 *   berlaku default dalam bulan (0 = tanpa masa berlaku), dan
 *   struktur isi SK.
 * - documents: satu dokumen. Nomor manual (diinput petugas dan
 *   terkunci) ATAU otomatis dari DocumentNumberService saat
 *   diterbitkan (pola dipilih per dokumen). Penandatangan dipilih
 *   manual per dokumen dan disimpan snapshot. Masa berlaku:
 *   valid_from..valid_until (NULL = tanpa masa berlaku); kedaluwarsa
 *   dihitung aplikasi dari tanggal hari ini (server) — tidak ada
 *   kolom status kedaluwarsa yang bisa basi.
 * - document_members: anggota tim/pihak pada dokumen (snapshot
 *   pegawai + peran bebas: Ketua/Sekretaris/Anggota/Pihak Pertama/
 *   Pihak Kedua dst.). Dipakai daftar tim pada SK dan pihak pada BAST.
 */
class CreateGenericDocumentsTables extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('document_templates')) {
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
                    'comment'    => 'Kode jenis dokumen unik, mis. sk_tim_sakip',
                ],
                'name' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'comment'    => 'Nama jenis dokumen untuk petugas',
                ],
                'document_kind' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 100,
                    'null'       => true,
                    'comment'    => 'Kategori bebas, mis. SK Tim / Pergantian / BAST',
                ],
                'number_pattern_id' => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                    'null'     => true,
                    'comment'  => 'Pola nomor default (opsional; dokumen tetap bisa memilih pola lain)',
                ],
                'default_signatory_employee_id' => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                    'null'     => true,
                    'comment'  => 'Penandatangan default (opsional; dokumen bisa memilih lain)',
                ],
                'default_signatory_position_text' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'null'       => true,
                    'comment'    => 'Teks jabatan penandatangan default bila snapshot kosong',
                ],
                'default_validity_months' => [
                    'type'     => 'INT',
                    'constraint' => 11,
                    'unsigned' => true,
                    'default'  => 0,
                    'comment'  => 'Masa berlaku default dalam bulan (0 = tanpa masa berlaku)',
                ],
                'structure_text' => [
                    'type'    => 'TEXT',
                    'null'    => true,
                    'comment' => 'Struktur isi SK (dasar/menetapkan/menimbang dst.)',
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
            $this->forge->addForeignKey('number_pattern_id', 'document_number_patterns', 'id', 'CASCADE', 'SET NULL', 'fk_doc_tpl_pattern');
            $this->forge->addForeignKey('default_signatory_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_doc_tpl_signatory');
            $this->forge->createTable('document_templates');
        }

        if (! $this->db->tableExists('documents')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'template_id' => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                    'comment'  => 'Jenis dokumen (template)',
                ],
                'template_name_snapshot' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'comment'    => 'Nama jenis dokumen saat dokumen dibuat',
                ],
                'title' => ['type' => 'VARCHAR', 'constraint' => 255, 'comment' => 'Judul dokumen'],
                'document_date' => ['type' => 'DATE', 'comment' => 'Tanggal dokumen (tahunnya menentukan tahun counter nomor otomatis)'],
                'number_mode' => [
                    'type'       => 'ENUM',
                    'constraint' => ['manual', 'auto'],
                    'default'    => 'manual',
                    'comment'    => 'Cara nomor diperoleh: manual dari petugas atau otomatis dari pola',
                ],
                'number_text' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 500,
                    'null'       => true,
                    'unique'     => true,
                    'comment'    => 'Nomor final (manual atau auto; terkunci setelah terbit)',
                ],
                'number_pattern_id' => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                    'null'     => true,
                    'comment'  => 'Pola yang dipakai (mode auto)',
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
                    'comment'  => 'Baris log document_number_issues (mode auto)',
                ],
                'segments_snapshot' => [
                    'type'    => 'TEXT',
                    'null'    => true,
                    'comment' => 'JSON nilai segmen saat nomor otomatis diterbitkan',
                ],
                'status' => [
                    'type'       => 'ENUM',
                    'constraint' => ['draft', 'issued'],
                    'default'    => 'draft',
                    'comment'    => 'draft = belum terbit; issued = nomor final terkunci',
                ],
                'valid_from' => ['type' => 'DATE', 'null' => true, 'comment' => 'Berlaku mulai (NULL = mengikuti tanggal dokumen)'],
                'valid_until' => ['type' => 'DATE', 'null' => true, 'comment' => 'Berlaku sampai (NULL = tanpa masa berlaku)'],
                'legal_basis' => ['type' => 'TEXT', 'null' => true, 'comment' => 'Dasar/menimbang'],
                'content_text' => ['type' => 'TEXT', 'null' => true, 'comment' => 'Isi utama dokumen'],
                'considerations_text' => ['type' => 'TEXT', 'null' => true, 'comment' => 'Menimbang'],
                'attachment_note' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'notes' => ['type' => 'TEXT', 'null' => true, 'comment' => 'Catatan internal petugas'],
                // Penandatangan (snapshot; dipilih manual per dokumen)
                'signature_employee_id' => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                    'null'     => true,
                ],
                'signature_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'signature_nip' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
                'signature_position' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                // Pembuat (snapshot)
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
            $this->forge->addKey(['status', 'document_date'], false, false, 'idx_documents_status_date');
            $this->forge->addKey(['template_id'], false, false, 'idx_documents_template');
            $this->forge->addKey(['valid_until'], false, false, 'idx_documents_valid_until');
            $this->forge->addUniqueKey(['number_pattern_id', 'number_year', 'number_sequence_no'], 'uq_documents_pattern_year_seq');
            $this->forge->addForeignKey('template_id', 'document_templates', 'id', 'CASCADE', 'RESTRICT', 'fk_documents_template');
            $this->forge->addForeignKey('number_pattern_id', 'document_number_patterns', 'id', 'CASCADE', 'SET NULL', 'fk_documents_pattern');
            $this->forge->addForeignKey('number_issue_id', 'document_number_issues', 'id', 'CASCADE', 'SET NULL', 'fk_documents_issue');
            $this->forge->addForeignKey('signature_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_documents_signatory');
            $this->forge->addForeignKey('created_by_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_documents_creator');
            $this->forge->createTable('documents');
        }

        if (! $this->db->tableExists('document_members')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'document_id' => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                ],
                'employee_id' => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                    'null'     => true,
                    'comment'  => 'Pegawai terkait (NULL = pihak non-pegawai, nama bebas di snapshot)',
                ],
                'role_text' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 100,
                    'comment'    => 'Peran bebas: Ketua/Sekretaris/Anggota/Pihak Pertama/Pihak Kedua',
                ],
                'sequence_no' => [
                    'type'     => 'INT',
                    'constraint' => 11,
                    'unsigned' => true,
                    'default'  => 1,
                ],
                // Snapshot identitas saat dokumen dibuat/anggota ditambah
                'member_name' => ['type' => 'VARCHAR', 'constraint' => 255],
                'member_nip' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
                'member_rank_grade' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
                'member_position_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'member_work_unit_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['document_id', 'sequence_no'], false, false, 'idx_doc_members_order');
            $this->forge->addForeignKey('document_id', 'documents', 'id', 'CASCADE', 'CASCADE', 'fk_doc_members_document');
            $this->forge->addForeignKey('employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_doc_members_employee');
            $this->forge->createTable('document_members');
        }
    }

    public function down()
    {
        $this->forge->dropTable('document_members', true);
        $this->forge->dropTable('documents', true);
        $this->forge->dropTable('document_templates', true);
    }
}

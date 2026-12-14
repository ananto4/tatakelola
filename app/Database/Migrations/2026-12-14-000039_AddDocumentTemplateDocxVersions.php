<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Template DOCX custom per jenis dokumen (Dokumen & SK).
 *
 * Setiap upload template menjadi satu versi immutable:
 * - document_template_versions: satu berkas .docx yang diunggah,
 *   disimpan privat di writable/uploads/document-templates/ dengan
 *   nama acak. Daftar variabel {{...}} terdeteksi disimpan sebagai
 *   JSON. Versi aktif jenis = baris dengan id terbesar pada template
 *   itu (tidak ada kolom penanda aktif agar tidak basi).
 * - documents.template_version_id: snapshot versi template yang
 *   dipakai dokumen. Diisi dari versi aktif jenis saat draft dibuat
 *   dan dikunci saat diterbitkan (issued tidak berubah walau jenis
 *   kemudian memakai versi baru).
 * - document_templates.current_template_version_id: cache versi
 *   aktif (nullable; NULL = memakai layout standar dari kode).
 *   Diverifikasi controller dari baris versi terbesar saat dipakai.
 */
class AddDocumentTemplateDocxVersions extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('document_template_versions')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'template_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'comment'    => 'Jenis dokumen pemilik template',
                ],
                'file_name_asli' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'comment'    => 'Nama berkas asli saat diunggah (tampilan saja)',
                ],
                'file_path' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'comment'    => 'Path relatif terhadap WRITEPATH, mis. uploads/document-templates/xxx.docx',
                ],
                'file_size_bytes' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'default'    => 0,
                ],
                'sha256' => [
                    'type'       => 'CHAR',
                    'constraint' => 64,
                    'comment'    => 'SHA-256 berkas template untuk integritas',
                ],
                'detected_variables_json' => [
                    'type'    => 'TEXT',
                    'null'    => true,
                    'comment' => 'JSON daftar variabel {{...}} terdeteksi di word/document.xml',
                ],
                'uploaded_by_employee_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                ],
                'uploaded_by_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['template_id'], false, false, 'idx_doc_tpl_versions_template');
            $this->forge->addForeignKey('template_id', 'document_templates', 'id', 'CASCADE', 'CASCADE', 'fk_doc_tpl_versions_template');
            $this->forge->addForeignKey('uploaded_by_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_doc_tpl_versions_uploader');
            $this->forge->createTable('document_template_versions');
        }

        if (! $this->db->fieldExists('current_template_version_id', 'document_templates')) {
            $this->forge->addColumn('document_templates', [
                'current_template_version_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                    'after'      => 'number_pattern_id',
                    'comment'    => 'Versi template DOCX aktif (NULL = layout standar dari kode)',
                ],
            ]);
            $this->db->query("ALTER TABLE document_templates ADD CONSTRAINT fk_doc_tpl_current_version "
                . "FOREIGN KEY (current_template_version_id) REFERENCES document_template_versions(id) "
                . "ON DELETE SET NULL ON UPDATE CASCADE");
        }

        if (! $this->db->fieldExists('template_version_id', 'documents')) {
            $this->forge->addColumn('documents', [
                'template_version_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                    'after'      => 'template_id',
                    'comment'    => 'Snapshot versi template DOCX dipakai dokumen (NULL = layout standar)',
                ],
            ]);
            $this->db->query("ALTER TABLE documents ADD CONSTRAINT fk_documents_template_version "
                . "FOREIGN KEY (template_version_id) REFERENCES document_template_versions(id) "
                . "ON DELETE SET NULL ON UPDATE CASCADE");
            $this->forge->addKey('template_version_id', false, false, 'idx_documents_template_version');
        }
    }

    public function down()
    {
        // Urutan aman: lepas FK snapshot dulu, lalu kolom, terakhir tabel versi.
        try {
            $this->db->query('ALTER TABLE documents DROP FOREIGN KEY fk_documents_template_version');
        } catch (\Throwable $e) {
        }
        try {
            $this->db->query('ALTER TABLE document_templates DROP FOREIGN KEY fk_doc_tpl_current_version');
        } catch (\Throwable $e) {
        }
        if ($this->db->fieldExists('template_version_id', 'documents')) {
            $this->forge->dropColumn('documents', 'template_version_id');
        }
        if ($this->db->fieldExists('current_template_version_id', 'document_templates')) {
            $this->forge->dropColumn('document_templates', 'current_template_version_id');
        }
        $this->forge->dropTable('document_template_versions', true);
    }
}

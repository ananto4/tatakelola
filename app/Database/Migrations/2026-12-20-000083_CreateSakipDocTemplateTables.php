<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Template DOCX custom untuk cetakan dokumen SAKIP (daftar IKU + target
 * Perjanjian Kinerja, Word & PDF).
 *
 * Satu jenis dokumen ('iku_pk') per satker; unggahan menjadi versi
 * immutable yang disimpan privat di writable/uploads/sakip-doc-templates/.
 * Versi aktif = current_version_id pada baris jenisnya (NULL = layout
 * bawaan dari kode). Pola sama dengan modul BMN, ST/SPPD, dan Renja.
 */
class CreateSakipDocTemplateTables extends Migration
{
    public function up(): void
    {
        if (! $this->db->tableExists('sakip_doc_templates')) {
            $this->forge->addField([
                'id' => [
                    'type' => 'BIGINT', 'constraint' => 20,
                    'unsigned' => true, 'auto_increment' => true,
                ],
                'doc_type' => [
                    'type' => 'ENUM', 'constraint' => ['iku_pk'],
                    'comment' => 'Jenis dokumen SAKIP: daftar IKU + target PK',
                ],
                'current_version_id' => [
                    'type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true,
                    'comment' => 'Versi template aktif (NULL = layout bawaan dari kode)',
                ],
                'updated_by_employee_id' => [
                    'type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true,
                ],
                'updated_by_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey('doc_type', 'uq_sakip_doc_tpl_type');
            $this->forge->addForeignKey('updated_by_employee_id', 'employees', 'id', 'SET NULL', 'CASCADE', 'fk_sakip_doc_tpl_updater');
            $this->forge->createTable('sakip_doc_templates');
        }

        if (! $this->db->tableExists('sakip_doc_template_versions')) {
            $this->forge->addField([
                'id' => [
                    'type' => 'BIGINT', 'constraint' => 20,
                    'unsigned' => true, 'auto_increment' => true,
                ],
                'template_id' => [
                    'type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true,
                    'comment' => 'Pemilik template',
                ],
                'file_name_asli' => ['type' => 'VARCHAR', 'constraint' => 255],
                'file_path' => [
                    'type' => 'VARCHAR', 'constraint' => 255,
                    'comment' => 'Relatif terhadap WRITEPATH, mis. uploads/sakip-doc-templates/xxx.docx',
                ],
                'file_size_bytes' => [
                    'type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'default' => 0,
                ],
                'sha256' => ['type' => 'CHAR', 'constraint' => 64],
                'detected_variables_json' => ['type' => 'TEXT', 'null' => true],
                'uploaded_by_employee_id' => [
                    'type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true,
                ],
                'uploaded_by_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey('template_id', false, false, 'idx_sakip_doc_tpl_ver_template');
            $this->forge->addForeignKey('template_id', 'sakip_doc_templates', 'id', 'CASCADE', 'CASCADE', 'fk_sakip_doc_tpl_ver_template');
            $this->forge->addForeignKey('uploaded_by_employee_id', 'employees', 'id', 'SET NULL', 'SET NULL', 'fk_sakip_doc_tpl_ver_uploader');
            $this->forge->createTable('sakip_doc_template_versions');
        }
    }

    public function down(): void
    {
        if ($this->db->tableExists('sakip_doc_template_versions')) {
            $this->forge->dropTable('sakip_doc_template_versions');
        }
        if ($this->db->tableExists('sakip_doc_templates')) {
            $this->forge->dropTable('sakip_doc_templates');
        }
    }
}
<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Template DOCX custom untuk cetakan Word modul Surat Tugas & SPPD
 * (pola template Dokumen & SK / BMN).
 *
 * Dua jenis dokumen: Surat Tugas (st) dan SPPD (sppd). Setiap unggahan
 * menjadi satu versi immutable yang disimpan privat di
 * writable/uploads/travel-doc-templates/; versi aktif per jenis =
 * current_version_id pada baris jenisnya (NULL = pakai layout bawaan
 * dari kode). Tidak ada snapshot per dokumen: cetak selalu memakai
 * versi aktif saat dicetak, sehingga ST/SPPD lama tetap bisa dicetak
 * walau template belum ada / hilang (fallback ke layout bawaan).
 *
 * Cetakan gabungan banyak SPPD dalam satu berkas tetap memakai layout
 * bawaan TravelDocumentDocx (merge multi-render tidak didukung).
 */
class CreateTravelDocTemplateTables extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('travel_doc_templates')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'doc_type' => [
                    'type'       => 'ENUM',
                    'constraint' => ['st', 'sppd'],
                    'comment'    => 'Jenis dokumen Travel: Surat Tugas / SPPD',
                ],
                'current_version_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                    'comment'    => 'Versi template aktif (NULL = layout bawaan dari kode)',
                ],
                'updated_by_employee_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                ],
                'updated_by_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey('doc_type', 'uq_travel_doc_tpl_type');
            $this->forge->addForeignKey('updated_by_employee_id', 'employees', 'id', 'SET NULL', 'CASCADE', 'fk_travel_doc_tpl_updater');
            $this->forge->createTable('travel_doc_templates');
        }

        if (! $this->db->tableExists('travel_doc_template_versions')) {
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
                    'comment'    => 'Path relatif terhadap WRITEPATH, mis. uploads/travel-doc-templates/xxx.docx',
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
                    'comment'    => 'SET NULL saat pegawai dihapus: riwayat versi tidak ikut hilang',
                ],
                'uploaded_by_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey('template_id', false, false, 'idx_travel_doc_tpl_ver_template');
            $this->forge->addForeignKey('template_id', 'travel_doc_templates', 'id', 'CASCADE', 'CASCADE', 'fk_travel_doc_tpl_ver_template');
            $this->forge->addForeignKey('uploaded_by_employee_id', 'employees', 'id', 'SET NULL', 'SET NULL', 'fk_travel_doc_tpl_ver_uploader');
            $this->forge->createTable('travel_doc_template_versions');
        }
    }

    public function down()
    {
        // Urutan aman: tabel anak (FK ke induk) dulu.
        if ($this->db->tableExists('travel_doc_template_versions')) {
            $this->forge->dropTable('travel_doc_template_versions', true);
        }
        if ($this->db->tableExists('travel_doc_templates')) {
            $this->forge->dropTable('travel_doc_templates', true);
        }
    }
}

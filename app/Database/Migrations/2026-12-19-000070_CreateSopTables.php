<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Modul Manajemen SOP (Standar Prosedur Operasional).
 *
 * - sop_categories: master kategori proses SOP (generik, didefinisikan satker).
 * - sops: header SOP per versi. Nomor milik rantai SOP: hanya row root
 *   (parent_id NULL) yang menyimpan number_text; child revisi mewarisi
 *   nomor rantai. Status: draft → issued → superseded/archived.
 * - sop_attachments: berkas prosedur/flowchart privat per SOP
 *   (writable/uploads/sops/{id}/).
 */
class CreateSopTables extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('sop_categories')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'code' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 50,
                ],
                'name' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 150,
                ],
                'description' => [
                    'type' => 'TEXT',
                    'null' => true,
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
            $this->forge->addUniqueKey('code', 'uq_sop_categories_code');
            $this->forge->createTable('sop_categories', true);
        }

        if (! $this->db->tableExists('sops')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'category_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                ],
                'title' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                ],
                'work_unit_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                ],
                'purpose' => [
                    'type' => 'TEXT',
                    'null' => true,
                ],
                'number_text' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 100,
                    'null'       => true,
                    'comment'    => 'Nomor rantai SOP; hanya row root (parent_id NULL) yang menyimpan',
                ],
                'number_mode' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 10,
                    'null'       => true,
                    'comment'    => 'manual/auto saat nomor rantai diterbitkan',
                ],
                'pattern_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                ],
                'number_year' => [
                    'type'       => 'INT',
                    'constraint' => 10,
                    'null'       => true,
                ],
                'sequence_no' => [
                    'type'       => 'INT',
                    'constraint' => 10,
                    'null'       => true,
                ],
                'number_issue_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                ],
                'segments_snapshot' => [
                    'type' => 'TEXT',
                    'null' => true,
                ],
                'version' => [
                    'type'       => 'INT',
                    'constraint' => 10,
                    'unsigned'   => true,
                    'default'    => 1,
                ],
                'parent_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                    'comment'    => 'Versi sebelumnya dalam rantai SOP (revisi)',
                ],
                'status' => [
                    'type'       => 'ENUM',
                    'constraint' => ['draft', 'issued', 'superseded', 'archived'],
                    'default'    => 'draft',
                ],
                'effective_date' => [
                    'type' => 'DATE',
                    'null' => true,
                ],
                'review_date' => [
                    'type' => 'DATE',
                    'null' => true,
                    'comment' => 'Tanggal tinjau ulang; dasar pengingat tinjau (integrasi lanjutan)',
                ],
                'signatory_position' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 150,
                    'null'       => true,
                ],
                'signatory_name' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 150,
                    'null'       => true,
                ],
                'signatory_nip' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 30,
                    'null'       => true,
                ],
                'issued_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'issued_by_user_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                ],
                'issued_by_name' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 150,
                    'null'       => true,
                ],
                'created_by' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                ],
                'updated_by' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                ],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey('status', false, false, 'idx_sops_status');
            $this->forge->addKey('category_id', false, false, 'idx_sops_category');
            $this->forge->addKey('work_unit_id', false, false, 'idx_sops_work_unit');
            $this->forge->addKey('parent_id', false, false, 'idx_sops_parent');
            $this->forge->addUniqueKey('number_text', 'uq_sops_number_text');
            $this->forge->addForeignKey('category_id', 'sop_categories', 'id', 'SET NULL', 'SET NULL', 'fk_sops_category');
            $this->forge->addForeignKey('work_unit_id', 'work_units', 'id', 'SET NULL', 'SET NULL', 'fk_sops_work_unit');
            $this->forge->addForeignKey('parent_id', 'sops', 'id', 'SET NULL', 'SET NULL', 'fk_sops_parent');
            $this->forge->createTable('sops', true);
        }

        if (! $this->db->tableExists('sop_attachments')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'sop_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => false,
                ],
                'label' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 150,
                ],
                'file_name_asli' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                ],
                'file_path' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'comment'    => 'Relatif terhadap writable/, mis. uploads/sops/7/abc.pdf',
                ],
                'mime_type' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 100,
                ],
                'file_size_bytes' => [
                    'type'       => 'INT',
                    'constraint' => 10,
                    'unsigned'   => true,
                    'default'    => 0,
                ],
                'uploaded_by_user_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                ],
                'uploaded_by_name' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 150,
                    'null'       => true,
                ],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey('sop_id', false, false, 'idx_sop_attachments_sop');
            $this->forge->addForeignKey('sop_id', 'sops', 'id', 'CASCADE', 'CASCADE', 'fk_sop_attachments_sop');
            $this->forge->createTable('sop_attachments', true);
        }
    }

    public function down()
    {
        $this->forge->dropTable('sop_attachments', true);
        $this->forge->dropTable('sops', true);
        $this->forge->dropTable('sop_categories', true);
    }
}
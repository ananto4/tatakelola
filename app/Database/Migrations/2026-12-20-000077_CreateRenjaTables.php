<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Matriks Rencana Kerja/RKA (Renja) satker — fondasi fungsi perencanaan.
 *
 * Dua tabel: renja_matrices (satu matriks per tahun anggaran; status
 * draft/disetujui, penanggung jawab opsional, nomor terbit manual/otomatis)
 * dan renja_activities (baris kegiatan: nama, indikator kinerja, target,
 * satuan, volume, pagu indikatif & realisasi rupiah, sumber dana). Tidak
 * ada approval — pengelolaan penuh oleh pemegang renja.manage. Kolom capaian
 * bersifat jembatan ke SAKIP (indikator yang sama dapat diukur bulanan);
 * tidak ada FK ke sakip_* agar modul tetap independen.
 */
class CreateRenjaTables extends Migration
{
    public function up(): void
    {
        if (! $this->db->tableExists('renja_matrices')) {
            $fields = [
                'id' => [
                    'type' => 'BIGINT', 'constraint' => 20,
                    'unsigned' => true, 'auto_increment' => true,
                ],
                'fiscal_year' => ['type' => 'INT', 'constraint' => 4],
                'unit_kerja' => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
                'assigned_employee_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'status' => ['type' => 'ENUM', 'constraint' => ['draft', 'approved'], 'default' => 'draft'],
                'number_text' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
                'issued_date' => ['type' => 'DATE', 'null' => true],
                'notes' => ['type' => 'TEXT', 'null' => true],
                'created_by' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'updated_by' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            ];
            $this->forge->addField($fields);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey('fiscal_year', 'uq_renja_fiscal_year');
            $this->forge->addForeignKey('assigned_employee_id', 'employees', 'id', 'SET NULL', 'CASCADE', 'fk_renja_matrix_assignee');
            $this->forge->createTable('renja_matrices');
        }

        if (! $this->db->tableExists('renja_activities')) {
            $fields = [
                'id' => [
                    'type' => 'BIGINT', 'constraint' => 20,
                    'unsigned' => true, 'auto_increment' => true,
                ],
                'matrix_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
                'name' => ['type' => 'VARCHAR', 'constraint' => 255],
                'indicator' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'target' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'unit_name' => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true],
                'volume' => ['type' => 'DECIMAL', 'constraint' => '12,2', 'null' => true],
                'budget_estimated' => ['type' => 'DECIMAL', 'constraint' => '18,2', 'unsigned' => true, 'null' => true],
                'budget_realized' => ['type' => 'DECIMAL', 'constraint' => '18,2', 'unsigned' => true, 'null' => true],
                'funding_source' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
                'sequence' => ['type' => 'INT', 'constraint' => 10, 'default' => 0],
                'created_at' => ['type' => 'DATETIME', 'null' => true],
                'updated_at' => ['type' => 'DATETIME', 'null' => true],
            ];
            $this->forge->addField($fields);
            $this->forge->addKey('id', true);
            $this->forge->addKey('matrix_id', false, false, 'idx_renja_activity_matrix');
            $this->forge->addForeignKey('matrix_id', 'renja_matrices', 'id', 'CASCADE', 'CASCADE', 'fk_renja_activity_matrix');
            $this->forge->createTable('renja_activities');
        }
    }

    public function down(): void
    {
        if ($this->db->tableExists('renja_activities')) {
            $this->forge->dropForeignKey('renja_activities', 'fk_renja_activity_matrix');
            $this->forge->dropTable('renja_activities');
        }
        if ($this->db->tableExists('renja_matrices')) {
            $this->forge->dropForeignKey('renja_matrices', 'fk_renja_matrix_assignee');
            $this->forge->dropTable('renja_matrices');
        }
    }
}

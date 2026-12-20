<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Modul Register & Tracking Laporan (Pelaporan) — tanpa approval.
 *
 * - report_registers: register laporan wajib satker (LKjIP, laporan kinerja,
 *   laporan ke atasan, dll.): periodisitas, tenggat periode berjalan,
 *   penanggung jawab opsional, dan status pelacakan
 *   belum_disusun → disusun → diserahkan. Saat ditandai diserahkan,
 *   opsi "lanjut ke periode berikutnya" memajukan due_date sesuai
 *   periodisitas dan mengembalikan status ke belum_disusun.
 * - report_files: berkas pendukung privat per register (draf laporan,
 *   bukti serah terima) di writable/uploads/reports/{id}/ — pola
 *   sop_attachments.
 */
class CreateReportRegisterTables extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('report_registers')) {
            $this->forge->addField([
                'id'                    => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'title'                 => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                ],
                'category'              => [
                    'type'       => 'VARCHAR',
                    'constraint' => 100,
                    'null'       => true,
                    'comment'    => 'Jenis/kelompok laporan (teks bebas, mis. LKjIP)',
                ],
                'periodicity'           => [
                    'type'       => 'ENUM',
                    'constraint' => ['insidental', 'harian', 'mingguan', 'bulanan', 'triwulaan', 'semesteran', 'tahunan'],
                    'default'    => 'bulanan',
                ],
                'due_date'              => [
                    'type'    => 'DATE',
                    'null'    => true,
                    'comment' => 'Tenggat periode berjalan; NULL = tanpa tenggat tetap',
                ],
                'assigned_employee_id'  => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                    'null'     => true,
                    'comment'  => 'Penanggung jawab penyusunan (opsional)',
                ],
                'status'                => [
                    'type'     => 'ENUM',
                    'constraint' => ['belum_disusun', 'disusun', 'diserahkan'],
                    'default'  => 'belum_disusun',
                ],
                'last_delivered_at'     => [
                    'type'    => 'TIMESTAMP',
                    'null'    => true,
                    'comment' => 'Waktu penyerahan periode terakhir',
                ],
                'notes'                 => [
                    'type' => 'TEXT',
                    'null' => true,
                ],
                'created_by'            => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                    'null'     => true,
                ],
                'updated_by'            => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                    'null'     => true,
                ],
                'created_at'            => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at'            => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey('status', false, false, 'idx_report_registers_status');
            $this->forge->addKey('due_date', false, false, 'idx_report_registers_due');
            $this->forge->addKey('periodicity', false, false, 'idx_report_registers_periodicity');
            $this->forge->addKey('assigned_employee_id', false, false, 'idx_report_registers_assigned');
            $this->forge->addForeignKey('assigned_employee_id', 'employees', 'id', 'SET NULL', 'SET NULL', 'fk_report_registers_employee');
            $this->forge->createTable('report_registers', true);
        }

        if (! $this->db->tableExists('report_files')) {
            $this->forge->addField([
                'id'                   => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'report_id'            => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                ],
                'label'                => [
                    'type'       => 'VARCHAR',
                    'constraint' => 150,
                ],
                'file_name_asli'       => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                ],
                'file_path'            => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'comment'    => 'Relatif terhadap WRITEPATH: uploads/reports/{id}/{random}',
                ],
                'mime_type'            => [
                    'type'       => 'VARCHAR',
                    'constraint' => 100,
                ],
                'file_size_bytes'      => [
                    'type'     => 'INT',
                    'constraint' => 10,
                    'unsigned' => true,
                    'default'  => 0,
                ],
                'uploaded_by_user_id'  => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                    'null'     => true,
                ],
                'uploaded_by_name'     => [
                    'type'       => 'VARCHAR',
                    'constraint' => 150,
                    'null'       => true,
                ],
                'created_at'           => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at'           => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey('report_id', false, false, 'idx_report_files_report');
            $this->forge->addForeignKey('report_id', 'report_registers', 'id', 'CASCADE', 'CASCADE', 'fk_report_files_report');
            $this->forge->createTable('report_files', true);
        }
    }

    public function down()
    {
        if ($this->db->tableExists('report_files')) {
            $this->forge->dropForeignKey('report_files', 'fk_report_files_report');
            $this->forge->dropTable('report_files', true);
        }
        if ($this->db->tableExists('report_registers')) {
            $this->forge->dropForeignKey('report_registers', 'fk_report_registers_employee');
            $this->forge->dropTable('report_registers', true);
        }
    }
}

<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Izin Keluar Kantor (versi rencana, tanpa pencatatan kejadian nyata).
 *
 * Pegawai keluar kantor sementara di jam kerja lalu kembali di hari yang
 * sama, atau pulang lebih awal. Modul ini berbeda dari Cuti (tidak
 * memotong saldo, cukup persetujuan atasan langsung) dan dari Surat Tugas
 * & SPPD (untuk keperluan lokal/pribadi singkat, tanpa menginap).
 *
 * - office_exit_permits: satu baris per pengajuan. Status:
 *   draft → pending_supervisor → approved/rejected; cancelled.
 *   Tipe 'sementara' wajib jam kembali rencana; 'pulang_awal' tanpa jam
 *   kembali. Nomor izin manual/otomatis terkunci saat pengajuan.
 *   Pemohon dan atasan disimpan sebagai snapshot agar riwayat tetap benar
 *   walau data pegawai berubah kemudian.
 *
 * Pencatatan actual_exit_at/actual_return_at dan status "lewat waktu
 * kembali" sengaja TIDAK dibuat pada versi ini (skip sesuai desain).
 */
class CreateOfficeExitPermitsTable extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('office_exit_permits')) {
            $this->forge->addField([
                'id' => [
                    'type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true,
                ],
                'permit_number' => [
                    'type' => 'VARCHAR', 'constraint' => 100, 'null' => true, 'unique' => true,
                    'comment' => 'Nomor izin (manual/otomatis, terkunci saat pengajuan)',
                ],
                'number_mode' => [
                    'type' => 'ENUM', 'constraint' => ['manual', 'auto'], 'default' => 'manual',
                ],
                'number_pattern_id' => [
                    'type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true,
                    'comment' => 'Pola penomoran dipakai saat nomor otomatis diterbitkan',
                ],
                'number_year' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'number_sequence_no' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'number_issue_id' => [
                    'type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true,
                    'comment' => 'Baris log document_number_issues pemilik nomor',
                ],
                'segments_snapshot' => [
                    'type' => 'TEXT', 'null' => true,
                    'comment' => 'JSON nilai segmen saat nomor diterbitkan',
                ],
                'employee_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
                'snapshot_employee_name' => ['type' => 'VARCHAR', 'constraint' => 255],
                'snapshot_employee_nip' => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true],
                'snapshot_position_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'snapshot_work_unit_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'snapshot_supervisor_employee_id' => [
                    'type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true,
                ],
                'snapshot_supervisor_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'snapshot_supervisor_nip' => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true],
                'category' => [
                    'type' => 'ENUM', 'constraint' => ['pribadi', 'dinas_lokal', 'lainnya'], 'default' => 'pribadi',
                    'comment' => 'Keperluan: pribadi / dinas lokal / lainnya',
                ],
                'type' => [
                    'type' => 'ENUM', 'constraint' => ['sementara', 'pulang_awal'], 'default' => 'sementara',
                    'comment' => 'Sementara = keluar lalu kembali; pulang_awal = pulang lebih awal',
                ],
                'reason' => ['type' => 'TEXT'],
                'destination' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'exit_date' => ['type' => 'DATE'],
                'exit_time' => ['type' => 'TIME', 'comment' => 'Jam rencana keluar'],
                'expected_return_time' => [
                    'type' => 'TIME', 'null' => true,
                    'comment' => 'Jam rencana kembali (wajib untuk sementara; kosong untuk pulang_awal)',
                ],
                'status' => [
                    'type' => 'ENUM',
                    'constraint' => ['draft', 'pending_supervisor', 'approved', 'rejected', 'cancelled'],
                    'default' => 'draft',
                ],
                'submitted_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'decided_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'decided_by_employee_id' => [
                    'type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true,
                ],
                'decision_note' => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
                'cancelled_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'cancelled_by_employee_id' => [
                    'type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true,
                ],
                'cancel_reason' => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['employee_id', 'exit_date'], false, false, 'idx_exit_permits_emp_date');
            $this->forge->addKey(['status', 'exit_date'], false, false, 'idx_exit_permits_status_date');
            $this->forge->addKey(['snapshot_supervisor_employee_id', 'status'], false, false, 'idx_exit_permits_sup_status');
            $this->forge->addForeignKey('employee_id', 'employees', 'id', 'CASCADE', 'RESTRICT', 'fk_exit_permits_emp');
            $this->forge->addForeignKey('snapshot_supervisor_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_exit_permits_sup');
            $this->forge->addForeignKey('decided_by_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_exit_permits_decided_by');
            $this->forge->addForeignKey('cancelled_by_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_exit_permits_cancelled_by');
            $this->forge->createTable('office_exit_permits');
        }
    }

    public function down()
    {
        $this->forge->dropTable('office_exit_permits', true);
    }
}

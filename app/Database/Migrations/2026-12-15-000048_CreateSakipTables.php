<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Modul SAKIP — Pengumpulan Capaian Kinerja Bulanan.
 *
 * Kerangka SAKIP (Perpres 29/2014, PermenPANRB 53/2014) tingkat satker:
 *   Sasaran Strategis (SS) → Indikator Kinerja (IKU) → Perjanjian
 *   Kinerja (PK) tahunan → target per IKU per tahun (snapshot PK)
 *   → realisasi PIC per BULAN (periode dibuka pengelola) →
 *   verifikasi per IKU → rekap bulanan/triwulanan/tahunan otomatis
 *   (agregasi sum/average/latest sesuai metode IKU).
 *
 * - sakip_strategic_goals: Sasaran Strategis.
 * - sakip_indicators: IKU master (unit, metode agregasi, PIC &
 *   verifikator sebagai snapshot pegawai).
 * - sakip_performance_agreements: Perjanjian Kinerja per tahun
 *   (draft/active/closed).
 * - sakip_indicator_targets: snapshot IKU+PIC+verifikator ke PK
 *   dengan target tahunan.
 * - sakip_indicator_monthly_targets: target bulanan opsional
 *   (kosong = target_year/12).
 * - sakip_collection_periods: periode pengumpulan bulanan yang
 *   dibuka pengelola (PIC hanya mengisi bulan open).
 * - sakip_achievements: satu realisasi per IKU per bulan
 *   (draft/submitted/verified/correction/cancelled), unik
 *   (target, tahun, bulan); target bulan disimpan snapshot.
 * - sakip_evidence_attachments: bukti privat per laporan
 *   (writable/uploads/sakip/{achievement_id}/).
 *
 * Penilaian/predikat resmi SAKIP tetap di ranah evaluator
 * (KemenPANRB); modul ini hanya mengumpulkan capaian & bukti.
 */
class CreateSakipTables extends Migration
{
    public function up()
    {
        // ----------------------------------------------------------------
        // Sasaran Strategis
        // ----------------------------------------------------------------
        if (! $this->db->tableExists('sakip_strategic_goals')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'code' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 30,
                    'comment'    => 'Kode Sasaran Strategis unik, mis. SS1',
                ],
                'title' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'comment'    => 'Judul Sasaran Strategis',
                ],
                'description' => [
                    'type' => 'TEXT',
                    'null' => true,
                ],
                'sort_order' => [
                    'type'       => 'INT',
                    'constraint' => 11,
                    'unsigned'   => true,
                    'default'    => 0,
                ],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey(['code'], 'uq_sakip_goals_code');
            $this->forge->createTable('sakip_strategic_goals');
        }

        // ----------------------------------------------------------------
        // Indikator Kinerja (IKU) master
        // ----------------------------------------------------------------
        if (! $this->db->tableExists('sakip_indicators')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'goal_id' => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                    'null'     => true,
                    'comment'  => 'Sasaran Strategis induk (NULL = berdiri sendiri)',
                ],
                'code' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 30,
                    'comment'    => 'Kode IKU unik, mis. IKU.01',
                ],
                'name' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'comment'    => 'Nama indikator kinerja',
                ],
                'unit' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 50,
                    'comment'    => 'Satuan: persen, berkas, laporan, orang, dst',
                ],
                'aggregation_method' => [
                    'type'       => 'ENUM',
                    'constraint' => ['sum', 'average', 'latest'],
                    'default'    => 'sum',
                    'comment'    => 'sum = jumlah bulanan; average = rata-rata bulanan; latest = nilai bulan terakhir',
                ],
                'unit_cost' => [
                    'type'       => 'DECIMAL',
                    'constraint' => '15,2',
                    'null'       => true,
                    'comment'    => 'Harga satuan opsional (efisiensi anggaran, tidak dihitung di MVP)',
                ],
                'calculation_method' => [
                    'type' => 'TEXT',
                    'null' => true,
                    'comment' => 'Definisi operasional / rumus indikator',
                ],
                'pic_employee_id' => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                    'null'     => true,
                    'comment'  => 'Penanggung jawab pengisian realisasi (snapshot nama di pic_name)',
                ],
                'pic_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'pic_nip' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
                'verifier_employee_id' => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                    'null'     => true,
                    'comment'  => 'Verifikator realisasi IKU ini (snapshot nama di verifier_name)',
                ],
                'verifier_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'verifier_nip' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
                'is_active' => [
                    'type'       => 'TINYINT',
                    'constraint' => 1,
                    'default'    => 1,
                ],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey(['code'], 'uq_sakip_indicators_code');
            $this->forge->addKey(['pic_employee_id'], false, false, 'idx_sakip_indicators_pic');
            $this->forge->addKey(['verifier_employee_id'], false, false, 'idx_sakip_indicators_verifier');
            $this->forge->addForeignKey('goal_id', 'sakip_strategic_goals', 'id', 'CASCADE', 'SET NULL', 'fk_sakip_indicators_goal');
            $this->forge->addForeignKey('pic_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_sakip_indicators_pic');
            $this->forge->addForeignKey('verifier_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_sakip_indicators_verifier');
            $this->forge->createTable('sakip_indicators');
        }

        // ----------------------------------------------------------------
        // Perjanjian Kinerja tahunan
        // ----------------------------------------------------------------
        if (! $this->db->tableExists('sakip_performance_agreements')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'year' => [
                    'type'       => 'INT',
                    'constraint' => 11,
                    'unsigned'   => true,
                    'comment'    => 'Tahun Perjanjian Kinerja (unik)',
                ],
                'title' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'comment'    => 'Judul dokumen PK, mis. Perjanjian Kinerja 2026',
                ],
                'status' => [
                    'type'       => 'ENUM',
                    'constraint' => ['draft', 'active', 'closed'],
                    'default'    => 'draft',
                    'comment'    => 'draft = disusun; active = berlaku (target terkunci); closed = selesai',
                ],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey(['year'], 'uq_sakip_agreements_year');
            $this->forge->createTable('sakip_performance_agreements');
        }

        // ----------------------------------------------------------------
        // Target per IKU per tahun (snapshot PK)
        // ----------------------------------------------------------------
        if (! $this->db->tableExists('sakip_indicator_targets')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'agreement_id' => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                ],
                'indicator_id' => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                    'null'     => true,
                    'comment'  => 'IKU master asal snapshot (NULL bila IKU dihapus)',
                ],
                'strategic_goal_id' => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                    'null'     => true,
                ],
                'goal_code_snapshot' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
                'goal_title_snapshot' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'code_snapshot' => ['type' => 'VARCHAR', 'constraint' => 30],
                'name_snapshot' => ['type' => 'VARCHAR', 'constraint' => 255],
                'unit_snapshot' => ['type' => 'VARCHAR', 'constraint' => 50],
                'aggregation_snapshot' => [
                    'type'       => 'ENUM',
                    'constraint' => ['sum', 'average', 'latest'],
                    'default'    => 'sum',
                ],
                'pic_employee_id' => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                    'null'     => true,
                ],
                'pic_name_snapshot' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'pic_nip_snapshot' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
                'verifier_employee_id' => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                    'null'     => true,
                ],
                'verifier_name_snapshot' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'verifier_nip_snapshot' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
                'target_year' => [
                    'type'       => 'DECIMAL',
                    'constraint' => '15,4',
                    'comment'    => 'Target tahunan (dari Perjanjian Kinerja)',
                ],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey(['agreement_id', 'indicator_id'], 'uq_sakip_targets_agree_ind');
            $this->forge->addKey(['agreement_id'], false, false, 'idx_sakip_targets_agree');
            $this->forge->addKey(['pic_employee_id'], false, false, 'idx_sakip_targets_pic');
            $this->forge->addKey(['verifier_employee_id'], false, false, 'idx_sakip_targets_verifier');
            $this->forge->addForeignKey('agreement_id', 'sakip_performance_agreements', 'id', 'CASCADE', 'CASCADE', 'fk_sakip_targets_agree');
            $this->forge->addForeignKey('indicator_id', 'sakip_indicators', 'id', 'CASCADE', 'SET NULL', 'fk_sakip_targets_ind');
            $this->forge->addForeignKey('strategic_goal_id', 'sakip_strategic_goals', 'id', 'CASCADE', 'SET NULL', 'fk_sakip_targets_goal');
            $this->forge->addForeignKey('pic_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_sakip_targets_pic');
            $this->forge->addForeignKey('verifier_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_sakip_targets_verifier');
            $this->forge->createTable('sakip_indicator_targets');
        }

        // ----------------------------------------------------------------
        // Target bulanan opsional per IKU per tahun
        // ----------------------------------------------------------------
        if (! $this->db->tableExists('sakip_indicator_monthly_targets')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'target_id' => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                ],
                'month' => [
                    'type'       => 'TINYINT',
                    'constraint' => 3,
                    'unsigned'   => true,
                    'comment'    => '1..12',
                ],
                'target_value' => [
                    'type'       => 'DECIMAL',
                    'constraint' => '15,4',
                ],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey(['target_id', 'month'], 'uq_sakip_monthly_target');
            $this->forge->addForeignKey('target_id', 'sakip_indicator_targets', 'id', 'CASCADE', 'CASCADE', 'fk_sakip_monthly_target');
            $this->forge->createTable('sakip_indicator_monthly_targets');
        }

        // ----------------------------------------------------------------
        // Periode pengumpulan bulanan
        // ----------------------------------------------------------------
        if (! $this->db->tableExists('sakip_collection_periods')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'period_year' => [
                    'type'       => 'INT',
                    'constraint' => 11,
                    'unsigned'   => true,
                ],
                'period_month' => [
                    'type'       => 'TINYINT',
                    'constraint' => 3,
                    'unsigned'   => true,
                    'comment'    => '1..12',
                ],
                'opens_on' => [
                    'type' => 'DATE',
                    'null' => true,
                    'comment' => 'Tanggal periode dibuka (NULL = langsung boleh)',
                ],
                'deadline' => [
                    'type' => 'DATE',
                    'null' => true,
                    'comment' => 'Batas akhir pengisian (sesudah ini pengajuan ditolak)',
                ],
                'status' => [
                    'type'       => 'ENUM',
                    'constraint' => ['open', 'closed'],
                    'default'    => 'open',
                ],
                'notes' => ['type' => 'TEXT', 'null' => true],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey(['period_year', 'period_month'], 'uq_sakip_periods_ym');
            $this->forge->createTable('sakip_collection_periods');
        }

        // ----------------------------------------------------------------
        // Realisasi bulanan per IKU (inti pengumpulan)
        // ----------------------------------------------------------------
        if (! $this->db->tableExists('sakip_achievements')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'target_id' => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                ],
                'period_year' => [
                    'type'       => 'INT',
                    'constraint' => 11,
                    'unsigned'   => true,
                ],
                'period_month' => [
                    'type'       => 'TINYINT',
                    'constraint' => 3,
                    'unsigned'   => true,
                    'comment'    => '1..12',
                ],
                'target_month_snapshot' => [
                    'type'       => 'DECIMAL',
                    'constraint' => '15,4',
                    'null'       => true,
                    'comment'    => 'Target bulan ini saat laporan dibuat (bulanan eksplisit atau target_year/12)',
                ],
                'realization_value' => [
                    'type'       => 'DECIMAL',
                    'constraint' => '15,4',
                    'null'       => true,
                ],
                'realization_note' => [
                    'type' => 'TEXT',
                    'null' => true,
                    'comment' => 'Penjelasan capaian / kendala (wajib bila di bawah target)',
                ],
                'evidence_link' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 500,
                    'null'       => true,
                    'comment'    => 'Tautan bukti eksternal opsional (drive/SIPP)',
                ],
                'status' => [
                    'type'       => 'ENUM',
                    'constraint' => ['draft', 'submitted', 'verified', 'correction', 'cancelled'],
                    'default'    => 'draft',
                ],
                'submitted_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'submitted_by_employee_id' => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                    'null'     => true,
                    'comment'  => 'PIC yang mengisi laporan',
                ],
                'submitted_by_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'verified_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'verified_by_employee_id' => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                    'null'     => true,
                ],
                'verified_by_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'verification_note' => [
                    'type' => 'TEXT',
                    'null' => true,
                    'comment' => 'Catatan verifikasi (wajib bila correction)',
                ],
                'cancelled_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'cancelled_by_employee_id' => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                    'null'     => true,
                ],
                'cancel_reason' => ['type' => 'TEXT', 'null' => true],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey(['target_id', 'period_year', 'period_month'], 'uq_sakip_ach_target_ym');
            $this->forge->addKey(['status', 'period_year', 'period_month'], false, false, 'idx_sakip_ach_status_period');
            $this->forge->addKey(['submitted_by_employee_id'], false, false, 'idx_sakip_ach_submitter');
            $this->forge->addForeignKey('target_id', 'sakip_indicator_targets', 'id', 'CASCADE', 'CASCADE', 'fk_sakip_ach_target');
            $this->forge->addForeignKey('submitted_by_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_sakip_ach_submitter');
            $this->forge->addForeignKey('verified_by_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_sakip_ach_verifier');
            $this->forge->addForeignKey('cancelled_by_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_sakip_ach_canceller');
            $this->forge->createTable('sakip_achievements');
        }

        // ----------------------------------------------------------------
        // Bukti pendukung privat per laporan
        // ----------------------------------------------------------------
        if (! $this->db->tableExists('sakip_evidence_attachments')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'achievement_id' => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                ],
                'label' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'null'       => true,
                    'comment'    => 'Keterangan bebas berkas',
                ],
                'file_name_asli' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                ],
                'file_path' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 500,
                    'comment'    => 'Path relatif writable/uploads/sakip/{achievement_id}/...',
                ],
                'mime_type' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 100,
                    'null'       => true,
                ],
                'file_size_bytes' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'default'    => 0,
                ],
                'uploaded_by_employee_id' => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                    'null'     => true,
                ],
                'uploaded_by_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'sort_order' => [
                    'type'       => 'INT',
                    'constraint' => 11,
                    'unsigned'   => true,
                    'default'    => 0,
                ],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['achievement_id'], false, false, 'idx_sakip_evidence_ach');
            $this->forge->addForeignKey('achievement_id', 'sakip_achievements', 'id', 'CASCADE', 'CASCADE', 'fk_sakip_evidence_ach');
            $this->forge->addForeignKey('uploaded_by_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_sakip_evidence_uploader');
            $this->forge->createTable('sakip_evidence_attachments');
        }
    }

    public function down()
    {
        $this->forge->dropTable('sakip_evidence_attachments', true);
        $this->forge->dropTable('sakip_achievements', true);
        $this->forge->dropTable('sakip_collection_periods', true);
        $this->forge->dropTable('sakip_indicator_monthly_targets', true);
        $this->forge->dropTable('sakip_indicator_targets', true);
        $this->forge->dropTable('sakip_performance_agreements', true);
        $this->forge->dropTable('sakip_indicators', true);
        $this->forge->dropTable('sakip_strategic_goals', true);
    }
}

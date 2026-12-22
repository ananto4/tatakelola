<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Monitor Backup — skema pemantauan hasil cron sinkronisasi eksternal (3 tabel).
 *
 * Beda tujuan dengan modul "Backup Database" (database_backups = dump DB
 * aplikasi): modul ini menerima laporan berkala via REST api/v1/backup/report
 * (Bearer token env backup.api.token) dari skrip di server lain (mis.
 * sync-sipp.sh di VPS) dan menyimpan hasilnya per job:
 *
 * - backup_jobs         registrasi job (auto-register dari report pertama;
 *                       label/ambang/toggle editabel dari panel)
 * - backup_runs         hasil per eksekusi (idempoten via client_run_key;
 *                       flag notifiedanti-notifikasi dobel saat retry)
 * - backup_run_targets  hasil per target sinkronisasi (sumber rsync)
 *
 * Semua kolom datetime memakai DATETIME — bukan TIMESTAMP — agar bebas batas
 * 2038 dan bebas konversi zona implisit. started_at/finished_at bersifat
 * informatif (jam server pelapor); perhitungan staleness dan periode laporan
 * (bulanan/triwulanan/tahunan) memakai runs.created_at = waktu terima server.
 */
class AddBackupMonitorTables extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('backup_jobs')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'job_key' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 64,
                    'comment'    => 'Identifier stabil dari skrip (mis. sync-sipp); [a-z0-9._-]',
                ],
                'label' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 150,
                    'null'       => true,
                    'comment'    => 'Nama tampilan (default = job_key; editabel dari panel)',
                ],
                'stale_hours' => [
                    'type'       => 'INT',
                    'constraint' => 11,
                    'unsigned'   => true,
                    'default'    => 26,
                    'comment'    => 'Tanpa report selama X jam => STALE (watchdog, cap notif 1x/hari)',
                ],
                'is_active' => [
                    'type'       => 'TINYINT',
                    'constraint' => 1,
                    'default'    => 1,
                    'comment'    => '0 = kecuali dari watchdog & notifikasi (report tetap dicatat)',
                ],
                'last_stale_notified_at' => [
                    'type'    => 'DATETIME',
                    'null'    => true,
                    'comment' => 'Waktu notif stale terakhir (throttle cap harian per job)',
                ],
                'created_at' => ['type' => 'DATETIME', 'null' => true],
                'updated_at' => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey('job_key');
            $this->forge->createTable('backup_jobs');
        }

        if (! $this->db->tableExists('backup_runs')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'job_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'comment'    => 'FK ke backup_jobs (auto-register dari field job payload)',
                ],
                'client_run_key' => [
                    'type'       => 'CHAR',
                    'constraint' => 36,
                    'comment'    => 'UUID per eksekusi dari skrip — kunci idempoten/retry',
                ],
                'source_host' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 150,
                    'null'       => true,
                    'comment'    => 'Host sumber pelapor (mis. root@192.168.10.10)',
                ],
                'status' => [
                    'type'       => 'ENUM',
                    'constraint' => ['ok', 'failed', 'skipped', 'error'],
                    'default'    => 'ok',
                    'comment'    => 'ok berhasil; failed ada target gagal; skipped flock-lock; error sebelum loop (SSH dsb.)',
                ],
                'exit_code' => [
                    'type'    => 'INT',
                    'constraint' => 11,
                    'null'    => true,
                    'comment' => 'Exit code skrip di server pelapor (NULL bila tidak dikirim)',
                ],
                'fail_count' => [
                    'type'       => 'INT',
                    'constraint' => 11,
                    'unsigned'   => true,
                    'default'    => 0,
                    'comment'    => 'Dihitung SERVER dari targets (tidak dipercaya dari klien)',
                ],
                'target_total' => [
                    'type'       => 'INT',
                    'constraint' => 11,
                    'unsigned'   => true,
                    'default'    => 0,
                    'comment'    => 'Dihitung SERVER dari jumlah targets valid',
                ],
                'started_at' => [
                    'type'    => 'DATETIME',
                    'null'    => true,
                    'comment' => 'Jam mulai versi server pelapor (informatif)',
                ],
                'finished_at' => [
                    'type'    => 'DATETIME',
                    'null'    => true,
                    'comment' => 'Jam selesai versi server pelapor (informatif)',
                ],
                'note' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'null'       => true,
                    'comment'    => 'Ringkasan baris log pelapor (mis. "=== Selesai sync (gagal: 2) ===")',
                ],
                'notified' => [
                    'type'       => 'TINYINT',
                    'constraint' => 1,
                    'default'    => 0,
                    'comment'    => '1 = notifikasi masalah run ini sudah dikirim (retry tidak dobel)',
                ],
                'created_at' => [
                    'type'    => 'DATETIME',
                    'null'    => true,
                    'comment' => 'Waktu TERIMA oleh server — dasar staleness & periode laporan',
                ],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey('client_run_key');
            $this->forge->addKey(['job_id', 'created_at']);
            $this->forge->addKey('created_at');
            // Urutan argumen CI4: (on_update, on_delete) — hapus job harus
            // CASCADE agar riwayat run-nya ikut hilang bersama.
            $this->forge->addForeignKey('job_id', 'backup_jobs', 'id', 'RESTRICT', 'CASCADE', 'fk_mb_runs_job');
            $this->forge->createTable('backup_runs');
        }

        if (! $this->db->tableExists('backup_run_targets')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'run_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'comment'    => 'FK ke backup_runs (CASCADE ikut hilang bila run di-prune)',
                ],
                'source_path' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'comment'    => 'Path sumber sinkronisasi (mis. /var/www/html/menpan)',
                ],
                'dest_path' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'null'       => true,
                    'comment'    => 'Path tujuan lokal',
                ],
                'status' => [
                    'type'    => 'ENUM',
                    'constraint' => ['ok', 'fail'],
                    'default' => 'ok',
                ],
                'exit_code' => [
                    'type'    => 'INT',
                    'constraint' => 11,
                    'null'    => true,
                    'comment' => 'Exit code rsync target ini (NULL bila tidak dikirim)',
                ],
                'message' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'null'       => true,
                    'comment'    => 'Pesan diagnostics singkat (potongan stderr rsync)',
                ],
                'created_at' => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey('run_id');
            // ON DELETE CASCADE wajib: prune retensi menghapus run dan
            // targets-nya harus ikut hilang (bukan RESTRICT yang menggagalkan).
            $this->forge->addForeignKey('run_id', 'backup_runs', 'id', 'RESTRICT', 'CASCADE', 'fk_mb_targets_run');
            $this->forge->createTable('backup_run_targets');
        }
    }

    public function down()
    {
        // Anak dulu agar FK tidak menghalau.
        foreach (['backup_run_targets', 'backup_runs', 'backup_jobs'] as $table) {
            if ($this->db->tableExists($table)) {
                $this->forge->dropTable($table);
            }
        }
    }
}
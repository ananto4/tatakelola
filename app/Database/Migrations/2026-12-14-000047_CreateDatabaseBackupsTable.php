<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Backup Database — log pembuatan & manifest cadangan (v1.0.72).
 *
 * database_backups mencatat setiap cadangan yang dibuat modul Backup
 * (manual, pra-update, pra-restore, atau cron `backup:create`): berkas
 * .sql.gz, arsip writable/uploads (.zip), snapshot kode pra-update, dan
 * hash SHA-256-nya. Berkas fisik tersimpan privat di writable/backups/
 * dan tidak pernah masuk paket update (allowlist updater hanya
 * app/, public/assets/, trio rilis, README.md).
 *
 * Tabel ini sendiri ikut ter-dump seperti tabel lain; sesudah restore,
 * baris log dari dump yang dipulihkan dapat tertimpa DB saat itu (wajar —
 * manifest .json di disk tetap menjadi sumber kebenaran daftar cadangan).
 */
class CreateDatabaseBackupsTable extends Migration
{
    public function up()
    {
        if ($this->db->tableExists('database_backups')) {
            return;
        }

        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'constraint'     => 20,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'filename' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'comment'    => 'Nama berkas dump .sql.gz di writable/backups/',
            ],
            'files_filename' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
                'comment'    => 'Arsip writable/uploads (.zip) pendamping; NULL bila gagal/ dilewati',
            ],
            'label' => [
                'type'       => 'VARCHAR',
                'constraint' => 120,
                'null'       => true,
            ],
            'type' => [
                'type'       => 'ENUM',
                'constraint' => ['manual', 'pre_update', 'pre_restore', 'cron'],
                'default'    => 'manual',
            ],
            'app_build' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
                'comment'    => 'Build aplikasi saat backup dibuat (VersionCheck lokal)',
            ],
            'target_build' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
                'comment'    => 'Build tujuan khusus type=pre_update (rollback kode trio+berkas)',
            ],
            'database_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'null'       => true,
            ],
            'table_count' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
            ],
            'row_count' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'null'       => true,
                'comment'    => 'Total baris yang ter-dump',
            ],
            'size_bytes' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'null'       => true,
                'comment'    => 'Ukuran berkas .sql.gz',
            ],
            'files_size_bytes' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'null'       => true,
            ],
            'sha256' => [
                'type'       => 'CHAR',
                'constraint' => 64,
                'null'       => true,
            ],
            'files_sha256' => [
                'type'       => 'CHAR',
                'constraint' => 64,
                'null'       => true,
            ],
            'code_snapshot' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 0,
                'comment'    => '1 bila snapshot trio+berkas rilis pra-update ikut disimpan (rollback kode)',
            ],
            'created_by' => [
                'type'       => 'VARCHAR',
                'constraint' => 120,
                'null'       => true,
                'comment'    => 'Username pembuat (session); cron untuk perintah CLI',
            ],
            'status' => [
                'type'       => 'ENUM',
                'constraint' => ['success', 'failed', 'restored'],
                'default'    => 'success',
            ],
            'notes' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
            'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('created_at');
        $this->forge->addKey('type');
        $this->forge->createTable('database_backups');
    }

    public function down()
    {
        $this->forge->dropTable('database_backups', true);
    }
}

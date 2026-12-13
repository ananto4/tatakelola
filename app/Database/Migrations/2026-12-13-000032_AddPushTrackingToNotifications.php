<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Pencatatan status push FCM pada baris inbox yang sudah ada:
 *  - `push_status`: pending|sent|failed|invalid_token|no_token|not_configured
 *  - `push_attempts`: jumlah percobaan kirim (untuk batas retry)
 *  - `push_last_error`: pesan error terakhir (tanpa token kredensial)
 *  - `push_sent_at`: waktu push terakhir berhasil terkirim
 *
 * Bukan outbox: inbox tetap sumber kebenaran dan push tetap dicoba
 * sinkron sesudah insert. Kolom ini hanya memberi visibilitas hasil
 * kirim dan dasar command `notifications:retry` untuk yang gagal.
 * Baris lama (sebelum migrasi) ditandai 'legacy' dengan attempts=1:
 * push-nya sudah pernah dicoba sinkron satu kali oleh kode lama,
 * hanya hasilnya yang tidak terekam. Baris legacy TIDAK ikut retry
 * massal agar tidak mengirim push basi berhari-hari kemudian; isi
 * inbox-nya tetap utuh. Baris baru selalu mulai pending/attempts=0.
 */
class AddPushTrackingToNotifications extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('notifications')) {
            return;
        }

        if (! $this->db->fieldExists('push_status', 'notifications')) {
            $this->forge->addColumn('notifications', [
                'push_status' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 20,
                    'default'    => 'pending',
                    'comment'    => 'pending|sent|failed|invalid_token|no_token|not_configured',
                    'after'      => 'read_at',
                ],
            ]);
        }

        if (! $this->db->fieldExists('push_attempts', 'notifications')) {
            $this->forge->addColumn('notifications', [
                'push_attempts' => [
                    'type'       => 'INT',
                    'constraint' => 11,
                    'unsigned'   => true,
                    'default'    => 0,
                    'comment'    => 'Jumlah percobaan push FCM',
                    'after'      => 'push_status',
                ],
            ]);
        }

        if (! $this->db->fieldExists('push_last_error', 'notifications')) {
            $this->forge->addColumn('notifications', [
                'push_last_error' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'null'       => true,
                    'comment'    => 'Pesan error push terakhir (tidak memuat token)',
                    'after'      => 'push_attempts',
                ],
            ]);
        }

        if (! $this->db->fieldExists('push_sent_at', 'notifications')) {
            $this->forge->addColumn('notifications', [
                'push_sent_at' => [
                    'type'    => 'TIMESTAMP',
                    'null'    => true,
                    'comment' => 'Waktu push FCM terakhir berhasil',
                    'after'   => 'push_last_error',
                ],
            ]);
        }

        // Index untuk query retry (status + attempts, tertua dulu).
        try {
            $this->db->query(
                'CREATE INDEX idx_notif_push_retry ON notifications (push_status, push_attempts, created_at)'
            );
        } catch (\Throwable $e) {
            // Index sudah ada / tidak didukung: abaikan, retry tetap jalan tanpa index.
            log_message('warning', 'Migrasi 000032: index idx_notif_push_retry dilewati: ' . $e->getMessage());
        }

        // Backfill baris lama -> legacy (lihat docblock di atas).
        try {
            $this->db->query(
                "UPDATE notifications SET push_status = 'legacy', push_attempts = 1 WHERE push_status = 'pending' AND push_attempts = 0"
            );
        } catch (\Throwable $e) {
            log_message('warning', 'Migrasi 000032: backfill legacy dilewati: ' . $e->getMessage());
        }
    }

    public function down()
    {
        if (! $this->db->tableExists('notifications')) {
            return;
        }

        foreach (['push_sent_at', 'push_last_error', 'push_attempts', 'push_status'] as $column) {
            if ($this->db->fieldExists($column, 'notifications')) {
                $this->forge->dropColumn('notifications', $column);
            }
        }
    }
}

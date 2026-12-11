<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Inbox notifikasi dalam aplikasi (v1.0.25):
 *  - `notifications`: satu baris per penerima (user_id), dibaca lewat
 *    badge di topbar + halaman panel/notifikasi.
 *  - `users.onesignal_id`: ID subscription perangkat OneSignal (Web Push),
 *    nullable; push hanya dikirim bila terisi DAN kredensial OneSignal
 *    dikonfigurasi di .env (onesignal.app_id / onesignal.rest_api_key).
 *
 * Tanpa FK ke users/leave_requests agar riwayat notifikasi tetap ada
 * setelah akun/pengajuan dihapus (pola sama dengan audit_logs).
 */
class CreateNotificationsTable extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('notifications')) {
            $this->forge->addField([
                'id'            => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
                'user_id'       => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
                'type'          => ['type' => 'VARCHAR', 'constraint' => 40],
                'title'         => ['type' => 'VARCHAR', 'constraint' => 150],
                'body'          => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
                'url'           => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
                'is_read'       => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
                'read_at'       => ['type' => 'TIMESTAMP', 'null' => true],
                'created_at'    => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at'    => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['user_id', 'is_read'], false, false, 'idx_notif_user_read');
            $this->forge->addKey('created_at');
            $this->forge->createTable('notifications');
        }

        if (! $this->db->fieldExists('onesignal_id', 'users')) {
            $this->forge->addColumn('users', [
                'onesignal_id' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 100,
                    'null'       => true,
                    'comment'    => 'OneSignal subscription ID perangkat (Web Push); null = belum opt-in',
                    'after'      => 'remember_token_hash',
                ],
            ]);
        }
    }

    public function down()
    {
        if ($this->db->fieldExists('onesignal_id', 'users')) {
            $this->forge->dropColumn('users', 'onesignal_id');
        }
        $this->forge->dropTable('notifications', true);
    }
}

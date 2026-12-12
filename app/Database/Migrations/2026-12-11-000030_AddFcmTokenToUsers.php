<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Token FCM perangkat (v1.0.29):
 *  - `users.fcm_token`: registration token Firebase Cloud Messaging
 *    (Web Push) perangkat terakhir yang opt-in, nullable VARCHAR(255).
 *  - Kolom `users.onesignal_id` (migrasi 000029) TIDAK dihapus: push
 *    OneSignal tetap dikirim sebagai fallback server sampai semua
 *    perangkat opt-in ulang di FCM (kolom di-null-kan manual oleh admin
 *    bila OneSignal sudah tidak dipakai).
 *
 * Kirim FCM (HTTP v1) hanya berjalan bila `.env` punya:
 *   fcm.project_id, fcm.vapid_public_key, fcm.service_account_file
 * (lihat App\Libraries\FcmClient). Inbox dalam aplikasi tetap sumber
 * kebenaran; push FCM murni pengantar tampil.
 */
class AddFcmTokenToUsers extends Migration
{
    public function up()
    {
        if (! $this->db->fieldExists('fcm_token', 'users')) {
            $this->forge->addColumn('users', [
                'fcm_token' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'null'       => true,
                    'comment'    => 'FCM registration token perangkat (Web Push); null = belum opt-in',
                    'after'      => 'onesignal_id',
                ],
            ]);
        }
    }

    public function down()
    {
        if ($this->db->fieldExists('fcm_token', 'users')) {
            $this->forge->dropColumn('users', 'fcm_token');
        }
    }
}

<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Hapus total OneSignal (v1.0.32):
 *  - `users.onesignal_id` (migrasi 000029) di-drop. Push sekarang hanya
 *    FCM lewat `users.fcm_token` (migrasi 000030); tidak ada lagi
 *    fallback server OneSignal, UI aktivasi, endpoint perangkat,
 *    service worker, maupun kredensial `onesignal.*` di `.env`.
 */
class DropOnesignalIdFromUsers extends Migration
{
    public function up()
    {
        if ($this->db->fieldExists('onesignal_id', 'users')) {
            $this->forge->dropColumn('users', 'onesignal_id');
        }
    }

    public function down()
    {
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
}

<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Registrasi push FCM multi-perangkat (Opsi B):
 *  - `user_fcm_devices`: SATU baris per perangkat per user — token unik,
 *    info platform/browser/OS hasil parsing User-Agent + client hints saat
 *    registrasi, label manusia-ready ("Chrome · Android · Mobile"), dan
 *    last_seen_at. Pengingat/rapat/persetujuan kini dikirim ke SEMUA
 *    perangkat(user), bukan hanya kolom tunggal users.fcm_token yang
 *    tertimpa perangkat terakhir.
 *  - Backfill token lama dari users.fcm_token (bila terisi) agar pendaftaran
 *    sebelumnya tidak hilang; kolom users.fcm_token SENGAJA dipertahankan
 *    sebagai artefak legacy (tidak lagi dibaca/ditulis kode aplikasi).
 *  - FK user_id CASCADE: akun dihapus -> registrasi perangkat ikut hilang.
 */
class CreateUserFcmDevices extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('user_fcm_devices')) {
            $this->forge->addField([
                'id'           => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
                'user_id'      => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
                'token'        => ['type' => 'VARCHAR', 'constraint' => 255],
                'platform'     => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true, 'comment' => 'desktop|mobile|tablet|unknown'],
                'browser'      => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
                'os'           => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
                'device_label' => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
                'user_agent'   => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'last_seen_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'created_at'   => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at'   => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey('token', 'uq_user_fcm_devices_token');
            $this->forge->addKey('user_id', false, false, 'idx_user_fcm_devices_user');
            $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE', 'fk_user_fcm_devices_user');
            $this->forge->createTable('user_fcm_devices', true);
        }

        // Backfill registrasi lama (token tunggal) — aman terhadap duplikat.
        if ($this->db->fieldExists('fcm_token', 'users')) {
            try {
                $this->db->query(
                    'INSERT IGNORE INTO user_fcm_devices
                        (user_id, token, platform, device_label, last_seen_at, created_at, updated_at)
                     SELECT u.id, u.fcm_token, \'unknown\', \'Perangkat lama (migrasi)\', NULL, NOW(), NOW()
                       FROM users u
                      WHERE u.fcm_token IS NOT NULL AND u.fcm_token <> \'\''
                );
            } catch (\Throwable $e) {
                log_message('warning', 'Migrasi 000073: backfill fcm_token dilewati: ' . $e->getMessage());
            }
        }
    }

    public function down()
    {
        $this->forge->dropTable('user_fcm_devices', true);
    }
}

<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Tabel wa_settings — konfigurasi modul integrasi WhatsApp (singleton, satu baris).
 *
 * - enabled      : master toggle (0 = mati: push keluar di-skip + endpoint chat
 *                  menolak sopan). Default 0 — admin yang mengaktifkan.
 * - api_url      : URL API WhatsApp custom (kosong = fallback env wa.bot.url).
 * - api_provider : provider kirim; saat ini hanya 'bot' (wa-client send1) yang
 *                  diimplementasi, lainnya di-skip "belum didukung".
 * - test_number  : nomor tujuan tombol "Kirim Pesan Uji" di panel.
 *
 * Token Bearer TIDAK disimpan di sini — tetap di .env (wa.bot.token keluar,
 * wa.api.token masuk). Panel hanya menampilkan status terpasang/belum.
 */
class AddWaSettingsTable extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'           => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
            'enabled'      => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'api_url'      => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'api_provider' => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'bot'],
            'test_number'  => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'created_at'   => ['type' => 'DATETIME', 'null' => true],
            'updated_at'   => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->createTable('wa_settings', true);

        // Singleton default (nonaktif) — admin yang mengaktifkan lewat panel.
        if ((int) $this->db->table('wa_settings')->countAllResults() === 0) {
            $this->db->table('wa_settings')->insert([
                'enabled'      => 0,
                'api_provider' => 'bot',
                'created_at'   => date('Y-m-d H:i:s'),
            ]);
        }
    }

    public function down(): void
    {
        $this->forge->dropTable('wa_settings', true);
    }
}
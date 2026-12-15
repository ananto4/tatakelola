<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Buku Tamu (v1.0.78):
 *  - guest_purposes         master tujuan kunjungan (dikelola petugas)
 *  - guest_visits           satu kunjungan; sumber: petugas (manual) atau publik (form QR)
 *  - guestbook_sessions     sesi aktivasi form publik per petugas (token + expiry)
 *  - guestbook_settings     titik GPS satker + radius (default 100 m)
 *
 * Alur: publik isi form (tanpa pilihan pegawai) -> antrean petugas ->
 * petugas pilih pegawai (atau tanpa pegawai) -> notif FCM ke pegawai ->
 * pegawai konfirmasi -> notif ke petugas. Tamu tanpa pegawai tetap dicatat.
 */
class CreateGuestbookTables extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'         => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'name'       => ['type' => 'VARCHAR', 'constraint' => 100],
            'is_active'  => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'sort_order' => ['type' => 'INT', 'default' => 0],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['is_active', 'sort_order'], false, false, 'idx_guest_purposes_active');
        $this->forge->createTable('guest_purposes', true);

        $this->forge->addField([
            'id'                    => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'visitor_name'          => ['type' => 'VARCHAR', 'constraint' => 150],
            'visitor_type'          => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'perorangan'],
            'organization'          => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
            'address'               => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'phone'                 => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
            'email'                 => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
            'purpose_id'            => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
            'purpose_name'          => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
            'purpose_text'          => ['type' => 'TEXT', 'null' => true],
            'party_count'           => ['type' => 'INT', 'default' => 1],
            'vehicle_plate'         => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'employee_id'           => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
            'employee_name'         => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
            'employee_position_name' => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
            'assigned_by'           => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
            'assigned_at'           => ['type' => 'DATETIME', 'null' => true],
            'confirmed_by'          => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
            'confirmed_at'          => ['type' => 'DATETIME', 'null' => true],
            'status'                => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'menunggu'],
            'source'                => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'officer'],
            'source_ip'             => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
            'latitude'              => ['type' => 'DECIMAL', 'constraint' => '10,7', 'null' => true],
            'longitude'             => ['type' => 'DECIMAL', 'constraint' => '10,7', 'null' => true],
            'distance_m'            => ['type' => 'INT', 'null' => true],
            'checked_in_at'         => ['type' => 'DATETIME', 'null' => true],
            'checked_out_at'        => ['type' => 'DATETIME', 'null' => true],
            'checked_out_by'        => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
            'created_by'            => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
            'notes'                 => ['type' => 'TEXT', 'null' => true],
            'created_at'            => ['type' => 'DATETIME', 'null' => true],
            'updated_at'            => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['status', 'created_at'], false, false, 'idx_guest_visits_status');
        $this->forge->addKey('employee_id', false, false, 'idx_guest_visits_employee');
        $this->forge->addKey('purpose_id', false, false, 'idx_guest_visits_purpose');
        $this->forge->createTable('guest_visits', true);

        $this->forge->addField([
            'id'          => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'token'       => ['type' => 'VARCHAR', 'constraint' => 64],
            'created_by'  => ['type' => 'BIGINT', 'unsigned' => true],
            'expires_at'  => ['type' => 'DATETIME'],
            'revoked_at'  => ['type' => 'DATETIME', 'null' => true],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('token', false, true, 'uniq_guestbook_token');
        $this->forge->addKey(['created_by', 'expires_at'], false, false, 'idx_guestbook_session_owner');
        $this->forge->createTable('guestbook_sessions', true);

        $this->forge->addField([
            'id'            => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'latitude'      => ['type' => 'DECIMAL', 'constraint' => '10,7', 'null' => true],
            'longitude'     => ['type' => 'DECIMAL', 'constraint' => '10,7', 'null' => true],
            'radius_m'      => ['type' => 'INT', 'default' => 100],
            'location_name' => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
            'updated_by'    => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
            'updated_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->createTable('guestbook_settings', true);

        // Master tujuan bawaan (idempoten: hanya bila tabel masih kosong).
        $count = (int) ($this->db->table('guest_purposes')->countAllResults() ?? 0);
        if ($count === 0) {
            $now = date('Y-m-d H:i:s');
            $rows = [];
            foreach (['Konsultasi / koordinasi', 'Mengantar berkas / dokumen', 'Urusan perkara / layanan publik', 'Undangan / rapat', 'Lainnya'] as $i => $name) {
                $rows[] = ['name' => $name, 'is_active' => 1, 'sort_order' => $i + 1, 'created_at' => $now, 'updated_at' => $now];
            }
            $this->db->table('guest_purposes')->insertBatch($rows);
        }
        if ((int) ($this->db->table('guestbook_settings')->countAllResults() ?? 0) === 0) {
            $this->db->table('guestbook_settings')->insert([
                'radius_m' => 100,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        }
    }

    public function down(): void
    {
        $this->forge->dropTable('guestbook_settings', true);
        $this->forge->dropTable('guestbook_sessions', true);
        $this->forge->dropTable('guest_visits', true);
        $this->forge->dropTable('guest_purposes', true);
    }
}

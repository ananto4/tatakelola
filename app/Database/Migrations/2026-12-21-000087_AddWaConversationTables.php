<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Tahap 2 WhatsApp — state percakapan (wa_conversations) + log push keluar
 * (wa_push_log). Dipakai WaApiController (alur chat) & WaPushService
 * (notifikasi app -> bot). Tanpa FK employee_id di log (sengaja: jejak
 * tetap tersimpan meski pegawai dihapus; hindari kewajiban tipe FK identik).
 */
class AddWaConversationTables extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'         => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
            'phone'      => ['type' => 'VARCHAR', 'constraint' => 20],
            'step'       => ['type' => 'VARCHAR', 'constraint' => 30],
            'payload'    => ['type' => 'TEXT', 'null' => true],
            'expires_at' => ['type' => 'DATETIME'],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['phone'], 'uq_wa_conversations_phone');
        $this->forge->createTable('wa_conversations', true);

        $this->forge->addField([
            'id'          => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
            'employee_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'phone'       => ['type' => 'VARCHAR', 'constraint' => 20],
            'message'     => ['type' => 'TEXT', 'null' => true],
            'ok'          => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'http_code'   => ['type' => 'SMALLINT', 'null' => true],
            'error'       => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('phone');
        $this->forge->createTable('wa_push_log', true);
    }

    public function down(): void
    {
        $this->forge->dropTable('wa_push_log', true);
        $this->forge->dropTable('wa_conversations', true);
    }
}
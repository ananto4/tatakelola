<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * WhatsApp — aturan jawaban otomatis kustom (kata kunci -> balasan, gaya FAQ).
 *
 * Pelengkap balasan bawaan bot (WaApiController): aturan dikelola admin dari
 * panel Pengaturan WhatsApp (wa.manage) dan HANYA dicocokkan bila tidak ada
 * percakapan aktif, tidak ada pemicu transaksi, serta tidak ada intent sistem
 * /angka menu bawaan yang cocok. Pencocokan v1 exact-match setelah normalisasi
 * (trim + huruf kecil + spasi tunggal) — sengaja tanpa mode contains agar
 * aturan tidak mungkin membajak kata kunci layanan bawaan.
 *
 * - keyword  pemicu ternormalisasi — UNIQUE; bentrok dengan kata bawaan
 *            (escape, angka menu, intent layanan, pemicu transaksi) ditolak
 *            saat simpan (validasi di WaAutoReplyService).
 * - reply    teks balasan bot (<= 1000 karakter, divalidasi di panel).
 * - hits     penghitung pemakaian per aturan (naik tiap exact-match) —
 *            analitik gratis mana FAQ yang paling sering dipakai.
 *
 * Tanpa retensi/prune: ini data master yang bertahan sampai admin menghapusnya
 * (beda dengan backup_runs yang governed prune retensi). Kolom datetime memakai
 * DATETIME — bukan TIMESTAMP — bebas batas 2038 & konversi zona implisit.
 */
class AddWaAutoReplies extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('wa_auto_replies')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'keyword' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 100,
                    'comment'    => 'Pemicu ternormalisasi (trim+lowercase+spasi tunggal); unik',
                ],
                'reply' => [
                    'type'    => 'TEXT',
                    'comment' => 'Teks balasan bot (maks 1000 karakter)',
                ],
                'is_active' => [
                    'type'       => 'TINYINT',
                    'constraint' => 1,
                    'default'    => 1,
                    'comment'    => '0 = aturan tersimpan tetapi tidak melayani balasan',
                ],
                'hits' => [
                    'type'       => 'INT',
                    'constraint' => 10,
                    'unsigned'    => true,
                    'default'     => 0,
                    'comment'    => 'Penghitung pemakaian (naik tiap exact-match)',
                ],
                'created_at' => ['type' => 'DATETIME', 'null' => true],
                'updated_at' => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey('keyword');
            $this->forge->createTable('wa_auto_replies');
        }
    }

    public function down()
    {
        if ($this->db->tableExists('wa_auto_replies')) {
            $this->forge->dropTable('wa_auto_replies');
        }
    }
}
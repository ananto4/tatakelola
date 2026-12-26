<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * WhatsApp — menu kustom dinamis (nomor 5+).
 *
 * Menu sistem (1-4: cuti, helpdesk, keluar, data) tetap hardcoded di
 * WaApiController untuk keamanan & stabilitas alur inti. Menu kustom (5+)
 * disimpan di tabel ini dan dikelola admin dari panel Pengaturan WhatsApp.
 *
 * - menu_number  nomor yang diketik pegawai (UNIQUE, min 5 — angka 1-4
 *                dipesan untuk menu sistem).
 * - label        teks yang ditampilkan di menu fallback.
 * - action_type  'link' (kirim URL) atau 'text' (kirim teks kustom).
 * - action_value isi aksi: URL lengkap untuk 'link', teks balasan untuk 'text'.
 * - is_active    0 = tersimpan tetapi tidak tampil/tidak melayani.
 * - sort_order   urutan tampil di menu (ASC).
 *
 * Tanpa retensi/prune: data master yang bertahan sampai admin menghapusnya.
 * Kolom datetime memakai DATETIME — bukan TIMESTAMP.
 */
class AddWaMenuItems extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('wa_menu_items')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'menu_number' => [
                    'type'       => 'INT',
                    'constraint' => 5,
                    'unsigned'   => true,
                    'comment'    => 'Nomor menu (min 5; 1-4 dipesan untuk menu sistem)',
                ],
                'label' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 100,
                    'comment'    => 'Teks label yang ditampilkan di menu',
                ],
                'action_type' => [
                    'type'       => 'ENUM',
                    'constraint' => ['link', 'text'],
                    'default'    => 'text',
                    'comment'    => 'Jenis aksi: link (kirim URL) atau text (kirim teks)',
                ],
                'action_value' => [
                    'type'    => 'TEXT',
                    'comment' => 'Nilai aksi: URL lengkap (link) atau teks balasan (text)',
                ],
                'is_active' => [
                    'type'       => 'TINYINT',
                    'constraint' => 1,
                    'default'    => 1,
                    'comment'    => '0 = tidak tampil di menu & tidak melayani',
                ],
                'sort_order' => [
                    'type'       => 'INT',
                    'constraint' => 5,
                    'default'    => 0,
                    'comment'    => 'Urutan tampil (ASC)',
                ],
                'created_at' => ['type' => 'DATETIME', 'null' => true],
                'updated_at' => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey('menu_number');
            $this->forge->createTable('wa_menu_items');
        }
    }

    public function down()
    {
        if ($this->db->tableExists('wa_menu_items')) {
            $this->forge->dropTable('wa_menu_items');
        }
    }
}

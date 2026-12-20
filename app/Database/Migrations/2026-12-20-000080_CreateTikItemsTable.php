<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Modul Daftar Aplikasi & Infrastruktur TI — tanpa approval.
 *
 * tik_items: inventaris perangkat lunak/aplikasi dan perangkat TI non-BMN
 * (server, perangkat jaringan, UPS, dll.). Aset fisik TIK yang tercatat sebagai
 * BMN tetap ranah modul BMN; tabel ini melengkapi yang tidak tercatat aset.
 *
 * - kind        : jenis perangkat (dropdown kurasi di form; teks tersimpan).
 * - license_type: jenis lisensi/kontrak (berbayar/open_source/gratis/lainnya).
 * - valid_until : masa berlaku lisensi/kontrak s.d. — NULL = tanpabatas;
 *                 badge jatuh tempo ≤30 hari mengikuti pola register laporan.
 */
class CreateTikItemsTable extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('tik_items')) {
            $this->forge->addField([
                'id'                   => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'name'                 => [
                    'type'       => 'VARCHAR',
                    'constraint' => 150,
                ],
                'kind'                 => [
                    'type'       => 'VARCHAR',
                    'constraint' => 50,
                    'comment'    => 'Jenis: aplikasi/server/jaringan/pendukung/lainnya',
                ],
                'vendor'               => [
                    'type'       => 'VARCHAR',
                    'constraint' => 150,
                    'null'       => true,
                    'comment'    => 'Pengembang/vendor/penyedia',
                ],
                'assigned_employee_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                    'comment'    => 'PIC pengelolaan (pegawai aktif, opsional)',
                ],
                'status'               => [
                    'type'     => 'ENUM',
                    'constraint' => ['aktif', 'nonaktif'],
                    'default'  => 'aktif',
                ],
                'license_type'         => [
                    'type'       => 'VARCHAR',
                    'constraint' => 30,
                    'null'       => true,
                    'comment'    => 'berbayar/open_source/gratis/lainnya',
                ],
                'valid_until'          => [
                    'type'    => 'DATE',
                    'null'    => true,
                    'comment' => 'Masa berlaku lisensi/kontrak s.d.; NULL = tanpabatas',
                ],
                'user_count'           => [
                    'type'       => 'INT',
                    'constraint' => 10,
                    'unsigned'   => true,
                    'null'       => true,
                    'comment'    => 'Jumlah pengguna/lisensi terpakai',
                ],
                'specifications'       => [
                    'type'    => 'TEXT',
                    'null'    => true,
                    'comment' => 'Speks bebas (versi, JIP, RAM, OS, dsb.)',
                ],
                'notes'                => [
                    'type' => 'TEXT',
                    'null' => true,
                ],
                'created_by'           => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                ],
                'updated_by'           => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                ],
                'created_at'           => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at'           => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey('status', false, false, 'idx_tik_items_status');
            $this->forge->addKey('kind', false, false, 'idx_tik_items_kind');
            $this->forge->addKey('valid_until', false, false, 'idx_tik_items_valid');
            $this->forge->addKey('assigned_employee_id', false, false, 'idx_tik_items_assigned');
            $this->forge->addForeignKey('assigned_employee_id', 'employees', 'id', 'SET NULL', 'SET NULL', 'fk_tik_items_employee');
            $this->forge->createTable('tik_items', true);
        }
    }

    public function down()
    {
        if ($this->db->tableExists('tik_items')) {
            $this->forge->dropForeignKey('tik_items', 'fk_tik_items_employee');
            $this->forge->dropTable('tik_items', true);
        }
    }
}
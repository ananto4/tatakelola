<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Master BMN: ruangan (dengan PIC) dan aset.
 *
 * - bmn_rooms: ruangan fisik tempat aset berada. PIC ruangan adalah
 *   pegawai penanggung jawab ruangan (relasi ke employees, SET NULL bila
 *   pegawai dihapus agar riwayat aset tetap ada).
 * - bmn_assets: satu baris per aset BMN (laptop/kendaraan/lainnya).
 *   Kode BMN unik (mengikuti SIMAN/KIB), foto disimpan privat di
 *   writable/uploads/bmn/. verify_token adalah UUID untuk QR publik
 *   halaman verifikasi (sama pola dengan leave_permits, tanpa NIP).
 */
class CreateBmnRoomsAndAssetsTables extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('bmn_rooms')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'name' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 150,
                    'comment'    => 'Nama ruangan, mis. Ruang PTIP / Gudang',
                ],
                'work_unit_id' => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                    'null'     => true,
                    'comment'  => 'Unit kerja pemilik ruangan (opsional)',
                ],
                'pic_employee_id' => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                    'null'     => true,
                    'comment'  => 'Penanggung jawab ruangan (employees.id)',
                ],
                'is_active' => [
                    'type'       => 'TINYINT',
                    'constraint' => 1,
                    'default'    => 1,
                ],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey('name');
            $this->forge->addForeignKey('work_unit_id', 'work_units', 'id', 'CASCADE', 'SET NULL', 'fk_bmn_rooms_work_unit');
            $this->forge->addForeignKey('pic_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_bmn_rooms_pic');
            $this->forge->createTable('bmn_rooms');
        }

        if (! $this->db->tableExists('bmn_assets')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'asset_code' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 100,
                    'unique'     => true,
                    'comment'    => 'Kode BMN / NUP sesuai SIMAN/KIB',
                ],
                'name' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'comment'    => 'Nama barang',
                ],
                'category' => [
                    'type'       => 'ENUM',
                    'constraint' => ['laptop', 'vehicle', 'other'],
                    'default'    => 'other',
                ],
                'brand' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 100,
                    'null'       => true,
                ],
                'model_type' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 150,
                    'null'       => true,
                    'comment'    => 'Tipe/model',
                ],
                'serial_number' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 100,
                    'null'       => true,
                    'comment'    => 'Nomor seri (laptop/elektronik)',
                ],
                'vehicle_plate' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 20,
                    'null'       => true,
                    'comment'    => 'Nomor polisi (kendaraan)',
                ],
                'vehicle_year' => [
                    'type'     => 'INT',
                    'constraint' => 11,
                    'unsigned' => true,
                    'null'     => true,
                    'comment'  => 'Tahun kendaraan',
                ],
                'engine_number' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 100,
                    'null'       => true,
                ],
                'chassis_number' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 100,
                    'null'       => true,
                ],
                'year_acquired' => [
                    'type'     => 'INT',
                    'constraint' => 11,
                    'unsigned' => true,
                    'null'     => true,
                    'comment'  => 'Tahun perolehan',
                ],
                'condition' => [
                    'type'       => 'ENUM',
                    'constraint' => ['good', 'minor_damage', 'major_damage'],
                    'default'    => 'good',
                    'comment'    => 'Baik / rusak ringan / rusak berat',
                ],
                'value' => [
                    'type'       => 'DECIMAL',
                    'constraint' => [15, 2],
                    'null'       => true,
                    'comment'    => 'Nilai perolehan (opsional, tidak ditampilkan di kartu publik)',
                ],
                'room_id' => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                    'null'     => true,
                    'comment'  => 'Ruangan lokasi sekarang (bmn_rooms.id)',
                ],
                'photo_path' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 500,
                    'null'       => true,
                    'comment'    => 'Path relatif foto di writable/uploads/bmn/',
                ],
                'verify_token' => [
                    'type'       => 'CHAR',
                    'constraint' => 36,
                    'unique'     => true,
                    'comment'    => 'UUID untuk QR verifikasi publik',
                ],
                'notes' => [
                    'type' => 'TEXT',
                    'null' => true,
                ],
                'is_active' => [
                    'type'       => 'TINYINT',
                    'constraint' => 1,
                    'default'    => 1,
                ],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['category', 'is_active'], false, false, 'idx_bmn_assets_cat');
            $this->forge->addKey('room_id', false, false, 'idx_bmn_assets_room');
            $this->forge->addForeignKey('room_id', 'bmn_rooms', 'id', 'CASCADE', 'SET NULL', 'fk_bmn_assets_room');
            $this->forge->createTable('bmn_assets');
        }
    }

    public function down()
    {
        $this->forge->dropTable('bmn_assets', true);
        $this->forge->dropTable('bmn_rooms', true);
    }
}

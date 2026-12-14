<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Izin Keluar Kantor — QR verifikasi publik pada PDF Surat Izin.
 *
 * - office_exit_permits.verify_token: UUID untuk QR publik (pola sama
 *   dengan kartu BMN). Dibuat saat izin disetujui / pertama kali PDF
 *   dicetak, lalu permanen.
 * - exitpermit_verify_logs: setiap scan QR publik tercatat.
 */
class AddExitPermitVerifyTokenAndLogs extends Migration
{
    public function up()
    {
        if ($this->db->tableExists('office_exit_permits')
            && ! in_array('verify_token', $this->db->getFieldNames('office_exit_permits'), true)) {
            $this->forge->addColumn('office_exit_permits', [
                'verify_token' => [
                    'type'       => 'CHAR',
                    'constraint' => 36,
                    'null'       => true,
                    'unique'     => true,
                    'comment'    => 'UUID QR verifikasi publik (pola kartu BMN)',
                ],
            ]);
        }

        if (! $this->db->tableExists('exitpermit_verify_logs')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'exit_permit_id' => [
                    'type'     => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                    'null'     => true,
                    'comment'  => 'NULL jika token tidak ditemukan',
                ],
                'queried_token' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 100,
                ],
                'verified_at' => ['type' => 'TIMESTAMP'],
                'ip_address' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 45,
                    'null'       => true,
                ],
                'user_agent' => [
                    'type' => 'TEXT',
                    'null' => true,
                ],
                'verification_result' => [
                    'type'       => 'ENUM',
                    'constraint' => ['VALID', 'NOT_FOUND'],
                ],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey('verified_at');
            if ($this->db->tableExists('office_exit_permits')) {
                $this->forge->addForeignKey('exit_permit_id', 'office_exit_permits', 'id', 'CASCADE', 'SET NULL', 'fk_exitpermit_verify_permit');
            }
            $this->forge->createTable('exitpermit_verify_logs');
        }
    }

    public function down()
    {
        $this->forge->dropTable('exitpermit_verify_logs', true);
        if ($this->db->tableExists('office_exit_permits')
            && in_array('verify_token', $this->db->getFieldNames('office_exit_permits'), true)) {
            $this->forge->dropColumn('office_exit_permits', 'verify_token');
        }
    }
}

<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateLeavePermitsTable extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'constraint'     => 20,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'leave_request_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'unique'     => true,
            ],
            'permit_number' => [
                'type'       => 'VARCHAR',
                'constraint' => 150,
                'unique'     => true,
                'comment'    => 'Nomor resmi Surat Izin Cuti',
            ],
            'issued_date' => [
                'type' => 'DATE',
            ],
            'signatory_employee_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'comment'    => 'Pejabat penandatangan surat',
            ],
            'signatory_position_snapshot' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'comment'    => 'Teks jabatan penandatangan saat surat terbit',
            ],
            'verification_token' => [
                'type'       => 'CHAR',
                'constraint' => 36,
                'unique'     => true,
                'comment'    => 'UUID v4 untuk URL publik QR Code /verify-leave/{token}',
            ],
            'pdf_file_path' => [
                'type'       => 'VARCHAR',
                'constraint' => 500,
            ],
            'pdf_sha256_hash' => [
                'type'       => 'CHAR',
                'constraint' => 64,
                'comment'    => 'Hash SHA-256 dokumen PDF untuk bukti integritas file',
            ],
            'document_status' => [
                'type'       => 'ENUM',
                'constraint' => ['ACTIVE', 'REVOKED'],
                'default'    => 'ACTIVE',
            ],
            'revoked_at' => [
                'type' => 'TIMESTAMP',
                'null' => true,
            ],
            'revocation_reason' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'created_at' => [
                'type' => 'TIMESTAMP',
                'null' => true,
            ],
            'updated_at' => [
                'type' => 'TIMESTAMP',
                'null' => true,
            ],
        ]);

        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('leave_request_id', 'leave_requests', 'id', 'CASCADE', 'RESTRICT', 'fk_leave_permits_request');
        $this->forge->addForeignKey('signatory_employee_id', 'employees', 'id', 'CASCADE', 'RESTRICT', 'fk_leave_permits_signatory');
        $this->forge->createTable('leave_permits');
    }

    public function down()
    {
        $this->forge->dropTable('leave_permits', true);
    }
}
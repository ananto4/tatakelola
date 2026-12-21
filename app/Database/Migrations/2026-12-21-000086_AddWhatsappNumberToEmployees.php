<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Nomor WhatsApp pegawai — identifikasi bot WA (integrasi api/v1/wa).
 *
 * whatsapp_number: nomor WA pegawai yang terdaftar, DINORMALISASI digits-only
 * dengan awalan negara 62 (mis. 628123456789). Dipakai bot WhatsApp mencocokkan
 * pengirim chat ke pegawai; kosong = pegawai belum terdaftar di bot.
 * Bukan rahasia pribadi yang dilindungi khusus, tetapi tidak ditampilkan di luar
 * Data Pegawai & API WA. Index untuk pencocokan cepat.
 */
class AddWhatsappNumberToEmployees extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('employees')) {
            return;
        }

        $fields = $this->db->getFieldNames('employees');

        if (! in_array('whatsapp_number', $fields, true)) {
            $this->forge->addColumn('employees', [
                'whatsapp_number' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 30,
                    'null'       => true,
                    'comment'    => 'Nomor WA terdaftar, dinormalisasi 62xxxxxxxxxx (digits-only); kosong = belum terdaftar',
                ],
            ]);
        }

        // Index idempotent untuk pencocokan bot (MySQL: tanpa CREATE INDEX IF NOT EXISTS).
        $idx = $this->db->query(
            'SELECT COUNT(*) AS c FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?',
            ['employees', 'idx_employees_whatsapp_number']
        )->getRow()->c ?? 0;

        if ((int) $idx === 0) {
            $this->db->query('CREATE INDEX idx_employees_whatsapp_number ON employees (whatsapp_number)');
        }
    }

    public function down()
    {
        if (! $this->db->tableExists('employees')) {
            return;
        }

        $this->db->query('DROP INDEX idx_employees_whatsapp_number ON employees');

        $fields = $this->db->getFieldNames('employees');
        if (in_array('whatsapp_number', $fields, true)) {
            $this->forge->dropColumn('employees', 'whatsapp_number');
        }
    }
}

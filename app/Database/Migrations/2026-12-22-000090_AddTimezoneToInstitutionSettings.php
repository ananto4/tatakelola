<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Kolom timezone pada institution_settings — zona waktu aplikasi per satker
 * (IANA identifier, mis. Asia/Jakarta). NULL = default Config\App::appTimezone
 * (Asia/Makassar). Nilai yang disetel via panel Pengaturan Satker juga ditulis
 * ke file cache writable/cache/app_timezone.php (dibaca Config\App saat
 * bootstrap — berlaku HTTP maupun CLI/cron).
 */
class AddTimezoneToInstitutionSettings extends Migration
{
    public function up(): void
    {
        if (! $this->db->fieldExists('timezone', 'institution_settings')) {
            $this->forge->addColumn('institution_settings', [
                'timezone' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 64,
                    'null'       => true,
                    'comment'    => 'Zona waktu aplikasi per satker (IANA); NULL = default Config\App',
                    'after'      => 'active_year',
                ],
            ]);
        }
    }

    public function down(): void
    {
        if ($this->db->fieldExists('timezone', 'institution_settings')) {
            $this->forge->dropColumn('institution_settings', 'timezone');
        }
    }
}
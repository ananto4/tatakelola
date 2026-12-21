<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Konfigurasi modul integrasi WhatsApp (tabel wa_settings, singleton).
 * Hanya field yang boleh ditulis lewat model; token tidak ada di tabel ini.
 */
class WaSettingModel extends Model
{
    protected $table            = 'wa_settings';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'enabled',
        'api_url',
        'api_provider',
        'test_number',
    ];

    protected array $casts = [
        'id'      => 'integer',
        'enabled' => 'integer',
    ];
}
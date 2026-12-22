<?php

namespace App\Models;

use CodeIgniter\Model;

class InstitutionSettingModel extends Model
{
    protected $table            = 'institution_settings';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'institution_name',
        // Unit induk di atas satker (teks bebas opsional): n+1 = satu tingkat di atas, n+2 = dua tingkat di atas.
        'parent_unit_n1_name',
        'parent_unit_n2_name',
        'app_name',
        'app_short_name',
        'app_tagline',
        'address',
        'city',
        'phone',
        'email',
        'logo_path',
        'letterhead_mode',
        'letterhead_path',
        'latitude',
        'longitude',
        'location_name',
        'ppk_employee_id',
        'decree_number',
        'effective_from',
        'effective_to',
        'is_active',
        // URL API data pegawai (SIMTEPA); kosong = tombol import nonaktif.
        'employee_api_url',
        // Tahun aktif satker; NULL = tahun kalender berjalan.
        'active_year',
        // Zona waktu aplikasi per satker (IANA); NULL = default Config\App.
        'timezone',
    ];

    protected array $casts = [
        'id'              => 'integer',
        'ppk_employee_id' => '?integer',
        'latitude'        => '?float',
        'longitude'       => '?float',
        'is_active'       => 'boolean',
        'active_year'     => '?integer',
    ];
}
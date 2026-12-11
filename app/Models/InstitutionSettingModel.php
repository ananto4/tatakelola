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
        'app_name',
        'app_short_name',
        'app_tagline',
        'address',
        'city',
        'phone',
        'email',
        'logo_path',
        'ppk_employee_id',
        'decree_number',
        'effective_from',
        'effective_to',
        'is_active',
    ];

    protected array $casts = [
        'id'              => 'integer',
        'ppk_employee_id' => '?integer',
        'is_active'       => 'boolean',
    ];
}
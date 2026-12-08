<?php

namespace App\Models;

use CodeIgniter\Model;

class LeaveTypeModel extends Model
{
    protected $table            = 'leave_types';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'code',
        'name',
        'applicable_to',
        'min_tenure_months',
        'max_duration_days',
        'deducts_annual_quota',
        'blocks_current_year_annual_leave',
        'requires_attachment',
        'is_active',
    ];

    protected array $casts = [
        'id'                               => 'integer',
        'min_tenure_months'                => 'integer',
        'max_duration_days'                => '?integer',
        'deducts_annual_quota'             => 'boolean',
        'blocks_current_year_annual_leave' => 'boolean',
        'requires_attachment'              => 'boolean',
        'is_active'                        => 'boolean',
    ];
}
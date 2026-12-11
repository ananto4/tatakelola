<?php

namespace App\Models;

use CodeIgniter\Model;

class HolidayModel extends Model
{
    protected $table            = 'holidays';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'holiday_date',
        'description',
        'is_joint_leave',
        'deducts_annual_leave',
    ];

    protected array $casts = [
        'id'                   => 'integer',
        'is_joint_leave'       => 'boolean',
        'deducts_annual_leave' => 'boolean',
    ];
}
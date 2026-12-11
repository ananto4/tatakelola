<?php

namespace App\Models;

use CodeIgniter\Model;

class LeaveApprovalRuleModel extends Model
{
    protected $table            = 'leave_approval_rules';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'leave_type_id',
        'employment_type',
        'is_abroad',
        'min_days',
        'max_days',
        'approver_target',
        'specific_position_id',
        'priority',
        'is_active',
    ];

    protected array $casts = [
        'id'                   => 'integer',
        'leave_type_id'        => '?integer',
        'is_abroad'            => 'boolean',
        'min_days'             => 'integer',
        'max_days'             => '?integer',
        'specific_position_id' => '?integer',
        'priority'             => 'integer',
        'is_active'            => 'boolean',
    ];
}
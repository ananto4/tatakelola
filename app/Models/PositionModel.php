<?php

namespace App\Models;

use CodeIgniter\Model;

class PositionModel extends Model
{
    protected $table            = 'positions';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'parent_position_id',
        'work_unit_id',
        'code',
        'name',
        'echelon_level',
        'is_unit_head',
        'is_delegated_leave_approver',
        'display_order',
        'orgchart_template',
        'orgchart_tags',
        'is_active',
    ];

    protected array $casts = [
        'id'                          => 'integer',
        'parent_position_id'          => '?integer',
        'work_unit_id'                => 'integer',
        'is_unit_head'                => 'boolean',
        'is_delegated_leave_approver' => 'boolean',
        'display_order'               => 'integer',
        'orgchart_tags'               => '?json-array',
        'is_active'                   => 'boolean',
    ];
}
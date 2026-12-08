<?php

namespace App\Models;

use CodeIgniter\Model;

class WorkUnitModel extends Model
{
    protected $table            = 'work_units';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'parent_work_unit_id',
        'code',
        'name',
        'is_active',
    ];

    protected array $casts = [
        'id'                  => 'integer',
        'parent_work_unit_id' => '?integer',
        'is_active'           => 'boolean',
    ];
}
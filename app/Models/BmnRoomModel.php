<?php

namespace App\Models;

use CodeIgniter\Model;

class BmnRoomModel extends Model
{
    protected $table            = 'bmn_rooms';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'name',
        'work_unit_id',
        'pic_employee_id',
        'is_active',
    ];

    protected array $casts = [
        'id'              => 'integer',
        'work_unit_id'    => '?integer',
        'pic_employee_id' => '?integer',
        'is_active'       => 'boolean',
    ];
}

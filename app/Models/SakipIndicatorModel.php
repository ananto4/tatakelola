<?php

namespace App\Models;

use CodeIgniter\Model;

class SakipIndicatorModel extends Model
{
    protected $table            = 'sakip_indicators';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'goal_id', 'code', 'name', 'unit', 'aggregation_method', 'unit_cost',
        'calculation_method', 'pic_employee_id', 'pic_name', 'pic_nip',
        'verifier_employee_id', 'verifier_name', 'verifier_nip', 'is_active',
    ];

    protected array $casts = [
        'id'                   => 'integer',
        'goal_id'              => '?integer',
        'pic_employee_id'      => '?integer',
        'verifier_employee_id' => '?integer',
        'is_active'            => 'integer',
    ];
}

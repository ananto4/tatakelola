<?php

namespace App\Models;

use CodeIgniter\Model;

class SakipIndicatorTargetModel extends Model
{
    protected $table            = 'sakip_indicator_targets';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'agreement_id', 'indicator_id', 'strategic_goal_id',
        'goal_code_snapshot', 'goal_title_snapshot',
        'code_snapshot', 'name_snapshot', 'unit_snapshot', 'aggregation_snapshot',
        'pic_employee_id', 'pic_name_snapshot', 'pic_nip_snapshot',
        'verifier_employee_id', 'verifier_name_snapshot', 'verifier_nip_snapshot',
        'target_year',
    ];

    protected array $casts = [
        'id'                   => 'integer',
        'agreement_id'         => 'integer',
        'indicator_id'         => '?integer',
        'strategic_goal_id'    => '?integer',
        'pic_employee_id'      => '?integer',
        'verifier_employee_id' => '?integer',
    ];

    public const AGGREGATIONS = ['sum', 'average', 'latest'];
}

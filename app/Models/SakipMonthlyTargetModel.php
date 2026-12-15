<?php

namespace App\Models;

use CodeIgniter\Model;

class SakipMonthlyTargetModel extends Model
{
    protected $table            = 'sakip_indicator_monthly_targets';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'target_id', 'month', 'target_value',
    ];

    protected array $casts = [
        'id'        => 'integer',
        'target_id' => 'integer',
        'month'     => 'integer',
    ];
}

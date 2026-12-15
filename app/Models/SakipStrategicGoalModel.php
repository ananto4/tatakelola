<?php

namespace App\Models;

use CodeIgniter\Model;

class SakipStrategicGoalModel extends Model
{
    protected $table            = 'sakip_strategic_goals';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'code', 'title', 'description', 'sort_order',
    ];

    protected array $casts = [
        'id'         => 'integer',
        'sort_order' => 'integer',
    ];
}

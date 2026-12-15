<?php

namespace App\Models;

use CodeIgniter\Model;

class SakipCollectionPeriodModel extends Model
{
    protected $table            = 'sakip_collection_periods';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'period_year', 'period_month', 'opens_on', 'deadline', 'status', 'notes',
    ];

    protected array $casts = [
        'id'           => 'integer',
        'period_year'  => 'integer',
        'period_month' => 'integer',
    ];
}

<?php

namespace App\Models;

use CodeIgniter\Model;

class SakipPerformanceAgreementModel extends Model
{
    protected $table            = 'sakip_performance_agreements';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'year', 'revision', 'title', 'status',
    ];

    protected array $casts = [
        'id'       => 'integer',
        'year'     => 'integer',
        'revision' => 'integer',
    ];
}

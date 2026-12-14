<?php

namespace App\Models;

use CodeIgniter\Model;

class StockOpnameModel extends Model
{
    protected $table            = 'stock_opnames';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'opname_date',
        'location_id',
        'status',
        'counted_by_employee_id',
        'counted_by_name',
        'posted_at',
        'posted_by_name',
        'notes',
    ];

    protected array $casts = [
        'id' => 'integer',
    ];
}

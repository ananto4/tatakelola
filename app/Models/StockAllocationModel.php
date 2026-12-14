<?php

namespace App\Models;

use CodeIgniter\Model;

class StockAllocationModel extends Model
{
    protected $table            = 'stock_allocations';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'request_line_id',
        'batch_id',
        'qty_reserved',
        'qty_issued',
        'status',
    ];

    protected array $casts = [
        'id' => 'integer',
    ];
}

<?php

namespace App\Models;

use CodeIgniter\Model;

class StockRequestLineModel extends Model
{
    protected $table            = 'stock_request_lines';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'request_id',
        'item_id',
        'sequence_no',
        'item_name_snapshot',
        'item_code_snapshot',
        'unit_snapshot',
        'qty_requested',
        'qty_approved',
        'qty_issued',
        'qty_returned',
        'status',
        'reject_reason',
        'notes',
    ];

    protected array $casts = [
        'id' => 'integer',
    ];
}

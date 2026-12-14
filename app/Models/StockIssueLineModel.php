<?php

namespace App\Models;

use CodeIgniter\Model;

class StockIssueLineModel extends Model
{
    protected $table            = 'stock_issue_lines';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'issue_id',
        'allocation_id',
        'item_id',
        'batch_id',
        'sequence_no',
        'item_name_snapshot',
        'item_code_snapshot',
        'unit_snapshot',
        'batch_code_snapshot',
        'qty_issued',
        'unit_price_snapshot',
    ];

    protected array $casts = [
        'id' => 'integer',
    ];
}

<?php

namespace App\Models;

use CodeIgniter\Model;

class StockReceiptLineModel extends Model
{
    protected $table            = 'stock_receipt_lines';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'receipt_id',
        'item_id',
        'batch_id',
        'sequence_no',
        'item_name_snapshot',
        'item_code_snapshot',
        'unit_snapshot',
        'batch_code',
        'expiry_date',
        'qty_received',
        'unit_price',
        'notes',
    ];

    protected array $casts = [
        'id' => 'integer',
    ];
}

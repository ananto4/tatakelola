<?php

namespace App\Models;

use CodeIgniter\Model;

class StockBatchModel extends Model
{
    protected $table            = 'stock_batches';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'item_id',
        'location_id',
        'receipt_id',
        'batch_code',
        'received_date',
        'expiry_date',
        'supplier_name',
        'unit_price',
        'qty_received',
        'qty_on_hand',
        'qty_reserved',
    ];

    protected array $casts = [
        'id' => 'integer',
    ];
}

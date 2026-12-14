<?php

namespace App\Models;

use CodeIgniter\Model;

class StockMovementModel extends Model
{
    protected $table            = 'stock_movements';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'batch_id',
        'item_id',
        'location_id',
        'movement_type',
        'movement_date',
        'qty_delta',
        'unit_price_snapshot',
        'balance_after',
        'reference_type',
        'reference_id',
        'notes',
        'created_by_name',
    ];

    protected array $casts = [
        'id' => 'integer',
    ];
}

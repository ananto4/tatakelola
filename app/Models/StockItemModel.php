<?php

namespace App\Models;

use CodeIgniter\Model;

class StockItemModel extends Model
{
    protected $table            = 'stock_items';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'code',
        'name',
        'category',
        'unit',
        'default_location_id',
        'min_stock',
        'is_active',
        'notes',
    ];

    protected array $casts = [
        'id' => 'integer',
    ];
}

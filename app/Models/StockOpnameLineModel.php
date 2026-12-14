<?php

namespace App\Models;

use CodeIgniter\Model;

class StockOpnameLineModel extends Model
{
    protected $table            = 'stock_opname_lines';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'opname_id',
        'batch_id',
        'item_id',
        'qty_system_snapshot',
        'qty_counted',
        'qty_diff',
        'notes',
    ];

    protected array $casts = [
        'id' => 'integer',
    ];
}

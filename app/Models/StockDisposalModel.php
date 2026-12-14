<?php

namespace App\Models;

use CodeIgniter\Model;

class StockDisposalModel extends Model
{
    protected $table            = 'stock_disposals';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'batch_id',
        'item_id',
        'location_id',
        'disposal_date',
        'qty_disposed',
        'reason',
        'method',
        'notes',
        'handled_by_employee_id',
        'handled_by_name',
    ];

    protected array $casts = [
        'id' => 'integer',
    ];
}

<?php

namespace App\Models;

use CodeIgniter\Model;

class StockLocationModel extends Model
{
    protected $table            = 'stock_locations';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'code',
        'name',
        'work_unit_id',
        'pic_employee_id',
        'address',
        'is_active',
    ];

    protected array $casts = [
        'id' => 'integer',
    ];
}

<?php

namespace App\Models;

use CodeIgniter\Model;

class StockReceiptModel extends Model
{
    protected $table            = 'stock_receipts';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'number_mode',
        'number_text',
        'number_pattern_id',
        'number_year',
        'number_sequence_no',
        'number_issue_id',
        'segments_snapshot',
        'receipt_date',
        'location_id',
        'supplier_name',
        'reference_text',
        'received_by_employee_id',
        'received_by_name',
        'notes',
        'created_by_user_id',
        'created_by_name',
    ];

    protected array $casts = [
        'id' => 'integer',
    ];
}

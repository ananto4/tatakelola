<?php

namespace App\Models;

use CodeIgniter\Model;

class StockIssueModel extends Model
{
    protected $table            = 'stock_issues';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'request_id',
        'number_mode',
        'number_text',
        'number_pattern_id',
        'number_year',
        'number_sequence_no',
        'number_issue_id',
        'segments_snapshot',
        'issue_date',
        'issued_by_employee_id',
        'issued_by_name',
        'issued_by_nip',
        'issued_by_position',
        'received_by_name',
        'received_by_nip',
        'received_by_position',
        'received_by_work_unit_name',
        'notes',
    ];

    protected array $casts = [
        'id' => 'integer',
    ];
}

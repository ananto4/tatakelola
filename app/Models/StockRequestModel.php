<?php

namespace App\Models;

use CodeIgniter\Model;

class StockRequestModel extends Model
{
    protected $table            = 'stock_requests';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'status',
        'number_mode',
        'number_text',
        'number_pattern_id',
        'number_year',
        'number_sequence_no',
        'number_issue_id',
        'segments_snapshot',
        'request_date',
        'needed_date',
        'location_id',
        'requester_employee_id',
        'requester_name',
        'requester_nip',
        'requester_position',
        'requester_work_unit_name',
        'receiver_employee_id',
        'receiver_name',
        'receiver_nip',
        'receiver_position',
        'receiver_work_unit_name',
        'purpose_text',
        'submitted_at',
        'verified_by_employee_id',
        'verified_by_name',
        'verified_at',
        'reject_reason',
        'cancel_reason',
        'cancelled_at',
        'cancelled_by_name',
        'notes',
        'created_by_user_id',
        'created_by_name',
    ];

    protected array $casts = [
        'id' => 'integer',
    ];
}

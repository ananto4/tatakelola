<?php

namespace App\Models;

use CodeIgniter\Model;

class LeaveAdjustmentModel extends Model
{
    protected $table            = 'leave_adjustments';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'leave_request_id',
        'employee_id',
        'type',
        'original_end_date',
        'actual_end_date',
        'original_days',
        'used_days',
        'refund_days',
        'reason',
        'status',
        'decided_by_employee_id',
        'decision_notes',
        'decided_at',
        'refunded_two_years_ago',
        'refunded_previous_year',
        'refunded_current_year',
    ];
}
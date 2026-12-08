<?php

namespace App\Models;

use CodeIgniter\Model;

class LeaveRequestModel extends Model
{
    protected $table            = 'leave_requests';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'request_number',
        'employee_id',
        'leave_type_id',
        'start_date',
        'end_date',
        'working_days_count',
        'is_abroad',
        'destination_address',
        'emergency_contact',
        'reason',
        'snapshot_applicant_position_id',
        'snapshot_supervisor_employee_id',
        'snapshot_approver_employee_id',
        'deducted_two_years_ago',
        'deducted_previous_year',
        'deducted_current_year',
        'status',
        'submitted_at',
        'completed_at',
    ];

    protected array $casts = [
        'id'                              => 'integer',
        'employee_id'                     => 'integer',
        'leave_type_id'                   => 'integer',
        'working_days_count'              => 'integer',
        'is_abroad'                       => 'boolean',
        'snapshot_applicant_position_id'  => '?integer',
        'snapshot_supervisor_employee_id' => '?integer',
        'snapshot_approver_employee_id'   => 'integer',
        'deducted_two_years_ago'          => 'integer',
        'deducted_previous_year'          => 'integer',
        'deducted_current_year'           => 'integer',
    ];
}
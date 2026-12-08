<?php

namespace App\Models;

use CodeIgniter\Model;

class LeaveApprovalModel extends Model
{
    protected $table            = 'leave_approvals';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'leave_request_id',
        'actor_employee_id',
        'stage',
        'decision',
        'notes',
        'acted_at',
    ];

    protected array $casts = [
        'id'                => 'integer',
        'leave_request_id'  => 'integer',
        'actor_employee_id' => 'integer',
    ];
}
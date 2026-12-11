<?php

namespace App\Models;

use CodeIgniter\Model;

class AttendanceParticipantModel extends Model
{
    protected $table            = 'attendance_participants';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'session_id',
        'employee_id',
        'snapshot_full_name',
        'snapshot_nip',
    ];

    protected array $casts = [
        'id'          => 'integer',
        'session_id'  => 'integer',
        'employee_id' => 'integer',
    ];
}

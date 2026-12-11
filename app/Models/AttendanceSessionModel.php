<?php

namespace App\Models;

use CodeIgniter\Model;

class AttendanceSessionModel extends Model
{
    protected $table            = 'attendance_sessions';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'schedule_id',
        'session_date',
        'open_at',
        'close_at',
        'qr_token_hash',
        'qr_token_expires_at',
        'status',
        'opened_by',
        'closed_at',
    ];

    protected array $casts = [
        'id'          => 'integer',
        'schedule_id' => 'integer',
        'opened_by'   => '?integer',
    ];
}

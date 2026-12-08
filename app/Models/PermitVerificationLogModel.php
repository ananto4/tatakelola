<?php

namespace App\Models;

use CodeIgniter\Model;

class PermitVerificationLogModel extends Model
{
    protected $table            = 'permit_verification_logs';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;
    protected $updatedField     = '';

    protected $allowedFields = [
        'leave_permit_id',
        'queried_token',
        'verified_at',
        'ip_address',
        'user_agent',
        'verification_result',
    ];

    protected array $casts = [
        'id'              => 'integer',
        'leave_permit_id' => '?integer',
    ];
}
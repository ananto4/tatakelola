<?php

namespace App\Models;

use CodeIgniter\Model;

class ExitPermitVerifyLogModel extends Model
{
    protected $table            = 'exitpermit_verify_logs';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;
    protected $updatedField     = '';

    // verified_at diisi manual (pola sama dengan BmnVerifyLogModel);
    // created_at tetap otomatis agar konsisten.
    protected $allowedFields = [
        'exit_permit_id',
        'queried_token',
        'verified_at',
        'ip_address',
        'user_agent',
        'verification_result',
    ];

    protected array $casts = [
        'id'             => 'integer',
        'exit_permit_id' => '?integer',
    ];
}

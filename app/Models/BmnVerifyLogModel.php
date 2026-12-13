<?php

namespace App\Models;

use CodeIgniter\Model;

class BmnVerifyLogModel extends Model
{
    protected $table            = 'bmn_verify_logs';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;
    protected $updatedField     = '';

    // verified_at diisi manual (pola sama dengan PermitVerificationLogModel);
    // created_at tetap otomatis agar konsisten.
    protected $allowedFields = [
        'asset_id',
        'queried_token',
        'verified_at',
        'ip_address',
        'user_agent',
        'verification_result',
    ];

    protected array $casts = [
        'id'       => 'integer',
        'asset_id' => '?integer',
    ];
}

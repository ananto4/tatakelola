<?php

namespace App\Models;

use CodeIgniter\Model;

class GuestbookSessionModel extends Model
{
    protected $table            = 'guestbook_sessions';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = false;

    protected $allowedFields = [
        'token',
        'created_by',
        'expires_at',
        'revoked_at',
        'created_at',
    ];
}

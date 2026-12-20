<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Thread diskusi privat per tiket Helpdesk (pemohon + Pengelola TI).
 */
class HelpdeskUpdateModel extends Model
{
    protected $table            = 'helpdesk_updates';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'ticket_id', 'author_user_id', 'author_name', 'message',
    ];

    protected array $casts = [
        'id'             => '?integer',
        'ticket_id'      => '?integer',
        'author_user_id' => '?integer',
    ];
}
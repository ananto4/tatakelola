<?php

namespace App\Models;

use CodeIgniter\Model;

class LeaveAttachmentModel extends Model
{
    protected $table            = 'leave_attachments';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'leave_request_id',
        'document_label',
        'file_path',
        'mime_type',
        'file_size_bytes',
        'uploaded_at',
    ];

    protected array $casts = [
        'id'               => 'integer',
        'leave_request_id' => 'integer',
        'file_size_bytes'  => 'integer',
    ];
}
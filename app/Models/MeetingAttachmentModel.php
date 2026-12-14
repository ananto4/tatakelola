<?php

namespace App\Models;

use CodeIgniter\Model;

class MeetingAttachmentModel extends Model
{
    protected $table            = 'meeting_attachments';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'meeting_id', 'label', 'file_name_asli', 'file_path', 'mime_type',
        'file_size_bytes', 'uploaded_by_employee_id', 'uploaded_by_name',
    ];

    protected array $casts = [
        'id'                        => 'integer',
        'meeting_id'                => 'integer',
        'file_size_bytes'           => 'integer',
        'uploaded_by_employee_id'   => '?integer',
    ];
}

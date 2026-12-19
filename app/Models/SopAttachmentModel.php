<?php

namespace App\Models;

use CodeIgniter\Model;

/** Berkas prosedur/flowchart privat per SOP. */
class SopAttachmentModel extends Model
{
    protected $table            = 'sop_attachments';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'sop_id', 'label', 'file_name_asli', 'file_path', 'mime_type',
        'file_size_bytes', 'uploaded_by_user_id', 'uploaded_by_name',
    ];

    protected array $casts = [
        'file_size_bytes' => 'integer',
    ];
}
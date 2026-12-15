<?php

namespace App\Models;

use CodeIgniter\Model;

class SakipEvidenceModel extends Model
{
    protected $table            = 'sakip_evidence_attachments';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'achievement_id', 'label', 'file_name_asli', 'file_path', 'mime_type',
        'file_size_bytes', 'uploaded_by_employee_id', 'uploaded_by_name', 'sort_order',
    ];

    protected array $casts = [
        'id'                        => 'integer',
        'achievement_id'            => 'integer',
        'file_size_bytes'           => 'integer',
        'uploaded_by_employee_id'   => '?integer',
        'sort_order'                => 'integer',
    ];
}

<?php

namespace App\Models;

use CodeIgniter\Model;

class DocumentNumberIssueModel extends Model
{
    protected $table            = 'document_number_issues';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'pattern_id', 'year', 'sequence_no', 'number_text', 'document_date',
        'pattern_snapshot', 'segments_snapshot', 'document_ref_type',
        'document_ref_id', 'issued_by_user_id', 'issued_by_name', 'issued_at',
    ];
}

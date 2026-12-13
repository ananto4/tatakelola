<?php

namespace App\Models;

use CodeIgniter\Model;

class DocumentNumberSegmentModel extends Model
{
    protected $table            = 'document_number_segments';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'pattern_id', 'segment_code', 'value_code', 'value_name', 'is_active',
    ];
}

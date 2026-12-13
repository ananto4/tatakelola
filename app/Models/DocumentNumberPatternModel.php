<?php

namespace App\Models;

use CodeIgniter\Model;

class DocumentNumberPatternModel extends Model
{
    protected $table            = 'document_number_patterns';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'code', 'name', 'template', 'document_type', 'notes', 'is_active',
    ];
}

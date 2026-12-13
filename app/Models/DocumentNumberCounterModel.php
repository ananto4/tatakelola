<?php

namespace App\Models;

use CodeIgniter\Model;

class DocumentNumberCounterModel extends Model
{
    protected $table            = 'document_number_counters';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'pattern_id', 'year', 'last_sequence',
    ];
}

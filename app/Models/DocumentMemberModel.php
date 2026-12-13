<?php

namespace App\Models;

use CodeIgniter\Model;

class DocumentMemberModel extends Model
{
    protected $table            = 'document_members';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'document_id', 'employee_id', 'role_text', 'sequence_no',
        'member_name', 'member_nip', 'member_rank_grade',
        'member_position_name', 'member_work_unit_name',
    ];

    protected array $casts = [
        'id'          => 'integer',
        'document_id' => 'integer',
        'employee_id' => '?integer',
        'sequence_no' => 'integer',
    ];
}

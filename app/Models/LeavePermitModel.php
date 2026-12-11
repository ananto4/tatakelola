<?php

namespace App\Models;

use CodeIgniter\Model;

class LeavePermitModel extends Model
{
    protected $table            = 'leave_permits';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'leave_request_id',
        'permit_number',
        'issued_date',
        'signatory_employee_id',
        'signatory_position_snapshot',
        'verification_token',
        'pdf_file_path',
        'pdf_sha256_hash',
        'pdf_paper',
        'document_status',
        'revoked_at',
        'revocation_reason',
    ];

    protected array $casts = [
        'id'                    => 'integer',
        'leave_request_id'      => 'integer',
        'signatory_employee_id' => 'integer',
    ];
}
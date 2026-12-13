<?php

namespace App\Models;

use CodeIgniter\Model;

class OutgoingLetterModel extends Model
{
    protected $table            = 'outgoing_letters';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'letter_date', 'number_pattern_id', 'number_text', 'number_year',
        'number_sequence_no', 'number_issue_id', 'segments_snapshot',
        'status', 'subject', 'destination_text', 'classification_code',
        'summary', 'legal_basis', 'attachment_note', 'notes',
        'signature_employee_id', 'signature_name', 'signature_nip', 'signature_position',
        'created_by_employee_id', 'created_by_name',
        'issued_at', 'issued_by_user_id', 'issued_by_name',
    ];

    protected array $casts = [
        'id'                   => 'integer',
        'number_pattern_id'    => '?integer',
        'number_year'          => '?integer',
        'number_sequence_no'   => '?integer',
        'number_issue_id'      => '?integer',
        'signature_employee_id' => '?integer',
        'created_by_employee_id' => '?integer',
        'issued_by_user_id'    => '?integer',
    ];
}

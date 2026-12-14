<?php

namespace App\Models;

use CodeIgniter\Model;

class MeetingMinutesModel extends Model
{
    protected $table            = 'meeting_minutes';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'meeting_id', 'summary_text', 'notes_text', 'status',
        'number_mode', 'number_text', 'number_pattern_id', 'number_year',
        'number_sequence_no', 'number_issue_id', 'segments_snapshot',
        'issued_at', 'issued_by_user_id', 'issued_by_name',
        'signature_employee_id', 'signature_name', 'signature_nip', 'signature_position',
    ];

    protected array $casts = [
        'id'                      => 'integer',
        'meeting_id'              => 'integer',
        'number_pattern_id'       => '?integer',
        'number_year'             => '?integer',
        'number_sequence_no'      => '?integer',
        'number_issue_id'         => '?integer',
        'issued_by_user_id'       => '?integer',
        'signature_employee_id'   => '?integer',
    ];
}

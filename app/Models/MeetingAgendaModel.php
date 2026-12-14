<?php

namespace App\Models;

use CodeIgniter\Model;

class MeetingAgendaModel extends Model
{
    protected $table            = 'meeting_agendas';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'meeting_id', 'sequence_no', 'title', 'description', 'duration_minutes',
        'presenter_employee_id', 'presenter_name', 'presenter_nip', 'presenter_position',
    ];

    protected array $casts = [
        'id'                      => 'integer',
        'meeting_id'              => 'integer',
        'sequence_no'             => 'integer',
        'duration_minutes'        => '?integer',
        'presenter_employee_id'   => '?integer',
    ];
}

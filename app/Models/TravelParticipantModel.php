<?php

namespace App\Models;

use CodeIgniter\Model;

class TravelParticipantModel extends Model
{
    protected $table            = 'travel_participants';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $protectFields    = true;
    protected $allowedFields    = [
        'travel_order_id', 'employee_id', 'sequence_no',
        'employee_full_name', 'employee_nip', 'employee_rank_grade',
        'employee_position_name', 'employee_work_unit_name',
    ];
}

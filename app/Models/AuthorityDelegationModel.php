<?php

namespace App\Models;

use CodeIgniter\Model;

class AuthorityDelegationModel extends Model
{
    protected $table            = 'authority_delegations';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'original_position_id',
        'acting_employee_id',
        'acting_type',
        'start_date',
        'end_date',
        'decree_number',
        'is_active',
    ];

    protected array $casts = [
        'id'                   => 'integer',
        'original_position_id' => 'integer',
        'acting_employee_id'   => 'integer',
        'is_active'            => 'boolean',
    ];
}
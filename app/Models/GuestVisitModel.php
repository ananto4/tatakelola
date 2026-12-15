<?php

namespace App\Models;

use CodeIgniter\Model;

class GuestVisitModel extends Model
{
    protected $table            = 'guest_visits';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'visitor_name',
        'visitor_type',
        'organization',
        'address',
        'phone',
        'email',
        'purpose_id',
        'purpose_name',
        'purpose_text',
        'party_count',
        'vehicle_plate',
        'employee_id',
        'employee_name',
        'employee_position_name',
        'assigned_by',
        'assigned_at',
        'confirmed_by',
        'confirmed_at',
        'status',
        'source',
        'source_ip',
        'latitude',
        'longitude',
        'distance_m',
        'checked_in_at',
        'checked_out_at',
        'checked_out_by',
        'created_by',
        'notes',
    ];

    protected array $casts = [
        'party_count' => 'integer',
        'distance_m'  => '?integer',
    ];
}

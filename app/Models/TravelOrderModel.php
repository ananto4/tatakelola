<?php

namespace App\Models;

use CodeIgniter\Model;

class TravelOrderModel extends Model
{
    protected $table            = 'travel_orders';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $protectFields    = true;
    protected $allowedFields    = [
        'st_number', 'st_date', 'legal_basis', 'purpose', 'origin_text',
        'destination_text', 'departure_date', 'return_date', 'transport_text',
        'vehicle_asset_id', 'vehicle_detail_snapshot',
        'st_signature_employee_id', 'st_signature_name', 'st_signature_nip', 'st_signature_position',
        'event_date', 'event_time', 'event_place', 'event_name', 'budget_text', 'carbon_copy',
        'notes',
    ];
}

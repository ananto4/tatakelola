<?php

namespace App\Models;

use CodeIgniter\Model;

class SppdModel extends Model
{
    protected $table            = 'sppds';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $protectFields    = true;
    protected $allowedFields    = [
        'travel_order_id', 'participant_id', 'employee_id',
        'sppd_number', 'sppd_date', 'origin_text', 'destination_text',
        'departure_date', 'return_date', 'transport_text', 'purpose',
        'allowance_level', 'companion_text',
        'cost_daily', 'cost_lodging', 'cost_transport', 'cost_other', 'cost_notes',
        'sppd_signature_employee_id', 'sppd_signature_name',
        'sppd_signature_nip', 'sppd_signature_position', 'notes',
    ];

    /** @param array<string,mixed> $row */
    public static function totalCost(array $row): float
    {
        return (float) ($row['cost_daily'] ?? 0)
            + (float) ($row['cost_lodging'] ?? 0)
            + (float) ($row['cost_transport'] ?? 0)
            + (float) ($row['cost_other'] ?? 0);
    }

    /** @param array<string,mixed> $row */
    public static function hasNumber(array $row): bool
    {
        return trim((string) ($row['sppd_number'] ?? '')) !== '';
    }
}

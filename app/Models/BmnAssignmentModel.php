<?php

namespace App\Models;

use CodeIgniter\Model;

class BmnAssignmentModel extends Model
{
    protected $table            = 'bmn_assignments';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'asset_id',
        'sk_id',
        'user_employee_id',
        'status',
        'user_full_name',
        'user_nip',
        'user_position_name',
        'user_work_unit_name',
        'asset_name_snapshot',
        'asset_code_snapshot',
        'asset_detail_snapshot',
        'room_name_snapshot',
        'sk_number',
        'sk_date',
        'sk_signatory_employee_id',
        'sk_signatory_name',
        'sk_signatory_nip',
        'sk_signatory_position_name',
        'handover_number',
        'handover_date',
        'handover_condition',
        'handover_notes',
        'handover_by_employee_id',
        'handover_by_name',
        'return_number',
        'return_date',
        'return_condition',
        'return_notes',
        'returned_by_employee_id',
        'returned_by_name',
        'notes',
    ];

    protected array $casts = [
        'id'                        => 'integer',
        'asset_id'                  => 'integer',
        'sk_id'                     => '?integer',
        'user_employee_id'          => 'integer',
        'sk_signatory_employee_id'  => '?integer',
        'handover_by_employee_id'   => '?integer',
        'returned_by_employee_id'   => '?integer',
    ];

    public static function statusLabel(?string $status): string
    {
        return $status === 'returned' ? 'Sudah Dikembalikan' : 'Aktif';
    }
}

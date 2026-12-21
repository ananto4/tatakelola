<?php

namespace App\Models;

use CodeIgniter\Model;

class EmployeeModel extends Model
{
    protected $table            = 'employees';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'nip',
        'full_name',
        'front_title',
        'back_title',
        'employment_type',
        'position_id',
        'rank_grade',
        'appointment_date',
        'contract_end_date',
        'photo_path',
        'system_role',
        'is_active',
        'whatsapp_number',
    ];

    protected array $casts = [
        'id'          => 'integer',
        'position_id' => '?integer',
        'is_active'   => 'boolean',
    ];

    public function formatDisplayName(array $employee): string
    {
        $front = trim((string) ($employee['front_title'] ?? ''));
        $name  = trim((string) ($employee['full_name'] ?? ''));
        $back  = trim((string) ($employee['back_title'] ?? ''));

        $full = $front !== '' ? "{$front} {$name}" : $name;

        return $back !== '' ? "{$full}, {$back}" : $full;
    }
}
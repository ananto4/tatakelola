<?php

namespace App\Models;

use CodeIgniter\Model;

class AttendanceRecordModel extends Model
{
    protected $table            = 'attendance_records';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'session_id',
        'employee_id',
        'checkin_at',
        'checkout_at',
        'checkin_method',
        'checkout_method',
        'checkin_lat',
        'checkin_lng',
        'checkout_lat',
        'checkout_lng',
        'checkin_distance_m',
        'checkout_distance_m',
        'checkin_accuracy_m',
        'checkout_accuracy_m',
        'checkin_ip',
        'checkout_ip',
        'status',
        'manual_note',
        'manual_by',
    ];

    protected array $casts = [
        'id'                  => 'integer',
        'session_id'          => 'integer',
        'employee_id'         => 'integer',
        'manual_by'           => '?integer',
    ];

    public static function statusLabels(): array
    {
        return [
            'present'        => 'Hadir',
            'late'           => 'Terlambat',
            'early_checkout' => 'Pulang Awal',
            'late_early'     => 'Terlambat + Pulang Awal',
        ];
    }
}

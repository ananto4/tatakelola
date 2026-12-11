<?php

namespace App\Models;

use CodeIgniter\Model;

class AttendanceScheduleModel extends Model
{
    protected $table            = 'attendance_schedules';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'name',
        'kind',
        'schedule_mode',
        'event_date',
        'days_of_week',
        'open_time',
        'close_time',
        'checkin_from',
        'checkin_until',
        'checkout_from',
        'checkout_until',
        'expected_start',
        'expected_end',
        'late_after',
        'location_name',
        'latitude',
        'longitude',
        'radius_m',
        'method',
        'qr_mode',
        'scope_type',
        'scope_ids',
        'pic_employee_id',
        'is_active',
        'description',
        'created_by',
    ];

    protected array $casts = [
        'id'              => 'integer',
        'radius_m'        => 'integer',
        'late_after'      => 'integer',
        'pic_employee_id' => '?integer',
        'is_active'       => 'boolean',
    ];

    public static function kindLabels(): array
    {
        return [
            'rapat'        => 'Absen Rapat',
            'masuk_keluar' => 'Absen Masuk / Keluar',
            'apel_pagi'    => 'Apel Pagi',
            'apel_sore'    => 'Apel Sore',
        ];
    }

    public static function methodLabels(): array
    {
        return [
            'qr'   => 'Scan QR saja',
            'geo'  => 'Geolokasi saja',
            'both' => 'QR + Geolokasi',
        ];
    }

    public static function dayLabels(): array
    {
        // Kunci ISO-8601: 1=Senin .. 7=Minggu (sesuai date('N')).
        return [
            1 => 'Senin',
            2 => 'Selasa',
            3 => 'Rabu',
            4 => 'Kamis',
            5 => 'Jumat',
            6 => 'Sabtu',
            7 => 'Minggu',
        ];
    }
}

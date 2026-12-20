<?php

namespace App\Models;

use CodeIgniter\Model;

class SakipAchievementModel extends Model
{
    protected $table            = 'sakip_achievements';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'target_id', 'period_year', 'period_month', 'target_month_snapshot',
        'realization_value', 'component_value', 'realization_note', 'evidence_link', 'status',
        'submitted_at', 'submitted_by_employee_id', 'submitted_by_name',
        'verified_at', 'verified_by_employee_id', 'verified_by_name',
        'verification_note', 'cancelled_at', 'cancelled_by_employee_id',
        'cancel_reason',
    ];

    protected array $casts = [
        'id'                        => 'integer',
        'target_id'                 => 'integer',
        'period_year'               => 'integer',
        'period_month'              => 'integer',
        'submitted_by_employee_id'  => '?integer',
        'verified_by_employee_id'   => '?integer',
        'cancelled_by_employee_id'  => '?integer',
    ];

    public const STATUSES = ['draft', 'submitted', 'verified', 'correction', 'cancelled'];

    public const STATUS_LABELS = [
        'draft'      => 'Draft',
        'submitted'  => 'Menunggu Verifikasi',
        'verified'   => 'Terverifikasi',
        'correction' => 'Perlu Koreksi',
        'cancelled'  => 'Dibatalkan',
    ];
}

<?php

namespace App\Models;

use CodeIgniter\Model;

class OfficeExitPermitModel extends Model
{
    protected $table            = 'office_exit_permits';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'permit_number',
        'number_mode',
        'number_pattern_id',
        'number_year',
        'number_sequence_no',
        'number_issue_id',
        'segments_snapshot',
        'employee_id',
        'snapshot_employee_name',
        'snapshot_employee_nip',
        'snapshot_position_name',
        'snapshot_work_unit_name',
        'snapshot_supervisor_employee_id',
        'snapshot_supervisor_name',
        'snapshot_supervisor_nip',
        'category',
        'type',
        'reason',
        'destination',
        'exit_date',
        'exit_time',
        'expected_return_time',
        'status',
        'submitted_at',
        'decided_at',
        'decided_by_employee_id',
        'decision_note',
        'cancelled_at',
        'cancelled_by_employee_id',
        'cancel_reason',
    ];

    protected array $casts = [
        'id'                              => 'integer',
        'number_pattern_id'               => '?integer',
        'number_year'                     => '?integer',
        'number_sequence_no'              => '?integer',
        'number_issue_id'                 => '?integer',
        'employee_id'                     => 'integer',
        'snapshot_supervisor_employee_id' => '?integer',
        'decided_by_employee_id'          => '?integer',
        'cancelled_by_employee_id'        => '?integer',
    ];

    /** @return array<string,string> */
    public static function statusLabels(): array
    {
        return [
            'draft'              => 'Draft',
            'pending_supervisor' => 'Menunggu Atasan',
            'approved'           => 'Disetujui',
            'rejected'           => 'Ditolak',
            'cancelled'          => 'Dibatalkan',
        ];
    }

    /** @return array<string,string> */
    public static function categoryLabels(): array
    {
        return [
            'pribadi'     => 'Pribadi',
            'dinas_lokal' => 'Dinas Lokal',
            'lainnya'     => 'Lainnya',
        ];
    }

    /** @return array<string,string> */
    public static function typeLabels(): array
    {
        return [
            'sementara'   => 'Keluar Sementara',
            'pulang_awal' => 'Pulang Lebih Awal',
        ];
    }
}

<?php

namespace App\Models;

use CodeIgniter\Model;

class MeetingParticipantModel extends Model
{
    protected $table            = 'meeting_participants';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'meeting_id', 'employee_id', 'sequence_no', 'role_text',
        'participant_name', 'participant_nip', 'participant_rank_grade',
        'participant_position_name', 'participant_work_unit_name',
        'attendance_status', 'attendance_note', 'attendance_recorded_by', 'attendance_recorded_at',
    ];

    protected array $casts = [
        'id'                     => 'integer',
        'meeting_id'             => 'integer',
        'employee_id'            => '?integer',
        'sequence_no'            => 'integer',
        'attendance_recorded_by' => '?integer',
    ];

    /** Label status kehadiran manual (pihak luar / PJ). */
    public static function attendanceLabels(): array
    {
        return [
            'invited' => 'Diundang',
            'present' => 'Hadir',
            'late'    => 'Terlambat',
            'absent'  => 'Tidak Hadir',
        ];
    }
}

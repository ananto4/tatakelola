<?php

namespace App\Models;

use CodeIgniter\Model;

class MeetingModel extends Model
{
    protected $table            = 'meetings';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'title', 'agenda_text', 'meeting_date', 'start_time', 'end_time',
        'place_name', 'location_name', 'latitude', 'longitude', 'radius_m',
        'attendance_method', 'attendance_qr_mode', 'open_before_minutes', 'close_after_minutes',
        'status',
        'invitation_number_mode', 'invitation_number_text', 'invitation_pattern_id',
        'invitation_number_year', 'invitation_sequence_no', 'invitation_issue_id',
        'invitation_segments_snapshot', 'invitation_issued_at', 'invitation_issued_by_user_id',
        'invitation_issued_by_name',
        'attendance_schedule_id',
        'chair_employee_id', 'chair_name', 'chair_nip', 'chair_position',
        'note_taker_employee_id', 'note_taker_name', 'note_taker_nip', 'note_taker_position',
        'signature_employee_id', 'signature_name', 'signature_nip', 'signature_position',
        'created_by_employee_id', 'created_by_name',
        'cancelled_at', 'cancelled_by_name', 'cancel_reason', 'notes',
    ];

    protected array $casts = [
        'id'                            => 'integer',
        'latitude'                      => '?float',
        'longitude'                     => '?float',
        'radius_m'                      => 'integer',
        'open_before_minutes'           => 'integer',
        'close_after_minutes'           => 'integer',
        'invitation_pattern_id'         => '?integer',
        'invitation_number_year'        => '?integer',
        'invitation_sequence_no'        => '?integer',
        'invitation_issue_id'           => '?integer',
        'invitation_issued_by_user_id'  => '?integer',
        'attendance_schedule_id'        => '?integer',
        'chair_employee_id'             => '?integer',
        'note_taker_employee_id'        => '?integer',
        'signature_employee_id'         => '?integer',
        'created_by_employee_id'        => '?integer',
    ];

    /** Label status rapat untuk tampilan daftar/detail. */
    public static function statusLabels(): array
    {
        return [
            'draft'             => 'Draft',
            'invitation_issued' => 'Undangan Terbit',
            'completed'         => 'Selesai',
            'cancelled'         => 'Dibatalkan',
        ];
    }

    /** Apakah data inti rapat sudah terkunci (undangan sudah terbit). */
    public static function isLocked(array $meeting): bool
    {
        return in_array((string) ($meeting['status'] ?? ''), ['invitation_issued', 'completed'], true)
            || trim((string) ($meeting['invitation_number_text'] ?? '')) !== '';
    }
}

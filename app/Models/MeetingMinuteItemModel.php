<?php

namespace App\Models;

use CodeIgniter\Model;

class MeetingMinuteItemModel extends Model
{
    protected $table            = 'meeting_minute_items';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'minutes_id', 'agenda_id', 'sequence_no', 'discussion_text', 'decision_text',
        'follow_up_text', 'pic_employee_id', 'pic_name', 'pic_nip', 'pic_position',
        'due_date', 'follow_up_status', 'follow_up_note', 'completed_at', 'completed_by_name',
    ];

    protected array $casts = [
        'id'              => 'integer',
        'minutes_id'      => 'integer',
        'agenda_id'       => '?integer',
        'sequence_no'     => 'integer',
        'pic_employee_id' => '?integer',
    ];

    /** Selisih hari tenggat terhadap hari ini server (negatif = lewat tenggat). */
    public static function dueState(?string $dueDate, ?string $today = null): array
    {
        $today ??= date('Y-m-d');
        if ($dueDate === null || trim($dueDate) === '') {
            return ['state' => 'none', 'label' => 'Tanpa tenggat', 'days_left' => null];
        }
        $dueTs   = strtotime($dueDate);
        $todayTs = strtotime($today);
        if ($dueTs === false || $todayTs === false) {
            return ['state' => 'none', 'label' => 'Tanpa tenggat', 'days_left' => null];
        }
        $days = (int) floor(($dueTs - $todayTs) / 86400);
        if ($days < 0) {
            return ['state' => 'overdue', 'label' => 'Lewat tenggat ' . abs($days) . ' hari', 'days_left' => $days];
        }
        if ($days === 0) {
            return ['state' => 'due_today', 'label' => 'Jatuh tempo hari ini', 'days_left' => 0];
        }

        return ['state' => 'valid', 'label' => $days . ' hari lagi', 'days_left' => $days];
    }
}

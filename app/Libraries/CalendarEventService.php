<?php

namespace App\Libraries;

use Config\Database;

/**
 * Events kalender Dashboard — agregat lintas sumber (registry terbuka).
 *
 * Tiap sumber mengembalikan event ternormalisasi:
 *   {id, type, title, date, start, end, url, meta}
 * type: holiday (libur), meeting (rapat), todo (dipesan untuk modul
 * daftar tugas mendatang — menambah sumber baru = menambah satu provider
 * tanpa mengubah kalender/endpoint).
 *
 * Scope rapat mengikuti Ringkasan Rapat Dashboard: pemegang meeting.manage
 * melihat semua; meeting.view/attendance.checkin hanya rapat yang
 * menikuti/dipimpin/dinotulennya; rapat cancelled dikecualikan.
 * Hari libur terlihat semua pengguna login.
 */
class CalendarEventService
{
    public const TYPE_HOLIDAY = 'holiday';
    public const TYPE_MEETING = 'meeting';
    public const TYPE_TODO    = 'todo';
    public const TYPE_SAKIP   = 'sakip';

    /** Batas maksimum rentang tanggal (hari) yang dilayani endpoint. */
    public const MAX_RANGE_DAYS = 92;

    /**
     * Events dalam rentang [from, to] inklusif (Y-m-d).
     *
     * @return list<array<string,mixed>>
     */
    public function eventsForRange(string $from, string $to): array
    {
        $events   = [];
        $events   = array_merge($events, $this->holidayEvents($from, $to));
        $events   = array_merge($events, $this->meetingEvents($from, $to));
        $events   = array_merge($events, $this->todoEvents($from, $to));
        $events   = array_merge($events, $this->sakipEvents($from, $to));

        usort(
            $events,
            static fn (array $a, array $b): int => [(string) $a['date'], (string) ($a['start'] ?? ''), (string) $a['type']]
                <=> [(string) $b['date'], (string) ($b['start'] ?? ''), (string) $b['type']]
        );

        return $events;
    }

    /**
     * Hari libur (tabel holidays) — semua pengguna login.
     *
     * @return list<array<string,mixed>>
     */
    private function holidayEvents(string $from, string $to): array
    {
        $rows = Database::connect()->table('holidays')
            ->where('holiday_date >=', $from)
            ->where('holiday_date <=', $to)
            ->orderBy('holiday_date', 'ASC')
            ->get()->getResultArray();

        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'id'    => 'holiday-' . (int) $row['id'],
                'type'  => self::TYPE_HOLIDAY,
                'title' => (string) ($row['description'] ?? 'Hari libur'),
                'date'  => (string) $row['holiday_date'],
                'start' => null,
                'end'   => null,
                'url'   => null,
                'meta'  => ['joint_leave' => ! empty($row['is_joint_leave'])],
            ];
        }

        return $out;
    }

    /**
     * Rapat (tabel meetings) — scope sesuai permission pemanggil.
     *
     * @return list<array<string,mixed>>
     */
    private function meetingEvents(string $from, string $to): array
    {
        $canManage = can('meeting.manage');
        if (! $canManage && ! can('meeting.view') && ! can('attendance.checkin')) {
            return [];
        }

        $builder = Database::connect()->table('meetings')
            ->select('id, title, meeting_date, start_time, end_time, place_name, status')
            ->where('status !=', 'cancelled')
            ->where('meeting_date >=', $from)
            ->where('meeting_date <=', $to)
            ->orderBy('meeting_date', 'ASC')
            ->orderBy('start_time', 'ASC');

        if (! $canManage) {
            $emp = (int) (session()->get('employee_id') ?? 0);
            $builder->where(
                'EXISTS (SELECT 1 FROM meeting_participants p WHERE p.meeting_id = meetings.id AND p.employee_id = ' . $emp . ')'
                    . ' OR meetings.chair_employee_id = ' . $emp
                    . ' OR meetings.note_taker_employee_id = ' . $emp
            );
        }

        helper(['url']);

        $out = [];
        foreach ($builder->get()->getResultArray() as $row) {
            $id = (int) $row['id'];
            $out[] = [
                'id'    => 'meeting-' . $id,
                'type'  => self::TYPE_MEETING,
                'title' => (string) ($row['title'] ?? 'Rapat'),
                'date'  => (string) $row['meeting_date'],
                'start' => trim((string) ($row['start_time'] ?? '')) !== '' ? substr((string) $row['start_time'], 0, 5) : null,
                'end'   => trim((string) ($row['end_time'] ?? '')) !== '' ? substr((string) $row['end_time'], 0, 5) : null,
                'url'   => site_url('panel/rapat/' . $id),
                'meta'  => [
                    'place' => (string) ($row['place_name'] ?? ''),
                    'status' => (string) ($row['status'] ?? ''),
                ],
            ];
        }

        return $out;
    }

    /**
     * Tugas (tabel todos) — scope personal: tugas sendiri (created_by = user
     * pemanggil) atau ditugaskan ke employee_id-nya; hanya yang belum selesai
     * dan bertenggat dalam rentang.
     *
     * @return list<array<string,mixed>>
     */
    private function todoEvents(string $from, string $to): array
    {
        $userId = (int) (session()->get('user_id') ?? 0);
        $empId  = (int) (session()->get('employee_id') ?? 0);
        if ($userId <= 0 && $empId <= 0) {
            return [];
        }

        $builder = Database::connect()->table('todos')
            ->select('id, title, due_date, due_time, priority, created_by')
            ->where('is_done', 0)
            ->where('due_date >=', $from)
            ->where('due_date <=', $to)
            ->groupStart()
            ->where('created_by', $userId)
            ->orWhere('EXISTS (SELECT 1 FROM todo_assignees ta WHERE ta.todo_id = todos.id AND ta.employee_id = ' . ($empId > 0 ? $empId : -1) . ')')
            ->groupEnd()
            ->orderBy('due_date', 'ASC')
            ->orderBy('due_time', 'ASC');

        helper(['url']);

        // Penugasan employee pemanggil per tugas (meta 'assigned').
        $assignedIds = [];
        if ($empId > 0) {
            foreach (Database::connect()->table('todo_assignees')
                ->select('todo_id')
                ->where('employee_id', $empId)
                ->get()->getResultArray() as $row) {
                $assignedIds[(int) $row['todo_id']] = true;
            }
        }

        $out = [];
        foreach ($builder->get()->getResultArray() as $row) {
            $id = (int) $row['id'];
            $out[] = [
                'id'    => 'todo-' . $id,
                'type'  => self::TYPE_TODO,
                'title' => (string) ($row['title'] ?? 'Tugas'),
                'date'  => (string) $row['due_date'],
                'start' => trim((string) ($row['due_time'] ?? '')) !== '' ? substr((string) $row['due_time'], 0, 5) : null,
                'end'   => null,
                'url'   => site_url('panel/todos'),
                'meta'  => [
                    'priority' => (string) ($row['priority'] ?? 'medium'),
                    'assigned' => isset($assignedIds[$id]),
                ],
            ];
        }

        return $out;
    }

    /**
     * Batas akhir periode pengumpulan capaian SAKIP
     * (sakip_collection_periods) — scope seperti rapat: pengelola /
     * verifikator melihat semua periode terbuka; pemegang sakip.report
     * (PIC) hanya periode yang memiliki IKU di-PIC-kan kepadanya.
     *
     * @return list<array<string,mixed>>
     */
    private function sakipEvents(string $from, string $to): array
    {
        if (! can('sakip.manage', 'sakip.report', 'sakip.verify')) {
            return [];
        }

        $builder = Database::connect()->table('sakip_collection_periods')
            ->select('id, period_year, period_month, deadline')
            ->where('status', 'open')
            ->where('deadline IS NOT NULL', null, false)
            ->where('deadline >=', $from)
            ->where('deadline <=', $to);

        // PIC non-pengelola/verifikator: hanya periode yang menanggung IKU-nya.
        if (! can('sakip.manage', 'sakip.verify')) {
            $emp = (int) (session()->get('employee_id') ?? 0);
            $builder->where(
                'EXISTS (SELECT 1 FROM sakip_performance_agreements pk '
                    . 'JOIN sakip_indicator_targets t ON t.agreement_id = pk.id '
                    . 'WHERE pk.year = sakip_collection_periods.period_year AND t.pic_employee_id = ' . $emp . ')'
            );
        }

        helper(['url']);

        $out = [];
        foreach ($builder->orderBy('deadline', 'ASC')->get()->getResultArray() as $row) {
            $month = (int) $row['period_month'];
            $out[] = [
                'id'    => 'sakip-' . (int) $row['id'],
                'type'  => self::TYPE_SAKIP,
                'title' => 'Batas isi capaian SAKIP ' . SakipService::MONTH_NAMES[$month] . ' ' . (int) $row['period_year'],
                'date'  => (string) $row['deadline'],
                'start' => null,
                'end'   => null,
                'url'   => site_url('panel/sakip/capaian-saya?year=' . (int) $row['period_year'] . '&month=' . $month),
                'meta'  => ['year' => (int) $row['period_year'], 'month' => $month],
            ];
        }

        return $out;
    }
}
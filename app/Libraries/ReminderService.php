<?php

namespace App\Libraries;

use Config\Database;
use Throwable;

/**
 * Modul Pengingat Notifikasi Custom FCM Terjadwal — logika inti.
 *
 * Header jadwal menyimpan sasaran/jendela/status; child notifikasi custom
 * menyimpan pesan/target/override. Dispatch CLI `reminder:dispatch`
 * mencari due slot aman dari duplikasi lewat reminder_send_logs, lalu
 * memakai Notifier::notifyUser() per penerima agar payload data tiap
 * baris punya notification_id dari return.
 */
class ReminderService
{
    public const TYPE_REMINDER = 'reminder.custom';

    public const AUDIENCE_ALL = 'all_pegawai';
    public const AUDIENCE_SELECTED = 'selected_pegawai';

    public const REPEAT_NONE = 'none';
    public const REPEAT_DAILY = 'daily';
    public const REPEAT_WEEKLY = 'weekly';
    public const REPEAT_MONTHLY = 'monthly';
    public const REPEAT_CUSTOM_DATES = 'custom_dates';

    /** 0 = Senin … 6 = Minggu (konvensi UI modul ini). */
    public const MONDAY_FIRST_WEEKDAYS = true;

    /** Toleransi cron terlewat: due sampai N menit lalu tetap diproses sekali. */
    public const GRACE_MINUTES = 10;

    /** Batas teks push FCM (FcmClient). */
    public const FCM_TITLE_LIMIT = 120;
    public const FCM_BODY_LIMIT = 300;

    public int $invalidTargetMessages = 0;

    private $db;

    public function __construct()
    {
        $this->db = Database::connect();
    }

    // ----------------------------------------------------------------- sasaran

    /**
     * Resolusi user_id penerima jadwal (aktif, unik, tanpa aktor).
     *
     * @return list<int>
     */
    public function recipientUserIds(array $schedule, ?int $actorUserId = null): array
    {
        $rows = $this->recipientRows($schedule);

        $ids = [];
        foreach ($rows as $row) {
            if ($row['user_id'] > 0) {
                $ids[] = $row['user_id'];
            }
        }
        $ids = array_values(array_unique($ids));

        // Pembuat jadwal TIDAK dikecualikan: pengingat harus sampai ke semua
        // penerima, termasuk pembuat jadwal. Parameter $actorUserId dipertahankan
        // hanya demi kompatibilitas pemanggil.

        return $ids;
    }

    /**
     * Pasangan user_id + employee_id seluruh penerima sasaran jadwal (sebelum
     * pengecualian cuti / dinas luar).
     *
     * @return list<array{user_id:int,employee_id:int}>
     */
    private function recipientRows(array $schedule): array
    {
        $employeeIds = [];
        $audienceType = (string) ($schedule['audience_type'] ?? self::AUDIENCE_ALL);

        if ($audienceType === self::AUDIENCE_SELECTED) {
            $raw = json_decode((string) ($schedule['audience_ids'] ?? 'null'), true);
            if (is_array($raw)) {
                foreach ($raw as $id) {
                    if (is_numeric($id)) {
                        $employeeIds[] = (int) $id;
                    }
                }
            }
            if ($employeeIds === []) {
                return [];
            }
        }

        $builder = $this->db->table('employees e')
            ->select('u.id AS user_id, e.id AS employee_id')
            ->join('users u', 'u.employee_id = e.id AND u.is_active = 1', 'inner')
            ->where('e.is_active', 1)
            ->where('u.id >', 0);

        // AUDIENCE_ALL = seluruh pegawai aktif yang akunnya aktif, termasuk
        // hr_verifier, approver, dan admin (tidak lagi dibatasi
        // system_role = 'employee').
        if ($audienceType === self::AUDIENCE_SELECTED) {
            $builder->whereIn('e.id', $employeeIds);
        }

        $rows  = $builder->orderBy('u.id', 'ASC')->get()->getResultArray();
        $out   = [];
        $seen  = [];
        foreach ($rows as $row) {
            $uid = (int) ($row['user_id'] ?? 0);
            if ($uid <= 0 || isset($seen[$uid])) {
                continue;
            }
            $seen[$uid] = true;
            $out[]      = ['user_id' => $uid, 'employee_id' => (int) ($row['employee_id'] ?? 0)];
        }

        return $out;
    }

    // ----------------------------------------------------------------- pengecualian

    /** Apakah tanggal termasuk hari libur (tabel holidays, termasuk cuti bersama). */
    public function isHoliday(string $date): bool
    {
        try {
            $row = $this->db->table('holidays')
                ->select('id')
                ->where('holiday_date', $date)
                ->limit(1)
                ->get()->getRowArray();
        } catch (Throwable $e) {
            return false;
        }

        return $row !== null;
    }

    /**
     * Employee id yang sedang cuti disetujui pada tanggal tertentu.
     *
     * @return array<int,bool> map employee_id => true
     */
    private function onLeaveEmployeeIds(string $date): array
    {
        $rows = $this->db->table('leave_requests')
            ->select('employee_id')
            ->where('status', 'approved')
            ->where('start_date <=', $date)
            ->where('end_date >=', $date)
            ->get()->getResultArray();

        $map = [];
        foreach ($rows as $row) {
            $eid = (int) ($row['employee_id'] ?? 0);
            if ($eid > 0) {
                $map[$eid] = true;
            }
        }

        return $map;
    }

    /**
     * Employee id peserta Surat Tugas (dinas luar) yang masa tugasnya mencakup
     * tanggal tertentu.
     *
     * @return array<int,bool> map employee_id => true
     */
    private function onTravelEmployeeIds(string $date): array
    {
        $rows = $this->db->table('travel_participants p')
            ->select('p.employee_id')
            ->join('travel_orders o', 'o.id = p.travel_order_id', 'inner')
            ->where('o.departure_date <=', $date)
            ->where('o.return_date >=', $date)
            ->get()->getResultArray();

        $map = [];
        foreach ($rows as $row) {
            $eid = (int) ($row['employee_id'] ?? 0);
            if ($eid > 0) {
                $map[$eid] = true;
            }
        }

        return $map;
    }

    /**
     * Resolusi penerima satu jadwal + pengecualian opsional cuti/dinas luar.
     *
     * @return array{user_ids:list<int>,skipped:int}
     */
    private function resolveRecipients(array $schedule, string $today): array
    {
        $rows = $this->recipientRows($schedule);

        $skipLeave  = ! empty($schedule['skip_leave']);
        $skipTravel = ! empty($schedule['skip_travel']);
        if (! $skipLeave && ! $skipTravel) {
            $ids = array_map(static fn (array $r): int => $r['user_id'], $rows);
            return ['user_ids' => array_values(array_unique($ids)), 'skipped' => 0];
        }

        $excluded = [];
        if ($skipLeave) {
            $excluded += $this->onLeaveEmployeeIds($today);
        }
        if ($skipTravel) {
            $excluded += $this->onTravelEmployeeIds($today);
        }

        $ids     = [];
        $skipped = 0;
        foreach ($rows as $row) {
            if ($row['employee_id'] > 0 && isset($excluded[$row['employee_id']])) {
                $skipped++;
                continue;
            }
            $ids[] = $row['user_id'];
        }

        return ['user_ids' => array_values(array_unique($ids)), 'skipped' => $skipped];
    }

    // ----------------------------------------------------------------- waktu

    private function appNow(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', new \DateTimeZone(app_timezone()));
    }

    /** @return list<string> times HH:MM unik naik */
    private function normalizeTimes(?string $json): array
    {
        $raw = $json === null ? null : json_decode($json, true);
        $times = [];
        if (is_array($raw)) {
            foreach ($raw as $item) {
                if (is_string($item)) {
                    $item = trim($item);
                    if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $item) === 1) {
                        $times[$item] = true;
                    }
                }
            }
        }
        $values = array_keys($times);
        sort($values, SORT_STRING);
        return array_values($values);
    }

    /** @return list<int> */
    private function jsonIntList(?string $json): array
    {
        $raw = $json === null ? null : json_decode($json, true);
        if (! is_array($raw)) {
            return [];
        }
        $values = [];
        foreach ($raw as $item) {
            if (is_numeric($item)) {
                $values[] = (int) $item;
            }
        }
        return array_values(array_unique($values));
    }

    /** @return list<string> */
    private function jsonDateList(?string $json): array
    {
        $raw = $json === null ? null : json_decode($json, true);
        if (! is_array($raw)) {
            return [];
        }
        $values = [];
        foreach ($raw as $item) {
            if (is_string($item)) {
                $item = trim($item);
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $item) === 1) {
                    $values[$item] = true;
                }
            }
        }
        return array_values(array_keys($values));
    }

    /** Weekday modul 0=Senin..6=Minggu dari DateTimeImmutable weekday 1=Senin..7=Minggu. */
    private function moduleWeekday(\DateTimeImmutable $date): int
    {
        $iso = (int) $date->format('N');
        return $iso - 1;
    }

    /**
     * JSON child override: pakai child hanya jika ter-decode menjadi array tidak kosong.
     */
    private function overrideRaw($child, $header)
    {
        $decoded = json_decode((string) ($child ?? ''), true);
        if (is_array($decoded) && $decoded !== []) {
            return (string) $child;
        }
        return $header;
    }

    /**
     * Apakah tanggal due hari ini layak menurut repeat/override.
     */
    private function dateMatches(array $schedule, array $message, string $today): bool
    {
        $repeat = (string) ($schedule['repeat_type'] ?? self::REPEAT_NONE);

        if ($repeat === self::REPEAT_NONE) {
            $start = (string) ($schedule['start_date'] ?? '');
            return $start !== '' && $start === $today;
        }

        if ($repeat === self::REPEAT_DAILY) {
            return true;
        }

        if ($repeat === self::REPEAT_WEEKLY) {
            $days = $this->jsonIntList($this->overrideRaw($message['week_days'] ?? null, $schedule['week_days'] ?? null));
            $current = $this->moduleWeekday(new \DateTimeImmutable($today, new \DateTimeZone(app_timezone())));
            return in_array($current, $days, true);
        }

        if ($repeat === self::REPEAT_MONTHLY) {
            $days = $this->jsonIntList($this->overrideRaw($message['month_days'] ?? null, $schedule['month_days'] ?? null));
            $current = (int) (new \DateTimeImmutable($today, new \DateTimeZone(app_timezone())))->format('j');
            return in_array($current, $days, true);
        }

        if ($repeat === self::REPEAT_CUSTOM_DATES) {
            $dates = $this->jsonDateList($this->overrideRaw($message['specific_dates'] ?? null, $schedule['specific_dates'] ?? null));
            return in_array($today, $dates, true);
        }

        return false;
    }

    /**
     * Due slot hari ini untuk satu child + header/child times.
     *
     * @return list<array{date:string,time:string,due:\DateTimeImmutable}>
     */
    private function dueSlotsToday(array $schedule, array $message, string $today): array
    {
        $times = $this->normalizeTimes($this->overrideRaw($message['times'] ?? null, $schedule['times'] ?? null));
        if ($times === []) {
            return [];
        }
        if (! $this->dateMatches($schedule, $message, $today)) {
            return [];
        }

        $slots = [];
        foreach ($times as $time) {
            $due = new \DateTimeImmutable($today . ' ' . $time, new \DateTimeZone(app_timezone()));
            $slots[] = ['date' => $today, 'time' => $time, 'due' => $due];
        }
        return $slots;
    }

    /**
     * Filter jendela tanggal header.
     */
    private function inWindow(array $schedule, string $today): bool
    {
        $start = (string) ($schedule['start_date'] ?? '');
        $end = (string) ($schedule['end_date'] ?? '');
        if ($start !== '' && $today < $start) {
            return false;
        }
        if ($end !== '' && $today > $end) {
            return false;
        }
        return true;
    }

    /**
     * Cek due eksak dalam toleransi grace (tidak replay lama).
     */
    private function isDueWithinGrace(\DateTimeImmutable $due): bool
    {
        $now = $this->appNow();
        $diff = $now->getTimestamp() - $due->getTimestamp();
        if ($diff < 0) {
            return false;
        }
        return $diff <= self::GRACE_MINUTES * 60;
    }

    // ----------------------------------------------------------------- due slots

    /**
     * @return list<array<string,mixed>>
     */
    public function findDueSlots(?int $actorUserId = null, int $limit = 0): array
    {
        $schedules = $this->db->table('reminder_schedules')
            ->where('is_active', 1)
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        $messages = [];
        $rows = $this->db->table('reminder_messages')
            ->where('is_active', 1)
            ->orderBy('schedule_id', 'ASC')
            ->orderBy('sequence', 'ASC')
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();
        foreach ($rows as $row) {
            $messages[(int) ($row['schedule_id'] ?? 0)][] = $row;
        }

        $now = $this->appNow();
        $today = $now->format('Y-m-d');
        $slots = [];
        $this->invalidTargetMessages = 0;
        $recipientCache = [];

        foreach ($schedules as $schedule) {
            $scheduleId = (int) ($schedule['id'] ?? 0);
            if ($scheduleId <= 0) continue;
            if (! $this->inWindow($schedule, $today)) continue;
            if (! isset($messages[$scheduleId])) continue;
            $actorId = $actorUserId ?? ((int) ($schedule['created_by'] ?? 0) > 0 ? (int) $schedule['created_by'] : null);
            if (! array_key_exists($scheduleId, $recipientCache)) {
                $resolved = $this->resolveRecipients($schedule, $today);
                $holiday  = ! empty($schedule['skip_holidays']) && $this->isHoliday($today);
                if ($holiday) {
                    // Seluruh penerima dilewati; slot tetap dicatat di log
                    // dengan skip_reason='holiday' agar terlihat di riwayat.
                    $resolved = [
                        'user_ids' => [],
                        'skipped'  => count($resolved['user_ids']) + (int) $resolved['skipped'],
                    ];
                }
                $recipientCache[$scheduleId] = [
                    'user_ids'    => $resolved['user_ids'],
                    'skipped'     => (int) $resolved['skipped'],
                    'skip_reason' => $holiday ? 'holiday' : null,
                ];
            }
            foreach ($messages[$scheduleId] as $message) {
                $messageId=(int)($message['id']??0);
                $sequence=(int)($message['sequence']??0);
                if ($messageId<=0) continue;
                $targetType=(string)($message['target_type']??'link');
                $targetValue=(string)($message['target_value']??'');
                $url=ReminderTargets::resolveTargetUrl($targetType,$targetValue);
                if ($url===null) { $this->invalidTargetMessages++; continue; }
                $title=ReminderTargets::stripNip((string)($message['title']??''));
                $body=ReminderTargets::stripNip((string)($message['body']??''));
                $title=mb_substr($title,0,self::FCM_TITLE_LIMIT);
                $body=$body!=='' ? mb_substr($body,0,self::FCM_BODY_LIMIT) : '';
                $todaySlots=$this->dueSlotsToday($schedule,$message,$today);
                foreach ($todaySlots as $ts) {
                    $due=$ts['due'];
                    if (! $this->isDueWithinGrace($due)) continue;
                    $dueKey=sprintf('%s|%s|%d',$ts['date'],$ts['time'],$sequence);
                    $slots[]=[
                      'schedule_id'=>$scheduleId,
                      'message_id'=>$messageId,
                      'sequence'=>$sequence,
                      'title'=>$title,
                      'body'=>$body,
                      'url'=>$url,
                      'due_key'=>$dueKey,
                      'due_at'=>$due->format('Y-m-d H:i:s'),
                      'recipient_user_ids'=>$recipientCache[$scheduleId]['user_ids'],
                      'skipped_recipients'=>(int) $recipientCache[$scheduleId]['skipped'],
                      'skip_reason'=>$recipientCache[$scheduleId]['skip_reason'],
                      // null = pembuat jadwal juga menerima (Notifier men-skip bila actor==penerima)
                      'actor_user_id'=>null,
                      'data'=>['schedule_id'=>(string)$scheduleId,'message_id'=>(string)$messageId,'sequence'=>(string)$sequence],
                    ];
                }
            }
        }

        usort($slots, static fn ($a,$b) => [$a['schedule_id'],$a['message_id'],$a['sequence'],$a['due_at']] <=> [$b['schedule_id'],$b['message_id'],$b['sequence'],$b['due_at']]);
        if ($limit>0) $slots=array_slice($slots,0,$limit);
        return $slots;
    }

    public function dispatchDue(?int $actorUserId=null,int $limit=0,bool $dryRun=false): array
    {
        $slots=$this->findDueSlots($actorUserId,$limit);
        $summary=[
          'due_slots'=>count($slots),
          'dispatched'=>0,
          'duplicates'=>0,
          'invalid_target_messages'=>0,
          'recipient_total'=>0,
          'sent_total'=>0,
          'failed_total'=>0,
          'skipped_push_total'=>0,
          'skipped_slots'=>0,
          'skipped_recipients'=>0,
          'schedules_audited'=>[],
        ];
        if ($dryRun) {
            $dryRecipients=0;
            foreach ($slots as $slot) $dryRecipients+=count($slot['recipient_user_ids'] ?? []);
            $summary['recipient_total']=$dryRecipients;
            return array_merge($summary,['slots'=>$slots]);
        }
        $audited=[];
        $scheduleDispatchedCounts=[];
        foreach ($slots as $slot) {
            $existing=$this->db->table('reminder_send_logs')
                ->where('schedule_id',$slot['schedule_id'])
                ->where('message_id',$slot['message_id'])
                ->where('due_key',$slot['due_key'])
                ->get()->getRowArray();
            if ($existing) { $summary['duplicates']++; continue; }
            $now=$this->appNow()->format('Y-m-d H:i:s');
            $placeholder=[
              'schedule_id'=>$slot['schedule_id'],
              'message_id'=>$slot['message_id'],
              'due_key'=>$slot['due_key'],
              'fired_at'=>$now,
              'recipient_count'=>0,
              'sent_count'=>0,
              'status'=>'skipped',
              'skip_reason'=>$slot['skip_reason'] ?? null,
              'skipped_count'=>(int) ($slot['skipped_recipients'] ?? 0),
              'created_at'=>$now,
              'updated_at'=>$now,
            ];
            $inserted=false;
            try {
                $this->db->table('reminder_send_logs')->ignore(true)->insert($placeholder);
                $inserted=$this->db->insertID() > 0;
            } catch (Throwable $e) { $inserted=false; }
            if (! $inserted) {
                $race=$this->db->table('reminder_send_logs')
                  ->where('schedule_id',$slot['schedule_id'])
                  ->where('message_id',$slot['message_id'])
                  ->where('due_key',$slot['due_key'])
                  ->get()->getRowArray();
                if ($race) { $summary['duplicates']++; continue; }
                $summary['duplicates']++;
                continue;
            }
            $ids=[];
            $slotSkipReason=$slot['skip_reason'] ?? null;
            if ($slotSkipReason === null) {
                foreach ($slot['recipient_user_ids'] as $uid) {
                    $nid=Notifier::notifyUser($uid, self::TYPE_REMINDER,$slot['title'],$slot['body'],$slot['url'],$slot['actor_user_id'],$slot['data']);
                    if ($nid>0) $ids[]=$nid;
                }
            }
            $recipientCount=count($ids);
            $sentCount=0;$failedCount=0;$skippedCount=0;
            if (! empty($ids)) {
                $statusRows=$this->db->table('notifications')
                  ->select('id, push_status')
                  ->whereIn('id',$ids)
                  ->get()->getResultArray();
                foreach ($statusRows as $r) {
                    $st=(string)($r['push_status']??'');
                    if ($st==='sent') $sentCount++;
                    elseif ($st==='invalid_token'||$st==='failed') $failedCount++;
                    else $skippedCount++;
                }
            }
            if ($slotSkipReason !== null) $status='skipped';
            elseif ($recipientCount===0) $status='skipped';
            elseif ($sentCount===$recipientCount) $status='sent';
            elseif ($sentCount>0) $status='partial';
            elseif ($failedCount>0) $status='failed';
            else $status='skipped';
            $update=[
                'recipient_count'=>$recipientCount,
                'sent_count'=>$sentCount,
                'status'=>$status,
                'skip_reason'=>$slotSkipReason,
                'skipped_count'=>(int) ($slot['skipped_recipients'] ?? 0),
                'updated_at'=>$now,
            ];
            $this->db->table('reminder_send_logs')
                ->where('schedule_id',$slot['schedule_id'])
                ->where('message_id',$slot['message_id'])
                ->where('due_key',$slot['due_key'])
                ->update($update);
            $summary['dispatched']++;
            $scheduleDispatchedCounts[(int)$slot['schedule_id']]=($scheduleDispatchedCounts[(int)$slot['schedule_id']]??0)+1;
            $summary['recipient_total']+=$recipientCount;
            $summary['sent_total']+=$sentCount;
            $summary['failed_total']+=$failedCount;
            $summary['skipped_push_total']+=$skippedCount;
            if ($slotSkipReason !== null) $summary['skipped_slots']++;
            $summary['skipped_recipients']+=(int) ($slot['skipped_recipients'] ?? 0);
            if (! in_array($slot['schedule_id'], $audited, true)) $audited[]=$slot['schedule_id'];
        }
        foreach ($scheduleDispatchedCounts as $scheduleId => $slotCount) {
            AuditLog::record('reminder.dispatch','reminder_schedule',$scheduleId,['slots'=>$slotCount]);
        }
        $summary['schedules_audited']=$audited;
        $summary['invalid_target_messages']=$this->invalidTargetMessages;
        return $summary;
    }
}

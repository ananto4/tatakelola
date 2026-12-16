<?php

namespace App\Controllers;

use App\Libraries\AttendanceService;
use App\Libraries\AuditLog;
use App\Libraries\DocumentNumberService;
use App\Libraries\MeetingDocumentDocx;
use App\Libraries\MeetingDocumentPdf;
use App\Libraries\Notifier;
use App\Models\AttendanceParticipantModel;
use App\Models\AttendanceRecordModel;
use App\Models\AttendanceScheduleModel;
use App\Models\AttendanceSessionModel;
use App\Models\EmployeeModel;
use App\Models\MeetingAgendaModel;
use App\Models\MeetingAttachmentModel;
use App\Models\MeetingMinuteItemModel;
use App\Models\MeetingMinutesModel;
use App\Models\MeetingModel;
use App\Models\MeetingParticipantModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;
use Throwable;

/**
 * Rapat — tanpa approval.
 *
 * Satu rapat = satu jadwal/sesi Absensi khusus (kind=rapat,
 * schedule_mode=once) yang dibuat saat undangan diterbitkan; sesi
 * dibuat lazy oleh AttendanceService pada tanggal rapat. Kehadiran
 * peserta pegawai dibaca dari attendance_records sesi tersebut
 * (tidak diduplikasi); pihak luar dicatat manual oleh PJ.
 *
 * Alur: draft (dapat diedit) -> terbitkan undangan (nomor manual atau
 * otomatis dari pola; terkunci) -> sesi absensi dibuka PJ -> selesai
 * -> notulen draft -> terbitkan notulen (nomor manual/otomatis;
 * terkunci) -> tindak lanjut oleh PIC. Pembatalan tidak menghapus
 * nomor yang sudah terbit.
 *
 * Route group dilindungi permission:meeting.manage,meeting.view
 * (OR). Aksi mengelola hanya untuk pemegang meeting.manage;
 * pemegang meeting.view hanya melihat rapat yang mengundangnya
 * (ditegakkan canViewMeeting di setiap aksi baca/tindak lanjut).
 */
class MeetingController extends Controller
{
    private const ATTACH_DIR = 'uploads/meetings';
    private const ATTACH_MAX_KB = 10240;

    private const ATTACH_MIMES = [
        'application/pdf',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.ms-excel',
        'image/jpeg',
        'image/png',
        'image/webp',
        'text/plain',
    ];

    // ------------------------------------------------------------------ daftar

    public function index()
    {
        helper(['url', 'form']);

        $q      = trim((string) ($this->request->getGet('q') ?? ''));
        $status = trim((string) ($this->request->getGet('status') ?? ''));
        $year   = trim((string) ($this->request->getGet('tahun') ?? ''));

        $db      = Database::connect();
        $builder = $db->table('meetings m')
            ->select('m.*, (SELECT COUNT(*) FROM meeting_participants p WHERE p.meeting_id = m.id) AS participant_count, '
                . '(SELECT COUNT(*) FROM meeting_minute_items i JOIN meeting_minutes mm ON mm.id = i.minutes_id WHERE mm.meeting_id = m.id AND i.follow_up_status = \'open\') AS open_followups, '
                . '(SELECT COUNT(*) FROM meeting_minutes mm WHERE mm.meeting_id = m.id AND mm.status = \'issued\') AS minutes_issued')
            ->orderBy('m.meeting_date', 'DESC')
            ->orderBy('m.start_time', 'DESC')
            ->orderBy('m.id', 'DESC');

        if (! can('meeting.manage')) {
            $empId = $this->currentEmployeeId();
            $builder->where('EXISTS (SELECT 1 FROM meeting_participants p WHERE p.meeting_id = m.id AND p.employee_id = ' . (int) ($empId ?? 0) . ')');
        }

        if ($q !== '') {
            $builder->groupStart()
                ->like('m.title', $q)
                ->orLike('m.invitation_number_text', $q)
                ->orLike('m.place_name', $q)
            ->groupEnd();
        }
        if (in_array($status, ['draft', 'invitation_issued', 'completed', 'cancelled'], true)) {
            $builder->where('m.status', $status);
        }
        if ($year !== '' && preg_match('/^\d{4}$/', $year)) {
            $builder->where('YEAR(m.meeting_date)', (int) $year);
        }

        $meetings = $builder->get()->getResultArray();

        $openActions = 0;
        if (can('meeting.manage')) {
            $openActions = (int) $db->table('meeting_minute_items i')
                ->join('meeting_minutes mm', 'mm.id = i.minutes_id', 'inner')
                ->where('i.follow_up_status', 'open')
                ->countAllResults();
        }

        return view('panel/meetings/index', [
            'title'       => 'Rapat — Tata Kelola',
            'pageHeading' => 'Rapat',
            'activeMenu'  => 'meetings',
            'meetings'    => $meetings,
            'filters'     => ['q' => $q, 'status' => $status, 'tahun' => $year],
            'statusLabels' => MeetingModel::statusLabels(),
            'canManage'   => can('meeting.manage'),
            'openFollowups' => $openActions,
        ]);
    }

    // ------------------------------------------------------------------ rapat dasar

    public function create()
    {
        helper(['url', 'form']);

        $office = function_exists('institution_location')
            ? institution_location()
            : ['latitude' => null, 'longitude' => null, 'location_name' => ''];

        return view('panel/meetings/form', [
            'title'       => 'Tambah Rapat — Tata Kelola',
            'pageHeading' => 'Tambah Rapat',
            'activeMenu'  => 'meetings',
            'mode'        => 'create',
            'meeting'     => null,
            'participants' => [],
            'agendas'      => [],
            'employees'    => $this->activeEmployees(),
            'office'       => $office,
        ]);
    }

    public function store()
    {
        helper(['url', 'form']);

        if (! $this->validate($this->meetingRules(), $this->meetingMessages())) {
            return redirect()->back()->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $timeError = $this->timeOrderInvalid(
            $this->request->getPost('start_time'),
            $this->request->getPost('end_time')
        );
        if ($timeError !== '') {
            return redirect()->back()->withInput()->with('error', $timeError);
        }

        $db = Database::connect();
        try {
            $db->transStart();

            $model = new MeetingModel();
            $model->insert($this->meetingPayload());
            $meetingId = (int) $model->getInsertID();

            $this->saveParticipantsFromPost($meetingId, $this->request->getPost('participants'));
            $this->saveAgendasFromPost($meetingId, $this->request->getPost('agendas'));

            $db->transComplete();
            if ($db->transStatus() === false) {
                throw new \RuntimeException('transaksi gagal');
            }
        } catch (Throwable $e) {
            log_message('error', 'Meeting store error: ' . $e->getMessage());

            return redirect()->back()->withInput()
                ->with('error', 'Gagal menyimpan rapat.');
        }

        AuditLog::record('meeting.create', 'meeting', $meetingId, [
            'title' => trim((string) $this->request->getPost('title')),
            'meeting_date' => trim((string) $this->request->getPost('meeting_date')),
        ]);

        return redirect()->to(site_url('panel/rapat/' . $meetingId))
            ->with('success', 'Draft rapat berhasil ditambahkan. Terbitkan undangan dari halaman detail bila sudah final.');
    }

    public function show(int $id)
    {
        helper(['url', 'form']);

        $meeting = $this->findMeeting($id);
        if (! $meeting || ! $this->canViewMeeting($meeting)) {
            throw PageNotFoundException::forPageNotFound('Rapat tidak ditemukan.');
        }

        $participants = (new MeetingParticipantModel())
            ->where('meeting_id', $id)
            ->orderBy('sequence_no', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();

        $agendas = (new MeetingAgendaModel())
            ->where('meeting_id', $id)
            ->orderBy('sequence_no', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();

        $attachments = (new MeetingAttachmentModel())
            ->where('meeting_id', $id)
            ->orderBy('created_at', 'ASC')
            ->findAll();

        $minutes = (new MeetingMinutesModel())
            ->where('meeting_id', $id)
            ->first();

        $items = [];
        if ($minutes) {
            $items = $this->minuteItemsWithAgenda((int) $minutes['id']);
        }

        $session = $this->meetingSession($meeting);
        $attendanceRows = $this->attendanceRows($meeting, $participants, $session);
        $presentCount = 0;
        foreach ($attendanceRows as $r) {
            if (($r['present'] ?? false) === true) {
                $presentCount++;
            }
        }

        $patterns = $this->patternOptions();
        [$segTokensByPattern, $segmentsByPattern] = $this->segmentDataByPattern($patterns);

        return view('panel/meetings/show', [
            'title'       => 'Detail Rapat — Tata Kelola',
            'pageHeading' => 'Detail Rapat',
            'activeMenu'  => 'meetings',
            'meeting'     => $meeting,
            'participants' => $participants,
            'agendas'      => $agendas,
            'attachments'  => $attachments,
            'minutes'      => $minutes,
            'items'        => $items,
            'session'      => $session,
            'attendanceRows' => $attendanceRows,
            'presentCount' => $presentCount,
            'employees'    => $this->activeEmployees(),
            'patterns'     => $patterns,
            'segTokensByPattern' => $segTokensByPattern,
            'segmentsByPattern'  => $segmentsByPattern,
            'statusLabels' => MeetingModel::statusLabels(),
            'attendanceLabels' => MeetingParticipantModel::attendanceLabels(),
            'canManage'    => can('meeting.manage'),
            'locked'       => MeetingModel::isLocked($meeting),
            'minutesLocked' => $minutes !== null && (string) ($minutes['status'] ?? '') === 'issued',
        ]);
    }

    public function edit(int $id)
    {
        helper(['url', 'form']);

        $meeting = $this->findMeeting($id);
        if (! $meeting) {
            throw PageNotFoundException::forPageNotFound('Rapat tidak ditemukan.');
        }
        if (! can('meeting.manage')) {
            return redirect()->to(site_url('panel/rapat/' . $id))->with('error', 'Hanya pengelola rapat yang dapat mengubah rapat.');
        }
        if (MeetingModel::isLocked($meeting)) {
            return redirect()->to(site_url('panel/rapat/' . $id))
                ->with('error', 'Rapat yang undangannya sudah terbit tidak dapat diubah. Nomor dan data intinya terkunci.');
        }
        if ((string) ($meeting['status'] ?? '') === 'cancelled') {
            return redirect()->to(site_url('panel/rapat/' . $id))->with('error', 'Rapat yang dibatalkan tidak dapat diubah.');
        }

        $participants = (new MeetingParticipantModel())
            ->where('meeting_id', $id)
            ->orderBy('sequence_no', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();

        $agendas = (new MeetingAgendaModel())
            ->where('meeting_id', $id)
            ->orderBy('sequence_no', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();

        return view('panel/meetings/form', [
            'title'       => 'Edit Rapat — Tata Kelola',
            'pageHeading' => 'Edit Rapat',
            'activeMenu'  => 'meetings',
            'mode'        => 'edit',
            'meeting'     => $meeting,
            'participants' => $participants,
            'agendas'      => $agendas,
            'employees'    => $this->activeEmployees(),
            'office'       => null,
        ]);
    }

    public function update(int $id)
    {
        helper(['url', 'form']);

        $existing = $this->findMeeting($id);
        if (! $existing) {
            throw PageNotFoundException::forPageNotFound('Rapat tidak ditemukan.');
        }
        if (! can('meeting.manage')) {
            return redirect()->to(site_url('panel/rapat/' . $id))->with('error', 'Hanya pengelola rapat yang dapat mengubah rapat.');
        }
        if (MeetingModel::isLocked($existing) || (string) ($existing['status'] ?? '') === 'cancelled') {
            return redirect()->to(site_url('panel/rapat/' . $id))
                ->with('error', 'Rapat ini tidak dapat diubah. Nomor undangan dan data intinya terkunci.');
        }

        if (! $this->validate($this->meetingRules(), $this->meetingMessages())) {
            return redirect()->back()->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $timeError = $this->timeOrderInvalid(
            $this->request->getPost('start_time'),
            $this->request->getPost('end_time')
        );
        if ($timeError !== '') {
            return redirect()->back()->withInput()->with('error', $timeError);
        }

        $db = Database::connect();
        try {
            $db->transStart();

            (new MeetingModel())->update($id, $this->meetingPayload($existing));

            // Peserta & agenda diganti penuh dari form (hanya saat draft).
            $db->table('meeting_participants')->where('meeting_id', $id)->delete();
            $this->saveParticipantsFromPost($id, $this->request->getPost('participants'));
            $db->table('meeting_agendas')->where('meeting_id', $id)->delete();
            $this->saveAgendasFromPost($id, $this->request->getPost('agendas'));

            $db->transComplete();
            if ($db->transStatus() === false) {
                throw new \RuntimeException('transaksi gagal');
            }
        } catch (Throwable $e) {
            log_message('error', 'Meeting update error: ' . $e->getMessage());

            return redirect()->back()->withInput()
                ->with('error', 'Gagal memperbarui rapat.');
        }

        AuditLog::record('meeting.update', 'meeting', $id, [
            'title' => trim((string) $this->request->getPost('title')),
        ]);

        return redirect()->to(site_url('panel/rapat/' . $id))
            ->with('success', 'Rapat berhasil diperbarui.');
    }

    public function delete(int $id)
    {
        $existing = $this->findMeeting($id);
        if (! $existing) {
            return redirect()->to(site_url('panel/rapat'))->with('error', 'Rapat tidak ditemukan.');
        }
        if (! can('meeting.manage')) {
            return redirect()->to(site_url('panel/rapat'))->with('error', 'Hanya pengelola rapat yang dapat menghapus rapat.');
        }
        if ((string) ($existing['status'] ?? '') !== 'draft') {
            return redirect()->to(site_url('panel/rapat/' . $id))
                ->with('error', 'Hanya rapat draft yang dapat dihapus. Rapat yang undangannya sudah terbit gunakan Batalkan.');
        }

        try {
            (new MeetingModel())->delete($id);
            $this->deleteMeetingAttachmentFiles($id);
        } catch (Throwable $e) {
            log_message('error', 'Meeting delete error: ' . $e->getMessage());

            return redirect()->to(site_url('panel/rapat/' . $id))->with('error', 'Gagal menghapus rapat.');
        }

        AuditLog::record('meeting.delete', 'meeting', $id, [
            'title' => (string) ($existing['title'] ?? ''),
        ]);

        return redirect()->to(site_url('panel/rapat'))
            ->with('success', 'Draft rapat berhasil dihapus.');
    }

    // ------------------------------------------------------------------ undangan

    /**
     * Terbitkan undangan: nomor manual atau otomatis (pola dipilih
     * saat terbit), lalu buat jadwal Absensi khusus rapat ini.
     * Sekali untuk draft; sesudah issued data inti terkunci.
     */
    public function issueInvitation(int $id)
    {
        helper(['url', 'form']);

        if (! can('meeting.manage')) {
            return redirect()->to(site_url('panel/rapat/' . $id))->with('error', 'Hanya pengelola rapat yang dapat menerbitkan undangan.');
        }

        $meeting = $this->findMeeting($id);
        if (! $meeting) {
            throw PageNotFoundException::forPageNotFound('Rapat tidak ditemukan.');
        }
        if (MeetingModel::isLocked($meeting)) {
            return redirect()->to(site_url('panel/rapat/' . $id . '#undangan'))
                ->with('error', 'Undangan ini sudah diterbitkan dengan nomor ' . (string) ($meeting['invitation_number_text'] ?? '') . '. Nomor dan data inti terkunci.');
        }
        if ((string) ($meeting['status'] ?? '') === 'cancelled') {
            return redirect()->to(site_url('panel/rapat/' . $id))->with('error', 'Rapat yang dibatalkan tidak dapat diterbitkan undangannya.');
        }

        $mode = trim((string) ($this->request->getPost('invitation_number_mode') ?: ($meeting['invitation_number_mode'] ?? 'manual')));
        if (! in_array($mode, ['manual', 'auto'], true)) {
            $mode = 'manual';
        }

        $db = Database::connect();
        try {
            $db->transStart();

            $fresh = $db->table('meetings')->where('id', $id)->get()->getRowArray();
            if (! $fresh || MeetingModel::isLocked($fresh)) {
                throw new \RuntimeException('Undangan ini sudah diterbitkan.');
            }

            $session    = session();
            $issuerName = trim((string) ($session->get('user_name') ?? ''));
            $issuerId   = $session->get('user_id') ? (int) $session->get('user_id') : null;
            $now        = date('Y-m-d H:i:s');

            $update = [
                'invitation_number_mode' => $mode,
                'status' => 'invitation_issued',
                'invitation_issued_at' => $now,
                'invitation_issued_by_user_id' => $issuerId,
                'invitation_issued_by_name' => $issuerName !== '' ? $issuerName : null,
                'updated_at' => $now,
            ];

            if ($mode === 'auto') {
                $patternId = (int) ($this->request->getPost('number_pattern_id') ?? 0);
                if ($patternId <= 0) {
                    $db->transRollback();

                    return redirect()->to(site_url('panel/rapat/' . $id . '#undangan'))
                        ->with('error', 'Pilih pola penomoran terlebih dahulu untuk nomor otomatis.');
                }
                $pattern = $db->table('document_number_patterns')->where('id', $patternId)->get()->getRowArray();
                if (! $pattern || (int) ($pattern['is_active'] ?? 0) !== 1) {
                    $db->transRollback();

                    return redirect()->to(site_url('panel/rapat/' . $id . '#undangan'))
                        ->with('error', 'Pola penomoran tidak ditemukan atau tidak aktif.');
                }

                $segments = [];
                foreach (DocumentNumberService::segmentTokens((string) $pattern['template']) as $token) {
                    $v = trim((string) ($this->request->getPost('seg_' . $token) ?? ''));
                    if ($v !== '') {
                        $segments[$token] = $v;
                    }
                }

                $issued = (new DocumentNumberService())->issue(
                    $patternId,
                    (string) $fresh['meeting_date'],
                    $segments,
                    'meeting_invitation',
                    $id
                );

                $update += [
                    'invitation_number_text' => $issued['number_text'],
                    'invitation_pattern_id' => $patternId,
                    'invitation_number_year' => $issued['year'],
                    'invitation_sequence_no' => $issued['sequence_no'],
                    'invitation_issue_id' => $issued['issue_id'],
                    'invitation_segments_snapshot' => $issued['segments_snapshot'],
                ];
                $numberText = $issued['number_text'];
            } else {
                $manual = trim((string) ($this->request->getPost('manual_number') ?? ''));
                if ($manual === '') {
                    $db->transRollback();

                    return redirect()->to(site_url('panel/rapat/' . $id . '#undangan'))
                        ->with('error', 'Isi nomor undangan manual terlebih dahulu.');
                }
                if (mb_strlen($manual) > 500) {
                    $db->transRollback();

                    return redirect()->to(site_url('panel/rapat/' . $id . '#undangan'))
                        ->with('error', 'Nomor undangan maksimal 500 karakter.');
                }
                $dup = $db->table('meetings')->where('invitation_number_text', $manual)->where('id !=', $id)->countAllResults();
                if ($dup > 0) {
                    $db->transRollback();

                    return redirect()->to(site_url('panel/rapat/' . $id . '#undangan'))
                        ->with('error', 'Nomor undangan tersebut sudah digunakan rapat lain.');
                }

                $update += [
                    'invitation_number_text' => $manual,
                    'invitation_pattern_id' => null,
                    'invitation_number_year' => null,
                    'invitation_sequence_no' => null,
                    'invitation_issue_id' => null,
                    'invitation_segments_snapshot' => null,
                ];
                $numberText = $manual;
            }

            // Buat jadwal Absensi khusus rapat ini (sekali jalan).
            $scheduleId = $this->ensureMeetingAttendanceSchedule($fresh);
            if ($scheduleId !== null) {
                $update['attendance_schedule_id'] = $scheduleId;
            }

            $db->table('meetings')->where('id', $id)->update($update);

            $db->transComplete();
            if ($db->transStatus() === false) {
                throw new \RuntimeException('Transaksi penerbitan undangan gagal.');
            }
        } catch (Throwable $e) {
            log_message('error', 'Meeting issue invitation error: ' . $e->getMessage());

            return redirect()->to(site_url('panel/rapat/' . $id . '#undangan'))
                ->with('error', 'Gagal menerbitkan undangan: ' . $e->getMessage());
        }

        AuditLog::record('meeting.invitation.issue', 'meeting', $id, [
            'number_text' => $numberText,
            'mode' => $mode,
        ]);

        $this->notifyMeetingEvent(
            $id,
            'meeting.invitation_issued',
            'Undangan Rapat: ' . trim((string) ($meeting['title'] ?? 'Rapat')),
            'Undangan rapat "' . trim((string) ($meeting['title'] ?? '')) . '" telah terbit'
                . ($numberText !== '' ? ' dengan nomor ' . $numberText : '')
                . ' untuk ' . trim((string) ($meeting['meeting_date'] ?? '')) . '. Silakan hadir sesuai undangan.'
        );

        return redirect()->to(site_url('panel/rapat/' . $id))
            ->with('success', 'Undangan rapat berhasil diterbitkan: ' . $numberText . '. Nomor dan data inti rapat terkunci; sesi absensi rapat disiapkan.');
    }

    public function complete(int $id)
    {
        helper(['url']);

        $meeting = $this->findMeeting($id);
        if (! $meeting || ! can('meeting.manage')) {
            return redirect()->to(site_url('panel/rapat/' . $id))->with('error', 'Hanya pengelola rapat yang dapat menyelesaikan rapat.');
        }
        if ((string) ($meeting['status'] ?? '') !== 'invitation_issued') {
            return redirect()->to(site_url('panel/rapat/' . $id))->with('error', 'Rapat yang dapat diselesaikan hanya yang undangannya sudah terbit dan belum selesai/dibatalkan.');
        }

        (new MeetingModel())->update($id, ['status' => 'completed']);

        AuditLog::record('meeting.complete', 'meeting', $id, []);

        return redirect()->to(site_url('panel/rapat/' . $id))
            ->with('success', 'Rapat ditandai selesai. Notulen tetap dapat disusun dan diterbitkan.');
    }

    public function cancel(int $id)
    {
        helper(['url']);

        $meeting = $this->findMeeting($id);
        if (! $meeting || ! can('meeting.manage')) {
            return redirect()->to(site_url('panel/rapat/' . $id))->with('error', 'Hanya pengelola rapat yang dapat membatalkan rapat.');
        }
        if ((string) ($meeting['status'] ?? '') === 'cancelled') {
            return redirect()->to(site_url('panel/rapat/' . $id))->with('error', 'Rapat ini sudah dibatalkan.');
        }
        if ((string) ($meeting['status'] ?? '') === 'completed') {
            return redirect()->to(site_url('panel/rapat/' . $id))->with('error', 'Rapat yang sudah selesai tidak dapat dibatalkan.');
        }

        $reason = trim((string) $this->request->getPost('cancel_reason'));
        $session = session();

        (new MeetingModel())->update($id, [
            'status' => 'cancelled',
            'cancelled_at' => date('Y-m-d H:i:s'),
            'cancelled_by_name' => trim((string) ($session->get('user_name') ?? '')) ?: null,
            'cancel_reason' => $reason !== '' ? $reason : null,
        ]);

        // Nonaktifkan jadwal absensi khusus rapat ini agar tidak dapat dipakai lagi.
        if (! empty($meeting['attendance_schedule_id'])) {
            (new AttendanceScheduleModel())->update((int) $meeting['attendance_schedule_id'], ['is_active' => 0]);
        }

        AuditLog::record('meeting.cancel', 'meeting', $id, ['reason' => $reason]);

        $this->notifyMeetingEvent(
            $id,
            'meeting.cancelled',
            'Rapat Dibatalkan: ' . trim((string) ($meeting['title'] ?? 'Rapat')),
            'Rapat "' . trim((string) ($meeting['title'] ?? '')) . '" telah dibatalkan'
                . ($reason !== '' ? ': ' . $reason : '.')
        );

        return redirect()->to(site_url('panel/rapat/' . $id))
            ->with('success', 'Rapat berhasil dibatalkan. Nomor undangan yang sudah terbit tetap tercatat untuk audit.');
    }

    // ------------------------------------------------------------------ absensi rapat

    /**
     * Pastikan jadwal Absensi khusus rapat ini ada (dibuat saat
     * undangan terbit). scope_type=employees dengan daftar pegawai
     * peserta; sesi dibuat lazy oleh AttendanceService.
     *
     * @param array<string,mixed> $meeting baris meetings terbaru
     */
    private function ensureMeetingAttendanceSchedule(array $meeting): ?int
    {
        $meetingId = (int) ($meeting['id'] ?? 0);
        if ($meetingId <= 0) {
            return isset($meeting['attendance_schedule_id']) && $meeting['attendance_schedule_id'] !== null
                ? (int) $meeting['attendance_schedule_id']
                : null;
        }

        if (! empty($meeting['attendance_schedule_id'])) {
            $existing = (new AttendanceScheduleModel())->find((int) $meeting['attendance_schedule_id']);
            if ($existing) {
                return (int) $existing['id'];
            }
        }

        $employeeIds = Database::connect()->table('meeting_participants')
            ->select('employee_id')
            ->where('meeting_id', $meetingId)
            ->where('employee_id IS NOT NULL')
            ->get()
            ->getResultArray();
        $employeeIds = array_values(array_filter(array_map(static fn (array $r): int => (int) $r['employee_id'], $employeeIds)));

        $date     = (string) ($meeting['meeting_date'] ?? date('Y-m-d'));
        $start    = trim((string) ($meeting['start_time'] ?? '09:00:00')) ?: '09:00:00';
        $end      = trim((string) ($meeting['end_time'] ?? '')) ?: $start;
        $openMin  = (int) ($meeting['open_before_minutes'] ?? 30);
        $closeMin = (int) ($meeting['close_after_minutes'] ?? 30);
        $openAt   = date('H:i:s', strtotime($date . ' ' . $start) - $openMin * 60);
        $closeAt  = date('H:i:s', strtotime($date . ' ' . $end) + $closeMin * 60);
        if ($closeAt <= $openAt) {
            $closeAt = date('H:i:s', strtotime($date . ' ' . $start) + 3600);
        }

        $model = new AttendanceScheduleModel();
        $model->insert([
            'name'            => 'Rapat: ' . trim((string) ($meeting['title'] ?? 'Rapat')) . ' (' . $date . ')',
            'kind'            => 'rapat',
            'schedule_mode'   => 'once',
            'event_date'      => $date,
            'days_of_week'    => null,
            'open_time'       => $openAt,
            'close_time'      => $closeAt,
            'checkin_from'    => null,
            'checkin_until'   => null,
            'checkout_from'   => null,
            'checkout_until'  => null,
            'expected_start'  => substr($start, 0, 8),
            'expected_end'    => substr($end, 0, 8),
            'late_after'      => 0,
            'location_name'   => $this->nullIfEmpty($meeting['location_name'] ?? null),
            'latitude'        => isset($meeting['latitude']) && $meeting['latitude'] !== null && $meeting['latitude'] !== '' ? (float) $meeting['latitude'] : null,
            'longitude'       => isset($meeting['longitude']) && $meeting['longitude'] !== null && $meeting['longitude'] !== '' ? (float) $meeting['longitude'] : null,
            'radius_m'        => max(10, min(5000, (int) ($meeting['radius_m'] ?? 100))),
            'method'          => in_array((string) ($meeting['attendance_method'] ?? 'geo'), ['qr', 'geo', 'both'], true) ? (string) $meeting['attendance_method'] : 'geo',
            'qr_mode'         => ($meeting['attendance_qr_mode'] ?? 'static') === 'rotating' ? 'rotating' : 'static',
            'scope_type'      => 'employees',
            'scope_ids'       => json_encode($employeeIds),
            'pic_employee_id' => isset($meeting['created_by_employee_id']) && $meeting['created_by_employee_id'] !== null ? (int) $meeting['created_by_employee_id'] : null,
            'is_active'       => 1,
            'description'     => 'Sesi absensi khusus rapat #' . $meetingId . ' (dibuat otomatis saat undangan terbit).',
            'created_by'      => session()->get('user_id') ? (int) session()->get('user_id') : null,
        ]);

        return (int) $model->getInsertID();
    }

    /**
     * Sesi absensi rapat ini (lazy via AttendanceService bila jadwal
     * ada dan tanggalnya hari ini-sesuai; untuk tanggal lain dibaca
     * langsung dari tabel sesi).
     *
     * @param array<string,mixed> $meeting
     */
    private function meetingSession(array $meeting): ?array
    {
        if (empty($meeting['attendance_schedule_id'])) {
            return null;
        }
        $scheduleId = (int) $meeting['attendance_schedule_id'];
        $date       = (string) ($meeting['meeting_date'] ?? '');
        if ($date === '') {
            return null;
        }

        $schedule = (new AttendanceScheduleModel())->find($scheduleId);
        if (! $schedule) {
            return null;
        }

        $session = (new AttendanceService())->ensureSession($schedule, $date);
        if ($session !== null) {
            return $session;
        }

        return (new AttendanceSessionModel())
            ->where('schedule_id', $scheduleId)
            ->where('session_date', $date)
            ->first();
    }

    /**
     * Baris kehadiran gabungan: pegawai dari sesi absensi, pihak luar
     * dari pencatatan manual PJ.
     *
     * @param list<array<string,mixed>> $participants
     *
     * @return list<array<string,mixed>>
     */
    private function attendanceRows(array $meeting, array $participants, ?array $session): array
    {
        $recordsByEmployee = [];
        if ($session !== null) {
            $records = (new AttendanceRecordModel())
                ->where('session_id', (int) $session['id'])
                ->findAll();
            foreach ($records as $r) {
                $recordsByEmployee[(int) $r['employee_id']] = $r;
            }
        }

        $methodLabels = ['qr' => 'QR', 'geo' => 'GPS', 'both' => 'QR+GPS', 'manual' => 'Manual'];
        $statusLabels = AttendanceRecordModel::statusLabels();
        $manualLabels = MeetingParticipantModel::attendanceLabels();

        $rows = [];
        foreach ($participants as $p) {
            $empId = isset($p['employee_id']) && $p['employee_id'] !== null ? (int) $p['employee_id'] : null;
            $record = $empId !== null ? ($recordsByEmployee[$empId] ?? null) : null;

            if ($record !== null && ! empty($record['checkin_at'])) {
                $label = $statusLabels[(string) ($record['status'] ?? 'present')] ?? (string) ($record['status'] ?? 'Hadir');
                $rows[] = [
                    'participant' => $p,
                    'present' => true,
                    'time' => substr((string) $record['checkin_at'], 11, 5),
                    'method' => $methodLabels[(string) ($record['checkin_method'] ?? '')] ?? (string) ($record['checkin_method'] ?? '—'),
                    'status' => $label,
                    'note' => (string) ($record['manual_note'] ?? ''),
                    'source' => 'attendance',
                ];
            } elseif ($empId !== null) {
                $rows[] = [
                    'participant' => $p,
                    'present' => false,
                    'time' => '—',
                    'method' => '—',
                    'status' => 'Belum Absen',
                    'note' => '',
                    'source' => 'attendance',
                ];
            } else {
                $st = (string) ($p['attendance_status'] ?? 'invited');
                $rows[] = [
                    'participant' => $p,
                    'present' => in_array($st, ['present', 'late'], true),
                    'time' => '—',
                    'method' => $st === 'invited' ? '—' : 'Manual PJ',
                    'status' => $manualLabels[$st] ?? $st,
                    'note' => (string) ($p['attendance_note'] ?? ''),
                    'source' => 'manual',
                ];
            }
        }

        return $rows;
    }

    /** Catat kehadiran manual pihak luar oleh PJ (wajib alasan). */
    public function recordParticipantAttendance(int $id)
    {
        helper(['url']);

        $meeting = $this->findMeeting($id);
        if (! $meeting) {
            throw PageNotFoundException::forPageNotFound('Rapat tidak ditemukan.');
        }
        if (! can('meeting.manage')) {
            return redirect()->to(site_url('panel/rapat/' . $id))->with('error', 'Hanya pengelola rapat yang dapat mencatat kehadiran manual.');
        }

        $participantId = (int) ($this->request->getPost('participant_id') ?? 0);
        $status        = trim((string) ($this->request->getPost('attendance_status') ?? ''));
        $note          = trim((string) ($this->request->getPost('attendance_note') ?? ''));

        $participant = $participantId > 0
            ? (new MeetingParticipantModel())->where('meeting_id', $id)->find($participantId)
            : null;

        if ($participant === null) {
            return redirect()->to(site_url('panel/rapat/' . $id))->with('error', 'Peserta tidak ditemukan pada rapat ini.');
        }
        if (! in_array($status, ['present', 'late', 'absent'], true)) {
            return redirect()->to(site_url('panel/rapat/' . $id))->with('error', 'Status kehadiran manual tidak valid. Pilih Hadir, Terlambat, atau Tidak Hadir.');
        }
        if ($status !== 'absent' && mb_strlen($note) < 5) {
            return redirect()->to(site_url('panel/rapat/' . $id))->with('error', 'Isi alasan pencatatan manual (minimal 5 karakter) untuk Hadir/Terlambat.');
        }

        (new MeetingParticipantModel())->update($participantId, [
            'attendance_status' => $status,
            'attendance_note' => $note !== '' ? $note : null,
            'attendance_recorded_by' => session()->get('user_id') ? (int) session()->get('user_id') : null,
            'attendance_recorded_at' => date('Y-m-d H:i:s'),
        ]);

        AuditLog::record('meeting.attendance.manual', 'meeting', $id, [
            'participant_id' => $participantId,
            'status' => $status,
        ]);

        return redirect()->to(site_url('panel/rapat/' . $id))
            ->with('success', 'Kehadiran peserta dicatat manual.');
    }

    // ------------------------------------------------------------------ notulen

    /**
     * Simpan/susun notulen draft (belum bernomor). Setelah issued,
     * ditolak. Item diganti penuh dari form.
     */
    public function storeMinutes(int $id)
    {
        helper(['url', 'form']);

        $meeting = $this->findMeeting($id);
        if (! $meeting) {
            throw PageNotFoundException::forPageNotFound('Rapat tidak ditemukan.');
        }
        if (! can('meeting.manage')) {
            return redirect()->to(site_url('panel/rapat/' . $id))->with('error', 'Hanya pengelola rapat yang dapat menyusun notulen.');
        }
        if ((string) ($meeting['status'] ?? '') === 'cancelled') {
            return redirect()->to(site_url('panel/rapat/' . $id))->with('error', 'Rapat yang dibatalkan tidak memiliki notulen.');
        }

        $existing = (new MeetingMinutesModel())->where('meeting_id', $id)->first();
        if ($existing !== null && (string) ($existing['status'] ?? '') === 'issued') {
            return redirect()->to(site_url('panel/rapat/' . $id))->with('error', 'Notulen yang sudah diterbitkan tidak dapat diubah. Nomor dan isinya terkunci.');
        }

        if (! $this->validate($this->minutesRules(), $this->minutesMessages())) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $signatory = $this->resolveSignatory(
            $this->request->getPost('signature_employee_id'),
            (string) ($meeting['chair_position'] ?? ''),
            $existing
        );
        if (($signatory['name'] ?? '') === '' && trim((string) ($existing['signature_name'] ?? '')) === '') {
            // Default penandatangan notulen = pimpinan rapat (snapshot rapat).
            $signatory = [
                'id' => isset($meeting['chair_employee_id']) ? (int) $meeting['chair_employee_id'] : null,
                'name' => (string) ($meeting['chair_name'] ?? ''),
                'nip' => isset($meeting['chair_nip']) && trim((string) $meeting['chair_nip']) !== '' ? (string) $meeting['chair_nip'] : null,
                'position' => (string) ($meeting['chair_position'] ?? ''),
            ];
        }

        $mode = trim((string) $this->request->getPost('number_mode')) === 'auto' ? 'auto' : 'manual';

        $db = Database::connect();
        try {
            $db->transStart();

            $payload = [
                'summary_text' => $this->nullIfEmpty($this->request->getPost('summary_text')),
                'notes_text' => $this->nullIfEmpty($this->request->getPost('notes_text')),
                'number_mode' => $mode,
                'signature_employee_id' => $signatory['id'],
                'signature_name' => $signatory['name'] !== '' ? $signatory['name'] : null,
                'signature_nip' => $signatory['nip'],
                'signature_position' => $signatory['position'] !== '' ? $signatory['position'] : null,
            ];

            $minutesModel = new MeetingMinutesModel();
            if ($existing === null) {
                $minutesModel->insert(array_merge(['meeting_id' => $id, 'status' => 'draft'], $payload));
                $minutesId = (int) $minutesModel->getInsertID();
            } else {
                $minutesId = (int) $existing['id'];
                $minutesModel->update($minutesId, $payload);
            }

            $db->table('meeting_minute_items')->where('minutes_id', $minutesId)->delete();
            $this->saveMinuteItemsFromPost($id, $minutesId, $this->request->getPost('items'));

            $db->transComplete();
            if ($db->transStatus() === false) {
                throw new \RuntimeException('transaksi gagal');
            }
        } catch (Throwable $e) {
            log_message('error', 'Meeting minutes store error: ' . $e->getMessage());

            return redirect()->back()->withInput()->with('error', 'Gagal menyimpan notulen.');
        }

        AuditLog::record($existing === null ? 'meeting.minutes.create' : 'meeting.minutes.update', 'meeting_minutes', $minutesId, [
            'meeting_id' => $id,
        ]);

        return redirect()->to(site_url('panel/rapat/' . $id . '#notulen'))
            ->with('success', 'Notulen draft berhasil disimpan. Terbitkan nomor dari halaman detail bila sudah final.');
    }

    /**
     * Terbitkan notulen: nomor manual atau otomatis, sekali untuk
     * draft; sesudah issued isi terkunci (tindak lanjut tetap dapat
     * diperbarui statusnya oleh PIC/PJ).
     */
    public function issueMinutes(int $id)
    {
        helper(['url', 'form']);

        if (! can('meeting.manage')) {
            return redirect()->to(site_url('panel/rapat/' . $id))->with('error', 'Hanya pengelola rapat yang dapat menerbitkan notulen.');
        }

        $meeting = $this->findMeeting($id);
        if (! $meeting) {
            throw PageNotFoundException::forPageNotFound('Rapat tidak ditemukan.');
        }

        $minutes = (new MeetingMinutesModel())->where('meeting_id', $id)->first();
        if ($minutes === null) {
            return redirect()->to(site_url('panel/rapat/' . $id))->with('error', 'Susun notulen draft terlebih dahulu sebelum menerbitkan.');
        }
        if ((string) ($minutes['status'] ?? '') === 'issued') {
            return redirect()->to(site_url('panel/rapat/' . $id . '#notulen'))
                ->with('error', 'Notulen ini sudah diterbitkan dengan nomor ' . (string) ($minutes['number_text'] ?? '') . '. Nomor dan isinya terkunci.');
        }

        $mode = trim((string) ($minutes['number_mode'] ?? 'manual'));
        $db   = Database::connect();

        try {
            $db->transStart();

            $fresh = $db->table('meeting_minutes')->where('id', (int) $minutes['id'])->get()->getRowArray();
            if (! $fresh || (string) ($fresh['status'] ?? '') === 'issued') {
                throw new \RuntimeException('Notulen ini sudah diterbitkan.');
            }

            $session    = session();
            $issuerName = trim((string) ($session->get('user_name') ?? ''));
            $issuerId   = $session->get('user_id') ? (int) $session->get('user_id') : null;
            $now        = date('Y-m-d H:i:s');

            $update = [
                'status' => 'issued',
                'issued_at' => $now,
                'issued_by_user_id' => $issuerId,
                'issued_by_name' => $issuerName !== '' ? $issuerName : null,
                'updated_at' => $now,
            ];

            if ($mode === 'auto') {
                $patternId = (int) ($this->request->getPost('number_pattern_id') ?? 0);
                if ($patternId <= 0) {
                    $db->transRollback();

                    return redirect()->to(site_url('panel/rapat/' . $id . '#notulen'))
                        ->with('error', 'Pilih pola penomoran terlebih dahulu untuk nomor otomatis.');
                }
                $pattern = $db->table('document_number_patterns')->where('id', $patternId)->get()->getRowArray();
                if (! $pattern || (int) ($pattern['is_active'] ?? 0) !== 1) {
                    $db->transRollback();

                    return redirect()->to(site_url('panel/rapat/' . $id . '#notulen'))
                        ->with('error', 'Pola penomoran tidak ditemukan atau tidak aktif.');
                }

                $segments = [];
                foreach (DocumentNumberService::segmentTokens((string) $pattern['template']) as $token) {
                    $v = trim((string) ($this->request->getPost('seg_' . $token) ?? ''));
                    if ($v !== '') {
                        $segments[$token] = $v;
                    }
                }

                $issued = (new DocumentNumberService())->issue(
                    $patternId,
                    (string) $meeting['meeting_date'],
                    $segments,
                    'meeting_minutes',
                    (int) $minutes['id']
                );

                $update += [
                    'number_text' => $issued['number_text'],
                    'number_pattern_id' => $patternId,
                    'number_year' => $issued['year'],
                    'number_sequence_no' => $issued['sequence_no'],
                    'number_issue_id' => $issued['issue_id'],
                    'segments_snapshot' => $issued['segments_snapshot'],
                ];
                $numberText = $issued['number_text'];
            } else {
                $manual = trim((string) ($this->request->getPost('manual_number') ?? ''));
                if ($manual === '') {
                    $db->transRollback();

                    return redirect()->to(site_url('panel/rapat/' . $id . '#notulen'))
                        ->with('error', 'Isi nomor notulen manual terlebih dahulu.');
                }
                if (mb_strlen($manual) > 500) {
                    $db->transRollback();

                    return redirect()->to(site_url('panel/rapat/' . $id . '#notulen'))
                        ->with('error', 'Nomor notulen maksimal 500 karakter.');
                }
                $dup = $db->table('meeting_minutes')->where('number_text', $manual)->where('id !=', (int) $minutes['id'])->countAllResults();
                if ($dup > 0) {
                    $db->transRollback();

                    return redirect()->to(site_url('panel/rapat/' . $id . '#notulen'))
                        ->with('error', 'Nomor notulen tersebut sudah digunakan notulen lain.');
                }

                $update += [
                    'number_text' => $manual,
                    'number_pattern_id' => null,
                    'number_year' => null,
                    'number_sequence_no' => null,
                    'number_issue_id' => null,
                    'segments_snapshot' => null,
                ];
                $numberText = $manual;
            }

            $db->table('meeting_minutes')->where('id', (int) $minutes['id'])->update($update);

            $db->transComplete();
            if ($db->transStatus() === false) {
                throw new \RuntimeException('Transaksi penerbitan notulen gagal.');
            }
        } catch (Throwable $e) {
            log_message('error', 'Meeting issue minutes error: ' . $e->getMessage());

            return redirect()->to(site_url('panel/rapat/' . $id . '#notulen'))
                ->with('error', 'Gagal menerbitkan notulen: ' . $e->getMessage());
        }

        AuditLog::record('meeting.minutes.issue', 'meeting_minutes', (int) $minutes['id'], [
            'meeting_id' => $id,
            'number_text' => $numberText,
            'mode' => $mode,
        ]);

        $this->notifyMeetingEvent(
            $id,
            'meeting.minutes_issued',
            'Notulen Rapat Terbit: ' . trim((string) ($meeting['title'] ?? 'Rapat')),
            'Notulen rapat "' . trim((string) ($meeting['title'] ?? '')) . '" telah terbit'
                . ($numberText !== '' ? ' dengan nomor ' . $numberText : '') . '. Silakan periksa tindak lanjut Anda.'
        );
        $this->notifyFollowUpPics($id);

        return redirect()->to(site_url('panel/rapat/' . $id . '#notulen'))
            ->with('success', 'Notulen berhasil diterbitkan: ' . $numberText . '. Nomor dan isi notulen terkunci.');
    }

    /** Perbarui status/catatan satu tindak lanjut (PIC atau pengelola). */
    public function updateFollowUp(int $id)
    {
        helper(['url']);

        $meeting = $this->findMeeting($id);
        if (! $meeting || ! $this->canViewMeeting($meeting)) {
            throw PageNotFoundException::forPageNotFound('Rapat tidak ditemukan.');
        }

        $itemId = (int) ($this->request->getPost('item_id') ?? 0);
        $minutes = (new MeetingMinutesModel())->where('meeting_id', $id)->first();
        $item = ($minutes !== null && $itemId > 0)
            ? (new MeetingMinuteItemModel())->where('minutes_id', (int) $minutes['id'])->find($itemId)
            : null;

        if ($item === null) {
            return redirect()->to(site_url('panel/rapat/' . $id . '#tindaklanjut'))->with('error', 'Item tindak lanjut tidak ditemukan.');
        }

        $empId = $this->currentEmployeeId();
        $isPic = $empId !== null && ! empty($item['pic_employee_id']) && (int) $item['pic_employee_id'] === $empId;
        if (! can('meeting.manage') && ! $isPic) {
            return redirect()->to(site_url('panel/rapat/' . $id . '#tindaklanjut'))
                ->with('error', 'Hanya PIC tindak lanjut atau pengelola rapat yang dapat memperbaruinya.');
        }

        $status = trim((string) $this->request->getPost('follow_up_status'));
        $note   = trim((string) ($this->request->getPost('follow_up_note') ?? ''));

        if (! in_array($status, ['open', 'done'], true)) {
            return redirect()->to(site_url('panel/rapat/' . $id . '#tindaklanjut'))->with('error', 'Status tindak lanjut tidak valid.');
        }
        if ($status === 'done' && mb_strlen($note) < 3) {
            return redirect()->to(site_url('panel/rapat/' . $id . '#tindaklanjut'))
                ->with('error', 'Isi catatan penyelesaian (minimal 3 karakter) saat menandai selesai.');
        }

        $session = session();
        (new MeetingMinuteItemModel())->update($itemId, [
            'follow_up_status' => $status,
            'follow_up_note' => $note !== '' ? $note : null,
            'completed_at' => $status === 'done' ? date('Y-m-d H:i:s') : null,
            'completed_by_name' => $status === 'done' ? (trim((string) ($session->get('user_name') ?? '')) ?: null) : null,
        ]);

        AuditLog::record('meeting.followup.update', 'meeting', $id, [
            'item_id' => $itemId,
            'status' => $status,
        ]);

        return redirect()->to(site_url('panel/rapat/' . $id . '#tindaklanjut'))
            ->with('success', 'Tindak lanjut berhasil diperbarui.');
    }

    // ------------------------------------------------------------------ lampiran

    public function storeAttachment(int $id)
    {
        helper(['url']);

        $meeting = $this->findMeeting($id);
        if (! $meeting) {
            throw PageNotFoundException::forPageNotFound('Rapat tidak ditemukan.');
        }
        if (! can('meeting.manage')) {
            return redirect()->to(site_url('panel/rapat/' . $id))->with('error', 'Hanya pengelola rapat yang dapat mengunggah lampiran.');
        }
        if ((string) ($meeting['status'] ?? '') === 'cancelled') {
            return redirect()->to(site_url('panel/rapat/' . $id))->with('error', 'Rapat yang dibatalkan tidak dapat ditambah lampirannya.');
        }

        $file = $this->request->getFile('attachment');
        if ($file === null || ! $file->isValid() || $file->hasMoved()) {
            return redirect()->to(site_url('panel/rapat/' . $id . '#lampiran'))->with('error', 'Berkas lampiran tidak valid atau belum dipilih.');
        }
        if ($file->getSizeByUnit('kb') > self::ATTACH_MAX_KB) {
            return redirect()->to(site_url('panel/rapat/' . $id . '#lampiran'))->with('error', 'Ukuran berkas lampiran melebihi 10 MB.');
        }
        $mime = (string) $file->getMimeType();
        if (! in_array($mime, self::ATTACH_MIMES, true)) {
            return redirect()->to(site_url('panel/rapat/' . $id . '#lampiran'))
                ->with('error', 'Format berkas tidak diizinkan. Gunakan PDF, Word, Excel, gambar, atau teks.');
        }

        $label = trim((string) ($this->request->getPost('label') ?? ''));
        $origName = (string) $file->getClientName();
        if ($label === '') {
            $label = $origName !== '' ? $origName : 'Lampiran rapat';
        }

        $creator = $this->creatorSnapshot();
        $targetDir = WRITEPATH . self::ATTACH_DIR . '/' . $id;
        if (! is_dir($targetDir)) {
            @mkdir($targetDir, 0755, true);
        }
        $newName = $file->getRandomName();

        try {
            $file->move($targetDir, $newName);
        } catch (Throwable $e) {
            log_message('error', 'Meeting attachment move error: ' . $e->getMessage());

            return redirect()->to(site_url('panel/rapat/' . $id . '#lampiran'))->with('error', 'Gagal menyimpan berkas lampiran.');
        }

        $model = new MeetingAttachmentModel();
        try {
            $model->insert([
                'meeting_id' => $id,
                'label' => $label,
                'file_name_asli' => $origName,
                'file_path' => self::ATTACH_DIR . '/' . $id . '/' . $newName,
                'mime_type' => $mime,
                'file_size_bytes' => (int) $file->getSize(),
                'uploaded_by_employee_id' => $creator['id'],
                'uploaded_by_name' => $creator['name'],
            ]);
            $attId = (int) $model->getInsertID();
        } catch (Throwable $e) {
            @unlink($targetDir . '/' . $newName);
            log_message('error', 'Meeting attachment insert error: ' . $e->getMessage());

            return redirect()->to(site_url('panel/rapat/' . $id . '#lampiran'))->with('error', 'Gagal mencatat lampiran.');
        }

        AuditLog::record('meeting.attachment.upload', 'meeting_attachment', $attId, [
            'meeting_id' => $id,
            'label' => $label,
        ]);

        return redirect()->to(site_url('panel/rapat/' . $id . '#lampiran'))
            ->with('success', 'Lampiran materi rapat berhasil diunggah.');
    }

    public function downloadAttachment(int $id, int $attachmentId)
    {
        $meeting = $this->findMeeting($id);
        if (! $meeting || ! $this->canViewMeeting($meeting)) {
            throw PageNotFoundException::forPageNotFound('Rapat tidak ditemukan.');
        }

        $attachment = (new MeetingAttachmentModel())
            ->where('meeting_id', $id)
            ->find($attachmentId);
        if (! $attachment) {
            throw PageNotFoundException::forPageNotFound('Lampiran tidak ditemukan.');
        }

        $full = $this->attachmentFullPath($attachment);
        if ($full === null) {
            throw PageNotFoundException::forPageNotFound('Berkas lampiran tidak tersedia.');
        }

        AuditLog::record('meeting.attachment.download', 'meeting_attachment', $attachmentId, [
            'meeting_id' => $id,
        ]);

        $mime = trim((string) ($attachment['mime_type'] ?? '')) !== ''
            ? (string) $attachment['mime_type']
            : (mime_content_type($full) ?: 'application/octet-stream');

        return $this->response
            ->setHeader('Content-Type', $mime)
            ->setHeader('Content-Disposition', 'attachment; filename="' . $this->safeFilename((string) ($attachment['file_name_asli'] ?? 'lampiran')) . '"')
            ->setHeader('Content-Length', (string) filesize($full))
            ->setHeader('Cache-Control', 'private, no-store')
            ->setBody(file_get_contents($full));
    }

    public function deleteAttachment(int $id, int $attachmentId)
    {
        helper(['url']);

        $meeting = $this->findMeeting($id);
        if (! $meeting) {
            throw PageNotFoundException::forPageNotFound('Rapat tidak ditemukan.');
        }
        if (! can('meeting.manage')) {
            return redirect()->to(site_url('panel/rapat/' . $id))->with('error', 'Hanya pengelola rapat yang dapat menghapus lampiran.');
        }

        $attachment = (new MeetingAttachmentModel())
            ->where('meeting_id', $id)
            ->find($attachmentId);
        if (! $attachment) {
            return redirect()->to(site_url('panel/rapat/' . $id . '#lampiran'))->with('error', 'Lampiran tidak ditemukan.');
        }

        $full = $this->attachmentFullPath($attachment);
        try {
            (new MeetingAttachmentModel())->delete($attachmentId);
            if ($full !== null) {
                @unlink($full);
            }
        } catch (Throwable $e) {
            log_message('error', 'Meeting attachment delete error: ' . $e->getMessage());

            return redirect()->to(site_url('panel/rapat/' . $id . '#lampiran'))->with('error', 'Gagal menghapus lampiran.');
        }

        AuditLog::record('meeting.attachment.delete', 'meeting_attachment', $attachmentId, [
            'meeting_id' => $id,
        ]);

        return redirect()->to(site_url('panel/rapat/' . $id . '#lampiran'))
            ->with('success', 'Lampiran berhasil dihapus.');
    }

    // ------------------------------------------------------------------ output

    public function invitationWord(int $id)
    {
        helper(['url']);

        $meeting = $this->findMeeting($id);
        if (! $meeting || ! $this->canViewMeeting($meeting)) {
            throw PageNotFoundException::forPageNotFound('Rapat tidak ditemukan.');
        }

        $participants = $this->participantsOf($id);
        $agendas      = $this->agendasOf($id);
        $docx = (new MeetingDocumentDocx())->buildInvitation($meeting, $participants, $agendas, $this->institutionData());
        $filename = 'Undangan-Rapat-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', trim((string) ($meeting['invitation_number_text'] ?? '')) ?: ('ID-' . $id)) . '.docx';

        AuditLog::record('meeting.invitation.word', 'meeting', $id, [
            'number_text' => (string) ($meeting['invitation_number_text'] ?? ''),
        ]);

        return $this->docxResponse($docx, $filename);
    }

    public function invitationPdf(int $id)
    {
        helper(['url']);

        $meeting = $this->findMeeting($id);
        if (! $meeting || ! $this->canViewMeeting($meeting)) {
            throw PageNotFoundException::forPageNotFound('Rapat tidak ditemukan.');
        }

        $participants = $this->participantsOf($id);
        $agendas      = $this->agendasOf($id);
        $result = (new MeetingDocumentPdf())->renderInvitation($meeting, $participants, $agendas, $this->institutionData());
        $filename = 'Undangan-Rapat-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', trim((string) ($meeting['invitation_number_text'] ?? '')) ?: ('ID-' . $id)) . '.pdf';

        AuditLog::record('meeting.invitation.pdf', 'meeting', $id, [
            'number_text' => (string) ($meeting['invitation_number_text'] ?? ''),
        ]);

        return $this->pdfResponse($result, $filename);
    }

    public function minutesWord(int $id)
    {
        helper(['url']);

        $meeting = $this->findMeeting($id);
        if (! $meeting || ! $this->canViewMeeting($meeting)) {
            throw PageNotFoundException::forPageNotFound('Rapat tidak ditemukan.');
        }

        $minutes = (new MeetingMinutesModel())->where('meeting_id', $id)->first();
        if ($minutes === null) {
            throw PageNotFoundException::forPageNotFound('Notulen belum disusun.');
        }

        $items = $this->minuteItemsWithAgenda((int) $minutes['id']);
        $participants = $this->participantsWithAttendance($meeting);
        $docx = (new MeetingDocumentDocx())->buildMinutes($meeting, $minutes, $items, $participants, $this->institutionData());
        $filename = 'Notulen-Rapat-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', trim((string) ($minutes['number_text'] ?? '')) ?: ('ID-' . $id)) . '.docx';

        AuditLog::record('meeting.minutes.word', 'meeting', $id, [
            'number_text' => (string) ($minutes['number_text'] ?? ''),
        ]);

        return $this->docxResponse($docx, $filename);
    }

    public function minutesPdf(int $id)
    {
        helper(['url']);

        $meeting = $this->findMeeting($id);
        if (! $meeting || ! $this->canViewMeeting($meeting)) {
            throw PageNotFoundException::forPageNotFound('Rapat tidak ditemukan.');
        }

        $minutes = (new MeetingMinutesModel())->where('meeting_id', $id)->first();
        if ($minutes === null) {
            throw PageNotFoundException::forPageNotFound('Notulen belum disusun.');
        }

        $items = $this->minuteItemsWithAgenda((int) $minutes['id']);
        $participants = $this->participantsWithAttendance($meeting);
        $result = (new MeetingDocumentPdf())->renderMinutes($meeting, $minutes, $items, $participants, $this->institutionData());
        $filename = 'Notulen-Rapat-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', trim((string) ($minutes['number_text'] ?? '')) ?: ('ID-' . $id)) . '.pdf';

        AuditLog::record('meeting.minutes.pdf', 'meeting', $id, [
            'number_text' => (string) ($minutes['number_text'] ?? ''),
        ]);

        return $this->pdfResponse($result, $filename);
    }

    public function attendancePdf(int $id)
    {
        helper(['url']);

        $meeting = $this->findMeeting($id);
        if (! $meeting || ! $this->canViewMeeting($meeting)) {
            throw PageNotFoundException::forPageNotFound('Rapat tidak ditemukan.');
        }

        $rows = $this->attendanceExportRows($meeting);
        $result = (new MeetingDocumentPdf())->renderAttendanceList($meeting, $rows, $this->institutionData());
        $filename = 'Daftar-Hadir-Rapat-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', trim((string) ($meeting['title'] ?? '')) ?: ('ID-' . $id)) . '.pdf';

        AuditLog::record('meeting.attendance.pdf', 'meeting', $id, []);

        return $this->pdfResponse($result, $filename);
    }

    public function attendanceWord(int $id)
    {
        helper(['url']);

        $meeting = $this->findMeeting($id);
        if (! $meeting || ! $this->canViewMeeting($meeting)) {
            throw PageNotFoundException::forPageNotFound('Rapat tidak ditemukan.');
        }

        $rows = $this->attendanceExportRows($meeting);
        $docx = (new MeetingDocumentDocx())->buildAttendanceList($meeting, $rows, $this->institutionData());
        $filename = 'Daftar-Hadir-Rapat-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', trim((string) ($meeting['title'] ?? '')) ?: ('ID-' . $id)) . '.docx';

        AuditLog::record('meeting.attendance.word', 'meeting', $id, []);

        return $this->docxResponse($docx, $filename);
    }

    public function attendanceCsv(int $id)
    {
        helper(['url']);

        $meeting = $this->findMeeting($id);
        if (! $meeting || ! $this->canViewMeeting($meeting)) {
            throw PageNotFoundException::forPageNotFound('Rapat tidak ditemukan.');
        }

        $rows = $this->attendanceExportRows($meeting);

        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['Nama', 'NIP', 'Peran', 'Jabatan', 'Waktu Hadir', 'Metode', 'Status', 'Catatan'], ';');
        foreach ($rows as $r) {
            $p = $r['participant'] ?? [];
            fputcsv($out, [
                (string) ($p['participant_name'] ?? ($r['name'] ?? '')),
                (string) ($p['participant_nip'] ?? ''),
                (string) ($p['role_text'] ?? ($r['role'] ?? '')),
                trim((string) ($p['participant_position_name'] ?? '')) . (trim((string) ($p['participant_work_unit_name'] ?? '')) !== '' ? ' — ' . trim((string) $p['participant_work_unit_name']) : ''),
                (string) ($r['time'] ?? ''),
                (string) ($r['method'] ?? ''),
                (string) ($r['status'] ?? ''),
                (string) ($r['note'] ?? ''),
            ], ';');
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        AuditLog::record('meeting.attendance.csv', 'meeting', $id, []);

        $filename = 'kehadiran-rapat-' . $id . '.csv';

        return $this->response
            ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setBody("\xEF\xBB\xBF" . (string) $csv);
    }

    public function followUpsCsv()
    {
        helper(['url']);

        $db = Database::connect();
        $builder = $db->table('meeting_minute_items i')
            ->select('i.*, m.title AS meeting_title, m.meeting_date, mm.number_text AS minutes_number')
            ->join('meeting_minutes mm', 'mm.id = i.minutes_id', 'inner')
            ->join('meetings m', 'm.id = mm.meeting_id', 'inner')
            ->orderBy('i.due_date', 'ASC')
            ->orderBy('m.meeting_date', 'DESC');

        if (! can('meeting.manage')) {
            $empId = $this->currentEmployeeId();
            $builder->where('i.pic_employee_id', (int) ($empId ?? 0));
        }

        $rows = $builder->get()->getResultArray();

        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['Rapat', 'Tanggal Rapat', 'Nomor Notulen', 'Keputusan', 'Tindak Lanjut', 'PIC', 'Tenggat', 'Status', 'Catatan'], ';');
        foreach ($rows as $r) {
            fputcsv($out, [
                (string) ($r['meeting_title'] ?? ''),
                (string) ($r['meeting_date'] ?? ''),
                (string) ($r['minutes_number'] ?? ''),
                (string) ($r['decision_text'] ?? ''),
                (string) ($r['follow_up_text'] ?? ''),
                (string) ($r['pic_name'] ?? ''),
                (string) ($r['due_date'] ?? ''),
                ($r['follow_up_status'] ?? 'open') === 'done' ? 'Selesai' : 'Belum',
                (string) ($r['follow_up_note'] ?? ''),
            ], ';');
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return $this->response
            ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="tindak-lanjut-rapat.csv"')
            ->setBody("\xEF\xBB\xBF" . (string) $csv);
    }

    // ------------------------------------------------------------------ helper

    private function findMeeting(int $id): ?array
    {
        return (new MeetingModel())->find($id);
    }

    private function currentEmployeeId(): ?int
    {
        $empId = session()->get('employee_id');

        return $empId ? (int) $empId : null;
    }

    private function canViewMeeting(array $meeting): bool
    {
        if (can('meeting.manage')) {
            return true;
        }
        $empId = $this->currentEmployeeId();
        if ($empId === null) {
            return false;
        }

        $clockId = isset($meeting['chair_employee_id']) && $meeting['chair_employee_id'] !== null ? (int) $meeting['chair_employee_id'] : null;
        $noteId  = isset($meeting['note_taker_employee_id']) && $meeting['note_taker_employee_id'] !== null ? (int) $meeting['note_taker_employee_id'] : null;
        if ($clockId === $empId || $noteId === $empId) {
            return true;
        }

        return Database::connect()->table('meeting_participants')
            ->where('meeting_id', (int) $meeting['id'])
            ->where('employee_id', $empId)
            ->countAllResults() > 0;
    }

    /** @return list<array<string,mixed>> */
    private function participantsOf(int $meetingId): array
    {
        return (new MeetingParticipantModel())
            ->where('meeting_id', $meetingId)
            ->orderBy('sequence_no', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();
    }

    /** @return list<array<string,mixed>> */
    private function agendasOf(int $meetingId): array
    {
        return (new MeetingAgendaModel())
            ->where('meeting_id', $meetingId)
            ->orderBy('sequence_no', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();
    }

    /**
     * Peserta dengan label kehadiran hasil gabungan (untuk output).
     *
     * @param array<string,mixed> $meeting
     *
     * @return list<array<string,mixed>>
     */
    private function participantsWithAttendance(array $meeting): array
    {
        $participants = $this->participantsOf((int) $meeting['id']);
        $session      = $this->meetingSession($meeting);
        $rows         = $this->attendanceRows($meeting, $participants, $session);

        $out = [];
        foreach ($rows as $idx => $r) {
            $p = $r['participant'];
            $p['_attendance_label'] = (string) ($r['status'] ?? 'Diundang');
            $p['_attendance_time']  = (string) ($r['time'] ?? '');
            $out[$idx] = $p;
        }

        return array_values($out);
    }

    /**
     * Baris ekspor daftar hadir (nama/peran/waktu/metode/status).
     *
     * @param array<string,mixed> $meeting
     *
     * @return list<array<string,mixed>>
     */
    private function attendanceExportRows(array $meeting): array
    {
        $participants = $this->participantsOf((int) $meeting['id']);
        $session      = $this->meetingSession($meeting);
        $rows         = $this->attendanceRows($meeting, $participants, $session);

        $out = [];
        foreach ($rows as $r) {
            $p = $r['participant'];
            $out[] = [
                'participant' => $p,
                'name'   => (string) ($p['participant_name'] ?? ''),
                'role'   => (string) ($p['role_text'] ?? 'Peserta'),
                'time'   => (string) ($r['time'] ?? '—'),
                'method' => (string) ($r['method'] ?? '—'),
                'status' => (string) ($r['status'] ?? '—'),
                'note'   => (string) ($r['note'] ?? ''),
                'present' => (bool) ($r['present'] ?? false),
            ];
        }

        return $out;
    }

    /**
     * Item notulen dengan judul agenda terkait.
     *
     * @return list<array<string,mixed>>
     */
    private function minuteItemsWithAgenda(int $minutesId): array
    {
        $items = (new MeetingMinuteItemModel())
            ->where('minutes_id', $minutesId)
            ->orderBy('sequence_no', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();

        $agendaTitles = [];
        foreach ((new MeetingAgendaModel())->orderBy('id', 'ASC')->findAll() as $a) {
            $agendaTitles[(int) $a['id']] = (string) ($a['title'] ?? '');
        }

        foreach ($items as &$it) {
            $due = MeetingMinuteItemModel::dueState(isset($it['due_date']) ? (string) $it['due_date'] : null);
            $it['due_state'] = $due;
            $it['agenda_title'] = isset($it['agenda_id']) && $it['agenda_id'] !== null
                ? ($agendaTitles[(int) $it['agenda_id']] ?? '')
                : '';
        }
        unset($it);

        return $items;
    }

    /** @return array{0:array<int,list<string>>,1:array<int,list<array<string,mixed>>>} */
    private function segmentDataByPattern(array $patterns): array
    {
        $segTokensByPattern = [];
        $segmentsByPattern  = [];
        foreach ($patterns as $p) {
            $tokens = DocumentNumberService::segmentTokens((string) $p['template']);
            $segTokensByPattern[(int) $p['id']] = $tokens;
            if ($tokens !== []) {
                $segmentsByPattern[(int) $p['id']] = Database::connect()
                    ->table('document_number_segments')
                    ->where('pattern_id', (int) $p['id'])
                    ->where('is_active', 1)
                    ->orderBy('segment_code', 'ASC')
                    ->orderBy('value_code', 'ASC')
                    ->get()->getResultArray();
            }
        }

        return [$segTokensByPattern, $segmentsByPattern];
    }

    private function patternOptions(): array
    {
        return Database::connect()->table('document_number_patterns')
            ->where('is_active', 1)
            ->orderBy('name', 'ASC')
            ->get()->getResultArray();
    }

    private function activeEmployees(): array
    {
        return Database::connect()->table('employees e')
            ->select('e.id, e.nip, e.full_name, e.front_title, e.back_title, e.rank_grade, p.name AS position_name, wu.name AS work_unit_name')
            ->join('positions p', 'p.id = e.position_id', 'left')
            ->join('work_units wu', 'wu.id = p.work_unit_id', 'left')
            ->where('e.is_active', 1)
            ->orderBy('e.full_name', 'ASC')
            ->get()
            ->getResultArray();
    }

    private function findActiveEmployee(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        return Database::connect()->table('employees e')
            ->select('e.id, e.nip, e.full_name, e.front_title, e.back_title, e.rank_grade, p.name AS position_name, wu.name AS work_unit_name')
            ->join('positions p', 'p.id = e.position_id', 'left')
            ->join('work_units wu', 'wu.id = p.work_unit_id', 'left')
            ->where('e.id', $id)
            ->where('e.is_active', 1)
            ->get()
            ->getRowArray();
    }

    /**
     * Snapshot satu pegawai (nama/NIP/jabatan). Kosong/null bila tidak ditemukan.
     *
     * @return array{id:int|null,name:string,nip:?string,position:string,rank:?string,unit:string}
     */
    private function employeeSnapshot(mixed $chosenId): array
    {
        $chosenId = is_numeric($chosenId) ? (int) $chosenId : 0;
        if ($chosenId <= 0) {
            return ['id' => null, 'name' => '', 'nip' => null, 'position' => '', 'rank' => null, 'unit' => ''];
        }

        $emp = $this->findActiveEmployee($chosenId);
        if (! $emp) {
            return ['id' => null, 'name' => '', 'nip' => null, 'position' => '', 'rank' => null, 'unit' => ''];
        }

        return [
            'id' => (int) $emp['id'],
            'name' => (new EmployeeModel())->formatDisplayName($emp),
            'nip' => trim((string) ($emp['nip'] ?? '')) !== '' ? (string) $emp['nip'] : null,
            'position' => trim((string) ($emp['position_name'] ?? '')),
            'rank' => trim((string) ($emp['rank_grade'] ?? '')) !== '' ? (string) $emp['rank_grade'] : null,
            'unit' => trim((string) ($emp['work_unit_name'] ?? '')),
        ];
    }

    /**
     * Penandatangan dipilih manual; kosong pada edit = snapshot lama.
     *
     * @return array{id:int|null,name:string,nip:?string,position:string}
     */
    private function resolveSignatory(mixed $chosenId, string $fallbackPosition = '', ?array $existing = null): array
    {
        $chosenId = is_numeric($chosenId) ? (int) $chosenId : 0;
        if ($chosenId <= 0) {
            if ($existing !== null && ! empty($existing['signature_employee_id'])) {
                return [
                    'id' => (int) $existing['signature_employee_id'],
                    'name' => (string) ($existing['signature_name'] ?? ''),
                    'nip' => $existing['signature_nip'] ?? null,
                    'position' => (string) ($existing['signature_position'] ?? ''),
                ];
            }
            $pos = trim($fallbackPosition);

            return ['id' => null, 'name' => '', 'nip' => null, 'position' => $pos !== '' ? $pos : ''];
        }

        $snap = $this->employeeSnapshot($chosenId);
        if ($snap['id'] === null) {
            return ['id' => null, 'name' => '', 'nip' => null, 'position' => ''];
        }

        $pos = trim((string) $snap['position']);
        if ($pos === '') {
            $pos = trim($fallbackPosition);
        }

        return [
            'id' => $snap['id'],
            'name' => $snap['name'],
            'nip' => $snap['nip'],
            'position' => $pos !== '' ? $pos : 'Pejabat yang Berwenang',
        ];
    }

    /** @return array{id:int|null,name:?string} */
    private function creatorSnapshot(): array
    {
        $session = null;
        try {
            $session = session();
        } catch (Throwable) {
            $session = null;
        }
        if ($session === null) {
            return ['id' => null, 'name' => null];
        }

        $empId = $session->get('employee_id');
        $name  = trim((string) ($session->get('user_name') ?? ''));

        return [
            'id' => $empId ? (int) $empId : null,
            'name' => $name !== '' ? $name : null,
        ];
    }

    private function institutionData(): array
    {
        return [
            'name'            => institution('institution_name', app_name()),
            'parent_n1'       => institution('parent_unit_n1_name'),
            'parent_n2'       => institution('parent_unit_n2_name'),
            'address'         => institution('address'),
            'city'            => institution('city'),
            'logo_path'       => institution('logo_path'),
            'letterhead_mode' => institution('letterhead_mode', 'text'),
            'letterhead_path' => institution('letterhead_path'),
        ];
    }

    // ------------------------------------------------------------------ simpan baris form

    /**
     * @param array<int,array<string,mixed>>|mixed $raw baris participants[] dari form
     */
    private function saveParticipantsFromPost(int $meetingId, mixed $raw): void
    {
        if (! is_array($raw)) {
            return;
        }

        $seq = 1;
        foreach ($raw as $row) {
            if (! is_array($row)) {
                continue;
            }
            $role     = trim((string) ($row['role_text'] ?? '')) ?: 'Peserta';
            $empId    = isset($row['employee_id']) && is_numeric($row['employee_id']) ? (int) $row['employee_id'] : 0;
            $freeName = trim((string) ($row['participant_name'] ?? ''));

            if ($empId > 0) {
                $snap = $this->employeeSnapshot($empId);
                if ($snap['id'] === null) {
                    continue;
                }
                (new MeetingParticipantModel())->insert([
                    'meeting_id' => $meetingId,
                    'employee_id' => $snap['id'],
                    'sequence_no' => $seq,
                    'role_text' => $role,
                    'participant_name' => $snap['name'],
                    'participant_nip' => $snap['nip'],
                    'participant_rank_grade' => $snap['rank'],
                    'participant_position_name' => $snap['position'] !== '' ? $snap['position'] : null,
                    'participant_work_unit_name' => $snap['unit'] !== '' ? $snap['unit'] : null,
                    'attendance_status' => 'invited',
                ]);
            } elseif ($freeName !== '') {
                (new MeetingParticipantModel())->insert([
                    'meeting_id' => $meetingId,
                    'employee_id' => null,
                    'sequence_no' => $seq,
                    'role_text' => $role,
                    'participant_name' => $freeName,
                    'participant_nip' => null,
                    'participant_rank_grade' => null,
                    'participant_position_name' => null,
                    'participant_work_unit_name' => null,
                    'attendance_status' => 'invited',
                ]);
            } else {
                continue;
            }
            $seq++;
        }
    }

    /**
     * @param array<int,array<string,mixed>>|mixed $raw baris agendas[] dari form
     */
    private function saveAgendasFromPost(int $meetingId, mixed $raw): void
    {
        if (! is_array($raw)) {
            return;
        }

        $seq = 1;
        foreach ($raw as $row) {
            if (! is_array($row)) {
                continue;
            }
            $title = trim((string) ($row['title'] ?? ''));
            if ($title === '') {
                continue;
            }

            $presenter = $this->employeeSnapshot($row['presenter_employee_id'] ?? 0);
            $freePresenter = trim((string) ($row['presenter_name'] ?? ''));
            if ($presenter['id'] === null && $freePresenter !== '') {
                $presenter = [
                    'id' => null,
                    'name' => $freePresenter,
                    'nip' => null,
                    'position' => trim((string) ($row['presenter_position'] ?? '')),
                    'rank' => null,
                    'unit' => '',
                ];
            }

            $duration = isset($row['duration_minutes']) && is_numeric($row['duration_minutes']) && (int) $row['duration_minutes'] > 0
                ? (int) $row['duration_minutes']
                : null;

            (new MeetingAgendaModel())->insert([
                'meeting_id' => $meetingId,
                'sequence_no' => $seq,
                'title' => $title,
                'description' => $this->nullIfEmpty($row['description'] ?? null),
                'duration_minutes' => $duration,
                'presenter_employee_id' => $presenter['id'],
                'presenter_name' => $presenter['name'] !== '' ? $presenter['name'] : null,
                'presenter_nip' => $presenter['nip'],
                'presenter_position' => $presenter['position'] !== '' ? $presenter['position'] : null,
            ]);
            $seq++;
        }
    }

    /**
     * @param array<int,array<string,mixed>>|mixed $raw baris items[] dari form
     */
    private function saveMinuteItemsFromPost(int $meetingId, int $minutesId, mixed $raw): void
    {
        if (! is_array($raw)) {
            return;
        }

        $agendaIds = [];
        foreach ($this->agendasOf($meetingId) as $a) {
            $agendaIds[(int) $a['id']] = true;
        }

        $seq = 1;
        foreach ($raw as $row) {
            if (! is_array($row)) {
                continue;
            }
            $decision  = trim((string) ($row['decision_text'] ?? ''));
            $followUp  = trim((string) ($row['follow_up_text'] ?? ''));
            $discussion = trim((string) ($row['discussion_text'] ?? ''));
            if ($decision === '' && $followUp === '' && $discussion === '') {
                continue;
            }

            $agendaId = isset($row['agenda_id']) && is_numeric($row['agenda_id']) ? (int) $row['agenda_id'] : 0;
            if ($agendaId <= 0 || ! isset($agendaIds[$agendaId])) {
                $agendaId = null;
            }

            $pic = $this->employeeSnapshot($row['pic_employee_id'] ?? 0);
            $due = trim((string) ($row['due_date'] ?? ''));
            if ($due !== '' && strtotime($due) === false) {
                $due = '';
            }

            (new MeetingMinuteItemModel())->insert([
                'minutes_id' => $minutesId,
                'agenda_id' => $agendaId,
                'sequence_no' => $seq,
                'discussion_text' => $discussion !== '' ? $discussion : null,
                'decision_text' => $decision !== '' ? $decision : null,
                'follow_up_text' => $followUp !== '' ? $followUp : null,
                'pic_employee_id' => $pic['id'],
                'pic_name' => $pic['name'] !== '' ? $pic['name'] : null,
                'pic_nip' => $pic['nip'],
                'pic_position' => $pic['position'] !== '' ? $pic['position'] : null,
                'due_date' => $due !== '' ? $due : null,
                'follow_up_status' => 'open',
            ]);
            $seq++;
        }
    }

    // ------------------------------------------------------------------ lampiran path

    /**
     * @param array<string,mixed> $attachment
     */
    private function attachmentFullPath(array $attachment): ?string
    {
        $rel = trim((string) ($attachment['file_path'] ?? ''));
        if ($rel === '' || str_contains($rel, '..') || str_starts_with($rel, '/')) {
            return null;
        }
        if (! str_starts_with($rel, self::ATTACH_DIR . '/')) {
            return null;
        }
        $base = realpath(WRITEPATH . self::ATTACH_DIR);
        $real = realpath(WRITEPATH . $rel);
        if ($base === false || $real === false || ! str_starts_with($real, $base . DIRECTORY_SEPARATOR)) {
            return null;
        }

        return $real;
    }

    private function deleteMeetingAttachmentFiles(int $meetingId): void
    {
        $dir = realpath(WRITEPATH . self::ATTACH_DIR . '/' . $meetingId);
        if ($dir === false || ! is_dir($dir)) {
            return;
        }
        $base = realpath(WRITEPATH . self::ATTACH_DIR);
        if ($base === false || ! str_starts_with($dir, $base . DIRECTORY_SEPARATOR)) {
            return;
        }
        foreach (glob($dir . '/*') ?: [] as $f) {
            if (is_file($f)) {
                @unlink($f);
            }
        }
        @rmdir($dir);
    }

    private function safeFilename(string $name): string
    {
        $base = basename(str_replace('\\', '/', $name));

        return preg_replace('/[^A-Za-z0-9._-]+/', '-', $base) ?: 'lampiran';
    }

    // ------------------------------------------------------------------ notifikasi

    private function notifyMeetingEvent(int $meetingId, string $type, string $title, string $body): void
    {
        try {
            $employeeIds = Database::connect()->table('meeting_participants')
                ->select('employee_id')
                ->where('meeting_id', $meetingId)
                ->where('employee_id IS NOT NULL')
                ->get()
                ->getResultArray();
            $ids = array_values(array_filter(array_map(static fn (array $r): int => (int) $r['employee_id'], $employeeIds)));
            if ($ids === []) {
                return;
            }

            $actorId = session()->get('user_id') ? (int) session()->get('user_id') : null;
            Notifier::notifyEmployees(
                $ids,
                $type,
                $title,
                $body,
                Notifier::relativePath(site_url('panel/rapat/' . $meetingId)),
                $actorId,
                ['meeting_id' => $meetingId]
            );
        } catch (Throwable $e) {
            log_message('warning', 'Notifikasi rapat gagal: ' . $e->getMessage());
        }
    }

    private function notifyFollowUpPics(int $meetingId): void
    {
        try {
            $minutes = (new MeetingMinutesModel())->where('meeting_id', $meetingId)->first();
            if ($minutes === null) {
                return;
            }
            $items = (new MeetingMinuteItemModel())
                ->where('minutes_id', (int) $minutes['id'])
                ->where('follow_up_status', 'open')
                ->where('pic_employee_id IS NOT NULL')
                ->findAll();
            $meeting = $this->findMeeting($meetingId);
            foreach ($items as $it) {
                $dueTxt = trim((string) ($it['due_date'] ?? '')) !== ''
                    ? ' Tenggat: ' . trim((string) $it['due_date']) . '.'
                    : '';
                $actorId = session()->get('user_id') ? (int) session()->get('user_id') : null;
                Notifier::notifyEmployees(
                    [(int) $it['pic_employee_id']],
                    'meeting.follow_up',
                    'Tindak Lanjut Rapat: ' . trim((string) ($meeting['title'] ?? 'Rapat')),
                    'Anda menjadi PIC tindak lanjut rapat "' . trim((string) ($meeting['title'] ?? '')) . '": '
                        . trim((string) ($it['follow_up_text'] ?? '')) . $dueTxt,
                    Notifier::relativePath(site_url('panel/rapat/' . $meetingId . '#tindaklanjut')),
                    $actorId,
                    ['meeting_id' => $meetingId, 'item_id' => (int) $it['id']]
                );
            }
        } catch (Throwable $e) {
            log_message('warning', 'Notifikasi PIC tindak lanjut gagal: ' . $e->getMessage());
        }
    }

    // ------------------------------------------------------------------ validasi & payload

    private function timeOrderInvalid(mixed $start, mixed $end): string
    {
        $start = trim((string) ($start ?? ''));
        $end   = trim((string) ($end ?? ''));
        if ($start !== '' && $end !== '' && $end <= $start) {
            return 'Jam selesai rapat harus setelah jam mulai.';
        }

        return '';
    }

    /** @return array<string,string> */
    private function meetingRules(): array
    {
        return [
            'title' => 'required|min_length[3]|max_length[255]',
            'meeting_date' => 'required|valid_date[Y-m-d]',
            'start_time' => 'required|regex_match[/^\d{2}:\d{2}(:\d{2})?$/]',
            'end_time' => 'permit_empty|regex_match[/^\d{2}:\d{2}(:\d{2})?$/]',
            'place_name' => 'permit_empty|max_length[255]',
            'agenda_text' => 'permit_empty|max_length[10000]',
            'location_name' => 'permit_empty|max_length[200]',
            'latitude' => 'permit_empty|decimal',
            'longitude' => 'permit_empty|decimal',
            'radius_m' => 'permit_empty|integer',
            'attendance_method' => 'required|in_list[qr,geo,both]',
            'attendance_qr_mode' => 'required|in_list[static,rotating]',
            'open_before_minutes' => 'permit_empty|is_natural',
            'close_after_minutes' => 'permit_empty|is_natural',
            'invitation_number_mode' => 'required|in_list[manual,auto]',
            'chair_employee_id' => 'permit_empty|is_natural_no_zero',
            'chair_name' => 'permit_empty|max_length[255]',
            'note_taker_employee_id' => 'permit_empty|is_natural_no_zero',
            'note_taker_name' => 'permit_empty|max_length[255]',
            'signature_employee_id' => 'permit_empty|is_natural_no_zero',
            'notes' => 'permit_empty|max_length[5000]',
        ];
    }

    /** @return array<string,array<string,string>> */
    private function meetingMessages(): array
    {
        return [
            'title' => ['required' => 'Judul/perihal rapat wajib diisi.', 'min_length' => 'Judul rapat minimal 3 karakter.'],
            'meeting_date' => ['required' => 'Tanggal rapat wajib diisi.', 'valid_date' => 'Tanggal rapat tidak valid.'],
            'start_time' => ['required' => 'Jam mulai rapat wajib diisi.', 'valid_date' => 'Jam mulai tidak valid.'],
            'attendance_method' => ['in_list' => 'Metode absensi tidak valid.'],
            'invitation_number_mode' => ['in_list' => 'Cara penomoran undangan tidak valid.'],
        ];
    }

    /**
     * @param array<string,mixed>|null $existing baris rapat lama (edit: pertahankan snapshot kosong)
     *
     * @return array<string,mixed>
     */
    private function meetingPayload(?array $existing = null): array
    {
        $office = function_exists('institution_location')
            ? institution_location()
            : ['latitude' => null, 'longitude' => null, 'location_name' => ''];

        $lat = trim((string) $this->request->getPost('latitude'));
        $lng = trim((string) $this->request->getPost('longitude'));
        if ($existing === null && $lat === '' && $lng === '' && $office['latitude'] !== null && $office['longitude'] !== null) {
            $lat = (string) $office['latitude'];
            $lng = (string) $office['longitude'];
        }
        $locationName = trim((string) $this->request->getPost('location_name'));
        if ($existing === null && $locationName === '' && ($office['location_name'] ?? '') !== '') {
            $locationName = (string) $office['location_name'];
        }

        $chairSnap = $this->personSnapshot(
            $this->request->getPost('chair_employee_id'),
            trim((string) $this->request->getPost('chair_name')),
            $existing,
            'chair'
        );
        $noteSnap = $this->personSnapshot(
            $this->request->getPost('note_taker_employee_id'),
            trim((string) $this->request->getPost('note_taker_name')),
            $existing,
            'note_taker'
        );
        $signatory = $this->resolveSignatory(
            $this->request->getPost('signature_employee_id'),
            '',
            $existing
        );
        $creator = $existing === null ? $this->creatorSnapshot() : [
            'id' => isset($existing['created_by_employee_id']) && $existing['created_by_employee_id'] !== null ? (int) $existing['created_by_employee_id'] : null,
            'name' => isset($existing['created_by_name']) ? (string) $existing['created_by_name'] : null,
        ];

        $radius = (int) ($this->request->getPost('radius_m') ?: 100);
        $radius = max(10, min(5000, $radius));

        $payload = [
            'title' => trim((string) $this->request->getPost('title')),
            'agenda_text' => $this->nullIfEmpty($this->request->getPost('agenda_text')),
            'meeting_date' => trim((string) $this->request->getPost('meeting_date')),
            'start_time' => trim((string) $this->request->getPost('start_time')),
            'end_time' => $this->nullIfEmpty($this->request->getPost('end_time')),
            'place_name' => $this->nullIfEmpty($this->request->getPost('place_name')),
            'location_name' => $locationName !== '' ? $locationName : null,
            'latitude' => $lat === '' ? null : (float) $lat,
            'longitude' => $lng === '' ? null : (float) $lng,
            'radius_m' => $radius,
            'attendance_method' => trim((string) $this->request->getPost('attendance_method')) ?: 'geo',
            'attendance_qr_mode' => trim((string) $this->request->getPost('attendance_qr_mode')) ?: 'static',
            'open_before_minutes' => (int) ($this->request->getPost('open_before_minutes') ?? 30),
            'close_after_minutes' => (int) ($this->request->getPost('close_after_minutes') ?? 30),
            'invitation_number_mode' => trim((string) $this->request->getPost('invitation_number_mode')) === 'auto' ? 'auto' : 'manual',
            'chair_employee_id' => $chairSnap['id'],
            'chair_name' => $chairSnap['name'] !== '' ? $chairSnap['name'] : null,
            'chair_nip' => $chairSnap['nip'],
            'chair_position' => $chairSnap['position'] !== '' ? $chairSnap['position'] : null,
            'note_taker_employee_id' => $noteSnap['id'],
            'note_taker_name' => $noteSnap['name'] !== '' ? $noteSnap['name'] : null,
            'note_taker_nip' => $noteSnap['nip'],
            'note_taker_position' => $noteSnap['position'] !== '' ? $noteSnap['position'] : null,
            'signature_employee_id' => $signatory['id'],
            'signature_name' => $signatory['name'] !== '' ? $signatory['name'] : null,
            'signature_nip' => $signatory['nip'],
            'signature_position' => $signatory['position'] !== '' ? $signatory['position'] : null,
            'notes' => $this->nullIfEmpty($this->request->getPost('notes')),
        ];

        if ($existing === null) {
            $payload['status'] = 'draft';
            $payload['created_by_employee_id'] = $creator['id'];
            $payload['created_by_name'] = $creator['name'];
        }

        return $payload;
    }

    /**
     * Snapshot pimpinan/notulis: pegawai terpilih menang; bila kosong
     * dan ada nama bebas dipakai; pada edit tanpa keduanya snapshot
     * lama dipertahankan.
     *
     * @param array<string,mixed>|null $existing
     *
     * @return array{id:int|null,name:string,nip:?string,position:string}
     */
    private function personSnapshot(mixed $chosenId, string $freeName, ?array $existing, string $prefix): array
    {
        $chosenId = is_numeric($chosenId) ? (int) $chosenId : 0;
        if ($chosenId > 0) {
            $snap = $this->employeeSnapshot($chosenId);
            if ($snap['id'] !== null) {
                return [
                    'id' => $snap['id'],
                    'name' => $snap['name'],
                    'nip' => $snap['nip'],
                    'position' => $snap['position'],
                ];
            }
        }

        if ($freeName !== '') {
            return ['id' => null, 'name' => $freeName, 'nip' => null, 'position' => ''];
        }

        if ($existing !== null) {
            $oldId = $existing[$prefix . '_employee_id'] ?? null;
            $oldName = trim((string) ($existing[$prefix . '_name'] ?? ''));
            if ($oldId !== null || $oldName !== '') {
                return [
                    'id' => $oldId !== null ? (int) $oldId : null,
                    'name' => $oldName,
                    'nip' => isset($existing[$prefix . '_nip']) && trim((string) $existing[$prefix . '_nip']) !== '' ? (string) $existing[$prefix . '_nip'] : null,
                    'position' => trim((string) ($existing[$prefix . '_position'] ?? '')),
                ];
            }
        }

        return ['id' => null, 'name' => '', 'nip' => null, 'position' => ''];
    }

    /** @return array<string,string> */
    private function minutesRules(): array
    {
        return [
            'summary_text' => 'permit_empty|max_length[20000]',
            'notes_text' => 'permit_empty|max_length[10000]',
            'number_mode' => 'required|in_list[manual,auto]',
            'signature_employee_id' => 'permit_empty|is_natural_no_zero',
        ];
    }

    /** @return array<string,array<string,string>> */
    private function minutesMessages(): array
    {
        return [
            'number_mode' => ['in_list' => 'Cara penomoran notulen tidak valid.'],
            'signature_employee_id' => ['is_natural_no_zero' => 'Penandatangan notulen tidak valid.'],
        ];
    }

    private function nullIfEmpty(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));

        return $value !== '' ? $value : null;
    }

    private function docxResponse(string $docx, string $filename)
    {
        return $this->response
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setHeader('Content-Length', (string) strlen($docx))
            ->setHeader('Cache-Control', 'private, no-store')
            ->setBody($docx);
    }

    /**
     * @param array{output:string,isPdf:bool,fallback:bool} $result hasil DompdfRenderer
     */
    private function pdfResponse(array $result, string $filename)
    {
        if (! $result['isPdf']) {
            // Dompdf tidak tersedia di hosting: halaman cetak browser.
            return $this->response
                ->setHeader('Content-Type', 'text/html; charset=UTF-8')
                ->setHeader('Content-Length', (string) strlen($result['output']))
                ->setHeader('Cache-Control', 'private, no-store')
                ->setBody($result['output']);
        }

        return $this->response
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'inline; filename="' . $filename . '"')
            ->setHeader('Content-Length', (string) strlen($result['output']))
            ->setHeader('Cache-Control', 'private, no-store')
            ->setBody($result['output']);
    }
}

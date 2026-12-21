<?php

namespace App\Controllers;

use App\Libraries\AttendanceService;
use App\Libraries\CalendarEventService;
use App\Libraries\VersionCheck;
use App\Models\AnnualLeaveBalanceModel;
use App\Models\HelpdeskTicketModel;
use App\Models\TikItemModel;
use CodeIgniter\Controller;
use Config\Database;
use Throwable;

class Dashboard extends Controller
{
    public function index()
    {
        helper(['url']);

        $db          = Database::connect();
        $session     = session();
        $employeeId  = $session->get('employee_id');
        // Tahun aktif satker (Pengaturan) — fallback tahun kalender.
        $currentYear = function_exists('active_year') ? active_year() : (int) date('Y');

        $balanceModel = new AnnualLeaveBalanceModel();
        $balanceRow   = null;
        $remainingDays = 0;

        if ($employeeId) {
            $balanceRow = $db->table('annual_leave_balances')
                ->where('employee_id', (int) $employeeId)
                ->where('leave_year', $currentYear)
                ->get()
                ->getRowArray();

            if ($balanceRow) {
                $remainingDays = $balanceModel->getAvailableDays($balanceRow);
            }
        }

        // Hitung antrean persetujuan sesuai peran/pejabat
        $pendingApprovalCount = 0;
        if (can('leave.approval.access')) {
            $builder = $db->table('leave_requests')
                ->whereIn('status', ['pending_supervisor', 'pending_hr', 'pending_approver']);

            if (! can('leave.verify') && $employeeId) {
                $ids = array_merge([(int) $employeeId], \App\Libraries\Delegations::activeActingFor((int) $employeeId));
                $builder->groupStart()
                    ->whereIn('snapshot_approver_employee_id', $ids)
                    ->orWhereIn('snapshot_supervisor_employee_id', $ids)
                    ->groupEnd();
            }

            $pendingApprovalCount = (int) $builder->countAllResults();
        }

        $activeEmployeesCount = (int) $db->table('employees')
            ->where('is_active', 1)
            ->countAllResults();

        $myRequestsQuery = $db->table('leave_requests lr')
            ->select('lr.id, lr.request_number, lr.start_date, lr.end_date, lr.working_days_count, lr.status, lr.snapshot_supervisor_name, lr.snapshot_approver_name, lt.name AS leave_type_name, e.full_name AS employee_name')
            ->join('leave_types lt', 'lt.id = lr.leave_type_id', 'left')
            ->join('employees e', 'e.id = lr.employee_id', 'left')
            ->orderBy('lr.id', 'DESC')
            ->limit(8);

        if (! can('leave.list.all') && $employeeId) {
            $myRequestsQuery->where('lr.employee_id', (int) $employeeId);
        }

        $recentRequests = $myRequestsQuery->get()->getResultArray();

        $checker     = new VersionCheck();
        $versionInfo = $checker->localVersion();

        // Info pembaruan untuk banner Dashboard. Dashboard TIDAK pernah
        // menunggu jaringan: ia hanya membaca cache
        // writable/cache/update_check.json. Bila cache basi dan pengguna
        // ini pemegang system.update, picu satu kali cek cepat (timeout
        // pendek) sebagai pemicu latar belakang; hasilnya dibaca lagi
        // dari cache. Gagal cek tidak pernah menggagalkan Dashboard.
        $updateInfo = [
            'has_update' => false,
            'remote'     => null,
            'changelog'  => [],
            'checked_at' => 0,
            'stale'      => true,
            'error'      => null,
        ];
        if (can('system.update')) {
            $cached = $checker->cachedUpdateInfo();
            if (($cached['stale'] ?? true)) {
                try {
                    $checker->check(true);
                } catch (Throwable $e) {
                    // Sengaja diam: cache lama tetap dipakai, error hanya
                    // tercatat di update_check.json (lihat VersionCheck).
                }
                $cached = $checker->cachedUpdateInfo();
            }
            $updateInfo = [
                'has_update' => (bool) ($cached['has_update'] ?? false),
                'remote'     => $cached['remote'] ?? null,
                'changelog'  => is_array($cached['changelog'] ?? null) ? $cached['changelog'] : [],
                'checked_at' => (int) ($cached['checked_at'] ?? 0),
                'stale'      => (bool) ($cached['stale'] ?? true),
                'error'      => $cached['error'] ?? null,
            ];
        }

        // Ringkasan Rapat (tanpa approval): rapat mendatang + tindak lanjut.
        // Pemegang meeting.manage melihat semua; pemegang meeting.view hanya
        // rapat yang mengundangnya (peserta / pimpinan / notulis).
        $meetingSummary = [
            'visible'      => false,
            'canManage'    => can('meeting.manage'),
            'upcoming'     => 0,
            'openFollowup' => 0,
            'myFollowup'   => 0,
            'overdue'      => 0,
            'upcomingList' => [],
            'followupList' => [],
        ];

        if ($meetingSummary['canManage'] || can('meeting.view') || can('attendance.checkin')) {
            $today = date('Y-m-d');

            $scopeMeetingIds = static function ($builder) use ($employeeId): void {
                if (! can('meeting.manage')) {
                    $emp = (int) ($employeeId ?? 0);
                    $builder->where(
                        'EXISTS (SELECT 1 FROM meeting_participants p WHERE p.meeting_id = meetings.id AND p.employee_id = ' . $emp . ')'
                            . ' OR meetings.chair_employee_id = ' . $emp
                            . ' OR meetings.note_taker_employee_id = ' . $emp
                    );
                }
            };

            $upcomingBuilder = $db->table('meetings')
                ->select('id, title, meeting_date, start_time, place_name, status')
                ->where('status !=', 'cancelled')
                ->where('meeting_date >=', $today);
            $scopeMeetingIds($upcomingBuilder);

            $meetingSummary['upcoming'] = (int) $upcomingBuilder->countAllResults();

            $upcomingListBuilder = $db->table('meetings')
                ->select('id, title, meeting_date, start_time, end_time, place_name, status')
                ->where('status !=', 'cancelled')
                ->where('meeting_date >=', $today)
                ->orderBy('meeting_date', 'ASC')
                ->orderBy('start_time', 'ASC')
                ->limit(5);
            $scopeMeetingIds($upcomingListBuilder);

            $meetingSummary['upcomingList'] = $upcomingListBuilder->get()->getResultArray();

            $followBuilder = $db->table('meeting_minute_items i')
                ->join('meeting_minutes mm', 'mm.id = i.minutes_id', 'inner')
                ->join('meetings m', 'm.id = mm.meeting_id', 'inner')
                ->where('m.status !=', 'cancelled')
                ->where('i.follow_up_status', 'open');
            if (! $meetingSummary['canManage']) {
                $emp = (int) ($employeeId ?? 0);
                $followBuilder->where(
                    'EXISTS (SELECT 1 FROM meeting_participants p WHERE p.meeting_id = m.id AND p.employee_id = ' . $emp . ')'
                        . ' OR m.chair_employee_id = ' . $emp
                        . ' OR m.note_taker_employee_id = ' . $emp
                );
            }

            $meetingSummary['openFollowup'] = (int) $followBuilder->countAllResults();

            $followListBuilder = $db->table('meeting_minute_items i')
                ->select('i.id, i.follow_up_text, i.pic_name, i.due_date, m.title AS meeting_title, mm.number_text AS minutes_number')
                ->join('meeting_minutes mm', 'mm.id = i.minutes_id', 'inner')
                ->join('meetings m', 'm.id = mm.meeting_id', 'inner')
                ->where('m.status !=', 'cancelled')
                ->where('i.follow_up_status', 'open')
                ->groupStart()
                ->where('i.due_date IS NULL', null, false)
                ->orWhere('i.due_date <=', $today)
                ->groupEnd()
                ->orderBy('i.due_date', 'ASC')
                ->limit(5);
            if (! $meetingSummary['canManage']) {
                $emp = (int) ($employeeId ?? 0);
                $followListBuilder->where(
                    'EXISTS (SELECT 1 FROM meeting_participants p WHERE p.meeting_id = m.id AND p.employee_id = ' . $emp . ')'
                        . ' OR m.chair_employee_id = ' . $emp
                        . ' OR m.note_taker_employee_id = ' . $emp
                );
            }

            $meetingSummary['followupList'] = $followListBuilder->get()->getResultArray();

            if ($employeeId) {
                $meetingSummary['myFollowup'] = (int) $db->table('meeting_minute_items i')
                    ->join('meeting_minutes mm', 'mm.id = i.minutes_id', 'inner')
                    ->join('meetings m', 'm.id = mm.meeting_id', 'inner')
                    ->where('m.status !=', 'cancelled')
                    ->where('i.pic_employee_id', (int) $employeeId)
                    ->where('i.follow_up_status', 'open')
                    ->countAllResults();

                $meetingSummary['overdue'] = (int) $db->table('meeting_minute_items i')
                    ->join('meeting_minutes mm', 'mm.id = i.minutes_id', 'inner')
                    ->join('meetings m', 'm.id = mm.meeting_id', 'inner')
                    ->where('m.status !=', 'cancelled')
                    ->where('i.pic_employee_id', (int) $employeeId)
                    ->where('i.follow_up_status', 'open')
                    ->groupStart()
                    ->where('i.due_date IS NULL', null, false)
                    ->orWhere('i.due_date <', $today)
                    ->groupEnd()
                    ->countAllResults();
            }

            $meetingSummary['visible'] = $meetingSummary['canManage']
                || can('meeting.view')
                || $meetingSummary['upcoming'] > 0
                || $meetingSummary['openFollowup'] > 0
                || $meetingSummary['myFollowup'] > 0;
        }

        // Ringkasan Buku Tamu hari ini (petugas & pegawai yang ditemui).
        $guestbookSummary = [
            'visible'   => false,
            'canManage' => can('guestbook.manage'),
            'today'     => 0,
            'inside'    => 0,
            'pending'   => 0,
            'waiting'   => 0,
        ];
        if ($guestbookSummary['canManage'] || can('guestbook.view')) {
            $today = date('Y-m-d');
            $guestbookSummary['today'] = (int) $db->table('guest_visits')->where('DATE(created_at)', $today)->countAllResults();
            $guestbookSummary['inside'] = (int) $db->table('guest_visits')->where('DATE(created_at)', $today)->where('status', 'di_dalam')->countAllResults();
            if ($guestbookSummary['canManage']) {
                $guestbookSummary['waiting'] = (int) $db->table('guest_visits')->whereIn('status', ['menunggu'])->countAllResults();
            }
            if ($employeeId) {
                $guestbookSummary['pending'] = (int) $db->table('guest_visits')->where('employee_id', (int) $employeeId)->where('status', 'ditugaskan')->countAllResults();
            }
            $guestbookSummary['visible'] = $guestbookSummary['canManage']
                || $guestbookSummary['pending'] > 0
                || $guestbookSummary['today'] > 0;
        }

        // Status cuti & izin keluar hari ini untuk pegawai yang login.
        $attSvc = new AttendanceService();
        $leaveToday = ['on_leave' => false, 'has_pending' => false, 'approved' => [], 'pending' => []];
        $exitToday  = ['has_approved' => false, 'has_pending' => false, 'has_early_leave' => false, 'approved' => [], 'pending' => []];
        if ($employeeId) {
            $leaveToday = $attSvc->leaveStatusToday((int) $employeeId, date('Y-m-d'));
            $exitToday  = $attSvc->exitStatusToday((int) $employeeId, date('Y-m-d'));
        }

        // Zona "Perlu Tindakan Saya": agregat item yang menunggu aksi user
        // dari berbagai modul — satu feed terpusat di Dashboard. Setiap
        // sumber menghormati scope permission yang sudah ada (pendingApprovalCount
        // di atas, meetingSummary, guestbookSummary) sehingga tidak ada data
        // lintas-peran yang bocor.
        $actionItems   = [];
        $actionSources = [];

        if ($pendingApprovalCount > 0) {
            $actionSources['approvals'] = [
                'label' => 'Pengajuan cuti menunggu tindakan Anda',
                'count' => $pendingApprovalCount,
                'url'   => site_url('panel/persetujuan'),
            ];
        }

        if (can('exitpermit.approve')) {
            $exitPending = pending_exit_permits_count();
            if ($exitPending > 0) {
                $actionSources['exit_approvals'] = [
                    'label' => 'Izin keluar menunggu keputusan Anda',
                    'count' => $exitPending,
                    'url'   => site_url('panel/izin-keluar/persetujuan'),
                ];
            }
        }

        if (! empty($meetingSummary['visible']) && (($meetingSummary['myFollowup'] ?? 0) + ($meetingSummary['overdue'] ?? 0)) > 0) {
            $actionSources['meetings'] = [
                'label' => 'Tindak lanjut rapat PIC Anda (' . (int) $meetingSummary['myFollowup'] . ' terbuka'
                    . ((int) ($meetingSummary['overdue'] ?? 0) > 0 ? ', ' . (int) $meetingSummary['overdue'] . ' lewat tenggat' : '') . ')',
                'count' => (int) $meetingSummary['myFollowup'],
                'url'   => site_url('panel/rapat'),
            ];
        }

        // Guest: tamu ditugaskan menunggu konfirmasi pegawai yang ditemui.
        if (! empty($guestbookSummary['pending'])) {
            $actionSources['guests'] = [
                'label' => 'Tamu menunggu konfirmasi Anda',
                'count' => (int) $guestbookSummary['pending'],
                'url'   => site_url('panel/buku-tamu/kunjungan-saya'),
            ];
        }

        // Tugas Saya: belum selesai dengan tenggat <= 7 hari ke depan atau
        // tanpa tenggat (muncul juga di filter aktif daftar tugas).
        if (can('todo.manage')) {
            $soon = date('Y-m-d', strtotime('+7 days'));
            $todoSoon = (int) $db->table('todos')
                ->where('created_by', (int) ($session->get('user_id') ?? 0))
                ->where('is_done', 0)
                ->groupStart()
                ->where('due_date <=', $soon)
                ->orWhere('due_date IS NULL', null, false)
                ->groupEnd()
                ->countAllResults();
            if ($employeeId) {
                $todoAssigned = (int) $db->table('todos')
                    ->where('is_done', 0)
                    ->groupStart()
                    ->where('due_date <=', $soon)
                    ->orWhere('due_date IS NULL', null, false)
                    ->groupEnd()
                    ->where('EXISTS (SELECT 1 FROM todo_assignees ta WHERE ta.todo_id = todos.id AND ta.employee_id = ' . (int) $employeeId . ')')
                    ->countAllResults();
                $todoSoon += $todoAssigned;
            }
            if ($todoSoon > 0) {
                $actionSources['todos'] = [
                    'label' => 'Tugas saya dekat tenggat / jatuh tempo',
                    'count' => $todoSoon,
                    'url'   => site_url('panel/todos'),
                ];
            }
        }

        // Laporan wajib: belum diserahkan dengan tenggat ≤ 7 hari ke depan
        // atau sudah lampau — pemegang report.manage saja (filter route sama).
        if (can('report.manage')) {
            $reportSoon = date('Y-m-d', strtotime('+7 days'));
            $reportDue  = (int) $db->table('report_registers')
                ->where('due_date IS NOT NULL', null, false)
                ->where('due_date <=', $reportSoon)
                ->where('status !=', 'diserahkan')
                ->countAllResults();
            if ($reportDue > 0) {
                $actionSources['reports'] = [
                    'label' => 'Laporan wajib dekat tenggat / jatuh tempo',
                    'count' => $reportDue,
                    'url'   => site_url('panel/laporan'),
                ];
            }
        }

        // Lisensi/kontrak TI: item aktif dengan masa berlaku ≤30 hari atau
        // lampau — semua pemegang tik.view/tik.manage (baca; feed pengingat).
        if (can('tik.view', 'tik.manage')) {
            $tikSoon = date('Y-m-d', strtotime('+' . TikItemModel::EXPIRY_WARN_DAYS . ' days'));
            $tikDue  = (int) $db->table('tik_items')
                ->where('valid_until IS NOT NULL', null, false)
                ->where('valid_until <=', $tikSoon)
                ->where('status', TikItemModel::STATUS_AKTIF)
                ->countAllResults();
            if ($tikDue > 0) {
                $actionSources['tiks'] = [
                    'label' => 'Lisensi/kontrak TI dekat kedaluwarsa / lampau',
                    'count' => $tikDue,
                    'url'   => site_url('panel/tik?expiry=dekat'),
                ];
            }
        }

        // Antrean helpdesk: tiket belum tertuntas (terbuka/diproses) — khusus
        // Pengelola TI (helpdesk.manage); pemohon tidak melihat antrean umum.
        if (can('helpdesk.manage')) {
            $hdOpen = (int) $db->table('helpdesk_tickets')
                ->whereIn('status', HelpdeskTicketModel::OPEN_STATUSES)
                ->countAllResults();
            if ($hdOpen > 0) {
                $actionSources['helpdesk'] = [
                    'label' => 'Helpdesk TI menunggu penanganan',
                    'count' => $hdOpen,
                    'url'   => site_url('panel/helpdesk?status=terbuka'),
                ];
            }
        }

        // SAKIP: laporan capaian bulanan menunggu verifikasi user — scope
        // mengikuti helper pending_sakip_count (verifikator snapshot /
        // pengelola), laporan sendiri tidak pernah ikut hitungan.
        if (can('sakip.verify', 'sakip.manage')) {
            helper(['approval']);
            $sakipPending = pending_sakip_count();
            if ($sakipPending > 0) {
                $actionSources['sakip_verify'] = [
                    'label' => 'Capaian SAKIP menunggu verifikasi Anda',
                    'count' => $sakipPending,
                    'url'   => site_url('panel/sakip/verifikasi'),
                ];
            }
        }

        // SAKIP: periode pengumpulan terbuka — IKU PK aktif yang di-PIC-kan
        // kepada user belum memiliki laporan submitted/verified untuk bulan
        // tersebut (kosong/draft = perlu tindakan pengisian).
        if ($employeeId && can('sakip.report')) {
            $today   = date('Y-m-d');
            $periods = $db->table('sakip_collection_periods')
                ->select('period_year, period_month')
                ->where('status', 'open')
                ->groupStart()
                    ->where('opens_on IS NULL', null, false)
                    ->orWhere('opens_on <=', $today)
                ->groupEnd()
                ->groupStart()
                    ->where('deadline IS NULL', null, false)
                    ->orWhere('deadline >=', $today)
                ->groupEnd()
                ->orderBy('period_year', 'ASC')
                ->orderBy('period_month', 'ASC')
                ->get()->getResultArray();
            $sakipMissing = 0;
            $firstPeriod  = null;
            foreach ($periods as $p) {
                $py = (int) $p['period_year'];
                $pm = (int) $p['period_month'];
                $n  = (int) $db->table('sakip_indicator_targets')
                    ->where('pic_employee_id', $employeeId)
                    ->where("EXISTS (SELECT 1 FROM sakip_performance_agreements pk WHERE pk.id = sakip_indicator_targets.agreement_id AND pk.year = " . $py . " AND pk.status = 'active')")
                    ->where("NOT EXISTS (SELECT 1 FROM sakip_achievements a WHERE a.target_id = sakip_indicator_targets.id AND a.period_year = " . $py . " AND a.period_month = " . $pm . " AND a.status IN ('submitted', 'verified'))", null, false)
                    ->countAllResults();
                if ($n > 0) {
                    $sakipMissing += $n;
                    $firstPeriod  = $firstPeriod ?? ['y' => $py, 'm' => $pm];
                }
            }
            if ($sakipMissing > 0 && $firstPeriod !== null) {
                $monthName = \App\Libraries\SakipService::MONTH_NAMES[$firstPeriod['m']] ?? (string) $firstPeriod['m'];
                $actionSources['sakip_fill'] = [
                    'label' => 'Capaian SAKIP ' . $monthName . ' ' . $firstPeriod['y'] . ' belum diajukan',
                    'count' => $sakipMissing,
                    'url'   => site_url('panel/sakip/capaian-saya?year=' . $firstPeriod['y'] . '&month=' . $firstPeriod['m']),
                ];
            }
        }

        // Bendahara: angsuran jatuh tempo bulan berjalan yang belum terpotong
        // — khusus bendahara (bendahara.manage); feed pengingat rekap bulanan.
        if (can('bendahara.manage')) {
            $bdUndue = (int) $db->table('bendahara_loan_installments')
                ->where('due_year', (int) date('Y'))
                ->where('due_month', (int) date('n'))
                ->where('status', 'jatuh_tempo')
                ->countAllResults();
            if ($bdUndue > 0) {
                $actionSources['bendahara'] = [
                    'label' => 'Angsuran jatuh tempo bulan ini belum terpotong',
                    'count' => $bdUndue,
                    'url'   => site_url('panel/bendahara/rekap'),
                ];
            }
        }

        // Notifikasi belum dibaca milik pengguna ini.
        $notifUnread = unread_notifications_count();
        if ($notifUnread > 0) {
            $actionSources['notifications'] = [
                'label' => 'Notifikasi belum dibaca',
                'count' => $notifUnread,
                'url'   => site_url('panel/notifikasi'),
            ];
        }

        foreach ($actionSources as $src) {
            $actionItems[] = $src;
        }

        // Widget "Cicilan & Potongan Saya" — pegawai dengan pinjaman aktif
        // (kreditur, progres angsuran, potongan bulan ini, sisa). Tanpa
        // pinjaman aktif widget tidak tampil.
        $bendaharaSummary = ['has_loans' => false, 'loans' => []];
        if ($employeeId) {
            $bdLoans = $db->table('bendahara_loans')
                ->where('employee_id', (int) $employeeId)
                ->where('status', 'aktif')
                ->orderBy('start_year', 'DESC')
                ->orderBy('start_month', 'DESC')
                ->get()->getResultArray();
            if ($bdLoans !== []) {
                $bdLoanIds = implode(',', array_map(static fn ($l) => (int) $l['id'], $bdLoans));
                $bdIns = $db->table('bendahara_loan_installments')
                    ->where("loan_id IN ({$bdLoanIds})")
                    ->get()->getResultArray();
                $byLoan = [];
                foreach ($bdIns as $i) {
                    $byLoan[(int) $i['loan_id']][] = $i;
                }
                $nowY = (int) date('Y');
                $nowM = (int) date('n');
                $loansOut = [];
                foreach ($bdLoans as $l) {
                    $lid = (int) $l['id'];
                    $paid = 0; $deduct = 0.0; $remaining = 0.0;
                    foreach ($byLoan[$lid] ?? [] as $i) {
                        $st = (string) $i['status'];
                        if (in_array($st, ['terpotong', 'dilunasi'], true)) {
                            $paid++;
                        }
                        if (in_array($st, ['jatuh_tempo', 'ditangguh'], true)) {
                            $remaining += (float) $i['amount'];
                        }
                        if ((int) $i['due_year'] === $nowY && (int) $i['due_month'] === $nowM
                            && in_array($st, ['jatuh_tempo', 'terpotong'], true)) {
                            $deduct += (float) $i['amount'];
                        }
                    }
                    $loansOut[] = [
                        'loan_number'       => (string) $l['loan_number'],
                        'creditor_name'     => (string) $l['creditor_name'],
                        'installment_count' => (int) $l['installment_count'],
                        'paid_count'        => $paid,
                        'deduct_this_month' => $deduct,
                        'remaining'         => $remaining,
                    ];
                }
                $bendaharaSummary = ['has_loans' => true, 'loans' => $loansOut];
            }
        }

        return view('panel/dashboard', [
            'title'                => 'Dashboard — Tata Kelola',
            'pageHeading'          => 'Dashboard Tata Kelola',
            'activeMenu'           => 'dashboard',
            'currentYear'          => $currentYear,
            'activeYearStale'      => function_exists('active_year_stale') ? active_year_stale() : false,
            'calendarYear'         => (int) date('Y'),
            'balanceRow'           => $balanceRow,
            'remainingDays'        => $remainingDays,
            'pendingApprovalCount' => $pendingApprovalCount,
            'activeEmployeesCount' => $activeEmployeesCount,
            'recentRequests'       => $recentRequests,
            'leaveToday'           => $leaveToday,
            'exitToday'            => $exitToday,
            'meetingSummary'       => $meetingSummary,
            'guestbookSummary'     => $guestbookSummary,
            'bendaharaSummary'     => $bendaharaSummary,
            'actionItems'          => $actionItems,
            'versionInfo'          => $versionInfo,
            'updateInfo'           => $updateInfo,
            'serverNow'            => date('Y-m-d H:i:s'),
            'serverTimezone'       => app_timezone(),
            'serverTimestamp'      => time(),
        ]);
    }

    /**
     * Feed JSON events kalender Dashboard (dipakai assets/js/kalender.js).
     *
     * Rentang from/to divalidasi Y-m-d dan dibatasi CalendarEventService::
     * MAX_RANGE_DAYS (tampilan bulan + selisih hari ≈ 42 sel grid). Scope
     * event per permission pengguna ditangani CalendarEventService.
     */
    public function calendarEvents()
    {
        $from = trim((string) ($this->request->getGet('from') ?? ''));
        $to   = trim((string) ($this->request->getGet('to') ?? ''));
        $fmt  = '/^\d{4}-\d{2}-\d{2}$/';

        if (preg_match($fmt, $from) !== 1 || preg_match($fmt, $to) !== 1 || $to < $from) {
            return $this->response
                ->setStatusCode(422)
                ->setJSON(['events' => [], 'error' => 'Parameter from/to wajib berformat Y-m-d dan to tidak sebelum from.']);
        }

        $fromTs = strtotime($from);
        $toTs   = strtotime($to);
        $maxTs  = $fromTs + CalendarEventService::MAX_RANGE_DAYS * 86400;
        if ($toTs > $maxTs) {
            $to = date('Y-m-d', $maxTs);
        }

        $events = (new CalendarEventService())->eventsForRange($from, $to);

        return $this->response->setJSON([
            'events' => $events,
            'from'   => $from,
            'to'     => $to,
            'today'  => date('Y-m-d'),
        ]);
    }
}
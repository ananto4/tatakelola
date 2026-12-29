<?php

namespace App\Controllers;

use App\Libraries\Delegations;
use App\Libraries\LeaveCalculator;
use App\Libraries\LeaveFormDocx;
use App\Libraries\Notifier;
use App\Models\EmployeeModel;
use App\Models\LeaveAdjustmentModel;
use App\Models\LeaveAttachmentModel;
use App\Models\LeaveRequestModel;
use App\Models\LeaveTypeModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;
use DateTimeImmutable;
use Throwable;

class LeaveController extends Controller
{
    /** Batas hari kerja setelah cuti berakhir untuk melaporkan pembatalan/pemendekan. */
    private const ADJUSTMENT_DEADLINE_WORKDAYS = 3;

    public function index()
    {
        helper(['url']);

        $db         = Database::connect();
        $session    = session();
        $employeeId = $session->get('employee_id') ? (int) $session->get('employee_id') : null;
        $status     = trim((string) ($this->request->getGet('status') ?? ''));
        $year       = (int) date('Y');

        $builder = $db->table('leave_requests lr')
            ->select('lr.*, lt.name AS leave_type_name, lt.code AS leave_type_code, e.nip, e.full_name, e.front_title, e.back_title')
            ->join('leave_types lt', 'lt.id = lr.leave_type_id', 'left')
            ->join('employees e', 'e.id = lr.employee_id', 'left')
            ->orderBy('lr.id', 'DESC');

        if (! can('leave.list.all')) {
            if ($employeeId) {
                $builder->where('lr.employee_id', $employeeId);
            } else {
                $builder->where('1 = 0', null, false);
            }
        }

        if ($status !== '') {
            $builder->where('lr.status', $status);
        }

        $requests = $builder->get()->getResultArray();
        $empModel = new EmployeeModel();

        foreach ($requests as &$req) {
            $req['employee_display_name'] = ! empty($req['full_name'])
                ? $empModel->formatDisplayName($req)
                : '-';
        }
        unset($req);

        $balanceSummary = $employeeId
            ? (new LeaveCalculator())->getAvailableAnnualBalance($employeeId, $year)
            : ['found' => false, 'rem_n2' => 0, 'rem_n1' => 0, 'rem_n' => 0, 'total_rem' => 0];

        return view('panel/leaves/index', [
            'title'          => 'Pengajuan Cuti — Tata Kelola',
            'pageHeading'    => 'Pengajuan Cuti Pegawai',
            'activeMenu'     => 'leaves',
            'requests'       => $requests,
            'statusFilter'   => $status,
            'balanceSummary' => $balanceSummary,
            'currentYear'    => $year,
        ]);
    }

    public function create()
    {
        helper(['url', 'form']);

        $session    = session();
        $employeeId = $session->get('employee_id') ? (int) $session->get('employee_id') : null;
        if (! $employeeId) {
            return redirect()->to(site_url('panel/cuti'))
                ->with('error', 'Akun Anda belum terhubung ke data pegawai (employees).');
        }

        // create.leave.all: boleh membuat pengajuan cuti untuk pegawai lain
        // (pilih pegawai di form; kuota & atasan mengikuti pegawai terpilih).
        $canCreateForAll  = can('create.leave.all');
        $targetEmployeeId = $employeeId;
        if ($canCreateForAll) {
            $reqEmpId = (int) ($this->request->getGet('employee_id') ?? 0);
            if ($reqEmpId > 0 && $reqEmpId !== $employeeId) {
                $targetEmpFound = (new EmployeeModel())->where('is_active', 1)->find($reqEmpId);
                if ($targetEmpFound) {
                    $targetEmployeeId = $reqEmpId;
                }
            }
        }

        $calc           = new LeaveCalculator();
        $year           = (int) date('Y');
        $leaveTypes     = (new LeaveTypeModel())->where('is_active', 1)->orderBy('id', 'ASC')->findAll();
        $balanceSummary = $calc->getAvailableAnnualBalance($targetEmployeeId, $year);
        $pejabatList    = $this->getActiveEmployees($employeeId);

        // Determine the current user's direct supervisor from position hierarchy
        $selectedSupervisorId = null;
        $autoSupervisor       = null;
        if ($targetEmployeeId) {
            $db = Database::connect();
            $empMode = new EmployeeModel();
            $userEmp = $empMode->find($targetEmployeeId);
            if ($userEmp && isset($userEmp['position_id']) && $userEmp['position_id'] > 0) {
                // Find the position's parent (supervisor position)
                $supPosition = $db->table('positions')
                    ->where('id', $userEmp['position_id'])
                    ->where('parent_position_id >', 0)
                    ->orderBy('parent_position_id', 'DESC')
                    ->limit(1)
                    ->get()
                    ->getRowArray();
                if ($supPosition && isset($supPosition['parent_position_id'])) {
                    // Find employee(s) with that supervisor position
                    $supEmp = $db->table('employees e')
                        ->select('e.id, e.nip, e.full_name, e.front_title, e.back_title, p.name AS position_name')
                        ->join('positions p', 'p.id = e.position_id', 'left')
                        ->where('e.position_id', $supPosition['parent_position_id'])
                        ->where('e.is_active', 1)
                        ->orderBy('e.full_name', 'ASC')
                        ->limit(1)
                        ->get()
                        ->getRowArray();
                    if ($supEmp) {
                        $selectedSupervisorId   = (int) $supEmp['id'];
                        $supEmp['display_name'] = $empMode->formatDisplayName($supEmp);
                        $autoSupervisor         = $supEmp;
                    }
                }
            }
        }

        // Pejabat Berwenang / PyB otomatis: pegawai aktif yang akun usernya
        // memegang permission leave.approve.final (role admin dikecualikan).
        $autoApprover = null;
        $approverRows = Database::connect()->table('users u')
            ->select('e.id, e.nip, e.full_name, e.front_title, e.back_title, p.name AS position_name')
            ->join('employees e', 'e.id = u.employee_id', 'inner')
            ->join('positions p', 'p.id = e.position_id', 'left')
            ->join('user_roles ur', 'ur.user_id = u.id', 'inner')
            ->join('role_permissions rp', 'rp.role_id = ur.role_id', 'inner')
            ->join('permissions perm', 'perm.id = rp.permission_id', 'inner')
            ->where('perm.code', 'leave.approve.final')
            ->where('u.is_active', 1)
            ->where('u.role !=', 'admin')
            ->where('e.is_active', 1)
            ->groupBy('e.id, e.nip, e.full_name, e.front_title, e.back_title, p.name')
            ->orderBy('e.full_name', 'ASC')
            ->get()
            ->getResultArray();
        if ($approverRows !== []) {
            $autoApprover                 = $approverRows[0];
            $autoApprover['display_name'] = (new EmployeeModel())->formatDisplayName($autoApprover);
        }

        $startMinDate   = $this->nextWorkingDayFromToday();

        // Libur nasional (key = Y-m-d). Sabtu/Minggu dihitung di JavaScript.
        $holidayDates = array_keys($calc->getHolidayDates($year, $year + 1));

        // Metadata jenis cuti untuk logika sisi klien
        $leaveTypeMeta = [];
        foreach ($leaveTypes as $lt) {
            $leaveTypeMeta[(int) $lt['id']] = [
                'annual'   => ($lt['code'] ?? '') === 'CT' || (bool) ($lt['deducts_annual_quota'] ?? false),
                'workdays' => (bool) ($lt['counts_working_days'] ?? true),
            ];
        }

        return view('panel/leaves/form', [
            'title'          => 'Ajukan Cuti — Tata Kelola',
            'pageHeading'    => 'Form Pengajuan Cuti',
            'activeMenu'     => 'leaves',
            'leaveTypes'     => $leaveTypes,
            'balanceSummary' => $balanceSummary,
            'pejabatList'    => $pejabatList,
            'startMinDate'   => $startMinDate,
            'holidayDates'   => $holidayDates,
            'leaveTypeMeta'  => $leaveTypeMeta,
            'selectedSupervisorId' => $selectedSupervisorId,
            'autoSupervisor'  => $autoSupervisor,
            'autoApprover'    => $autoApprover,
            'canCreateAll'    => $canCreateForAll,
            'employees'       => $canCreateForAll ? $this->getActiveEmployees(0) : [],
            'targetEmployeeId' => $targetEmployeeId,
        ]);
    }

    public function store()
    {
        helper(['url', 'form']);

        $session    = session();
        $employeeId = $session->get('employee_id') ? (int) $session->get('employee_id') : null;
        if (! $employeeId) {
            return redirect()->to(site_url('panel/cuti'))
                ->with('error', 'Akun Anda belum terhubung ke data pegawai.');
        }

        // create.leave.all: buat pengajuan atas nama pegawai lain (pegawai aktif).
        $postEmployeeId = (int) ($this->request->getPost('employee_id') ?? 0);
        if ($postEmployeeId > 0 && $postEmployeeId !== $employeeId) {
            if (! can('create.leave.all')) {
                return redirect()->back()->withInput()
                    ->with('error', 'Anda tidak memiliki izin membuat pengajuan cuti untuk pegawai lain.');
            }
            $targetEmpRow = (new EmployeeModel())->where('is_active', 1)->find($postEmployeeId);
            if (! $targetEmpRow) {
                return redirect()->back()->withInput()
                    ->with('error', 'Pegawai yang dipilih tidak ditemukan atau tidak aktif.');
            }
            $employeeId = $postEmployeeId;
        }

        $rules = [
            'leave_type_id'     => 'required|is_natural_no_zero',
            'start_date'        => 'required|valid_date[Y-m-d]',
            'end_date'          => 'required|valid_date[Y-m-d]',
            'reason'            => 'required|min_length[5]|max_length[1000]',
            'leave_address'     => 'required|min_length[3]|max_length[500]',
            'phone_number'      => 'permit_empty|max_length[30]',
            'supervisor_emp_id' => 'permit_empty|is_natural_no_zero',
            'approver_emp_id'   => 'permit_empty|is_natural_no_zero',
            'submit_action'     => 'required|in_list[draft,submit]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $startDate = (string) $this->request->getPost('start_date');
        $endDate   = (string) $this->request->getPost('end_date');

        if ($endDate < $startDate) {
            return redirect()->back()->withInput()
                ->with('error', 'Tanggal selesai cuti tidak boleh lebih awal dari tanggal mulai.');
        }

        $leaveTypeModel = new LeaveTypeModel();
        $leaveType      = $leaveTypeModel->find((int) $this->request->getPost('leave_type_id'));
        if (! $leaveType || ! (bool) $leaveType['is_active']) {
            return redirect()->back()->withInput()
                ->with('error', 'Jenis cuti yang dipilih tidak valid atau tidak aktif.');
        }

        $calc = new LeaveCalculator();
        // Jenis cuti dengan counts_working_days = 0 dihitung per hari kalender
        $workingDays = ((bool) ($leaveType['counts_working_days'] ?? true))
            ? $calc->countWorkingDays($startDate, $endDate)
            : $calc->countCalendarDays($startDate, $endDate);
        if ($workingDays <= 0) {
            return redirect()->back()->withInput()
                ->with('error', 'Rentang tanggal yang dipilih tidak mengandung hari kerja efektif.');
        }

        $maxDays = (int) ($leaveType['max_duration_days'] ?? 0);
        if ($maxDays > 0 && $workingDays > $maxDays) {
            return redirect()->back()->withInput()
                ->with('error', "Jumlah hari kerja ({$workingDays} hari) melebihi batas maksimal per pengajuan untuk {$leaveType['name']} ({$maxDays} hari).");
        }

        $submitAction = (string) $this->request->getPost('submit_action');
        $year         = (int) substr($startDate, 0, 4);
        $isAnnual     = ($leaveType['code'] ?? '') === 'CT' || (bool) ($leaveType['deducts_annual_quota'] ?? false);

        // Cuti tahunan: tanggal mulai & selesai tidak boleh Sabtu/Minggu/libur nasional
        if ($isAnnual) {
            $holidays = $calc->getHolidayDates((int) substr($startDate, 0, 4), (int) substr($endDate, 0, 4));
            foreach (['mulai' => $startDate, 'selesai' => $endDate] as $label => $d) {
                if ((int) date('N', strtotime($d)) >= 6 || isset($holidays[$d])) {
                    return redirect()->back()->withInput()
                        ->with('error', "Tanggal {$label} cuti tahunan tidak boleh jatuh pada Sabtu, Minggu, atau hari libur nasional.");
                }
            }
        }

        // Cuti tahunan: jumlah hari tidak boleh melebihi sisa kuota
        if ($isAnnual) {
            $avail = $calc->getAvailableAnnualBalance($employeeId, $year);
            $sisa  = (int) ($avail['total_rem'] ?? 0);
            if ($workingDays > $sisa) {
                return redirect()->back()->withInput()
                    ->with('error', "Jumlah cuti ({$workingDays} hari) melebihi sisa kuota cuti tahunan Anda ({$sisa} hari).");
            }
        }

        if ($submitAction === 'submit' && (bool) ($leaveType['requires_attachment'] ?? false) && ! $this->hasValidAttachment()) {
            return redirect()->back()->withInput()
                ->with('error', "Jenis cuti {$leaveType['name']} mewajibkan lampiran dokumen pendukung (maks 5 MB per berkas).");
        }

        $supEmpId  = $this->request->getPost('supervisor_emp_id') ? (int) $this->request->getPost('supervisor_emp_id') : null;
        $appEmpId  = $this->request->getPost('approver_emp_id') ? (int) $this->request->getPost('approver_emp_id') : null;
        $snapshots = $this->buildSnapshots($employeeId, $supEmpId, $appEmpId);

        $status = $submitAction === 'draft' ? 'draft' : 'pending_supervisor';

        $db = Database::connect();
        $db->transStart();

        try {
            $deductions = ['n2' => 0, 'n1' => 0, 'n' => 0];

            if ($submitAction === 'submit' && $isAnnual) {
                $deductRes = $calc->deductAnnualBalanceFifo($employeeId, $year, $workingDays);
                if (! $deductRes['ok']) {
                    $db->transRollback();

                    return redirect()->back()->withInput()
                        ->with('error', $deductRes['message']);
                }
                $deductions = $deductRes['deductions'];
            }

            $reqNumber = $this->generateRequestNumber($year);

            $reqModel = new LeaveRequestModel();
            $reqId    = $reqModel->insert([
                'request_number'                  => $reqNumber,
                'employee_id'                     => $employeeId,
                'leave_type_id'                   => (int) $leaveType['id'],
                'leave_year'                      => $year,
                'deducted_two_years_ago'          => $deductions['n2'],
                'deducted_previous_year'          => $deductions['n1'],
                'deducted_current_year'           => $deductions['n'],
                'start_date'                      => $startDate,
                'end_date'                        => $endDate,
                'working_days_count'              => $workingDays,
                'reason'                          => trim((string) $this->request->getPost('reason')),
                'leave_address'                   => trim((string) $this->request->getPost('leave_address')),
                'phone_number'                    => $this->nullIfEmpty($this->request->getPost('phone_number')),
                'status'                          => $status,
                'snapshot_position_name'          => $snapshots['position_name'],
                'snapshot_work_unit_name'         => $snapshots['work_unit_name'],
                'snapshot_rank_grade'             => $snapshots['rank_grade'],
                'snapshot_supervisor_employee_id' => $snapshots['supervisor_employee_id'],
                'snapshot_supervisor_name'        => $snapshots['supervisor_name'],
                'snapshot_supervisor_nip'         => $snapshots['supervisor_nip'],
                'snapshot_approver_employee_id'   => $snapshots['approver_employee_id'],
                'snapshot_approver_name'          => $snapshots['approver_name'],
                'snapshot_approver_nip'           => $snapshots['approver_nip'],
                'snapshot_approver_role_label'    => $snapshots['approver_role_label'],
                'submitted_at'                    => $submitAction === 'submit' ? date('Y-m-d H:i:s') : null,
            ], true);

            if ($reqId) {
                $this->handleAttachments((int) $reqId);
            }

            $db->transComplete();

            if (! $db->transStatus()) {
                throw new \RuntimeException('Transaksi pengajuan cuti gagal.');
            }
        } catch (Throwable $e) {
            log_message('error', 'Leave store error: ' . $e->getMessage());

            return redirect()->back()->withInput()
                ->with('error', 'Gagal menyimpan pengajuan cuti.');
        }

        // Notifikasi inbox: hanya untuk pengajuan yang benar-benar dikirim
        // (bukan draft). Kegagalan notifikasi tidak menggagalkan pengajuan.
        if ($submitAction === 'submit' && isset($reqId) && $reqId) {
            try {
                $empRowNotif = (new EmployeeModel())->find($employeeId);
                $nama        = $empRowNotif
                    ? (new EmployeeModel())->formatDisplayName($empRowNotif)
                    : trim((string) (session()->get('user_name') ?? 'Pegawai'));
                $actorId = session()->get('user_id') ? (int) session()->get('user_id') : null;
                $url     = Notifier::relativePath(site_url('panel/persetujuan/' . (int) $reqId));

                if (! empty($snapshots['supervisor_employee_id'])) {
                    Notifier::notifyEmployees(
                        [(int) $snapshots['supervisor_employee_id']],
                        'leave.submitted',
                        'Pengajuan cuti baru menunggu pertimbangan',
                        $nama . ' mengajukan cuti (' . ($leaveType['name'] ?? 'Cuti') . ', ' . $workingDays . ' hari kerja). Mohon pertimbangan Anda.',
                        $url,
                        $actorId,
                        ['leave_request_id' => (int) $reqId]
                    );
                } else {
                    // Tanpa atasan langsung terpetakan: teruskan ke SDM.
                    Notifier::notifyPermissionHolders(
                        'leave.verify',
                        'leave.submitted',
                        'Pengajuan cuti baru menunggu verifikasi',
                        $nama . ' mengajukan cuti (' . ($leaveType['name'] ?? 'Cuti') . ', ' . $workingDays . ' hari kerja).',
                        $url,
                        $actorId,
                        ['leave_request_id' => (int) $reqId]
                    );
                }
            } catch (Throwable $e) {
                log_message('warning', 'Notifikasi leave.submitted gagal: ' . $e->getMessage());
            }
        }

        $msg = $submitAction === 'draft'
            ? 'Pengajuan cuti disimpan sebagai draft.'
            : 'Pengajuan cuti berhasil dikirim dan menunggu persetujuan.';

        return redirect()->to(site_url('panel/cuti'))->with('success', $msg);
    }

    public function show(int $id)
    {
        helper(['url']);

        $db      = Database::connect();
        $request = $db->table('leave_requests lr')
            ->select('lr.*, lt.name AS leave_type_name, lt.code AS leave_type_code, e.nip, e.full_name, e.front_title, e.back_title')
            ->join('leave_types lt', 'lt.id = lr.leave_type_id', 'left')
            ->join('employees e', 'e.id = lr.employee_id', 'left')
            ->where('lr.id', $id)
            ->get()
            ->getRowArray();

        if (! $request) {
            throw PageNotFoundException::forPageNotFound('Data pengajuan cuti tidak ditemukan.');
        }

        $session    = session();
        $employeeId = $session->get('employee_id') ? (int) $session->get('employee_id') : null;

        $isOwner = $employeeId !== null && (int) $request['employee_id'] === $employeeId;
        $isStaff = can('leave.view.all');

        if (! $isOwner && ! $isStaff) {
            return redirect()->to(site_url('panel/cuti'))
                ->with('error', 'Anda tidak berhak melihat detail pengajuan cuti ini.');
        }

        $attachments = (new LeaveAttachmentModel())
            ->where('leave_request_id', $id)
            ->findAll();

        $approvals = $db->table('leave_approvals la')
            ->select('la.*, e.full_name AS actor_name, e.nip AS actor_nip')
            ->join('employees e', 'e.id = la.actor_employee_id', 'left')
            ->where('la.leave_request_id', $id)
            ->orderBy('la.id', 'ASC')
            ->get()
            ->getResultArray();

        $adjustments = (new LeaveAdjustmentModel())
            ->where('leave_request_id', $id)
            ->orderBy('id', 'DESC')
            ->findAll();

        $hasPending = false;
        foreach ($adjustments as $adj) {
            if ($adj['status'] === 'pending') {
                $hasPending = true;
                break;
            }
        }

        return view('panel/leaves/show', [
            'title'       => 'Detail Cuti ' . $request['request_number'] . ' — Tata Kelola',
            'pageHeading' => 'Detail Pengajuan Cuti',
            'activeMenu'  => 'leaves',
            'request'     => $request,
            'attachments' => $attachments,
            'approvals'   => $approvals,
            'adjustments' => $adjustments,
            'canAdjust'   => $isOwner && $request['status'] === 'approved' && ! $hasPending,
            'canCancel'   => $isOwner && in_array($request['status'], ['draft', 'pending_supervisor', 'pending_hr', 'pending_approver', 'revision_needed'], true),
        ]);
    }

    /**
     * Mengunduh "Formulir Permintaan dan Pemberian Cuti" dalam format Word (.docx),
     * terisi dari data pengajuan. Dapat diunduh pemohon dan petugas (admin/SDM/approver).
     *
     * Pengaturan opsional di .env:
     *   leave.formCity  = Makassar   (kota pada kop tanggal; kosong → titik-titik)
     *   leave.formPaper = A4 | F4    (ukuran kertas; default A4)
     */
    public function wordForm(int $id)
    {
        helper(['url']);

        $db      = Database::connect();
        $request = $db->table('leave_requests lr')
            ->select('lr.*, lt.code AS leave_type_code, e.nip, e.full_name, e.front_title, e.back_title, e.appointment_date')
            ->join('leave_types lt', 'lt.id = lr.leave_type_id', 'left')
            ->join('employees e', 'e.id = lr.employee_id', 'left')
            ->where('lr.id', $id)
            ->get()
            ->getRowArray();

        if (! $request) {
            throw PageNotFoundException::forPageNotFound('Data pengajuan cuti tidak ditemukan.');
        }

        $employeeId = session()->get('employee_id') ? (int) session()->get('employee_id') : null;
        $isOwner    = $employeeId !== null && (int) $request['employee_id'] === $employeeId;

        if (! $isOwner && ! can('leave.view.all')) {
            return redirect()->to(site_url('panel/cuti'))
                ->with('error', 'Anda tidak berhak mengunduh formulir pengajuan cuti ini.');
        }

        $empModel = new EmployeeModel();

        // Tanggal surat = tanggal pengajuan; masa kerja dihitung sampai tanggal itu
        $refDate = substr((string) ($request['submitted_at'] ?: $request['created_at'] ?: date('Y-m-d')), 0, 10);
        $tenure  = '';
        if (! empty($request['appointment_date'])) {
            try {
                $diff   = (new \DateTimeImmutable((string) $request['appointment_date']))->diff(new \DateTimeImmutable($refDate));
                $tenure = $diff->y . ' tahun ' . $diff->m . ' bulan';
            } catch (Throwable) {
                $tenure = '';
            }
        }

        // Jabatan pejabat berwenang untuk baris "Yth."
        $toTitle = (string) ($request['snapshot_approver_name'] ?? '');
        if (! empty($request['snapshot_approver_employee_id'])) {
            $pos = $db->table('employees e')
                ->select('p.name AS position_name')
                ->join('positions p', 'p.id = e.position_id', 'left')
                ->where('e.id', (int) $request['snapshot_approver_employee_id'])
                ->get()
                ->getRowArray();
            if (! empty($pos['position_name'])) {
                $toTitle = (string) $pos['position_name'];
            }
        }

        // Catatan cuti tahunan: sisa SEBELUM pengajuan ini (saldo kini + potongan yang masih melekat)
        $leaveYear = (int) ($request['leave_year'] ?: substr((string) $request['start_date'], 0, 4));
        $avail     = (new LeaveCalculator())->getAvailableAnnualBalance((int) $request['employee_id'], $leaveYear);
        $balances  = [];
        foreach ([
            ['N-2', $leaveYear - 2, 'rem_n2', 'deducted_two_years_ago'],
            ['N-1', $leaveYear - 1, 'rem_n1', 'deducted_previous_year'],
            ['N',   $leaveYear,     'rem_n',  'deducted_current_year'],
        ] as [$lbl, $yr, $remKey, $dedKey]) {
            $taken      = (int) ($request[$dedKey] ?? 0);
            $balances[] = [
                'label' => $lbl . ' (' . $yr . ')',
                'sisa'  => $avail['found'] ? (string) ((int) $avail[$remKey] + $taken) : '',
                'ket'   => $taken > 0 ? 'diambil ' . $taken . ' hari' : '',
            ];
        }

        // Keputusan atasan langsung & pejabat berwenang (keputusan terakhir per tahap)
        $decisionMap = ['APPROVED' => 'approved', 'REVISION_NEEDED' => 'change', 'POSTPONED' => 'postponed', 'REJECTED' => 'rejected'];
        $latest      = static function (array $rows, string $stage) use ($decisionMap): array {
            foreach ($rows as $r) {
                if ($r['stage'] === $stage) {
                    return ['decision' => $decisionMap[$r['decision']] ?? '', 'notes' => (string) ($r['notes'] ?? '')];
                }
            }

            return ['decision' => '', 'notes' => ''];
        };
        $approvals = $db->table('leave_approvals')
            ->where('leave_request_id', $id)
            ->orderBy('id', 'DESC')
            ->get()
            ->getResultArray();

        $name = $empModel->formatDisplayName($request);

        $supervisor = $latest($approvals, 'SUPERVISOR') + ['name' => (string) ($request['snapshot_supervisor_name'] ?? ''), 'nip' => (string) ($request['snapshot_supervisor_nip'] ?? '')];
        $approver   = $latest($approvals, 'FINAL_APPROVER') + ['name' => (string) ($request['snapshot_approver_name'] ?? ''), 'nip' => (string) ($request['snapshot_approver_nip'] ?? '')];

        $docx = (new LeaveFormDocx((string) env('leave.formPaper', 'A4')))->build([
            'city'            => institution_city(),
            'date_text'       => LeaveFormDocx::formatDate($refDate),
            'to_title'        => $toTitle,
            'to_place'        => 'Tempat',
            'name'            => $name,
            'nip'             => (string) $request['nip'],
            'position'        => (string) ($request['snapshot_position_name'] ?? ''),
            'tenure'          => $tenure,
            'unit'            => (string) ($request['snapshot_work_unit_name'] ?? ''),
            'leave_type_code' => (string) $request['leave_type_code'],
            'reason'          => (string) $request['reason'],
            'duration_days'   => (string) $request['working_days_count'],
            'start_text'      => LeaveFormDocx::formatDate((string) $request['start_date']),
            'end_text'        => LeaveFormDocx::formatDate((string) $request['end_date']),
            'balances'        => $balances,
            'address'         => (string) ($request['leave_address'] ?? ''),
            'phone'           => (string) ($request['phone_number'] ?? ''),
            'applicant_name'  => $name,
            'applicant_nip'   => (string) $request['nip'],
            'supervisor'      => $supervisor,
            'approver'        => $approver,
        ]);

        $filename = 'Formulir-Cuti-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $request['request_number']) . '.docx';

        return $this->response
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setHeader('Content-Length', (string) strlen($docx))
            ->setHeader('Cache-Control', 'private, no-store')
            ->setBody($docx);
    }

    /**
     * Pemohon mengajukan pembatalan penuh atau pemendekan cuti yang sudah disetujui.
     * Diputuskan oleh verifikator SDM (AdjustmentController).
     */
    public function requestAdjustment(int $id)
    {
        helper(['url', 'form']);

        $back     = redirect()->to(site_url('panel/cuti/' . $id));
        $reqModel = new LeaveRequestModel();
        $request  = $reqModel->find($id);

        if (! $request) {
            return redirect()->to(site_url('panel/cuti'))->with('error', 'Pengajuan cuti tidak ditemukan.');
        }

        $employeeId = session()->get('employee_id') ? (int) session()->get('employee_id') : null;
        if (! $employeeId || (int) $request['employee_id'] !== $employeeId) {
            return redirect()->to(site_url('panel/cuti'))
                ->with('error', 'Hanya pemohon yang dapat mengajukan pembatalan/pemendekan cuti ini.');
        }

        if ($request['status'] !== 'approved') {
            return $back->with('error', 'Hanya cuti yang sudah disetujui yang dapat dibatalkan atau dipersingkat.');
        }

        $adjModel = new LeaveAdjustmentModel();
        if ($adjModel->where('leave_request_id', $id)->where('status', 'pending')->first()) {
            return $back->with('error', 'Masih ada permohonan yang menunggu keputusan verifikator SDM.');
        }

        $type   = (string) $this->request->getPost('type');
        $reason = trim((string) $this->request->getPost('reason'));

        if (! in_array($type, ['cancel', 'shorten'], true)) {
            return $back->with('error', 'Jenis permohonan tidak valid.');
        }
        if (mb_strlen($reason) < 10 || mb_strlen($reason) > 500) {
            return $back->with('error', 'Alasan wajib diisi (10–500 karakter).');
        }

        $today = date('Y-m-d');
        $calc  = new LeaveCalculator();

        // Batas waktu pelaporan jika cuti sudah berakhir
        if ($today > $request['end_date']) {
            $afterEnd = date('Y-m-d', strtotime($request['end_date'] . ' +1 day'));
            if ($calc->countWorkingDays($afterEnd, $today) > self::ADJUSTMENT_DEADLINE_WORKDAYS) {
                return $back->with('error', 'Batas pelaporan (' . self::ADJUSTMENT_DEADLINE_WORKDAYS . ' hari kerja setelah cuti berakhir) sudah terlewat. Hubungi verifikator SDM.');
            }
        }

        $originalDays = (int) $request['working_days_count'];
        $actualEnd    = null;
        $usedDays     = 0;

        if ($type === 'shorten') {
            $actualEnd = trim((string) $this->request->getPost('actual_end_date'));
            $dt        = \DateTimeImmutable::createFromFormat('Y-m-d', $actualEnd);

            if (! $dt || $dt->format('Y-m-d') !== $actualEnd) {
                return $back->with('error', 'Tanggal masuk kerja kembali / hari terakhir cuti tidak valid.');
            }
            if ($actualEnd < $request['start_date'] || $actualEnd >= $request['end_date']) {
                return $back->with('error', 'Hari terakhir cuti yang dijalankan harus dalam rentang ' . $request['start_date'] . ' s/d sebelum ' . $request['end_date'] . '. Untuk tidak menjalankan cuti sama sekali, pilih "Batalkan seluruhnya".');
            }
            if ($actualEnd > $today) {
                return $back->with('error', 'Hari terakhir cuti tidak boleh di masa depan. Ajukan pemendekan setelah pegawai kembali bekerja.');
            }

            $leaveType = (new LeaveTypeModel())->find((int) $request['leave_type_id']);
            $usedDays  = ((bool) ($leaveType['counts_working_days'] ?? true))
                ? $calc->countWorkingDays($request['start_date'], $actualEnd)
                : $calc->countCalendarDays($request['start_date'], $actualEnd);

            if ($usedDays >= $originalDays) {
                return $back->with('error', 'Tidak ada hari yang dikembalikan pada tanggal tersebut. Periksa kembali tanggalnya.');
            }
        }

        $adjModel->insert([
            'leave_request_id'  => $id,
            'employee_id'       => $employeeId,
            'type'              => $type,
            'original_end_date' => $request['end_date'],
            'actual_end_date'   => $actualEnd,
            'original_days'     => $originalDays,
            'used_days'         => $usedDays,
            'refund_days'       => $originalDays - $usedDays,
            'reason'            => $reason,
            'status'            => 'pending',
        ]);

        try {
            $actorId = session()->get('user_id') ? (int) session()->get('user_id') : null;
            Notifier::notifyPermissionHolders(
                'leave.adjust.decide',
                'adjustment.requested',
                'Permohonan penyesuaian cuti baru',
                'Ada permohonan ' . ($type === 'cancel' ? 'pembatalan' : 'pemendekan') . ' cuti yang menunggu keputusan SDM.',
                Notifier::relativePath(site_url('panel/penyesuaian-cuti')),
                $actorId,
                ['leave_request_id' => (int) $id]
            );
        } catch (Throwable $e) {
            log_message('warning', 'Notifikasi adjustment.requested gagal: ' . $e->getMessage());
        }

        return $back->with('success', 'Permohonan terkirim dan menunggu keputusan verifikator SDM.');
    }

    public function cancel(int $id)
    {
        $reqModel = new LeaveRequestModel();
        $request  = $reqModel->find($id);

        if (! $request) {
            return redirect()->to(site_url('panel/cuti'))
                ->with('error', 'Pengajuan cuti tidak ditemukan.');
        }

        $employeeId = session()->get('employee_id') ? (int) session()->get('employee_id') : null;
        if (! $employeeId || (int) $request['employee_id'] !== $employeeId) {
            return redirect()->to(site_url('panel/cuti'))
                ->with('error', 'Hanya pemohon yang dapat membatalkan pengajuan ini.');
        }

        if (! in_array($request['status'], ['draft', 'pending_supervisor', 'pending_hr', 'pending_approver', 'revision_needed'], true)) {
            return redirect()->to(site_url('panel/cuti/' . $id))
                ->with('error', 'Pengajuan dengan status ini tidak dapat dibatalkan.');
        }

        $db = Database::connect();
        $db->transStart();

        try {
            $reqModel->update($id, [
                'status'       => 'cancelled',
                'completed_at' => date('Y-m-d H:i:s'),
            ]);

            // Kembalikan potongan ke pos aslinya (N-2 / N-1 / N) sesuai rincian tersimpan.
            // Aman untuk draft & jenis non-tahunan: rincian = 0.
            (new LeaveCalculator())->refundForRequest($request);

            $db->transComplete();

            if (! $db->transStatus()) {
                throw new \RuntimeException('Transaksi pembatalan cuti gagal.');
            }
        } catch (Throwable $e) {
            log_message('error', 'Leave cancel error: ' . $e->getMessage());

            return redirect()->to(site_url('panel/cuti/' . $id))
                ->with('error', 'Gagal membatalkan pengajuan cuti.');
        }

        return redirect()->to(site_url('panel/cuti/' . $id))
            ->with('success', 'Pengajuan cuti berhasil dibatalkan.');
    }

    private function buildSnapshots(int $employeeId, ?int $supEmpId, ?int $appEmpId): array
    {
        $db       = Database::connect();
        $empModel = new EmployeeModel();

        $empRow = $db->table('employees e')
            ->select('e.*, p.name AS position_name, p.parent_position_id, wu.name AS work_unit_name')
            ->join('positions p', 'p.id = e.position_id', 'left')
            ->join('work_units wu', 'wu.id = p.work_unit_id', 'left')
            ->where('e.id', $employeeId)
            ->get()
            ->getRowArray();

        $supervisorRow = null;
        if ($supEmpId) {
            $supervisorRow = $db->table('employees')->where('id', $supEmpId)->get()->getRowArray();
        } elseif (! empty($empRow['parent_position_id'])) {
            // Pelaksana Plt/Plh yang berlaku menggantikan pemangku jabatan atasan
            $supervisorRow = Delegations::holderOfPosition((int) $empRow['parent_position_id']);
        }

        $approverRow = null;
        if ($appEmpId) {
            $approverRow = $db->table('employees')->where('id', $appEmpId)->get()->getRowArray();
        }

        return [
            'position_name'          => $empRow['position_name'] ?? 'Pegawai',
            'work_unit_name'         => $empRow['work_unit_name'] ?? 'Unit Kerja',
            'rank_grade'             => $empRow['rank_grade'] ?? null,
            'supervisor_employee_id' => $supervisorRow ? (int) $supervisorRow['id'] : null,
            'supervisor_name'        => $supervisorRow ? $empModel->formatDisplayName($supervisorRow) : null,
            'supervisor_nip'         => $supervisorRow['nip'] ?? null,
            'approver_employee_id'   => $approverRow ? (int) $approverRow['id'] : null,
            'approver_name'          => $approverRow ? $empModel->formatDisplayName($approverRow) : null,
            'approver_nip'           => $approverRow['nip'] ?? null,
            'approver_role_label'    => $approverRow ? 'Pejabat Berwenang (PyB)' : null,
        ];
    }

    private function getActiveEmployees(int $excludeId): array
    {
        $db   = Database::connect();
        $rows = $db->table('employees e')
            ->select('e.id, e.nip, e.full_name, e.front_title, e.back_title, p.name AS position_name')
            ->join('positions p', 'p.id = e.position_id', 'left')
            ->where('e.is_active', 1)
            ->where('e.id !=', $excludeId)
            ->orderBy('e.full_name', 'ASC')
            ->get()
            ->getResultArray();
        $empModel = new EmployeeModel();

        foreach ($rows as &$r) {
            $r['display_name'] = $empModel->formatDisplayName($r);
        }
        unset($r);

        return $rows;
    }

    private const ALLOWED_EXT = ['pdf', 'jpg', 'jpeg', 'png'];

    private function hasValidAttachment(): bool
    {
        foreach ($this->request->getFileMultiple('attachments') ?: [] as $file) {
            if ($this->isAcceptableUpload($file)) {
                return true;
            }
        }

        return false;
    }

    private function isAcceptableUpload($file): bool
    {
        return $file->isValid()
            && ! $file->hasMoved()
            && $file->getSizeByUnit('kb') <= 5120
            && in_array(strtolower($file->guessExtension() ?? ''), self::ALLOWED_EXT, true);
    }

    private function handleAttachments(int $leaveRequestId): void
    {
        $files = $this->request->getFileMultiple('attachments');
        if (! $files) {
            return;
        }

        $uploadDir = WRITEPATH . 'uploads/leaves/' . $leaveRequestId;
        if (! is_dir($uploadDir)) {
            @mkdir($uploadDir, 0755, true);
        }

        $attModel = new LeaveAttachmentModel();

        foreach ($files as $file) {
            if (! $this->isAcceptableUpload($file)) {
                continue;
            }

            $mime       = (string) $file->getMimeType();
            $size       = (int) $file->getSize();
            $label      = mb_substr((string) $file->getClientName(), 0, 150);
            $storedName = $file->getRandomName();
            $file->move($uploadDir, $storedName);

            // Kolom sesuai skema: document_label, file_path, mime_type, file_size_bytes, uploaded_at
            $attModel->insert([
                'leave_request_id' => $leaveRequestId,
                'document_label'   => $label,
                'file_path'        => 'writable/uploads/leaves/' . $leaveRequestId . '/' . $storedName,
                'mime_type'        => $mime,
                'file_size_bytes'  => $size,
                'uploaded_at'      => date('Y-m-d H:i:s'),
            ]);
        }
    }

    private function generateRequestNumber(int $year): string
    {
        $model = new LeaveRequestModel();

        for ($i = 0; $i < 5; $i++) {
            $number = "CT-{$year}-" . strtoupper(bin2hex(random_bytes(3)));
            if (! $model->where('request_number', $number)->first()) {
                return $number;
            }
        }

        throw new \RuntimeException('Gagal membuat nomor pengajuan unik.');
    }

    private function nullIfEmpty(mixed $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * Hari pertama >= hari ini yang bukan Sabtu, Minggu, maupun hari libur.
     */
    private function nextWorkingDayFromToday(): string
    {
        $calc     = new LeaveCalculator();
        $year     = (int) date('Y');
        $holidays = $calc->getHolidayDates($year, $year + 1);

        $cursor = date('Y-m-d');
        while (true) {
            $dow = (int) date('N', strtotime($cursor));
            if ($dow < 6 && ! isset($holidays[$cursor])) {
                return $cursor;
            }
            $cursor = date('Y-m-d', strtotime($cursor . ' +1 day'));
        }
    }
}
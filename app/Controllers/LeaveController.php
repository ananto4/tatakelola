<?php

namespace App\Controllers;

use App\Libraries\LeaveCalculator;
use App\Models\EmployeeModel;
use App\Models\LeaveAttachmentModel;
use App\Models\LeaveRequestModel;
use App\Models\LeaveTypeModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;
use Throwable;

class LeaveController extends Controller
{
    public function index()
    {
        helper(['url']);

        $db         = Database::connect();
        $session    = session();
        $employeeId = $session->get('employee_id') ? (int) $session->get('employee_id') : null;
        $userRole   = (string) ($session->get('user_role') ?? 'employee');
        $status     = trim((string) ($this->request->getGet('status') ?? ''));
        $year       = (int) date('Y');

        $builder = $db->table('leave_requests lr')
            ->select('lr.*, lt.name AS leave_type_name, lt.code AS leave_type_code, e.nip, e.full_name, e.front_title, e.back_title')
            ->join('leave_types lt', 'lt.id = lr.leave_type_id', 'left')
            ->join('employees e', 'e.id = lr.employee_id', 'left')
            ->orderBy('lr.id', 'DESC');

        if (! in_array($userRole, ['admin', 'hr_verifier'], true)) {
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

        $leaveTypes     = (new LeaveTypeModel())->where('is_active', 1)->orderBy('id', 'ASC')->findAll();
        $balanceSummary = (new LeaveCalculator())->getAvailableAnnualBalance($employeeId, (int) date('Y'));
        $pejabatList    = $this->getActiveEmployees($employeeId);

        return view('panel/leaves/form', [
            'title'          => 'Ajukan Cuti — Tata Kelola',
            'pageHeading'    => 'Form Pengajuan Cuti',
            'activeMenu'     => 'leaves',
            'leaveTypes'     => $leaveTypes,
            'balanceSummary' => $balanceSummary,
            'pejabatList'    => $pejabatList,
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

        $rules = [
            'leave_type_id'        => 'required|is_natural_no_zero',
            'start_date'           => 'required|valid_date[Y-m-d]',
            'end_date'             => 'required|valid_date[Y-m-d]',
            'reason'               => 'required|min_length[5]|max_length[1000]',
            'leave_address'        => 'required|min_length[3]|max_length[500]',
            'phone_number'         => 'permit_empty|max_length[30]',
            'supervisor_emp_id'    => 'permit_empty|is_natural_no_zero',
            'approver_emp_id'      => 'permit_empty|is_natural_no_zero',
            'submit_action'        => 'required|in_list[draft,submit]',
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

        $calc        = new LeaveCalculator();
        $workingDays = $calc->countWorkingDays($startDate, $endDate);
        if ($workingDays <= 0) {
            return redirect()->back()->withInput()
                ->with('error', 'Rentang tanggal yang dipilih tidak mengandung hari kerja efektif.');
        }

        $maxDays = (int) ($leaveType['max_days_per_request'] ?? 0);
        if ($maxDays > 0 && $workingDays > $maxDays) {
            return redirect()->back()->withInput()
                ->with('error', "Jumlah hari kerja ({$workingDays} hari) melebihi batas maksimal per pengajuan untuk {$leaveType['name']} ({$maxDays} hari).");
        }

        $submitAction = (string) $this->request->getPost('submit_action');
        $year         = (int) substr($startDate, 0, 4);
        $isAnnual     = ($leaveType['code'] ?? '') === 'CT' || (bool) ($leaveType['deducts_annual_balance'] ?? false);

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
                'request_number'                => $reqNumber,
                'employee_id'                   => $employeeId,
                'leave_type_id'                 => (int) $leaveType['id'],
                'leave_year'                    => $year,
                'start_date'                    => $startDate,
                'end_date'                      => $endDate,
                'working_days_count'            => $workingDays,
                'reason'                        => trim((string) $this->request->getPost('reason')),
                'leave_address'                 => trim((string) $this->request->getPost('leave_address')),
                'phone_number'                  => $this->nullIfEmpty($this->request->getPost('phone_number')),
                'status'                        => $status,
                'snapshot_position_name'        => $snapshots['position_name'],
                'snapshot_work_unit_name'     => $snapshots['work_unit_name'],
                'snapshot_rank_grade'           => $snapshots['rank_grade'],
                'snapshot_supervisor_employee_id' => $snapshots['supervisor_employee_id'],
                'snapshot_supervisor_name'        => $snapshots['supervisor_name'],
                'snapshot_supervisor_nip'         => $snapshots['supervisor_nip'],
                'snapshot_approver_employee_id'   => $snapshots['approver_employee_id'],
                'snapshot_approver_name'          => $snapshots['approver_name'],
                'snapshot_approver_nip'           => $snapshots['approver_nip'],
                'snapshot_approver_role_label'    => $snapshots['approver_role_label'],
                'submitted_at'                  => $submitAction === 'submit' ? date('Y-m-d H:i:s') : null,
            ], true);

            if ($reqId) {
                $this->handleAttachments((int) $reqId, (int) session()->get('user_id'));

                // Simpan rincian potongan FIFO di session flash bila perlu audit lanjutan
                if ($submitAction === 'submit' && $isAnnual) {
                    session()->setFlashdata("deduction_{$reqId}", $deductions);
                }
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
        $userRole   = (string) ($session->get('user_role') ?? 'employee');

        $isOwner = $employeeId !== null && (int) $request['employee_id'] === $employeeId;
        $isStaff = in_array($userRole, ['admin', 'hr_verifier', 'approver'], true);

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

        return view('panel/leaves/show', [
            'title'       => 'Detail Cuti ' . $request['request_number'] . ' — Tata Kelola',
            'pageHeading' => 'Detail Pengajuan Cuti',
            'activeMenu'  => 'leaves',
            'request'     => $request,
            'attachments' => $attachments,
            'approvals'   => $approvals,
            'canCancel'   => $isOwner && in_array($request['status'], ['draft', 'pending_supervisor', 'pending_hr', 'pending_approver', 'revision_needed'], true),
        ]);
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

        $leaveType = (new LeaveTypeModel())->find((int) $request['leave_type_id']);
        $isAnnual  = $leaveType && (($leaveType['code'] ?? '') === 'CT' || (bool) ($leaveType['deducts_annual_balance'] ?? false));

        $db = Database::connect();
        $db->transStart();

        try {
            $reqModel->update($id, [
                'status'       => 'cancelled',
                'cancelled_at' => date('Y-m-d H:i:s'),
            ]);

            // Jika sebelumnya sudah diajukan (bukan draft) dan memotong saldo cuti tahunan, kembalikan seluruhnya ke N
            if ($request['status'] !== 'draft' && $isAnnual) {
                $calc = new LeaveCalculator();
                $calc->refundAnnualBalance(
                    (int) $request['employee_id'],
                    (int) $request['leave_year'],
                    0,
                    0,
                    (int) $request['working_days_count']
                );
            }

            $db->transComplete();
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
            $supervisorRow = $db->table('employees')
                ->where('position_id', (int) $empRow['parent_position_id'])
                ->where('is_active', 1)
                ->get()
                ->getRowArray();
        }

        $approverRow = null;
        if ($appEmpId) {
            $approverRow = $db->table('employees')->where('id', $appEmpId)->get()->getRowArray();
        }

        return [
            'position_name'          => $empRow['position_name'] ?? 'Pegawai',
            'work_unit_name'       => $empRow['work_unit_name'] ?? 'Unit Kerja',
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
        $db       = Database::connect();
        $rows     = $db->table('employees e')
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

    private function handleAttachments(int $leaveRequestId, ?int $userId): void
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
            if (! $file->isValid() || $file->hasMoved()) {
                continue;
            }

            if ($file->getSizeByUnit('kb') > 5120) {
                continue;
            }

            $storedName = $file->getRandomName();
            $file->move($uploadDir, $storedName);

            $attModel->insert([
                'leave_request_id' => $leaveRequestId,
                'original_name'    => $file->getClientName(),
                'stored_path'      => 'writable/uploads/leaves/' . $leaveRequestId . '/' . $storedName,
                'mime_type'        => (string) $file->getMimeType(),
                'file_size'        => (int) $file->getSize(),
                'uploaded_by'      => $userId,
            ]);
        }
    }

    private function generateRequestNumber(int $year): string
    {
        $suffix = strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));

        return "CT-{$year}-{$suffix}";
    }

    private function nullIfEmpty(mixed $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed === '' ? null : $trimmed;
    }
}
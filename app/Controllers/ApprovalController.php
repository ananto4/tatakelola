<?php

namespace App\Controllers;

use App\Libraries\LeaveCalculator;
use App\Models\EmployeeModel;
use App\Models\LeaveApprovalModel;
use App\Models\LeaveRequestModel;
use App\Models\LeaveTypeModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;
use Throwable;

class ApprovalController extends Controller
{
    public function index()
    {
        helper(['url']);

        $db         = Database::connect();
        $session    = session();
        $employeeId = $session->get('employee_id') ? (int) $session->get('employee_id') : null;
        $userRole   = strtolower((string) ($session->get('user_role') ?? 'employee'));
        $tab        = trim((string) ($this->request->getGet('tab') ?? 'queue'));

        $builder = $db->table('leave_requests lr')
            ->select('lr.*, lt.name AS leave_type_name, lt.code AS leave_type_code, e.nip, e.full_name, e.front_title, e.back_title')
            ->join('leave_types lt', 'lt.id = lr.leave_type_id', 'left')
            ->join('employees e', 'e.id = lr.employee_id', 'left')
            ->orderBy('lr.submitted_at', 'ASC')
            ->orderBy('lr.id', 'DESC');

        if ($tab === 'history') {
            $builder->whereIn('lr.status', ['approved', 'rejected', 'revision_needed', 'postponed', 'cancelled']);
            if ($userRole === 'approver' && $employeeId) {
                $builder->where('lr.snapshot_approver_employee_id', $employeeId);
            }
        } else {
            // Antrean aktif sesuai peran / pejabat
            $builder->whereIn('lr.status', ['pending_supervisor', 'pending_hr', 'pending_approver']);

            if ($userRole === 'approver' && $employeeId) {
                $builder->groupStart()
                    ->where('lr.snapshot_approver_employee_id', $employeeId)
                    ->orWhere('lr.snapshot_supervisor_employee_id', $employeeId)
                ->groupEnd();
            } elseif (! in_array($userRole, ['admin', 'hr_verifier'], true)) {
                if ($employeeId) {
                    $builder->where('lr.snapshot_supervisor_employee_id', $employeeId);
                } else {
                    $builder->where('1 = 0', null, false);
                }
            }
        }

        $requests = $builder->get()->getResultArray();
        $empModel = new EmployeeModel();

        foreach ($requests as &$req) {
            $req['employee_display_name'] = ! empty($req['full_name'])
                ? $empModel->formatDisplayName($req)
                : '-';
            $req['can_act'] = $this->canActOnRequest($req, $userRole, $employeeId);
        }
        unset($req);

        return view('panel/approvals/index', [
            'title'       => 'Persetujuan Cuti — Tata Kelola',
            'pageHeading' => 'Antrean & Riwayat Persetujuan Cuti',
            'activeMenu'  => 'approvals',
            'requests'    => $requests,
            'tab'         => $tab === 'history' ? 'history' : 'queue',
        ]);
    }

    public function detail(int $id)
    {
        helper(['url', 'form']);

        $db      = Database::connect();
        $request = $db->table('leave_requests lr')
            ->select('lr.*, lt.name AS leave_type_name, lt.code AS leave_type_code, lt.deducts_annual_quota, e.nip, e.full_name, e.front_title, e.back_title')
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
        $userRole   = strtolower((string) ($session->get('user_role') ?? 'employee'));

        $empModel                    = new EmployeeModel();
        $request['employee_display_name'] = ! empty($request['full_name'])
            ? $empModel->formatDisplayName($request)
            : '-';

        $approvals = $db->table('leave_approvals la')
            ->select('la.*, e.full_name AS actor_name, e.nip AS actor_nip')
            ->join('employees e', 'e.id = la.actor_employee_id', 'left')
            ->where('la.leave_request_id', $id)
            ->orderBy('la.id', 'ASC')
            ->get()
            ->getResultArray();

        $balanceSummary = (new LeaveCalculator())->getAvailableAnnualBalance(
            (int) $request['employee_id'],
            (int) $request['leave_year']
        );

        return view('panel/approvals/detail', [
            'title'          => 'Proses Persetujuan ' . $request['request_number'] . ' — Tata Kelola',
            'pageHeading'    => 'Proses Persetujuan Cuti',
            'activeMenu'     => 'approvals',
            'request'        => $request,
            'approvals'      => $approvals,
            'balanceSummary' => $balanceSummary,
            'canAct'         => $this->canActOnRequest($request, $userRole, $employeeId),
        ]);
    }

    public function decide(int $id)
    {
        helper(['url', 'form']);

        $rules = [
            'decision' => 'required|in_list[approved,rejected,revision_needed,postponed]',
            'notes'    => 'permit_empty|max_length[1000]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $decision = (string) $this->request->getPost('decision');
        $notes    = trim((string) ($this->request->getPost('notes') ?? ''));

        if (in_array($decision, ['rejected', 'revision_needed', 'postponed'], true) && $notes === '') {
            return redirect()->back()->withInput()
                ->with('error', 'Catatan/alasan wajib diisi apabila menolak, meminta revisi, atau menangguhkan cuti.');
        }

        $reqModel = new LeaveRequestModel();
        $request  = $reqModel->find($id);
        if (! $request) {
            throw PageNotFoundException::forPageNotFound('Data pengajuan cuti tidak ditemukan.');
        }

        $session    = session();
        $employeeId = $session->get('employee_id') ? (int) $session->get('employee_id') : null;
        $userRole   = strtolower((string) ($session->get('user_role') ?? 'employee'));

        if (! $this->canActOnRequest($request, $userRole, $employeeId)) {
            return redirect()->to(site_url('panel/persetujuan'))
                ->with('error', 'Anda tidak memiliki wewenang untuk memproses pengajuan pada tahap ini.');
        }

        $currentStatus = (string) $request['status'];
        $stage         = $this->resolveStageFromStatus($currentStatus);
        $nextStatus    = $this->resolveNextStatus($currentStatus, $decision);

        $leaveType = (new LeaveTypeModel())->find((int) $request['leave_type_id']);
        $isAnnual  = $leaveType && (
            ($leaveType['code'] ?? '') === 'CT'
            || ! empty($leaveType['deducts_annual_quota'])
        );

        $db = Database::connect();
        $db->transStart();

        try {
            $updateReq = [
                'status' => $nextStatus,
            ];

            if ($nextStatus === 'approved') {
                $updateReq['approved_at'] = date('Y-m-d H:i:s');
            } elseif ($nextStatus === 'rejected') {
                $updateReq['rejected_at'] = date('Y-m-d H:i:s');
            }

            $reqModel->update($id, $updateReq);

            $approvalModel = new LeaveApprovalModel();
            $approvalModel->insert([
                'leave_request_id'  => $id,
                'actor_employee_id' => $employeeId,
                'stage'             => $stage,
                'decision'          => $decision,
                'notes'             => $notes !== '' ? $notes : null,
                'acted_at'          => date('Y-m-d H:i:s'),
            ]);

            // Kembalikan kuota cuti tahunan jika pengajuan ditolak
            if ($decision === 'rejected' && $isAnnual) {
                (new LeaveCalculator())->refundAnnualBalance(
                    (int) $request['employee_id'],
                    (int) $request['leave_year'],
                    0,
                    0,
                    (int) $request['working_days_count']
                );
            }

            $db->transComplete();

            if (! $db->transStatus()) {
                throw new \RuntimeException('Transaksi persetujuan cuti gagal.');
            }
        } catch (Throwable $e) {
            log_message('error', 'Approval decide error: ' . $e->getMessage());

            return redirect()->back()->withInput()
                ->with('error', 'Terjadi kesalahan saat menyimpan keputusan persetujuan.');
        }

        return redirect()->to(site_url('panel/persetujuan/' . $id))
            ->with('success', 'Keputusan persetujuan berhasil disimpan (status baru: ' . $nextStatus . ').');
    }

    private function canActOnRequest(array $request, string $userRole, ?int $employeeId): bool
    {
        $status = (string) ($request['status'] ?? '');
        if (! in_array($status, ['pending_supervisor', 'pending_hr', 'pending_approver'], true)) {
            return false;
        }

        if ($userRole === 'admin') {
            return true;
        }

        if ($status === 'pending_supervisor') {
            $isSupervisor = $employeeId !== null
                && (int) ($request['snapshot_supervisor_employee_id'] ?? 0) === $employeeId;

            return $isSupervisor || $userRole === 'hr_verifier';
        }

        if ($status === 'pending_hr') {
            return $userRole === 'hr_verifier';
        }

        if ($status === 'pending_approver') {
            $isApprover = $employeeId !== null
                && (int) ($request['snapshot_approver_employee_id'] ?? 0) === $employeeId;

            return $isApprover || $userRole === 'approver';
        }

        return false;
    }

    private function resolveStageFromStatus(string $status): string
    {
        return match ($status) {
            'pending_supervisor' => 'supervisor',
            'pending_hr'         => 'hr_verifier',
            'pending_approver'   => 'approver',
            default              => 'supervisor',
        };
    }

    private function resolveNextStatus(string $currentStatus, string $decision): string
    {
        if (in_array($decision, ['rejected', 'revision_needed', 'postponed'], true)) {
            return $decision;
        }

        // Jika decision === 'approved'
        return match ($currentStatus) {
            'pending_supervisor' => 'pending_hr',
            'pending_hr'         => 'pending_approver',
            'pending_approver'   => 'approved',
            default              => 'approved',
        };
    }
}
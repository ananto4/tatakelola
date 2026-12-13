<?php

namespace App\Controllers;

use App\Libraries\VersionCheck;
use App\Models\AnnualLeaveBalanceModel;
use CodeIgniter\Controller;
use Config\Database;

class Dashboard extends Controller
{
    public function index()
    {
        helper(['url']);

        $db          = Database::connect();
        $session     = session();
        $employeeId  = $session->get('employee_id');
        $currentYear = (int) date('Y');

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

        $versionInfo = (new VersionCheck())->localVersion();

        return view('panel/dashboard', [
            'title'                => 'Dashboard — Tata Kelola',
            'pageHeading'          => 'Dashboard Tata Kelola',
            'activeMenu'           => 'dashboard',
            'currentYear'          => $currentYear,
            'balanceRow'           => $balanceRow,
            'remainingDays'        => $remainingDays,
            'pendingApprovalCount' => $pendingApprovalCount,
            'activeEmployeesCount' => $activeEmployeesCount,
            'recentRequests'       => $recentRequests,
            'versionInfo'          => $versionInfo,
            'serverNow'            => date('Y-m-d H:i:s'),
            'serverTimezone'       => app_timezone(),
            'serverTimestamp'      => time(),
        ]);
    }
}
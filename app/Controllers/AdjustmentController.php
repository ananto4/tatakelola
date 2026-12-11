<?php

namespace App\Controllers;

use App\Libraries\LeaveCalculator;
use App\Libraries\LeavePermitService;
use App\Libraries\Notifier;
use App\Models\EmployeeModel;
use App\Models\LeaveAdjustmentModel;
use App\Models\LeaveRequestModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;
use Throwable;

/**
 * Keputusan verifikator SDM atas permohonan pembatalan / pemendekan cuti.
 * Route dibatasi role admin & hr_verifier.
 */
class AdjustmentController extends Controller
{
    public function index()
    {
        helper(['url']);

        $tab = $this->request->getGet('tab') === 'history' ? 'history' : 'queue';

        $builder = Database::connect()->table('leave_adjustments a')
            ->select('a.*, lr.request_number, lr.start_date, lr.end_date, lt.name AS leave_type_name, e.nip, e.full_name, e.front_title, e.back_title')
            ->join('leave_requests lr', 'lr.id = a.leave_request_id', 'left')
            ->join('leave_types lt', 'lt.id = lr.leave_type_id', 'left')
            ->join('employees e', 'e.id = a.employee_id', 'left');

        if ($tab === 'history') {
            $builder->whereIn('a.status', ['approved', 'rejected'])->orderBy('a.decided_at', 'DESC');
        } else {
            $builder->where('a.status', 'pending')->orderBy('a.created_at', 'ASC');
        }

        $rows     = $builder->get()->getResultArray();
        $empModel = new EmployeeModel();
        foreach ($rows as &$r) {
            $r['employee_display_name'] = ! empty($r['full_name']) ? $empModel->formatDisplayName($r) : '-';
        }
        unset($r);

        return view('panel/adjustments/index', [
            'title'       => 'Pembatalan / Pemendekan Cuti — Tata Kelola',
            'pageHeading' => 'Pembatalan & Pemendekan Cuti',
            'activeMenu'  => 'adjustments',
            'rows'        => $rows,
            'tab'         => $tab,
        ]);
    }

    public function detail(int $id)
    {
        helper(['url', 'form']);

        $db  = Database::connect();
        $adj = $db->table('leave_adjustments a')
            ->select('a.*, lr.request_number, lr.start_date, lr.end_date, lr.status AS request_status, lr.working_days_count, lr.leave_year, lr.deducted_two_years_ago, lr.deducted_previous_year, lr.deducted_current_year, lt.name AS leave_type_name, e.nip, e.full_name, e.front_title, e.back_title, d.full_name AS decider_name')
            ->join('leave_requests lr', 'lr.id = a.leave_request_id', 'left')
            ->join('leave_types lt', 'lt.id = lr.leave_type_id', 'left')
            ->join('employees e', 'e.id = a.employee_id', 'left')
            ->join('employees d', 'd.id = a.decided_by_employee_id', 'left')
            ->where('a.id', $id)
            ->get()
            ->getRowArray();

        if (! $adj) {
            throw PageNotFoundException::forPageNotFound('Permohonan tidak ditemukan.');
        }

        $adj['employee_display_name'] = ! empty($adj['full_name']) ? (new EmployeeModel())->formatDisplayName($adj) : '-';

        $myEmpId = session()->get('employee_id') ? (int) session()->get('employee_id') : null;

        return view('panel/adjustments/detail', [
            'title'       => 'Detail Permohonan — Tata Kelola',
            'pageHeading' => 'Detail Pembatalan / Pemendekan Cuti',
            'activeMenu'  => 'adjustments',
            'adj'         => $adj,
            'isSelf'      => $myEmpId !== null && (int) $adj['employee_id'] === $myEmpId,
        ]);
    }

    public function decide(int $id)
    {
        helper(['url']);

        $back = redirect()->to(site_url('panel/penyesuaian-cuti/' . $id));
        $db   = Database::connect();
        $adjModel = new LeaveAdjustmentModel();
        $adj  = $adjModel->find($id);

        if (! $adj) {
            return redirect()->to(site_url('panel/penyesuaian-cuti'))->with('error', 'Permohonan tidak ditemukan.');
        }
        if ($adj['status'] !== 'pending') {
            return $back->with('error', 'Permohonan ini sudah diputuskan.');
        }

        $myEmpId = session()->get('employee_id') ? (int) session()->get('employee_id') : null;
        if ($myEmpId !== null && (int) $adj['employee_id'] === $myEmpId) {
            return $back->with('error', 'Anda tidak dapat memutuskan permohonan Anda sendiri. Minta verifikator lain atau admin.');
        }

        $decision = (string) $this->request->getPost('decision');
        $notes    = trim((string) $this->request->getPost('notes'));

        if (! in_array($decision, ['approved', 'rejected'], true)) {
            return $back->with('error', 'Keputusan tidak valid.');
        }
        if ($decision === 'rejected' && mb_strlen($notes) < 5) {
            return $back->with('error', 'Catatan wajib diisi saat menolak permohonan.');
        }

        $now = date('Y-m-d H:i:s');
        $db->transStart();

        try {
            // Klaim permohonan secara atomik: hanya satu keputusan yang bisa berhasil
            $db->table('leave_adjustments')
                ->where('id', $id)
                ->where('status', 'pending')
                ->update([
                    'status'                 => $decision,
                    'decided_by_employee_id' => $myEmpId,
                    'decision_notes'         => $notes !== '' ? $notes : null,
                    'decided_at'             => $now,
                    'updated_at'             => $now,
                ]);

            if ($db->affectedRows() !== 1) {
                $db->transRollback();

                return $back->with('error', 'Permohonan sudah diputuskan oleh petugas lain.');
            }

            if ($decision === 'approved') {
                $reqModel = new LeaveRequestModel();
                $request  = $reqModel->find((int) $adj['leave_request_id']);

                if (! $request
                    || $request['status'] !== 'approved'
                    || (int) $request['working_days_count'] !== (int) $adj['original_days']
                ) {
                    throw new \RuntimeException('Data cuti sudah berubah sejak permohonan diajukan.');
                }

                $calc = new LeaveCalculator();

                if ($adj['type'] === 'cancel') {
                    $reqModel->update((int) $request['id'], [
                        'status'       => 'cancelled',
                        'completed_at' => $now,
                    ]);
                    $refunded = $calc->refundPartial($request, (int) $adj['original_days']);

                    // Cuti dibatalkan pasca-persetujuan: cabut Surat Izin Cuti agar QR tidak lagi valid.
                    (new LeavePermitService())->revokeForRequest(
                        (int) $request['id'],
                        'Pengajuan cuti dibatalkan melalui penyesuaian yang disetujui SDM.'
                    );
                } else {
                    $reqModel->update((int) $request['id'], [
                        'end_date'           => $adj['actual_end_date'],
                        'working_days_count' => (int) $adj['used_days'],
                    ]);
                    $refunded = $calc->refundPartial($request, (int) $adj['refund_days']);
                }

                $db->table('leave_adjustments')->where('id', $id)->update([
                    'refunded_two_years_ago' => $refunded['n2'],
                    'refunded_previous_year' => $refunded['n1'],
                    'refunded_current_year'  => $refunded['n'],
                ]);
            }

            $db->transComplete();

            if (! $db->transStatus()) {
                throw new \RuntimeException('Transaksi gagal.');
            }
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'Adjustment decide error: ' . $e->getMessage());

            return $back->with('error', 'Gagal memproses keputusan: ' . $e->getMessage());
        }

        try {
            $actorId  = session()->get('user_id') ? (int) session()->get('user_id') : null;
            $ownerEmp = (int) ($adj['employee_id'] ?? 0);
            if ($ownerEmp > 0) {
                $isApproved = $decision === 'approved';
                Notifier::notifyEmployees(
                    [$ownerEmp],
                    $isApproved ? 'adjustment.approved' : 'adjustment.rejected',
                    'Permohonan penyesuaian cuti ' . ($isApproved ? 'disetujui' : 'ditolak'),
                    $isApproved
                        ? 'Permohonan ' . ($adj['type'] === 'cancel' ? 'pembatalan' : 'pemendekan')
                            . ' cuti Anda disetujui dan saldo telah disesuaikan.'
                        : 'Permohonan penyesuaian cuti Anda ditolak.'
                            . ($notes !== '' ? ' Catatan: ' . mb_substr($notes, 0, 200) : ''),
                    Notifier::relativePath(site_url('panel/cuti/' . (int) $adj['leave_request_id'])),
                    $actorId,
                    ['leave_request_id' => (int) $adj['leave_request_id'], 'adjustment_id' => (int) $id]
                );
            }
        } catch (Throwable $e) {
            log_message('warning', 'Notifikasi adjustment.decided gagal: ' . $e->getMessage());
        }

        return redirect()->to(site_url('panel/penyesuaian-cuti'))
            ->with('success', $decision === 'approved'
                ? 'Permohonan disetujui dan saldo cuti telah disesuaikan.'
                : 'Permohonan ditolak.');
    }
}
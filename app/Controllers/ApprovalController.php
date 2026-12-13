<?php

namespace App\Controllers;

use App\Libraries\Delegations;
use App\Libraries\LeaveCalculator;
use App\Libraries\Notifier;
use App\Models\EmployeeModel;
use App\Models\LeaveApprovalModel;
use App\Models\LeaveRequestModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;
use Throwable;

class ApprovalController extends Controller
{
    /** Nilai ENUM kolom leave_approvals.stage di database. */
    private const STAGE_ENUM = [
        'supervisor'  => 'SUPERVISOR',
        'hr_verifier' => 'HR_VERIFIER',
        'approver'    => 'FINAL_APPROVER',
    ];

    public function index()
    {
        helper(['url']);

        $db         = Database::connect();
        $session    = session();
        $employeeId = $session->get('employee_id') ? (int) $session->get('employee_id') : null;
        $tab        = trim((string) ($this->request->getGet('tab') ?? 'queue'));
        $seesAll    = can('leave.verify');
        $canIssue   = can('leave.permit.issue');

        $builder = $db->table('leave_requests lr')
            ->select('lr.*, lt.name AS leave_type_name, lt.code AS leave_type_code, e.nip, e.full_name, e.front_title, e.back_title,
                      lp.id AS permit_id, lp.permit_number, lp.document_status AS permit_status')
            ->join('leave_types lt', 'lt.id = lr.leave_type_id', 'left')
            ->join('employees e', 'e.id = lr.employee_id', 'left')
            ->join('leave_permits lp', 'lp.leave_request_id = lr.id', 'left')
            ->orderBy('lr.submitted_at', 'ASC')
            ->orderBy('lr.id', 'DESC');

        if ($tab === 'approved') {
            // Daftar cuti yang sudah disetujui. Tab ini hanya untuk pemegang
            // leave.permit.issue agar nomor surat bisa diinput dari menu
            // Persetujuan Cuti; menampilkan SEMUA approved, bukan hanya
            // snapshot pejabatnya. Pemegang leave.verify juga melihatnya
            // karena $seesAll.
            $builder->where('lr.status', 'approved');

            if (! $seesAll && ! $canIssue) {
                $builder->where('1 = 0', null, false);
            }
        } elseif ($tab === 'history') {
            $builder->whereIn('lr.status', ['approved', 'rejected', 'revision_needed', 'postponed', 'cancelled']);
            if (! $seesAll) {
                if ($employeeId) {
                    $ids = $this->myOfficialIds($employeeId);
                    $builder->groupStart()
                        ->whereIn('lr.snapshot_approver_employee_id', $ids)
                        ->orWhereIn('lr.snapshot_supervisor_employee_id', $ids);
                    // Pemegang leave.permit.issue juga melihat SEMUA cuti
                    // approved di riwayat (untuk menerbitkan surat), bukan
                    // hanya yang snapshot pejabatnya dirinya.
                    if ($canIssue) {
                        $builder->orWhere('lr.status', 'approved');
                    }
                    $builder->groupEnd();
                } else {
                    $builder->groupStart()
                        ->where('1 = 0', null, false);
                    if ($canIssue) {
                        $builder->orWhere('lr.status', 'approved');
                    }
                    $builder->groupEnd();
                }
            }
        } else {
            // Antrean aktif sesuai peran / pejabat
            $builder->whereIn('lr.status', ['pending_supervisor', 'pending_hr', 'pending_approver']);

            if (! $seesAll) {
                if ($employeeId) {
                    // Pengajuan yang ditujukan kepada saya, atau kepada pejabat yang sedang saya gantikan (Plt/Plh/delegasi)
                    $ids = $this->myOfficialIds($employeeId);
                    $builder->groupStart()
                        ->whereIn('lr.snapshot_approver_employee_id', $ids)
                        ->orWhereIn('lr.snapshot_supervisor_employee_id', $ids)
                        ->groupEnd();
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
            $req['can_act'] = $this->canActOnRequest($req, $employeeId);
            // Substatus surat untuk cuti yang sudah disetujui final.
            $req['permit_unissued'] = (string) ($req['status'] ?? '') === 'approved'
                && empty($req['permit_id']);
            $req['permit_revoked'] = (string) ($req['status'] ?? '') === 'approved'
                && (string) ($req['permit_status'] ?? '') === 'REVOKED';
            $req['can_issue_permit'] = $req['permit_unissued'] && can('leave.permit.issue');
        }
        unset($req);

        // Jumlah surat izin yang belum terbit untuk badge orange di tab
        // Disetujui: hanya dihitung pada tab itu dan hanya tampil bagi
        // pemegang leave.permit.issue (definisi sama dengan substatus
        // "Belum Terbit" di atas).
        $approvedUnissuedCount = 0;
        if ($tab === 'approved' && $canIssue) {
            foreach ($requests as $req) {
                if (! empty($req['permit_unissued'])) {
                    $approvedUnissuedCount++;
                }
            }

            // Tab Disetujui: paling atas daftar = yang belum terbit surat
            // izinnya. Urutan lain (submitted_at ASC, id DESC dari query)
            // dipertahankan sebagai urutan sekunder lewat sort stabil;
            // dilakukan di PHP karena orderBy() builder tertambah paling
            // akhir sehingga CASE tidak bisa mendahului urutan bawaan.
            $approved = array_values($requests);
            usort($approved, static function (array $a, array $b): int {
                $au = ! empty($a['permit_unissued']) ? 0 : 1;
                $bu = ! empty($b['permit_unissued']) ? 0 : 1;

                return $au <=> $bu;
            });
            $requests = $approved;
        }

        return view('panel/approvals/index', [
            'title'       => 'Persetujuan Cuti — Tata Kelola',
            'pageHeading' => 'Antrean & Riwayat Persetujuan Cuti',
            'activeMenu'  => 'approvals',
            'requests'    => $requests,
            'tab'         => in_array($tab, ['history', 'approved'], true) ? $tab : 'queue',
            'canIssuePermit' => $canIssue,
            'approvedUnissuedCount' => $approvedUnissuedCount,
            'canSeeAll'      => $seesAll,
        ]);
    }

    public function detail(int $id)
    {
        helper(['url', 'form']);

        $db      = Database::connect();
        $request = $db->table('leave_requests lr')
            ->select('lr.*, lt.name AS leave_type_name, lt.code AS leave_type_code, lt.deducts_annual_quota, e.nip, e.full_name, e.front_title, e.back_title,
                      lp.id AS permit_id, lp.permit_number, lp.document_status AS permit_status')
            ->join('leave_types lt', 'lt.id = lr.leave_type_id', 'left')
            ->join('employees e', 'e.id = lr.employee_id', 'left')
            ->join('leave_permits lp', 'lp.leave_request_id = lr.id', 'left')
            ->where('lr.id', $id)
            ->get()
            ->getRowArray();

        if (! $request) {
            throw PageNotFoundException::forPageNotFound('Data pengajuan cuti tidak ditemukan.');
        }

        $session    = session();
        $employeeId = $session->get('employee_id') ? (int) $session->get('employee_id') : null;
        $canIssue   = can('leave.permit.issue');
        $seesAll    = can('leave.verify');

        // Detail hanya untuk antrean yang terlihat: pemegang leave.verify,
        // pejabat pada snapshot (termasuk Plt/Plh), atau — untuk cuti yang
        // sudah approved — pemegang leave.permit.issue.
        $isOfficial = $employeeId !== null
            && (
                in_array((int) ($request['snapshot_approver_employee_id'] ?? 0), $this->myOfficialIds($employeeId), true)
                || in_array((int) ($request['snapshot_supervisor_employee_id'] ?? 0), $this->myOfficialIds($employeeId), true)
            );
        $isApprovedForIssue = $canIssue && (string) ($request['status'] ?? '') === 'approved';
        if (! $seesAll && ! $isOfficial && ! $isApprovedForIssue) {
            throw PageNotFoundException::forPageNotFound('Data pengajuan cuti tidak ditemukan.');
        }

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

        $leaveYear = ! empty($request['leave_year'])
            ? (int) $request['leave_year']
            : (int) substr((string) ($request['start_date'] ?? date('Y-m-d')), 0, 4);

        $balanceSummary = (new LeaveCalculator())->getAvailableAnnualBalance(
            (int) $request['employee_id'],
            $leaveYear
        );

        return view('panel/approvals/detail', [
            'title'          => 'Proses Persetujuan ' . $request['request_number'] . ' — Tata Kelola',
            'pageHeading'    => 'Proses Persetujuan Cuti',
            'activeMenu'     => 'approvals',
            'request'        => $request,
            'approvals'      => $approvals,
            'balanceSummary' => $balanceSummary,
            'canAct'         => $this->canActOnRequest($request, $employeeId),
            'canIssuePermit' => (string) ($request['status'] ?? '') === 'approved'
                && empty($request['permit_id'])
                && can('leave.permit.issue'),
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

        if (! $this->canActOnRequest($request, $employeeId)) {
            return redirect()->to(site_url('panel/persetujuan'))
                ->with('error', 'Anda tidak memiliki wewenang untuk memproses pengajuan pada tahap ini.');
        }

        $currentStatus = (string) $request['status'];
        $stage         = $this->resolveStageFromStatus($currentStatus);
        $nextStatus    = $this->resolveNextStatus($currentStatus, $decision);

        $db = Database::connect();
        $db->transStart();

        try {
            $updateReq = [
                'status' => $nextStatus,
            ];

            // Tabel leave_requests memakai completed_at untuk penyelesaian (disetujui / ditolak)
            if (in_array($nextStatus, ['approved', 'rejected'], true)) {
                $updateReq['completed_at'] = date('Y-m-d H:i:s');
            }
            $updateReq['updated_at'] = date('Y-m-d H:i:s');

            // Update bersyarat: hanya berhasil jika status belum berubah oleh orang lain
            // (mencegah persetujuan ganda / pengembalian saldo ganda).
            $db->table('leave_requests')
                ->where('id', $id)
                ->where('status', $currentStatus)
                ->update($updateReq);

            if ($db->affectedRows() !== 1) {
                $db->transRollback();

                return redirect()->to(site_url('panel/persetujuan/' . $id))
                    ->with('error', 'Status pengajuan sudah berubah. Muat ulang halaman lalu coba lagi.');
            }

            $approvalModel = new LeaveApprovalModel();
            $approvalModel->insert([
                'leave_request_id'  => $id,
                'actor_employee_id' => $employeeId,
                'stage'             => self::STAGE_ENUM[$stage] ?? 'SUPERVISOR',
                'decision'          => strtoupper($decision),
                'notes'             => $notes !== '' ? $notes : null,
                'acted_at'          => date('Y-m-d H:i:s'),
            ]);

            // Saldo yang sudah dipotong saat pengajuan dikembalikan ke pos aslinya (N-2/N-1/N)
            // bila cuti ditolak, perlu revisi, atau ditangguhkan. Pengajuan yang disetujui tetap memotong.
            if (in_array($decision, ['rejected', 'revision_needed', 'postponed'], true)) {
                (new LeaveCalculator())->refundForRequest($request);
            }

            // Catatan: Surat Izin Cuti TIDAK diterbitkan otomatis di sini.
            // Penomoran manual oleh pejabat berwenang/admin lewat
            // LeavePermitController::issue() setelah status approved.

            $db->transComplete();

            if (! $db->transStatus()) {
                throw new \RuntimeException('Transaksi persetujuan cuti gagal.');
            }
        } catch (Throwable $e) {
            log_message('error', 'Approval decide error: ' . $e->getMessage());

            return redirect()->back()->withInput()
                ->with('error', 'Terjadi kesalahan saat menyimpan keputusan persetujuan.');
        }

        // Notifikasi inbox pasca-keputusan (v1.0.25). Kegagalan tidak
        // menggagalkan keputusan yang sudah tersimpan.
        try {
            $actorUserId  = session()->get('user_id') ? (int) session()->get('user_id') : null;
            $reqNumber    = (string) ($request['request_number'] ?? ('#' . $id));
            $detailUrl    = Notifier::relativePath(site_url('panel/persetujuan/' . $id));
            $ownerUrl     = Notifier::relativePath(site_url('panel/cuti/' . $id));
            $typeMap      = [
                'approved'        => 'Disetujui',
                'rejected'        => 'Ditolak',
                'revision_needed' => 'Perlu revisi',
                'postponed'       => 'Ditangguhkan',
            ];
            $label        = $typeMap[$decision] ?? 'Diproses';
            $stageLabel   = [
                'supervisor'  => 'atasan langsung',
                'hr_verifier' => 'verifikator SDM',
                'approver'    => 'pejabat berwenang',
            ][$stage] ?? 'petugas';
            $data         = ['leave_request_id' => (int) $id];

            if ($nextStatus === 'pending_hr' && $decision === 'approved') {
                Notifier::notifyPermissionHolders(
                    'leave.verify',
                    'leave.forwarded_hr',
                    'Pengajuan cuti menunggu verifikasi SDM',
                    $reqNumber . ' telah mendapat pertimbangan atasan langsung dan kini menunggu verifikasi SDM.',
                    $detailUrl,
                    $actorUserId,
                    $data
                );
            } elseif ($nextStatus === 'pending_approver' && $decision === 'approved') {
                $approverEmpId = (int) ($request['snapshot_approver_employee_id'] ?? 0);
                if ($approverEmpId > 0) {
                    Notifier::notifyEmployees(
                        [$approverEmpId],
                        'leave.forwarded_approver',
                        'Pengajuan cuti menunggu keputusan Anda',
                        $reqNumber . ' telah lolos verifikasi SDM dan menunggu keputusan pejabat berwenang.',
                        $detailUrl,
                        $actorUserId,
                        $data
                    );
                } else {
                    Notifier::notifyPermissionHolders(
                        'leave.approve.final',
                        'leave.forwarded_approver',
                        'Pengajuan cuti menunggu keputusan pejabat berwenang',
                        $reqNumber . ' telah lolos verifikasi SDM dan menunggu keputusan pejabat berwenang.',
                        $detailUrl,
                        $actorUserId,
                        $data
                    );
                }
            }

            // Pemohon selalu diberi tahu perubahan status apa pun.
            $ownerEmpId = (int) ($request['employee_id'] ?? 0);
            if ($ownerEmpId > 0) {
                $body = $decision === 'approved'
                    ? 'Pengajuan cuti ' . $reqNumber . ' (' . $label . ') oleh ' . $stageLabel . '. Status terkini: ' . $nextStatus . '.'
                    : 'Pengajuan cuti ' . $reqNumber . ' ' . mb_strtolower($label) . ' oleh ' . $stageLabel
                        . ($notes !== '' ? '. Catatan: ' . mb_substr($notes, 0, 200) : '.') . ' Status: ' . $nextStatus . '.';
                $isFinal = in_array($nextStatus, ['approved', 'rejected', 'revision_needed', 'postponed'], true);
                Notifier::notifyEmployees(
                    [$ownerEmpId],
                    $isFinal ? 'leave.decided_final' : 'leave.progress',
                    'Pembaruan pengajuan cuti ' . $reqNumber . ': ' . $label,
                    $body,
                    $ownerUrl,
                    $actorUserId,
                    $data
                );
            }
        } catch (Throwable $e) {
            log_message('warning', 'Notifikasi approval gagal: ' . $e->getMessage());
        }

        return redirect()->to(site_url('panel/persetujuan/' . $id))
            ->with('success', 'Keputusan persetujuan berhasil disimpan (status baru: ' . $nextStatus . ').');
    }

    /**
     * Id pegawai yang pengajuannya boleh saya tangani sebagai pejabat: diri saya sendiri
     * ditambah pemangku jabatan yang sedang saya gantikan lewat Plt/Plh/delegasi yang berlaku.
     *
     * @return list<int>
     */
    private function myOfficialIds(int $employeeId): array
    {
        return array_merge([$employeeId], Delegations::activeActingFor($employeeId));
    }

    private function canActOnRequest(array $request, ?int $employeeId): bool
    {
        $status = (string) ($request['status'] ?? '');
        if (! in_array($status, ['pending_supervisor', 'pending_hr', 'pending_approver'], true)) {
            return false;
        }

        // Tidak boleh memutuskan pengajuan cuti milik sendiri (relevan untuk akun multi-role)
        if ($employeeId !== null && (int) ($request['employee_id'] ?? 0) === $employeeId) {
            return false;
        }

        if ($status === 'pending_supervisor') {
            $isSupervisor = $employeeId !== null
                && in_array((int) ($request['snapshot_supervisor_employee_id'] ?? 0), $this->myOfficialIds($employeeId), true);

            return $isSupervisor || can('leave.approve.supervisor');
        }

        if ($status === 'pending_hr') {
            return can('leave.verify');
        }

        if ($status === 'pending_approver') {
            $isApprover = $employeeId !== null
                && in_array((int) ($request['snapshot_approver_employee_id'] ?? 0), $this->myOfficialIds($employeeId), true);

            return $isApprover || can('leave.approve.final');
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
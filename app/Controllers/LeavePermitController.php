<?php

namespace App\Controllers;

use App\Libraries\LeaveCalculator;
use App\Libraries\LeaveFormDocx;
use App\Libraries\LeavePermitPdf;
use App\Libraries\LeavePermitService;
use App\Models\EmployeeModel;
use App\Models\LeavePermitModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;
use Throwable;

/**
 * Surat Izin Cuti resmi di panel.
 *
 * - Lihat/cetak: owner atau pemegang leave.view.all.
 * - Terbitkan (penomoran manual): hanya leave.permit.issue — nomor yang
 *   diinput petugas terkunci setelah terbit dan tidak dapat diubah.
 * - PDF: digenerate server-side (format Word) dengan QR tertanam.
 */
class LeavePermitController extends Controller
{
    public function show(int $id)
    {
        helper(['url']);

        $request = $this->loadRequest($id);
        $this->assertCanView($request, $id);

        if ((string) $request['status'] !== 'approved') {
            return redirect()->to(site_url('panel/cuti/' . $id))
                ->with('error', 'Surat izin cuti baru tersedia setelah pengajuan disetujui final.');
        }

        $permit = (new LeavePermitModel())->where('leave_request_id', $id)->first();
        $svc = new LeavePermitService();

        $canIssue = can('leave.permit.issue');
        $signatoryData = $this->signatoryData($permit);

        // Bila belum terbit: tampilkan form penerbitan manual (hanya bagi yang berwenang).
        if ($permit === null) {
            if (! $canIssue) {
                return redirect()->to(site_url('panel/cuti/' . $id))
                    ->with('error', 'Surat izin cuti belum diterbitkan oleh pejabat berwenang.');
            }

            return view('panel/leaves/permit_issue', [
                'title'            => 'Terbitkan Surat Izin Cuti — ' . app_name(),
                'pageHeading'      => 'Terbitkan Surat Izin Cuti',
                'activeMenu'       => 'leaves',
                'request'          => $request,
                'candidates'       => $svc->signatoryCandidates($request),
                'defaultSignatory' => $svc->defaultSignatoryId($request),
                'today'            => date('Y-m-d'),
                'formatDate'       => static fn (?string $d): string => LeaveFormDocx::formatDate($d),
            ]);
        }

        $displayName   = (new EmployeeModel())->formatDisplayName($request);
        $signatoryName = $signatoryData['name'];
        $hasPdf        = ! empty($permit['pdf_file_path']);
        $wordData      = $this->wordData($request, $signatoryData);

        return view('panel/leaves/permit', [
            'title'           => 'Surat Izin Cuti ' . (string) $permit['permit_number'] . ' — ' . app_name(),
            'pageHeading'     => 'Surat Izin Cuti',
            'activeMenu'      => 'leaves',
            'request'         => $request,
            'permit'          => $permit,
            'displayName'     => $displayName,
            'signatoryName'   => $signatoryName,
            'signatoryNip'    => $signatoryData['nip'],
            'signatoryPos'    => (string) ($permit['signatory_position_snapshot'] ?? ''),
            'verifyUrl'       => site_url('verify-leave/' . $permit['verification_token']),
            'institutionName' => institution('institution_name', app_name()),
            'institutionCity' => institution_city(),
            'hasPdf'          => $hasPdf,
            'tenure'          => $wordData['tenure'],
            'balances'        => $wordData['balances'],
            'supervisor'      => $wordData['supervisor'],
            'approver'        => $wordData['approver'],
            'formatDate'      => static fn (?string $d): string => LeaveFormDocx::formatDate($d),
        ]);
    }

    /**
     * Terbitkan surat dengan nomor manual. Hanya leave.permit.issue.
     */
    public function issue(int $id)
    {
        helper(['url']);

        if (! can('leave.permit.issue')) {
            return redirect()->to(site_url('panel/cuti/' . $id))
                ->with('error', 'Anda tidak berhak menerbitkan surat izin cuti.');
        }

        $rules = [
            'permit_number'         => 'required|max_length[150]',
            'issued_date'           => 'required|valid_date[Y-m-d]',
            'signatory_employee_id' => 'required|is_natural_no_zero',
            'pdf_paper'             => 'permit_empty|in_list[F4,A4]',
        ];
        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $request = $this->loadRequest($id);

        try {
            $svc = new LeavePermitService();
            $permit = $svc->issueManually($request, [
                'permit_number'         => (string) $this->request->getPost('permit_number'),
                'issued_date'           => (string) $this->request->getPost('issued_date'),
                'signatory_employee_id' => (int) $this->request->getPost('signatory_employee_id'),
                'pdf_paper'             => LeavePermitService::normalizePaper((string) $this->request->getPost('pdf_paper')),
            ]);
        } catch (Throwable $e) {
            log_message('error', 'LeavePermit issue error: ' . $e->getMessage());

            return redirect()->back()->withInput()
                ->with('error', $e->getMessage());
        }

        // Generate PDF segera agar nomor & QR langsung tertanam; kegagalan
        // PDF tidak membatalkan penerbitan (dapat digenerate ulang via /pdf).
        try {
            $this->generatePdf($permit, $request);
        } catch (Throwable $e) {
            log_message('error', 'LeavePermit PDF generate error: ' . $e->getMessage());
        }

        return redirect()->to(site_url('panel/cuti/' . $id . '/surat'))
            ->with('success', 'Surat Izin Cuti ' . (string) $permit['permit_number'] . ' berhasil diterbitkan. Nomor terkunci dan tidak dapat diubah.');
    }

    /**
     * Unduh PDF surat izin. Generate ulang bila file belum ada / hilang.
     */
    public function pdf(int $id)
    {
        helper(['url']);

        $request = $this->loadRequest($id);
        $this->assertCanView($request, $id);

        $permit = (new LeavePermitModel())->where('leave_request_id', $id)->first();
        if ($permit === null) {
            return redirect()->to(site_url('panel/cuti/' . $id))
                ->with('error', 'Surat izin cuti belum terbit untuk pengajuan ini.');
        }

        // Selalu generate ulang agar desain/isi PDF mengikuti data terkini
        // (mis. setelah perubahan format); hash SHA-256 di database ikut
        // diperbarui mengikuti file hasil generate. Bila generate gagal,
        // pakai file tersimpan terakhir bila ada.
        try {
            $path = $this->generatePdf($permit, $request)['path'];
        } catch (Throwable $e) {
            log_message('error', 'LeavePermit PDF generate error: ' . $e->getMessage());
            $path = (new LeavePermitPdf())->storedPath($permit);
            if ($path === null) {
                return redirect()->to(site_url('panel/cuti/' . $id . '/surat'))
                    ->with('error', 'Gagal membuat PDF surat izin cuti. Bila pembuat PDF server (Dompdf) tidak tersedia di hosting ini, unggah ulang folder vendor/dompdf dari paket aplikasi, lalu coba lagi. PDF yang sudah tersimpan sebelumnya tetap dapat diunduh.');
            }
        }

        $filename = 'Surat-Izin-Cuti-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $permit['permit_number']) . '.pdf';
        $bytes = file_get_contents($path);
        if ($bytes === false) {
            return redirect()->to(site_url('panel/cuti/' . $id . '/surat'))
                ->with('error', 'File PDF surat izin cuti tidak dapat dibaca.');
        }

        return $this->response
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setHeader('Content-Length', (string) strlen($bytes))
            ->setHeader('Cache-Control', 'private, no-store')
            ->setBody($bytes);
    }

    /**
     * @param array<string,mixed> $permit
     * @param array<string,mixed> $request
     * @return array{path:string, sha256:string, size:int}
     */
    private function generatePdf(array $permit, array $request): array
    {
        $signatory = $this->signatoryData($permit);
        $request   = array_merge($request, $this->wordData($request, $signatory));
        $request['display_name'] = (new EmployeeModel())->formatDisplayName($request);
        $request['nip_select'] = $request['nip'] ?? '';

        $institution = [
            'name'      => institution('institution_name', app_name()),
            'parent_n1' => institution('parent_unit_n1_name'),
            'parent_n2' => institution('parent_unit_n2_name'),
            'address'   => institution('address'),
            'city'      => institution_city(),
            'logo_path' => institution('logo_path'),
        ];

        return (new LeavePermitPdf())->renderAndStore(
            $permit,
            $request,
            ['name' => $signatory['name'] ?? '', 'nip' => (string) ($signatory['nip'] ?? '')],
            $institution,
            site_url('verify-leave/' . $permit['verification_token'])
        );
    }

    /**
     * @return array<string,mixed>
     */
    private function loadRequest(int $id): array
    {
        $db      = Database::connect();
        $request = $db->table('leave_requests lr')
            ->select('lr.*, lt.name AS leave_type_name, lt.code AS leave_type_code, e.nip, e.full_name, e.front_title, e.back_title, e.appointment_date')
            ->join('leave_types lt', 'lt.id = lr.leave_type_id', 'left')
            ->join('employees e', 'e.id = lr.employee_id', 'left')
            ->where('lr.id', $id)
            ->get()
            ->getRowArray();

        if (! $request) {
            throw PageNotFoundException::forPageNotFound('Data pengajuan cuti tidak ditemukan.');
        }

        return $request;
    }

    /**
     * Data turunan untuk tampilan formulir gaya Word: masa kerja pegawai,
     * sisa cuti per tahun, serta keputusan atasan langsung & pejabat
     * berwenang (keputusan terakhir per tahap). Logika sama dengan
     * LeaveController::wordForm() agar Surat Izin Cuti konsisten
     * dengan Formulir Word yang diunduh pegawai.
     *
     * @param array<string,mixed>              $request
     * @param array{name:?string,nip:?string} $signatory
     * @return array{tenure:string,balances:list<array{label:string,sisa:string,ket:string}>,supervisor:array{decision:string,notes:string,name:string,nip:string},approver:array{decision:string,notes:string,name:string,nip:string}}
     */
    private function wordData(array $request, array $signatory = []): array
    {
        $refDate = substr((string) ($request['submitted_at'] ?? $request['created_at'] ?? date('Y-m-d')), 0, 10);
        $tenure  = '';
        if (! empty($request['appointment_date'])) {
            try {
                $diff   = (new \DateTimeImmutable((string) $request['appointment_date']))->diff(new \DateTimeImmutable($refDate));
                $tenure = $diff->y . ' tahun ' . $diff->m . ' bulan';
            } catch (Throwable) {
                $tenure = '';
            }
        }

        $leaveYear = (int) ($request['leave_year'] ?: substr((string) ($request['start_date'] ?? date('Y-m-d')), 0, 4));
        $avail     = (new LeaveCalculator())->getAvailableAnnualBalance((int) $request['employee_id'], $leaveYear);
        $balances  = [];
        foreach ([
            [$leaveYear - 2, 'rem_n2', 'deducted_two_years_ago'],
            [$leaveYear - 1, 'rem_n1', 'deducted_previous_year'],
            [$leaveYear,     'rem_n',  'deducted_current_year'],
        ] as [$yr, $remKey, $dedKey]) {
            $taken       = (int) ($request[$dedKey] ?? 0);
            $balances[]  = [
                'label' => (string) $yr,
                'sisa'  => $avail['found'] ? (string) ((int) $avail[$remKey] + $taken) : '',
                'ket'   => $taken > 0 ? 'diambil ' . $taken . ' hari' : '',
            ];
        }

        $decisionMap = ['APPROVED' => 'approved', 'REVISION_NEEDED' => 'change', 'POSTPONED' => 'postponed', 'REJECTED' => 'rejected'];
        $latest      = static function (array $rows, string $stage) use ($decisionMap): array {
            foreach ($rows as $r) {
                if (($r['stage'] ?? '') === $stage) {
                    return ['decision' => $decisionMap[(string) ($r['decision'] ?? '')] ?? '', 'notes' => (string) ($r['notes'] ?? '')];
                }
            }

            return ['decision' => '', 'notes' => ''];
        };
        $approvals = Database::connect()->table('leave_approvals')
            ->where('leave_request_id', (int) $request['id'])
            ->orderBy('id', 'DESC')
            ->get()
            ->getResultArray();

        $supervisor = $latest($approvals, 'SUPERVISOR') + [
            'name' => (string) ($request['snapshot_supervisor_name'] ?? ''),
            'nip'  => (string) ($request['snapshot_supervisor_nip'] ?? ''),
        ];
        $approver = $latest($approvals, 'FINAL_APPROVER') + [
            'name' => (string) ($signatory['name'] ?? $request['snapshot_approver_name'] ?? ''),
            'nip'  => (string) ($signatory['nip'] ?? $request['snapshot_approver_nip'] ?? ''),
        ];

        return [
            'tenure'     => $tenure,
            'balances'   => $balances,
            'supervisor' => $supervisor,
            'approver'   => $approver,
        ];
    }

    /**
     * @param array<string,mixed> $request
     */
    private function assertCanView(array $request, int $id): void
    {
        $employeeId = session()->get('employee_id') ? (int) session()->get('employee_id') : null;
        $isOwner    = $employeeId !== null && (int) $request['employee_id'] === $employeeId;

        if (! $isOwner && ! can('leave.view.all') && ! can('leave.permit.issue')) {
            throw PageNotFoundException::forPageNotFound('Data pengajuan cuti tidak ditemukan.');
        }
    }

    /**
     * @param array<string,mixed>|null $permit
     * @return array{name:?string, nip:?string}
     */
    private function signatoryData(?array $permit): array
    {
        if ($permit === null) {
            return ['name' => null, 'nip' => null];
        }

        $row = Database::connect()->table('employees e')
            ->select('e.full_name, e.front_title, e.back_title, e.nip, p.name AS position_name')
            ->join('positions p', 'p.id = e.position_id', 'left')
            ->where('e.id', (int) $permit['signatory_employee_id'])
            ->get()
            ->getRowArray();

        if ($row === null) {
            return ['name' => null, 'nip' => null];
        }

        return [
            'name' => (new EmployeeModel())->formatDisplayName($row),
            'nip'  => $row['nip'] ?? null,
        ];
    }
}

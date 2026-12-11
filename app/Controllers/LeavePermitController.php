<?php

namespace App\Controllers;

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

        $pdf = new LeavePermitPdf();
        $path = $pdf->storedPath($permit);
        if ($path === null) {
            try {
                $result = $this->generatePdf($permit, $request);
                $path = $result['path'];
            } catch (Throwable $e) {
                log_message('error', 'LeavePermit PDF generate error: ' . $e->getMessage());

                return redirect()->to(site_url('panel/cuti/' . $id . '/surat'))
                    ->with('error', 'Gagal membuat PDF surat izin cuti. Coba lagi beberapa saat.');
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
        $request['display_name'] = (new EmployeeModel())->formatDisplayName($request);
        $request['nip_select'] = $request['nip'] ?? '';

        $institution = [
            'name'      => institution('institution_name', app_name()),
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
            ->select('lr.*, lt.name AS leave_type_name, lt.code AS leave_type_code, e.nip, e.full_name, e.front_title, e.back_title')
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

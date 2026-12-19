<?php

namespace App\Controllers;

use App\Libraries\AuditLog;
use App\Libraries\JobWorkloadService;
use App\Libraries\WorkloadReportDocx;
use App\Libraries\WorkloadReportPdf;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;

/**
 * Analisis Beban Kerja (ABK). Akses modul dibatasi filter pada rute;
 * hak tiap tindakan status diperiksa di JobWorkloadService::ROLES_FOR.
 */
class WorkloadController extends Controller
{
    private ?JobWorkloadService $service = null;

    public function index()
    {
        helper(['url', 'form']);

        $db        = Database::connect();
        $unitId    = (int) ($this->request->getGet('unit') ?? 0);
        $keyword   = trim((string) ($this->request->getGet('q') ?? ''));

        return view('panel/workload/index', [
            'title'         => 'Analisis Beban Kerja — Tata Kelola',
            'pageHeading'   => 'Analisis Beban Kerja (ABK)',
            'activeMenu'    => 'abk',
            'periods'       => $this->service()->periods($unitId > 0 ? $unitId : null, $keyword),
            'workUnits'     => $db->table('work_units')->orderBy('name', 'ASC')->get()->getResultArray(),
            'filters'       => ['unit' => $unitId, 'q' => $keyword],
            'defaultYear'   => (int) date('Y'),
        ]);
    }

    public function store()
    {
        helper(['url', 'form']);

        if (! $this->validate([
            'work_unit_id' => 'required|is_natural_no_zero',
            'year'         => 'required|integer',
        ])) {
            return redirect()->to(site_url('panel/abk'))
                ->with('error', 'Unit kerja dan tahun periode wajib diisi.');
        }

        $result = $this->service()->createPeriod(
            (int) $this->request->getPost('work_unit_id'),
            (int) $this->request->getPost('year'),
            (int) ($this->request->getPost('effective_minutes_per_year') ?? 75000),
            (float) ($this->request->getPost('allowance_percent') ?? 0),
            $this->actorId()
        );

        if (! $result['ok']) {
            return redirect()->to(site_url('panel/abk'))->with('error', $result['message']);
        }

        AuditLog::record('workload_period.create', 'workload_period', (int) $result['id'], []);

        return redirect()->to(site_url('panel/abk/' . (int) $result['id']))
            ->with('success', $result['message']);
    }

    public function show(int $id)
    {
        helper(['url', 'form']);

        $period = $this->service()->loadPeriod($id);
        if (! $period) {
            throw PageNotFoundException::forPageNotFound('Data periode ABK tidak ditemukan.');
        }

        $role = $this->currentRole();

        return view('panel/workload/show', [
            'title'                => 'Detail Periode ABK — Tata Kelola',
            'pageHeading'          => 'Periode ABK ' . (int) $period['year'],
            'activeMenu'           => 'abk',
            'period'               => $period,
            'history'              => $this->service()->history($id),
            'availableTransitions' => $this->service()->availableTransitions((string) $period['status'], $role),
            'availablePositions'   => $this->service()->availablePositions($id),
        ]);
    }

    public function position(int $wlPosId)
    {
        helper(['url', 'form']);

        $pos = $this->service()->loadPosition($wlPosId);
        if (! $pos) {
            throw PageNotFoundException::forPageNotFound('Data jabatan ABK tidak ditemukan.');
        }

        return view('panel/workload/position', [
            'title'       => 'Hitung ABK — ' . $pos['position_name'],
            'pageHeading' => 'ABK: ' . $pos['position_name'],
            'activeMenu'  => 'abk',
            'pos'         => $pos,
            'dataSources' => JobWorkloadService::DATA_SOURCES,
        ]);
    }

    public function addPosition(int $periodId)
    {
        helper(['url', 'form']);

        $positionId = (int) ($this->request->getPost('position_id') ?? 0);
        if ($positionId <= 0) {
            return redirect()->to(site_url('panel/abk/' . $periodId))
                ->with('error', 'Pilih jabatan terlebih dahulu.');
        }

        $result = $this->service()->addPosition($periodId, $positionId);

        AuditLog::record('workload_position.add', 'workload_period', $periodId, ['position_id' => $positionId, 'ok' => (bool) $result['ok']]);

        return redirect()->to(site_url('panel/abk/' . $periodId))
            ->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    public function removePosition(int $periodId, int $wlPosId)
    {
        helper(['url']);

        $result = $this->service()->removePosition($wlPosId);

        AuditLog::record('workload_position.remove', 'workload_period', $periodId, ['ok' => (bool) $result['ok']]);

        return redirect()->to(site_url('panel/abk/' . $periodId))
            ->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    public function updatePosition(int $wlPosId)
    {
        helper(['url', 'form']);

        $pos = $this->service()->loadPosition($wlPosId);
        if (! $pos) {
            throw PageNotFoundException::forPageNotFound('Data jabatan ABK tidak ditemukan.');
        }

        $result = $this->service()->savePosition($wlPosId, (array) $this->request->getPost());

        AuditLog::record('workload_position.update', 'workload_period', (int) $pos['workload_period_id'], ['ok' => (bool) $result['ok']]);

        if (! $result['ok']) {
            return redirect()->to(site_url('panel/abk/posisi/' . $wlPosId))
                ->with('error', $result['message'])
                ->withInput();
        }

        return redirect()->to(site_url('panel/abk/posisi/' . $wlPosId))
            ->with('success', $result['message']);
    }

    public function calculateAll(int $periodId)
    {
        helper(['url']);

        $result = $this->service()->recalculateAll($periodId);

        AuditLog::record('workload_period.calculate', 'workload_period', $periodId, []);

        return redirect()->to(site_url('panel/abk/' . $periodId))
            ->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    public function transition(int $id)
    {
        helper(['url', 'form']);

        $to    = (string) $this->request->getPost('to');
        $notes = trim((string) $this->request->getPost('notes'));

        $result = $this->service()->transitionPeriod($id, $to, $this->actorId(), $this->currentRole(), $notes);

        AuditLog::record('workload_period.' . $to, 'workload_period', $id, [
            'ok'    => (bool) $result['ok'],
            'notes' => $notes,
        ]);

        $redirect = redirect()->to(site_url('panel/abk/' . $id));

        if (! $result['ok']) {
            return $redirect->with('error', $result['message'])->with('errors', $result['problems'] ?? []);
        }

        return $redirect->with('success', $result['message']);
    }

    public function delete(int $id)
    {
        helper(['url']);

        $result = $this->service()->deletePeriod($id);

        AuditLog::record('workload_period.delete', 'workload_period', $id, ['ok' => (bool) $result['ok']]);

        return redirect()->to(site_url('panel/abk'))
            ->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    /** Printout Word (DOCX) dokumen ABK periode — A4 landscape. */
    public function reportWord(int $id)
    {
        helper(['url']);

        $period = $this->service()->loadPeriod($id);
        if (! $period) {
            throw PageNotFoundException::forPageNotFound('Data periode ABK tidak ditemukan.');
        }

        $docx = (new WorkloadReportDocx())->buildReport(
            $period,
            (array) $period['positions'],
            $this->institutionData(),
            $this->reportMeta($period)
        );

        $file = 'ABK-' . $this->unitSlug((string) ($period['work_unit_name'] ?? '')) . '-' . (int) $period['year'] . '.docx';

        AuditLog::record('workload_period.export.word', 'workload_period', $id, []);

        return $this->response
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $file . '"')
            ->setHeader('Content-Length', (string) strlen($docx))
            ->setHeader('Cache-Control', 'private, no-store')
            ->setBody($docx);
    }

    /** Printout PDF dokumen ABK periode — A4 landscape (fallback halaman cetak). */
    public function reportPdf(int $id)
    {
        helper(['url']);

        $period = $this->service()->loadPeriod($id);
        if (! $period) {
            throw PageNotFoundException::forPageNotFound('Data periode ABK tidak ditemukan.');
        }

        $result = (new WorkloadReportPdf())->render(
            $period,
            (array) $period['positions'],
            $this->reportMeta($period)
        );

        $file = 'ABK-' . $this->unitSlug((string) ($period['work_unit_name'] ?? '')) . '-' . (int) $period['year'] . '.pdf';

        AuditLog::record('workload_period.export.pdf', 'workload_period', $id, []);

        if (! $result['isPdf']) {
            // Dompdf tidak tersedia di hosting: halaman cetak browser.
            return $this->response
                ->setHeader('Content-Type', 'text/html; charset=UTF-8')
                ->setHeader('Cache-Control', 'private, no-store')
                ->setBody($result['output']);
        }

        return $this->response
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $file . '"')
            ->setHeader('Content-Length', (string) strlen($result['output']))
            ->setHeader('Cache-Control', 'private, no-store')
            ->setBody($result['output']);
    }

    // ------------------------------------------------------------------

    /** @return array<string,string> */
    private function institutionData(): array
    {
        $val = static function (string $key, string $default = ''): string {
            if (function_exists('institution')) {
                return institution($key, $default);
            }

            return $default;
        };

        return [
            'name'      => $val('institution_name', app_name()),
            'parent_n1' => $val('parent_unit_n1_name'),
            'parent_n2' => $val('parent_unit_n2_name'),
            'address'   => $val('address'),
            'city'      => $val('city'),
        ];
    }

    /** @param array<string,mixed> $period */
    private function reportMeta(array $period): array
    {
        $available = (float) $period['effective_minutes_per_year'] * (1 + (float) $period['allowance_percent'] / 100);
        $inst      = $this->institutionData();

        return [
            'institutionName'    => $inst['name'],
            'institutionAddress' => $inst['address'],
            'city'               => $inst['city'],
            'statusLabel'        => JobWorkloadService::STATUS_LABELS[(string) $period['status']] ?? (string) $period['status'],
            'availableMinutes'   => number_format($available, 2, ',', '.'),
            'generatedAt'        => date('d-m-Y H:i:s'),
            'printedDate'        => date('d-m-Y'),
        ];
    }

    private function unitSlug(string $name): string
    {
        $s = preg_replace('/[^A-Za-z0-9]+/', '-', $name) ?? '';

        return trim($s, '-') !== '' ? trim($s, '-') : 'unit';
    }

    private function service(): JobWorkloadService
    {
        return $this->service ??= new JobWorkloadService();
    }

    private function actorId(): ?int
    {
        $id = (int) session()->get('employee_id');

        return $id > 0 ? $id : null;
    }

    /**
     * Peran sistem pelaku diambil dari employees.system_role, di-cache ke
     * session agar tidak query DB berulang dalam satu request.
     */
    private function currentRole(): string
    {
        $employeeId = (int) session()->get('employee_id');
        if ($employeeId <= 0) {
            return '';
        }

        $cacheKey = 'system_role_' . $employeeId;
        $cached   = session()->get($cacheKey);
        if ($cached !== null) {
            return (string) $cached;
        }

        $row = Database::connect()->table('employees')
            ->select('system_role')
            ->where('id', $employeeId)
            ->get()->getRowArray();

        $role = (string) ($row['system_role'] ?? '');
        session()->set($cacheKey, $role);

        return $role;
    }
}

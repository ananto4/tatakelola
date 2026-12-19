<?php

namespace App\Controllers;

use App\Libraries\AuditLog;
use App\Libraries\JobAnalysisService;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;

/**
 * Analisis Jabatan (Anjab). Akses modul dibatasi filter pada rute;
 * hak tiap tindakan status diperiksa di JobAnalysisService::ROLES_FOR.
 */
class JobAnalysisController extends Controller
{
    private ?JobAnalysisService $service = null;

    public function index()
    {
        helper(['url', 'form']);

        $db      = Database::connect();
        $keyword = trim((string) ($this->request->getGet('q') ?? ''));
        $status  = trim((string) ($this->request->getGet('status') ?? ''));

        $builder = $db->table('job_analyses ja')
            ->select('ja.*, p.name AS position_name, p.code AS position_code, p.echelon_level, wu.name AS work_unit_name')
            ->join('positions p', 'p.id = ja.position_id')
            ->join('work_units wu', 'wu.id = p.work_unit_id', 'left')
            ->orderBy('wu.name', 'ASC')
            ->orderBy('p.display_order', 'ASC')
            ->orderBy('p.name', 'ASC')
            ->orderBy('ja.version', 'DESC');

        if ($keyword !== '') {
            $builder->groupStart()
                ->like('p.name', $keyword)
                ->orLike('p.code', $keyword)
                ->orLike('wu.name', $keyword)
            ->groupEnd();
        }

        if (isset(JobAnalysisService::STATUS_LABELS[$status])) {
            $builder->where('ja.status', $status);
        }

        $withoutAnjab = $db->table('positions p')
            ->where('p.is_active', 1)
            ->where('NOT EXISTS (SELECT 1 FROM job_analyses x WHERE x.position_id = p.id)', null, false)
            ->countAllResults();

        return view('panel/job_analyses/index', [
            'title'              => 'Analisis Jabatan — Tata Kelola',
            'pageHeading'        => 'Analisis Jabatan (Anjab)',
            'activeMenu'         => 'anjab',
            'analyses'           => $builder->get()->getResultArray(),
            'filters'            => ['q' => $keyword, 'status' => $status],
            'availablePositions' => $this->positionsWithoutWorkingVersion(),
            'withoutAnjab'       => $withoutAnjab,
        ]);
    }

    /** Membuat draft anjab baru untuk sebuah jabatan, lalu masuk ke form isian. */
    public function store()
    {
        helper(['url', 'form']);

        if (! $this->validate(['position_id' => 'required|is_natural_no_zero'])) {
            return redirect()->to(site_url('panel/anjab'))
                ->with('error', 'Pilih jabatan terlebih dahulu.');
        }

        $positionId = (int) $this->request->getPost('position_id');
        $result     = $this->service()->createDraft($positionId, $this->actorId());

        if (! $result['ok']) {
            return redirect()->to(site_url('panel/anjab'))->with('error', $result['message']);
        }

        AuditLog::record('job_analysis.create', 'job_analysis', (int) $result['id'], ['position_id' => $positionId]);

        return redirect()->to(site_url('panel/anjab/' . (int) $result['id'] . '/edit'))
            ->with('success', $result['message']);
    }

    public function show(int $id)
    {
        helper(['url', 'form']);

        $analysis = $this->service()->load($id);
        if (! $analysis) {
            throw PageNotFoundException::forPageNotFound('Data anjab tidak ditemukan.');
        }

        $role = $this->currentRole();

        return view('panel/job_analyses/show', [
            'title'                => 'Detail Anjab — Tata Kelola',
            'pageHeading'          => 'Detail Analisis Jabatan',
            'activeMenu'           => 'anjab',
            'analysis'             => $analysis,
            'history'              => $this->service()->history($id),
            'availableTransitions' => $this->service()->availableTransitions((string) $analysis['status'], $role),
            'canNewVersion'        => $analysis['status'] === 'approved'
                && ! $this->service()->hasWorkingVersion((int) $analysis['position_id']),
        ]);
    }

    public function edit(int $id)
    {
        helper(['url', 'form']);

        $analysis = $this->service()->load($id);
        if (! $analysis) {
            throw PageNotFoundException::forPageNotFound('Data anjab tidak ditemukan.');
        }

        if ($analysis['status'] !== 'draft') {
            return redirect()->to(site_url('panel/anjab/' . $id))
                ->with('error', 'Hanya anjab berstatus Draft yang dapat diedit. Buat versi baru untuk merevisi anjab yang sudah disahkan.');
        }

        return view('panel/job_analyses/form', [
            'title'       => 'Isi Anjab — Tata Kelola',
            'pageHeading' => 'Isi Analisis Jabatan',
            'activeMenu'  => 'anjab',
            'analysis'    => $analysis,
            'positions'   => $this->getActivePositions(),
        ]);
    }

    public function update(int $id)
    {
        helper(['url', 'form']);

        $result = $this->service()->saveContent($id, (array) $this->request->getPost());

        if (! $result['ok']) {
            return redirect()->to(site_url('panel/anjab/' . $id . '/edit'))
                ->with('error', $result['message'])
                ->withInput();
        }

        AuditLog::record('job_analysis.update', 'job_analysis', $id, []);

        if ((string) $this->request->getPost('action') === 'submit') {
            $submit = $this->service()->transition($id, 'submitted', $this->actorId(), $this->currentRole());

            AuditLog::record('job_analysis.submitted', 'job_analysis', $id, ['ok' => $submit['ok']]);

            if ($submit['ok']) {
                return redirect()->to(site_url('panel/anjab/' . $id))
                    ->with('success', 'Anjab berhasil diajukan untuk diverifikasi.');
            }

            // Isi sudah tersimpan, hanya pengajuan yang tertahan.
            return redirect()->to(site_url('panel/anjab/' . $id . '/edit'))
                ->with('error', 'Draft tersimpan, tetapi belum dapat diajukan. ' . $submit['message'])
                ->with('errors', $submit['problems'] ?? []);
        }

        return redirect()->to(site_url('panel/anjab/' . $id . '/edit'))
            ->with('success', $result['message']);
    }

    /** Ajukan / verifikasi / sahkan / kembalikan ke draft. */
    public function transition(int $id)
    {
        helper(['url', 'form']);

        $to    = (string) $this->request->getPost('to');
        $notes = trim((string) $this->request->getPost('notes'));

        $result = $this->service()->transition($id, $to, $this->actorId(), $this->currentRole(), $notes);

        AuditLog::record('job_analysis.' . $to, 'job_analysis', $id, [
            'ok'    => (bool) $result['ok'],
            'notes' => $notes,
        ]);

        $redirect = redirect()->to(site_url('panel/anjab/' . $id));

        if (! $result['ok']) {
            return $redirect->with('error', $result['message'])->with('errors', $result['problems'] ?? []);
        }

        return $redirect->with('success', $result['message']);
    }

    public function newVersion(int $id)
    {
        helper(['url', 'form']);

        $result = $this->service()->newVersion($id, $this->actorId());

        if (! $result['ok']) {
            return redirect()->to(site_url('panel/anjab/' . $id))->with('error', $result['message']);
        }

        AuditLog::record('job_analysis.new_version', 'job_analysis', (int) $result['id'], ['source_id' => $id]);

        return redirect()->to(site_url('panel/anjab/' . (int) $result['id'] . '/edit'))
            ->with('success', $result['message']);
    }

    public function delete(int $id)
    {
        helper(['url']);

        // Hanya admin yang boleh menghapus data anjab.
        $role = $this->currentRole();
        if ($role !== 'admin') {
            return redirect()->to(site_url('panel/anjab'))
                ->with('error', 'Hanya admin yang dapat menghapus data analisis jabatan.');
        }

        $result = $this->service()->delete($id);

        AuditLog::record('job_analysis.delete', 'job_analysis', $id, ['ok' => (bool) $result['ok']]);

        return redirect()->to(site_url('panel/anjab'))
            ->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    // ------------------------------------------------------------------

    private function service(): JobAnalysisService
    {
        return $this->service ??= new JobAnalysisService();
    }

    private function actorId(): ?int
    {
        $id = (int) session()->get('employee_id');

        return $id > 0 ? $id : null;
    }

    /**
     * Peran sistem pelaku diambil dari employees.system_role (employee, hr_verifier,
     * approver, admin). Hasil di-cache ke session agar tidak query DB berulang
     * dalam satu request yang sama.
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

    private function positionsWithoutWorkingVersion(): array
    {
        return Database::connect()->table('positions p')
            ->select('p.id, p.code, p.name, wu.name AS work_unit_name')
            ->join('work_units wu', 'wu.id = p.work_unit_id', 'left')
            ->where('p.is_active', 1)
            ->where("NOT EXISTS (SELECT 1 FROM job_analyses x WHERE x.position_id = p.id AND x.status IN ('draft','submitted','verified'))", null, false)
            ->orderBy('wu.name', 'ASC')
            ->orderBy('p.display_order', 'ASC')
            ->orderBy('p.name', 'ASC')
            ->get()->getResultArray();
    }

    private function getActivePositions(): array
    {
        return Database::connect()->table('positions p')
            ->select('p.id, p.code, p.name, wu.name AS work_unit_name')
            ->join('work_units wu', 'wu.id = p.work_unit_id', 'left')
            ->where('p.is_active', 1)
            ->orderBy('wu.name', 'ASC')
            ->orderBy('p.display_order', 'ASC')
            ->orderBy('p.name', 'ASC')
            ->get()->getResultArray();
    }

    // ------------------------------------------------------------------
    // Printout Word / PDF
    // ------------------------------------------------------------------

    /** Printout Word (DOCX) Formulir Analisis Jabatan per anjab — A4 portrait. */
    public function reportWord(int $id)
    {
        helper(['url']);

        $ja = $this->service()->load($id);
        if (! $ja) {
            throw PageNotFoundException::forPageNotFound('Data anjab tidak ditemukan.');
        }

        $docx = (new \App\Libraries\AnjabReportDocx())->buildReport(
            $ja,
            $this->institutionData(),
            $this->reportMeta($ja)
        );

        $file = 'Anjab-' . $this->positionSlug((string) ($ja['position_name'] ?? '')) . '-v' . (int) ($ja['version'] ?? 1) . '.docx';

        AuditLog::record('job_analysis.export.word', 'job_analysis', $id, []);

        return $this->response
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $file . '"')
            ->setHeader('Content-Length', (string) strlen($docx))
            ->setHeader('Cache-Control', 'private, no-store')
            ->setBody($docx);
    }

    /** Printout PDF Formulir Analisis Jabatan per anjab — A4 portrait. */
    public function reportPdf(int $id)
    {
        helper(['url']);

        $ja = $this->service()->load($id);
        if (! $ja) {
            throw PageNotFoundException::forPageNotFound('Data anjab tidak ditemukan.');
        }

        $result = (new \App\Libraries\AnjabReportPdf())->render(
            $ja,
            $this->reportMeta($ja)
        );

        $file = 'Anjab-' . $this->positionSlug((string) ($ja['position_name'] ?? '')) . '-v' . (int) ($ja['version'] ?? 1) . '.pdf';

        AuditLog::record('job_analysis.export.pdf', 'job_analysis', $id, []);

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

    /** @param array<string,mixed> $ja */
    private function reportMeta(array $ja): array
    {
        $inst = $this->institutionData();
        $labels = \App\Libraries\JobAnalysisService::STATUS_LABELS;
        $status = (string) ($ja['status'] ?? 'draft');

        return [
            'institutionName'    => $inst['name'],
            'institutionAddress' => $inst['address'],
            'city'               => $inst['city'],
            'statusLabel'        => (string) ($labels[$status] ?? $status),
            'generatedAt'        => date('d-m-Y H:i:s'),
            'printedDate'        => date('d-m-Y'),
        ];
    }

    private function positionSlug(string $name): string
    {
        $s = preg_replace('/[^A-Za-z0-9]+/', '-', $name) ?? '';

        return trim($s, '-') !== '' ? trim($s, '-') : 'jabatan';
    }
}
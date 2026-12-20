<?php

namespace App\Controllers;

use App\Libraries\AuditLog;
use App\Libraries\RenjaTemplateService;
use App\Libraries\TravelDocumentDocx;
use App\Models\RenjaActivityModel;
use App\Models\RenjaMatrixModel;
use App\Models\RenjaDocTemplateModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Panel Renja/RKA (Rencana Kerja Anggaran) — matriks rencana kerja per
 * tahun anggaran, tanpa approval.
 *
 * Satu permission: renja.manage (hr_verifier/admin). Matriks unik per
 * tahun fiskal; kegiatan adalah child rows (indikator kinerja, target,
 * satuan, volume, pagu indikatif & realisasi rupiah, sumber dana). Status
 * draft → disetujui (ditandai manual oleh pemegang permission; bukan
 * approval berjenjang). Ekspor Excel .xlsx dan cetak Word memakai
 * template DOCX aktif bila ada — fallback layout bawaan kode.
 */
class RenjaController extends Controller
{
    private const YEAR_MIN = 2000;
    private const YEAR_MAX = 2100;

    // ------------------------------------------------------------------ daftar

    public function index()
    {
        helper(['url', 'form']);

        $year   = (int) ($this->request->getGet('tahun') ?? 0);
        $status = trim((string) ($this->request->getGet('status') ?? ''));

        $builder = Database::connect()->table('renja_matrices m')
            ->select('m.*, e.full_name AS assigned_name')
            ->join('employees e', 'e.id = m.assigned_employee_id', 'left');

        if ($year >= self::YEAR_MIN && $year <= self::YEAR_MAX) {
            $builder->where('m.fiscal_year', $year);
        }
        if (in_array($status, RenjaMatrixModel::STATUSES, true)) {
            $builder->where('m.status', $status);
        }

        $matrices = $builder->orderBy('m.fiscal_year', 'DESC')->orderBy('m.id', 'DESC')->get()->getResultArray();

        $counts = [];
        if ($matrices !== []) {
            $rows = Database::connect()->table('renja_activities')
                ->select('matrix_id, COUNT(*) AS total')
                ->whereIn('matrix_id', array_map(static fn (array $r): int => (int) $r['id'], $matrices))
                ->groupBy('matrix_id')
                ->get()->getResultArray();
            foreach ($rows as $row) {
                $counts[(int) $row['matrix_id']] = (int) $row['total'];
            }
        }

        return view('panel/renja/index', [
            'title'       => 'Renja / RKA — Tata Kelola',
            'pageHeading' => 'Rencana Kerja / RKA',
            'activeMenu'  => 'renja',
            'matrices'    => $matrices,
            'counts'      => $counts,
            'filters'     => ['tahun' => $year ?: null, 'status' => $status],
            'statusLabels' => RenjaMatrixModel::STATUS_LABELS,
            'currentYear' => (int) date('Y'),
            'yearMin'     => self::YEAR_MIN,
            'yearMax'     => self::YEAR_MAX,
        ]);
    }

    // ------------------------------------------------------------------ CRUD matrix

    public function create()
    {
        helper(['url', 'form']);

        return view('panel/renja/form', [
            'title'       => 'Tambah Matriks Renja — Tata Kelola',
            'pageHeading' => 'Tambah Matriks Renja / RKA',
            'activeMenu'  => 'renja',
            'mode'        => 'create',
            'matrix'      => null,
            'employees'   => $this->assignableEmployees(),
            'currentYear' => (int) date('Y'),
            'yearMin'     => self::YEAR_MIN,
            'yearMax'     => self::YEAR_MAX,
        ]);
    }

    public function store()
    {
        helper(['url', 'form']);

        $data    = $this->matrixPayload();
        $message = $this->validateMatrix($data);
        if ($message !== null) {
            return redirect()->back()->withInput()->with('error', $message);
        }

        $user = (int) (session()->get('user_id') ?? 0);
        $data['created_by'] = $user > 0 ? $user : null;
        $data['updated_by'] = $user > 0 ? $user : null;
        $data['status']     = RenjaMatrixModel::STATUS_DRAFT;

        $model = new RenjaMatrixModel();
        $model->insert($data);
        $matrixId = (int) $model->getInsertID();

        AuditLog::record('renja.create', 'renja_matrix', $matrixId, [
            'fiscal_year' => $data['fiscal_year'],
            'unit_kerja'  => $data['unit_kerja'],
        ]);

        return redirect()->to(site_url('panel/renja/' . $matrixId))
            ->with('success', 'Matriks Renja tahun ' . $data['fiscal_year'] . ' berhasil dibuat. Tambahkan kegiatan pada halaman detail.');
    }

    public function edit(int $id)
    {
        helper(['url', 'form']);

        $matrix = $this->findMatrix($id);

        return view('panel/renja/form', [
            'title'       => 'Edit Matriks Renja — Tata Kelola',
            'pageHeading' => 'Edit Matriks Renja / RKA',
            'activeMenu'  => 'renja',
            'mode'        => 'edit',
            'matrix'      => $matrix,
            'employees'   => $this->assignableEmployees(),
            'currentYear' => (int) date('Y'),
            'yearMin'     => self::YEAR_MIN,
            'yearMax'     => self::YEAR_MAX,
        ]);
    }

    public function update(int $id)
    {
        helper(['url', 'form']);

        $matrix  = $this->findMatrix($id);
        $data    = $this->matrixPayload();
        $message = $this->validateMatrix($data, $id);
        if ($message !== null) {
            return redirect()->back()->withInput()->with('error', $message);
        }

        $user = (int) (session()->get('user_id') ?? 0);
        $data['updated_by'] = $user > 0 ? $user : null;

        (new RenjaMatrixModel())->update($id, $data);

        AuditLog::record('renja.update', 'renja_matrix', $id, [
            'fiscal_year' => $data['fiscal_year'],
            'old_year'    => (int) $matrix['fiscal_year'],
        ]);

        return redirect()->to(site_url('panel/renja/' . $id))->with('success', 'Matriks Renja diperbarui.');
    }

    public function show(int $id)
    {
        helper(['url', 'form']);

        $matrix = $this->findMatrixJoined($id);
        $activities = (new RenjaActivityModel())
            ->where('matrix_id', $id)
            ->orderBy('sequence', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();

        $totals = $this->computeTotals($activities);

        return view('panel/renja/show', [
            'title'       => 'Matriks Renja — Tata Kelola',
            'pageHeading' => 'Matriks Renja / RKA Tahun ' . $matrix['fiscal_year'],
            'activeMenu'  => 'renja',
            'matrix'      => $matrix,
            'activities'  => $activities,
            'totals'      => $totals,
            'statusLabels' => RenjaMatrixModel::STATUS_LABELS,
        ]);
    }

    /** POST — tandai status draft <-> approved (manual, tanpa approval berjenjang). */
    public function setStatus(int $id)
    {
        helper(['url', 'form']);

        $matrix = $this->findMatrix($id);
        $status = strtolower(trim((string) $this->request->getPost('status')));
        if (! in_array($status, RenjaMatrixModel::STATUSES, true)) {
            return redirect()->back()->with('error', 'Status tidak valid.');
        }

        $user = (int) (session()->get('user_id') ?? 0);
        $data = ['status' => $status, 'updated_by' => $user > 0 ? $user : null];
        if ($status === RenjaMatrixModel::STATUS_APPROVED && empty($matrix['issued_date'])) {
            $data['issued_date'] = date('Y-m-d');
        }

        (new RenjaMatrixModel())->update($id, $data);

        AuditLog::record('renja.status', 'renja_matrix', $id, [
            'old_status' => (string) $matrix['status'],
            'new_status' => $status,
        ]);

        return redirect()->to(site_url('panel/renja/' . $id))
            ->with('success', 'Status matriks ditandai: ' . RenjaMatrixModel::STATUS_LABELS[$status] . '.');
    }

    public function delete(int $id)
    {
        helper(['url', 'form']);

        $matrix = $this->findMatrix($id);

        // Cascade FK menghapus kegiatan otomatis; hitung dulu untuk audit.
        $actCount = (new RenjaActivityModel())->where('matrix_id', $id)->countAllResults();

        (new RenjaMatrixModel())->delete($id);

        AuditLog::record('renja.delete', 'renja_matrix', $id, [
            'fiscal_year'  => (int) $matrix['fiscal_year'],
            'activities'   => $actCount,
        ]);

        return redirect()->to(site_url('panel/renja'))->with('success', 'Matriks Renja beserta kegiatannya dihapus.');
    }

    // ------------------------------------------------------------------ kegiatan

    public function storeActivity(int $matrixId)
    {
        helper(['url', 'form']);
        $this->findMatrix($matrixId);

        $data    = $this->activityPayload();
        $message = $this->validateActivity($data);
        if ($message !== null) {
            return redirect()->back()->withInput()->with('error', $message);
        }

        $model = new RenjaActivityModel();
        $maxSeq = Database::connect()->table('renja_activities')
            ->selectMax('sequence')->where('matrix_id', $matrixId)->get()->getRowArray();
        $data['matrix_id'] = $matrixId;
        $data['sequence']  = ((int) ($maxSeq['sequence'] ?? 0)) + 1;

        $model->insert($data);

        AuditLog::record('renja.activity.create', 'renja_activity', (int) $model->getInsertID(), [
            'matrix_id' => $matrixId,
            'name'      => $data['name'],
        ]);

        return redirect()->to(site_url('panel/renja/' . $matrixId))
            ->with('success', 'Kegiatan "' . $data['name'] . '" ditambahkan.');
    }

    public function updateActivity(int $matrixId, int $activityId)
    {
        helper(['url', 'form']);
        $this->findMatrix($matrixId);
        $activity = $this->findActivity($matrixId, $activityId);

        $data    = $this->activityPayload();
        $message = $this->validateActivity($data);
        if ($message !== null) {
            return redirect()->back()->withInput()->with('error', $message);
        }

        (new RenjaActivityModel())->update($activityId, $data);

        AuditLog::record('renja.activity.update', 'renja_activity', $activityId, [
            'matrix_id' => $matrixId,
            'name'      => $data['name'],
        ]);

        return redirect()->to(site_url('panel/renja/' . $matrixId))->with('success', 'Kegiatan diperbarui.');
    }

    public function deleteActivity(int $matrixId, int $activityId)
    {
        helper(['url', 'form']);
        $this->findMatrix($matrixId);
        $activity = $this->findActivity($matrixId, $activityId);

        (new RenjaActivityModel())->delete($activityId);

        AuditLog::record('renja.activity.delete', 'renja_activity', $activityId, [
            'matrix_id' => $matrixId,
            'name'      => (string) $activity['name'],
        ]);

        return redirect()->to(site_url('panel/renja/' . $matrixId))->with('success', 'Kegiatan dihapus.');
    }

    // ------------------------------------------------------------------ ekspor & cetak

    /** GET panel/renja/{id}/ekspor/excel — workbook matriks kegiatan. */
    public function exportExcel(int $id)
    {
        helper(['url']);

        $matrix     = $this->findMatrixJoined($id);
        $activities = (new RenjaActivityModel())->where('matrix_id', $id)->orderBy('sequence', 'ASC')->orderBy('id', 'ASC')->findAll();

        $tmp = tempnam(WRITEPATH, 'renja-xlsx-');
        if ($tmp === false) {
            throw PageNotFoundException::forPageNotFound('Server gagal menyiapkan file ekspor.');
        }

        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($this->buildWorkbook($matrix, $activities)))->save($tmp);
        $binary = (string) file_get_contents($tmp);
        @unlink($tmp);

        $file = 'Renja-RKA-' . (int) $matrix['fiscal_year'] . '.xlsx';

        AuditLog::record('renja.export.excel', 'renja_matrix', $id, ['format' => 'xlsx']);

        return $this->response
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $file . '"')
            ->setHeader('Content-Length', (string) strlen($binary))
            ->setHeader('Cache-Control', 'private, no-store')
            ->setBody($binary);
    }

    /** GET panel/renja/{id}/cetak/word — DOCX; template aktif atau layout bawaan. */
    public function exportWord(int $id)
    {
        helper(['url']);

        $matrix     = $this->findMatrixJoined($id);
        $activities = (new RenjaActivityModel())->where('matrix_id', $id)->orderBy('sequence', 'ASC')->orderBy('id', 'ASC')->findAll();
        $institution = $this->institutionData();

        $bytes = (new RenjaTemplateService())->renderOrNull($matrix, $activities, $institution);
        $file  = 'Renja-RKA-' . (int) $matrix['fiscal_year'] . '.docx';

        AuditLog::record('renja.export.word', 'renja_matrix', $id, [
            'format'  => 'docx',
            'source'  => $bytes !== null ? 'template' : 'fallback',
        ]);

        if ($bytes !== null) {
            return $this->response
                ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')
                ->setHeader('Content-Disposition', 'attachment; filename="' . $file . '"')
                ->setHeader('Content-Length', (string) strlen($bytes))
                ->setHeader('Cache-Control', 'private, no-store')
                ->setBody($bytes);
        }

        // Layout bawaan: table matriks sederhana (pola docxResponse BMN).
        $docx = $this->buildFallbackWord($matrix, $activities, $institution);

        return $this->response
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $file . '"')
            ->setHeader('Content-Length', (string) strlen($docx))
            ->setHeader('Cache-Control', 'private, no-store')
            ->setBody($docx);
    }

    // ------------------------------------------------------------------ helpers

    private function buildWorkbook(array $matrix, array $activities): \PhpOffice\PhpSpreadsheet\Spreadsheet
    {
        $ss = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $ss->getProperties()->setCreator('Tata Kelola — Modul Renja')
            ->setTitle('Renja/RKA ' . (string) ($matrix['fiscal_year'] ?? ''));

        $headerFill = ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1D4ED8']];
        $headerFont = ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11];
        $styleHeader = static function (\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $ws, int $cols) use ($headerFill, $headerFont): void {
            for ($c = 1; $c <= $cols; $c++) {
                $coord = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c) . '1';
                $cell  = $ws->getCell($coord);
                $cell->getStyle()->getFill()->applyFromArray($headerFill);
                $cell->getStyle()->getFont()->applyFromArray($headerFont);
            }
            $last = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($cols);
            $ws->getStyle('A1:' . $last . '1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        };

        $info = $ss->getSheet(0);
        $info->setTitle('Matriks');
        $info->fromArray([
            ['Field', 'Nilai'],
            ['tahun_anggaran', (string) ((int) ($matrix['fiscal_year'] ?? 0))],
            ['nomor', (string) ($matrix['number_text'] ?? '-')],
            ['tanggal', (string) ($matrix['issued_date'] ?? '-')],
            ['unit_kerja', (string) ($matrix['unit_kerja'] ?? '-')],
            ['penanggung_jawab', (string) ($matrix['assigned_name'] ?? '-')],
            ['status', RenjaMatrixModel::STATUS_LABELS[(string) $matrix['status']] ?? (string) $matrix['status']],
            ['catatan', (string) ($matrix['notes'] ?? '')],
        ], null, 'A1');
        $info->getColumnDimension('A')->setWidth(22);
        $info->getColumnDimension('B')->setWidth(70);
        $info->getCell('B8')->getStyle()->getAlignment()->setWrapText(true);
        $styleHeader($info, 2);

        $acts = $ss->createSheet();
        $acts->setTitle('Kegiatan');
        $acts->fromArray([[
            'No', 'Nama Kegiatan', 'Indikator Kinerja', 'Target', 'Satuan',
            'Volume', 'Pagu Indikatif', 'Realisasi', 'Sumber Dana',
        ]], null, 'A1');
        $r = 2;
        foreach ($activities as $a) {
            $acts->fromArray([[
                $r - 1,
                (string) ($a['name'] ?? ''),
                (string) ($a['indicator'] ?? ''),
                (string) ($a['target'] ?? ''),
                (string) ($a['unit_name'] ?? ''),
                (float) ($a['volume'] ?? 0),
                (float) ($a['budget_estimated'] ?? 0),
                (float) ($a['budget_realized'] ?? 0),
                (string) ($a['funding_source'] ?? ''),
            ]], null, 'A' . $r);
            $r++;
        }
        foreach (['A' => 5, 'B' => 46, 'C' => 34, 'D' => 26, 'E' => 12, 'F' => 10, 'G' => 18, 'H' => 18, 'I' => 20] as $col => $w) {
            $acts->getColumnDimension($col)->setWidth($w);
        }
        // Format Rupiah kolom G/H.
        if ($activities !== []) {
            $lastRow = $r - 1;
            $acts->getStyle('G2:H' . $lastRow)->getNumberFormat()->setFormatCode('#,##0');
        }
        $styleHeader($acts, 9);

        return $ss;
    }

    /** Layout bawaan minimal: kop teks + tabel kegiatan (DOCX mentah pola BMN docxResponse). */
    private function buildFallbackWord(array $matrix, array $activities, array $institution): string
    {
        $satkerName = trim((string) ($institution['name'] ?? '')) !== ''
            ? (string) $institution['name']
            : app_name();
        $year = (int) ($matrix['fiscal_year'] ?? 0);

        $rowsXml = '';
        $no = 1;
        foreach ($activities as $a) {
            $esc = static fn ($v): string => htmlspecialchars((string) ($v ?? ''), ENT_XML1 | ENT_QUOTES);
            $rowsXml .= '<w:tr>'
                . '<w:tc><w:p><w:r><w:t>' . $no++ . '</w:t></w:r></w:p></w:tc>'
                . '<w:tc><w:p><w:r><w:t>' . $esc($a['name'] ?? '') . '</w:t></w:r></w:p></w:tc>'
                . '<w:tc><w:p><w:r><w:t>' . $esc($a['indicator'] ?? '') . '</w:t></w:r></w:p></w:tc>'
                . '<w:tc><w:p><w:r><w:t>' . TravelDocumentDocx::formatMoney($a['budget_estimated'] ?? null) . '</w:t></w:r></w:p></w:tc>'
                . '<w:tc><w:p><w:r><w:t>' . TravelDocumentDocx::formatMoney($a['budget_realized'] ?? null) . '</w:t></w:r></w:p></w:tc>'
                . '</w:tr>';
        }

        $document = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
            . '<w:p><w:pPr><w:jc w:val="center"/></w:pPr><w:r><w:rPr><w:b/><w:sz w:val="28"/></w:rPr><w:t>MATRIKS RENCANA KERJA / RKA TAHUN ' . $year . '</w:t></w:r></w:p>'
            . '<w:p><w:pPr><w:jc w:val="center"/></w:pPr><w:r><w:t>' . htmlspecialchars($satkerName, ENT_XML1 | ENT_QUOTES) . '</w:t></w:r></w:p>'
            . '<w:p><w:r><w:t xml:space="preserve">Unit Kerja: ' . htmlspecialchars((string) ($matrix['unit_kerja'] ?? '-'), ENT_XML1 | ENT_QUOTES) . ' &nbsp;&bull; Penanggung Jawab: ' . htmlspecialchars((string) ($matrix['assigned_name'] ?? '-'), ENT_XML1 | ENT_QUOTES) . '</w:t></w:r></w:p>'
            . '<w:tbl><w:tr>'
            . '<w:tc><w:p><w:r><w:rPr><w:b/></w:rPr><w:t>No</w:t></w:r></w:p></w:tc>'
            . '<w:tc><w:p><w:r><w:rPr><w:b/></w:rPr><w:t>Kegiatan</w:t></w:r></w:p></w:tc>'
            . '<w:tc><w:p><w:r><w:rPr><w:b/></w:rPr><w:t>Indikator</w:t></w:r></w:p></w:tc>'
            . '<w:tc><w:p><w:r><w:rPr><w:b/></w:rPr><w:t>Pagu Indikatif</w:t></w:r></w:p></w:tc>'
            . '<w:tc><w:p><w:r><w:rPr><w:b/></w:rPr><w:t>Realisasi</w:t></w:r></w:p></w:tc>'
            . '</w:tr>' . $rowsXml . '</w:tbl>'
            . '<w:sectPr><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1134" w:right="1134" w:bottom="1134" w:left="1134"/></w:sectPr>'
            . '</w:body></w:document>';

        $zipPath = tempnam(sys_get_temp_dir(), 'renja_docx_');
        if ($zipPath === false) {
            throw PageNotFoundException::forPageNotFound('Server gagal membuat berkas Word.');
        }
        $zip = new \ZipArchive();
        $zip->open($zipPath, \ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
        $zip->addFromString('word/document.xml', $document);
        $zip->close();
        $bin = (string) file_get_contents($zipPath);
        @unlink($zipPath);

        return $bin;
    }

    private function computeTotals(array $activities): array
    {
        $est = 0.0;
        $real = 0.0;
        foreach ($activities as $a) {
            $est  += (float) ($a['budget_estimated'] ?? 0);
            $real += (float) ($a['budget_realized'] ?? 0);
        }
        $pct = $est > 0 ? round(($real / $est) * 100, 1) : 0.0;

        return ['estimated' => $est, 'realized' => $real, 'percent' => $pct, 'count' => count($activities)];
    }

    /** Raw builder dengan alias eksplisit (pola findShowable ReportController). */
    private function findMatrixJoined(int $id): array
    {
        $row = Database::connect()->table('renja_matrices m')
            ->select('m.*, e.full_name AS assigned_name')
            ->join('employees e', 'e.id = m.assigned_employee_id', 'left')
            ->where('m.id', $id)
            ->get()->getRowArray();
        if ($row === null) {
            throw PageNotFoundException::forPageNotFound('Matriks Renja tidak ditemukan.');
        }

        return $row;
    }

    private function findMatrix(int $id): array
    {
        $matrix = (new RenjaMatrixModel())->find($id);
        if (! $matrix) {
            throw PageNotFoundException::forPageNotFound('Matriks Renja tidak ditemukan.');
        }

        return $this->withAssigneeName($matrix);
    }

    private function findActivity(int $matrixId, int $activityId): array
    {
        $activity = (new RenjaActivityModel())->where('id', $activityId)->where('matrix_id', $matrixId)->first();
        if (! $activity) {
            throw PageNotFoundException::forPageNotFound('Kegiatan tidak ditemukan pada matriks ini.');
        }

        return $activity;
    }

    private function withAssigneeName(array $matrix): array
    {
        if (array_key_exists('assigned_name', $matrix)) {
            return $matrix;
        }
        $empId = $matrix['assigned_employee_id'] !== null ? (int) $matrix['assigned_employee_id'] : 0;
        $matrix['assigned_name'] = null;
        if ($empId > 0) {
            $row = Database::connect()->table('employees')->select('full_name')->where('id', $empId)->get()->getRowArray();
            $matrix['assigned_name'] = $row !== null ? (string) $row['full_name'] : null;
        }

        return $matrix;
    }

    private function matrixPayload(): array
    {
        $post = $this->request;

        return [
            'fiscal_year'          => (int) ($post->getPost('fiscal_year') ?? 0),
            'unit_kerja'           => $this->nullIfEmpty($post->getPost('unit_kerja')),
            'assigned_employee_id' => ((int) ($post->getPost('assigned_employee_id') ?? 0)) > 0 ? (int) $post->getPost('assigned_employee_id') : null,
            'notes'                => $this->nullIfEmpty($post->getPost('notes')),
        ];
    }

    private function validateMatrix(array $data, int $excludeId = 0): ?string
    {
        $year = (int) $data['fiscal_year'];
        if ($year < self::YEAR_MIN || $year > self::YEAR_MAX) {
            return 'Tahun anggaran wajib diisi antara ' . self::YEAR_MIN . '–' . self::YEAR_MAX . '.';
        }
        if ($data['unit_kerja'] !== null && mb_strlen($data['unit_kerja']) > 150) {
            return 'Unit kerja maksimal 150 karakter.';
        }
        if ($data['notes'] !== null && mb_strlen($data['notes']) > 20000) {
            return 'Catatan terlalu panjang (maksimal ±20.000 karakter).';
        }
        $dup = Database::connect()->table('renja_matrices')
            ->where('fiscal_year', $year)
            ->where('id !=', $excludeId)
            ->countAllResults();
        if ($dup > 0) {
            return 'Matriks untuk tahun anggaran ' . $year . ' sudah ada.';
        }
        if ($data['assigned_employee_id'] !== null) {
            $valid = Database::connect()->table('employees')
                ->where('id', (int) $data['assigned_employee_id'])
                ->where('is_active', 1)
                ->countAllResults();
            if ($valid !== 1) {
                return 'Pegawai penanggung jawab tidak valid atau tidak aktif.';
            }
        }

        return null;
    }

    private function activityPayload(): array
    {
        $post = $this->request;

        return [
            'name'             => trim((string) $post->getPost('name')),
            'indicator'        => $this->nullIfEmpty($post->getPost('indicator')),
            'target'           => $this->nullIfEmpty($post->getPost('target')),
            'unit_name'        => $this->nullIfEmpty($post->getPost('unit_name')),
            'volume'           => $this->floatOrNull($post->getPost('volume')),
            'budget_estimated' => $this->decimalOrNull($post->getPost('budget_estimated')),
            'budget_realized'  => $this->decimalOrNull($post->getPost('budget_realized')),
            'funding_source'   => $this->nullIfEmpty($post->getPost('funding_source')),
        ];
    }

    private function validateActivity(array $data): ?string
    {
        if ($data['name'] === '') {
            return 'Nama kegiatan wajib diisi.';
        }
        if (mb_strlen($data['name']) > 255) {
            return 'Nama kegiatan maksimal 255 karakter.';
        }
        foreach (['indicator' => 255, 'target' => 255, 'unit_name' => 50, 'funding_source' => 100] as $key => $max) {
            if ($data[$key] !== null && mb_strlen($data[$key]) > $max) {
                return 'Kolom ' . $key . ' melebihi batas ' . $max . ' karakter.';
            }
        }
        if ($data['volume'] !== null && $data['volume'] < 0) {
            return 'Volume tidak boleh negatif.';
        }
        foreach (['budget_estimated', 'budget_realized'] as $key) {
            if ($data[$key] !== null && $data[$key] < 0) {
                return 'Nilai rupiah tidak boleh negatif.';
            }
        }

        return null;
    }

    /** @return list<array<string,mixed>> */
    private function assignableEmployees(): array
    {
        return Database::connect()->table('employees')
            ->select('id, full_name')
            ->where('is_active', 1)
            ->orderBy('full_name', 'ASC')
            ->get()->getResultArray();
    }

    private function nullIfEmpty(mixed $value): ?string
    {
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function floatOrNull(mixed $value): ?float
    {
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : (float) $trimmed;
    }

    private function decimalOrNull(mixed $value): ?float
    {
        $trimmed = trim((string) $value);
        if ($trimmed === '') {
            return null;
        }
        $num = (float) str_replace(',', '.', $trimmed);

        return round($num, 2);
    }

    private function institutionData(): array
    {
        return [
            'name'            => institution('institution_name', app_name()),
            'parent_n1'       => institution('parent_unit_n1_name'),
            'parent_n2'       => institution('parent_unit_n2_name'),
            'address'         => institution('address'),
            'city'            => institution('city'),
        ];
    }
}

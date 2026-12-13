<?php

namespace App\Controllers;

use App\Libraries\AuditLog;
use App\Libraries\DocumentNumberService;
use App\Models\DocumentNumberPatternModel;
use App\Models\DocumentNumberSegmentModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;
use Throwable;

/**
 * Master pola penomoran dokumen: pola, nilai segmen, counter, dan log.
 *
 * Permission tunggal number.manage (route sudah berfilter). Petugas
 * membuat pola + segmen, melihat counter terakhir, melihat pratinjau
 * nomor berikutnya, dan menguji terbitkan nomor pada halaman detail
 * pola. Penerbitan nomor untuk dokumen sungguhan kelak memakai
 * DocumentNumberService yang sama dari modul dokumennya.
 */
class DocumentNumberController extends Controller
{
    public function index()
    {
        helper(['url', 'form']);

        $q = trim((string) ($this->request->getGet('q') ?? ''));

        $db      = Database::connect();
        $builder = $db->table('document_number_patterns p')
            ->select('p.*, (SELECT COUNT(*) FROM document_number_segments s WHERE s.pattern_id = p.id) AS segment_count, (SELECT COUNT(*) FROM document_number_issues i WHERE i.pattern_id = p.id) AS issue_count')
            ->orderBy('p.is_active', 'DESC')
            ->orderBy('p.name', 'ASC');

        if ($q !== '') {
            $builder->groupStart()
                ->like('p.code', $q)
                ->orLike('p.name', $q)
                ->orLike('p.template', $q)
            ->groupEnd();
        }

        return view('panel/numbering/index', [
            'title'       => 'Pola Penomoran — Tata Kelola',
            'pageHeading' => 'Pola Penomoran',
            'activeMenu'  => 'numbering',
            'patterns'    => $builder->get()->getResultArray(),
            'filters'     => ['q' => $q],
        ]);
    }

    public function create()
    {
        helper(['url', 'form']);

        return view('panel/numbering/form', [
            'title'       => 'Tambah Pola Penomoran — Tata Kelola',
            'pageHeading' => 'Tambah Pola Penomoran',
            'activeMenu'  => 'numbering',
            'mode'        => 'create',
            'pattern'     => null,
        ]);
    }

    public function store()
    {
        helper(['url', 'form']);

        if (! $this->validate($this->patternRules(), $this->patternMessages())) {
            return redirect()->back()->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $data = $this->patternPayload();

        $templateErrors = DocumentNumberService::validateTemplate($data['template']);
        if ($templateErrors !== []) {
            return redirect()->back()->withInput()
                ->with('errors', ['template' => implode(' ', $templateErrors)]);
        }

        try {
            (new DocumentNumberPatternModel())->insert($data);
            $model = new DocumentNumberPatternModel();
            $id    = (int) $model->getInsertID();
        } catch (Throwable $e) {
            log_message('error', 'DocumentNumber store error: ' . $e->getMessage());

            return redirect()->back()->withInput()
                ->with('error', 'Gagal menyimpan pola. Kode pola mungkin sudah digunakan.');
        }

        AuditLog::record('number.pattern.create', 'document_number_pattern', $id, [
            'code'     => $data['code'],
            'template' => $data['template'],
        ]);

        return redirect()->to(site_url('panel/penomoran/' . $id))
            ->with('success', 'Pola penomoran berhasil ditambahkan.');
    }

    public function show(int $id)
    {
        helper(['url', 'form']);

        $pattern = (new DocumentNumberPatternModel())->find($id);
        if (! $pattern) {
            throw PageNotFoundException::forPageNotFound('Pola penomoran tidak ditemukan.');
        }

        $db = Database::connect();

        $segments = (new DocumentNumberSegmentModel())
            ->where('pattern_id', $id)
            ->orderBy('segment_code', 'ASC')
            ->orderBy('value_code', 'ASC')
            ->findAll();

        $counters = $db->table('document_number_counters')
            ->where('pattern_id', $id)
            ->orderBy('year', 'DESC')
            ->get()->getResultArray();

        $issues = $db->table('document_number_issues')
            ->where('pattern_id', $id)
            ->orderBy('year', 'DESC')
            ->orderBy('sequence_no', 'DESC')
            ->orderBy('id', 'DESC')
            ->limit(50)
            ->get()->getResultArray();

        $segmentTokens = DocumentNumberService::segmentTokens((string) $pattern['template']);

        return view('panel/numbering/show', [
            'title'         => 'Detail Pola Penomoran — Tata Kelola',
            'pageHeading'   => 'Detail Pola Penomoran',
            'activeMenu'    => 'numbering',
            'pattern'       => $pattern,
            'segments'      => $segments,
            'counters'      => $counters,
            'issues'        => $issues,
            'segmentTokens' => $segmentTokens,
            'issueUsedCount' => count($issues),
        ]);
    }

    public function edit(int $id)
    {
        helper(['url', 'form']);

        $pattern = (new DocumentNumberPatternModel())->find($id);
        if (! $pattern) {
            throw PageNotFoundException::forPageNotFound('Pola penomoran tidak ditemukan.');
        }

        $usedCount = Database::connect()->table('document_number_issues')
            ->where('pattern_id', $id)
            ->countAllResults();

        return view('panel/numbering/form', [
            'title'       => 'Edit Pola Penomoran — Tata Kelola',
            'pageHeading' => 'Edit Pola Penomoran',
            'activeMenu'  => 'numbering',
            'mode'        => 'edit',
            'pattern'     => $pattern,
            'usedCount'   => $usedCount,
        ]);
    }

    public function update(int $id)
    {
        helper(['url', 'form']);

        $model    = new DocumentNumberPatternModel();
        $existing = $model->find($id);
        if (! $existing) {
            throw PageNotFoundException::forPageNotFound('Pola penomoran tidak ditemukan.');
        }

        if (! $this->validate($this->patternRules($id), $this->patternMessages())) {
            return redirect()->back()->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $data = $this->patternPayload();

        $templateErrors = DocumentNumberService::validateTemplate($data['template']);
        if ($templateErrors !== []) {
            return redirect()->back()->withInput()
                ->with('errors', ['template' => implode(' ', $templateErrors)]);
        }

        try {
            $model->update($id, $data);
        } catch (Throwable $e) {
            log_message('error', 'DocumentNumber update error: ' . $e->getMessage());

            return redirect()->back()->withInput()
                ->with('error', 'Gagal memperbarui pola. Kode pola mungkin sudah digunakan pola lain.');
        }

        AuditLog::record('number.pattern.update', 'document_number_pattern', $id, [
            'code'     => $data['code'],
            'template' => $data['template'],
        ]);

        return redirect()->to(site_url('panel/penomoran/' . $id))
            ->with('success', 'Pola penomoran berhasil diperbarui. Perubahan template tidak mengubah nomor yang sudah terbit (snapshot).');
    }

    public function delete(int $id)
    {
        $model    = new DocumentNumberPatternModel();
        $existing = $model->find($id);
        if (! $existing) {
            return redirect()->to(site_url('panel/penomoran'))
                ->with('error', 'Pola penomoran tidak ditemukan.');
        }

        $issueCount = Database::connect()->table('document_number_issues')
            ->where('pattern_id', $id)
            ->countAllResults();
        if ($issueCount > 0) {
            return redirect()->to(site_url('panel/penomoran/' . $id))
                ->with('error', 'Pola sudah memiliki nomor terbit sehingga tidak dapat dihapus. Nonaktifkan saja.');
        }

        try {
            $model->delete($id);
        } catch (Throwable $e) {
            log_message('error', 'DocumentNumber delete error: ' . $e->getMessage());

            return redirect()->to(site_url('panel/penomoran'))
                ->with('error', 'Gagal menghapus pola penomoran.');
        }

        AuditLog::record('number.pattern.delete', 'document_number_pattern', $id, [
            'code' => (string) ($existing['code'] ?? ''),
        ]);

        return redirect()->to(site_url('panel/penomoran'))
            ->with('success', 'Pola penomoran berhasil dihapus.');
    }

    // ---------------------------------------------------------------- segmen

    public function storeSegment(int $patternId)
    {
        helper(['url', 'form']);

        $pattern = (new DocumentNumberPatternModel())->find($patternId);
        if (! $pattern) {
            throw PageNotFoundException::forPageNotFound('Pola penomoran tidak ditemukan.');
        }

        $rules = [
            'segment_code' => 'required|regex_match[/^[a-z][a-z0-9_\-]*$/]|max_length[80]',
            'value_code'   => 'required|max_length[150]',
            'value_name'   => 'permit_empty|max_length[255]',
        ];

        if (! $this->validate($rules, $this->segmentMessages())) {
            return redirect()->to(site_url('panel/penomoran/' . $patternId . '#segmen'))
                ->with('errors', $this->validator->getErrors())
                ->withInput();
        }

        $segmentCode = trim((string) $this->request->getPost('segment_code'));
        $tokens = DocumentNumberService::segmentTokens((string) $pattern['template']);
        if (! in_array($segmentCode, $tokens, true)) {
            return redirect()->to(site_url('panel/penomoran/' . $patternId . '#segmen'))
                ->with('errors', ['segment_code' => 'Segmen {' . $segmentCode . '} tidak ada pada template pola ini.'])
                ->withInput();
        }

        try {
            (new DocumentNumberSegmentModel())->insert([
                'pattern_id'   => $patternId,
                'segment_code' => $segmentCode,
                'value_code'   => trim((string) $this->request->getPost('value_code')),
                'value_name'   => $this->nullIfEmpty($this->request->getPost('value_name')),
                'is_active'    => $this->request->getPost('is_active') ? 1 : 0,
            ]);
            $segModel = new DocumentNumberSegmentModel();
            $segId    = (int) $segModel->getInsertID();
        } catch (Throwable $e) {
            log_message('error', 'DocumentNumber segment store error: ' . $e->getMessage());

            return redirect()->to(site_url('panel/penomoran/' . $patternId . '#segmen'))
                ->with('error', 'Gagal menyimpan nilai segmen. Kode nilai mungkin sudah ada untuk segmen ini.')
                ->withInput();
        }

        AuditLog::record('number.segment.create', 'document_number_segment', $segId, [
            'pattern_id'   => $patternId,
            'segment_code' => $segmentCode,
            'value_code'   => trim((string) $this->request->getPost('value_code')),
        ]);

        return redirect()->to(site_url('panel/penomoran/' . $patternId . '#segmen'))
            ->with('success', 'Nilai segmen berhasil ditambahkan.');
    }

    public function deleteSegment(int $patternId, int $segmentId)
    {
        $existing = (new DocumentNumberSegmentModel())->find($segmentId);
        if (! $existing || (int) $existing['pattern_id'] !== $patternId) {
            return redirect()->to(site_url('panel/penomoran/' . $patternId . '#segmen'))
                ->with('error', 'Nilai segmen tidak ditemukan.');
        }

        try {
            (new DocumentNumberSegmentModel())->delete($segmentId);
        } catch (Throwable $e) {
            log_message('error', 'DocumentNumber segment delete error: ' . $e->getMessage());

            return redirect()->to(site_url('panel/penomoran/' . $patternId . '#segmen'))
                ->with('error', 'Gagal menghapus nilai segmen.');
        }

        AuditLog::record('number.segment.delete', 'document_number_segment', $segmentId, [
            'pattern_id'   => $patternId,
            'segment_code' => (string) ($existing['segment_code'] ?? ''),
            'value_code'   => (string) ($existing['value_code'] ?? ''),
        ]);

        return redirect()->to(site_url('panel/penomoran/' . $patternId . '#segmen'))
            ->with('success', 'Nilai segmen berhasil dihapus.');
    }

    // ------------------------------------------------------------- terbitkan

    public function issueTest(int $patternId)
    {
        helper(['url', 'form']);

        $pattern = (new DocumentNumberPatternModel())->find($patternId);
        if (! $pattern) {
            throw PageNotFoundException::forPageNotFound('Pola penomoran tidak ditemukan.');
        }

        $documentDate = trim((string) ($this->request->getPost('document_date') ?: date('Y-m-d')));
        $segments = $this->segmentsFromPost((string) $pattern['template']);

        try {
            $issued = (new DocumentNumberService())->issue(
                $patternId,
                $documentDate,
                $segments,
                'uji_penomboran',
                null
            );
        } catch (Throwable $e) {
            log_message('error', 'DocumentNumber issue test error: ' . $e->getMessage());

            return redirect()->to(site_url('panel/penomoran/' . $patternId . '#terbit'))
                ->with('error', 'Gagal menerbitkan nomor uji: ' . $e->getMessage())
                ->withInput();
        }

        AuditLog::record('number.issue.test', 'document_number_issue', (int) $issued['issue_id'], [
            'pattern_id'  => $patternId,
            'year'        => $issued['year'],
            'sequence_no' => $issued['sequence_no'],
            'number_text' => $issued['number_text'],
        ]);

        return redirect()->to(site_url('panel/penomoran/' . $patternId . '#terbit'))
            ->with('success', 'Nomor uji berhasil diterbitkan: ' . $issued['number_text'] . ' (urutan ' . $issued['sequence_no'] . ' tahun ' . $issued['year'] . '). Nomor ini tercatat permanen dan tidak dipakai ulang.');
    }

    public function preview(int $patternId)
    {
        helper(['url', 'form']);

        $pattern = (new DocumentNumberPatternModel())->find($patternId);
        if (! $pattern) {
            throw PageNotFoundException::forPageNotFound('Pola penomoran tidak ditemukan.');
        }

        $documentDate = trim((string) ($this->request->getGet('document_date') ?: date('Y-m-d')));
        $segments = [];
        foreach (DocumentNumberService::segmentTokens((string) $pattern['template']) as $token) {
            $v = trim((string) ($this->request->getGet('seg_' . $token) ?? ''));
            if ($v !== '') {
                $segments[$token] = $v;
            }
        }

        try {
            $preview = (new DocumentNumberService())->previewNext($patternId, $documentDate, $segments);
            $message = 'Pratinjau nomor berikutnya: ' . $preview . ' (belum diterbitkan; nomor final mengikuti urutan saat tombol Terbitkan ditekan).';
        } catch (Throwable $e) {
            $message = 'Pratinjau tidak dapat dibuat: ' . $e->getMessage();
        }

        return redirect()->to(site_url('panel/penomoran/' . $patternId . '#terbit'))
            ->with('success', $message);
    }

    // ---------------------------------------------------------------- helper

    /** @return array<string,string> */
    private function patternRules(?int $excludeId = null): array
    {
        $unique = $excludeId !== null
            ? 'required|regex_match[/^[a-z][a-z0-9_\-]*$/]|max_length[100]|is_unique[document_number_patterns.code,id,' . $excludeId . ']'
            : 'required|regex_match[/^[a-z][a-z0-9_\-]*$/]|max_length[100]|is_unique[document_number_patterns.code]';

        return [
            'code'          => $unique,
            'name'          => 'required|min_length[3]|max_length[255]',
            'template'      => 'required|max_length[500]',
            'document_type' => 'permit_empty|max_length[100]',
            'notes'         => 'permit_empty|max_length[5000]',
        ];
    }

    /** @return array<string,array<string,string>> */
    private function patternMessages(): array
    {
        return [
            'code' => [
                'required'      => 'Kode pola wajib diisi.',
                'regex_match'   => 'Kode pola harus huruf kecil, angka, garis bawah, atau hubung, dan diawali huruf.',
                'is_unique'     => 'Kode pola sudah digunakan pola lain.',
                'max_length'    => 'Kode pola maksimal 100 karakter.',
            ],
            'name' => [
                'required'   => 'Nama pola wajib diisi.',
                'min_length' => 'Nama pola minimal 3 karakter.',
            ],
            'template' => [
                'required'   => 'Template pola wajib diisi.',
                'max_length' => 'Template pola maksimal 500 karakter.',
            ],
        ];
    }

    /** @return array<string,mixed> */
    private function patternPayload(): array
    {
        return [
            'code'          => trim((string) $this->request->getPost('code')),
            'name'          => trim((string) $this->request->getPost('name')),
            'template'      => trim((string) $this->request->getPost('template')),
            'document_type' => $this->nullIfEmpty($this->request->getPost('document_type')),
            'notes'         => $this->nullIfEmpty($this->request->getPost('notes')),
            'is_active'     => $this->request->getPost('is_active') ? 1 : 0,
        ];
    }

    /** @return array<string,array<string,string>> */
    private function segmentMessages(): array
    {
        return [
            'segment_code' => [
                'required'    => 'Jenis segmen wajib dipilih.',
                'regex_match' => 'Jenis segmen tidak valid.',
            ],
            'value_code' => [
                'required'   => 'Kode nilai wajib diisi.',
                'max_length' => 'Kode nilai maksimal 150 karakter.',
            ],
        ];
    }

    /** @return array<string,string> */
    private function segmentsFromPost(string $template): array
    {
        $segments = [];
        foreach (DocumentNumberService::segmentTokens($template) as $token) {
            $v = trim((string) ($this->request->getPost('seg_' . $token) ?? ''));
            if ($v !== '') {
                $segments[$token] = $v;
            }
        }

        return $segments;
    }

    private function nullIfEmpty(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));

        return $value !== '' ? $value : null;
    }
}

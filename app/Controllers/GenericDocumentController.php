<?php

namespace App\Controllers;

use App\Libraries\AuditLog;
use App\Libraries\DocumentNumberService;
use App\Libraries\DocumentTemplateDocxRenderer;
use App\Libraries\GenericDocumentDocx;
use App\Models\DocumentMemberModel;
use App\Models\DocumentTemplateModel;
use App\Models\DocumentTemplateVersionModel;
use App\Models\EmployeeModel;
use App\Models\GenericDocumentModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;
use Throwable;

/**
 * Dokumen & SK generik — tanpa approval.
 *
 * Satu modul untuk semua dokumen tahunan (SK Tim, BAST, dst.) berdasarkan
 * template jenis dokumen. Dokumen dibuat sebagai draft; penandatangan
 * dipilih manual per dokumen (snapshot). Nomor diperoleh dengan salah
 * satu cara saat diterbitkan:
 *  - manual: petugas mengisi number_text (unik di DB, terkunci), atau
 *  - otomatis: DocumentNumberService dari pola penomoran terpilih.
 * Sesudah issued, isi dan nomor terkunci (controller menolak update
 * dan delete). Masa berlaku (valid_until) dihitung kedaluwarsa/
 * segera-berakhir dari tanggal hari ini server pada setiap tampilan.
 *
 * Permission tunggal documents.manage (route sudah berfilter).
 */
class GenericDocumentController extends Controller
{
    /** Direktori privat template DOCX custom (relatif terhadap WRITEPATH). */
    private const TEMPLATE_DIR = 'uploads/document-templates';

    // ------------------------------------------------------------------ daftar

    public function index()
    {
        helper(['url', 'form']);

        $q          = trim((string) ($this->request->getGet('q') ?? ''));
        $status     = trim((string) ($this->request->getGet('status') ?? ''));
        $templateId = trim((string) ($this->request->getGet('template') ?? ''));
        $expiry     = trim((string) ($this->request->getGet('masa') ?? ''));
        $today      = date('Y-m-d');

        $db      = Database::connect();
        $builder = $db->table('documents d')
            ->select('d.*, t.name AS template_name, t.code AS template_code, (SELECT COUNT(*) FROM document_members m WHERE m.document_id = d.id) AS member_count')
            ->join('document_templates t', 't.id = d.template_id', 'left')
            ->orderBy('d.document_date', 'DESC')
            ->orderBy('d.id', 'DESC');

        if ($q !== '') {
            $builder->groupStart()
                ->like('d.number_text', $q)
                ->orLike('d.title', $q)
                ->orLike('d.template_name_snapshot', $q)
                ->orLike('d.signature_name', $q)
            ->groupEnd();
        }
        if ($status === 'draft' || $status === 'issued') {
            $builder->where('d.status', $status);
        }
        if ($templateId !== '' && is_numeric($templateId)) {
            $builder->where('d.template_id', (int) $templateId);
        }
        if ($expiry === 'expired') {
            $builder->where('d.valid_until IS NOT NULL')->where('d.valid_until <', $today);
        } elseif ($expiry === 'expiring') {
            $builder->where('d.valid_until IS NOT NULL')
                ->where('d.valid_until >=', $today)
                ->where('d.valid_until <=', date('Y-m-d', strtotime($today . ' +' . GenericDocumentModel::EXPIRY_WARN_DAYS . ' days')));
        } elseif ($expiry === 'none') {
            $builder->where('d.valid_until IS NULL');
        }

        $docs = $builder->get()->getResultArray();
        foreach ($docs as &$doc) {
            $doc['validity'] = GenericDocumentModel::validityState($doc['valid_until'] ?? null, $today);
        }
        unset($doc);

        $expiredCount = $db->table('documents')
            ->where('valid_until IS NOT NULL')->where('valid_until <', $today)->countAllResults();
        $expiringCount = $db->table('documents')
            ->where('valid_until IS NOT NULL')
            ->where('valid_until >=', $today)
            ->where('valid_until <=', date('Y-m-d', strtotime($today . ' +' . GenericDocumentModel::EXPIRY_WARN_DAYS . ' days')))
            ->countAllResults();

        return view('panel/documents/index', [
            'title'       => 'Dokumen & SK — Tata Kelola',
            'pageHeading' => 'Dokumen & SK',
            'activeMenu'  => 'documents',
            'documents'   => $docs,
            'templates'   => $this->templateOptions(),
            'filters'     => ['q' => $q, 'status' => $status, 'template' => $templateId, 'masa' => $expiry],
            'expiredCount'  => $expiredCount,
            'expiringCount' => $expiringCount,
        ]);
    }

    // ------------------------------------------------------------------ template

    public function templates()
    {
        helper(['url', 'form']);

        $q = trim((string) ($this->request->getGet('q') ?? ''));

        $db      = Database::connect();
        $builder = $db->table('document_templates t')
            ->select("t.*, p.name AS pattern_name, tv.file_name_asli AS tpl_file_name, tv.created_at AS tpl_uploaded_at, "
                . "(SELECT COUNT(*) FROM documents d WHERE d.template_id = t.id) AS doc_count, "
                . "(SELECT COUNT(*) FROM documents d WHERE d.template_id = t.id AND d.status = 'issued') AS issued_count, "
                . "(SELECT COUNT(*) FROM document_template_versions v WHERE v.template_id = t.id) AS tpl_version_count")
            ->join('document_number_patterns p', 'p.id = t.number_pattern_id', 'left')
            ->join('document_template_versions tv', 'tv.id = t.current_template_version_id', 'left')
            ->orderBy('t.is_active', 'DESC')
            ->orderBy('t.name', 'ASC');

        if ($q !== '') {
            $builder->groupStart()
                ->like('t.code', $q)
                ->orLike('t.name', $q)
                ->orLike('t.document_kind', $q)
            ->groupEnd();
        }

        return view('panel/documents/templates_index', [
            'title'     => 'Jenis Dokumen — Tata Kelola',
            'pageHeading' => 'Jenis Dokumen',
            'activeMenu'  => 'documents_templates',
            'templates'   => $builder->get()->getResultArray(),
            'filters'     => ['q' => $q],
        ]);
    }

    public function createTemplate()
    {
        helper(['url', 'form']);

        return view('panel/documents/template_form', [
            'title'       => 'Tambah Jenis Dokumen — Tata Kelola',
            'pageHeading' => 'Tambah Jenis Dokumen',
            'activeMenu'  => 'documents_templates',
            'mode'        => 'create',
            'template'    => null,
            'templateVersions' => [],
            'templateVariables' => DocumentTemplateDocxRenderer::KNOWN_VARIABLES,
            'memberVariables'   => DocumentTemplateDocxRenderer::MEMBER_VARIABLES,
            'zipAvailable'      => DocumentTemplateDocxRenderer::zipAvailable(),
            'employees'   => $this->activeEmployees(),
            'patterns'    => $this->patternOptions(),
        ]);
    }

    public function storeTemplate()
    {
        helper(['url', 'form']);

        if (! $this->validate($this->templateRules(), $this->templateMessages())) {
            return redirect()->back()->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        try {
            $model = new DocumentTemplateModel();
            $model->insert($this->templatePayload());
            $tplId = (int) $model->getInsertID();
        } catch (Throwable $e) {
            log_message('error', 'Document template store error: ' . $e->getMessage());

            return redirect()->back()->withInput()
                ->with('error', 'Gagal menyimpan jenis dokumen. Kode mungkin sudah digunakan.');
        }

        AuditLog::record('document.template.create', 'document_template', $tplId, [
            'code' => trim((string) $this->request->getPost('code')),
            'name' => trim((string) $this->request->getPost('name')),
        ]);

        return redirect()->to(site_url('panel/dokumen-sk/jenis'))
            ->with('success', 'Jenis dokumen berhasil ditambahkan.');
    }

    public function editTemplate(int $id)
    {
        helper(['url', 'form']);

        $tpl = (new DocumentTemplateModel())->find($id);
        if (! $tpl) {
            throw PageNotFoundException::forPageNotFound('Jenis dokumen tidak ditemukan.');
        }

        $versions = (new DocumentTemplateVersionModel())
            ->where('template_id', $id)
            ->orderBy('id', 'DESC')
            ->findAll();

        return view('panel/documents/template_form', [
            'title'       => 'Edit Jenis Dokumen — Tata Kelola',
            'pageHeading' => 'Edit Jenis Dokumen',
            'activeMenu'  => 'documents_templates',
            'mode'        => 'edit',
            'template'    => $tpl,
            'templateVersions' => $versions,
            'templateVariables' => DocumentTemplateDocxRenderer::KNOWN_VARIABLES,
            'memberVariables'   => DocumentTemplateDocxRenderer::MEMBER_VARIABLES,
            'zipAvailable'      => DocumentTemplateDocxRenderer::zipAvailable(),
            'employees'   => $this->activeEmployees(),
            'patterns'    => $this->patternOptions(),
        ]);
    }

    public function updateTemplate(int $id)
    {
        helper(['url', 'form']);

        $existing = (new DocumentTemplateModel())->find($id);
        if (! $existing) {
            throw PageNotFoundException::forPageNotFound('Jenis dokumen tidak ditemukan.');
        }

        if (! $this->validate($this->templateRules($id), $this->templateMessages())) {
            return redirect()->back()->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        try {
            (new DocumentTemplateModel())->update($id, $this->templatePayload());
        } catch (Throwable $e) {
            log_message('error', 'Document template update error: ' . $e->getMessage());

            return redirect()->back()->withInput()
                ->with('error', 'Gagal memperbarui jenis dokumen. Kode mungkin sudah digunakan jenis lain.');
        }

        AuditLog::record('document.template.update', 'document_template', $id, [
            'code' => trim((string) $this->request->getPost('code')),
        ]);

        return redirect()->to(site_url('panel/dokumen-sk/jenis'))
            ->with('success', 'Jenis dokumen berhasil diperbarui.');
    }

    public function deleteTemplate(int $id)
    {
        $existing = (new DocumentTemplateModel())->find($id);
        if (! $existing) {
            return redirect()->to(site_url('panel/dokumen-sk/jenis'))
                ->with('error', 'Jenis dokumen tidak ditemukan.');
        }

        $docCount = Database::connect()->table('documents')->where('template_id', $id)->countAllResults();
        if ($docCount > 0) {
            return redirect()->to(site_url('panel/dokumen-sk/jenis'))
                ->with('error', 'Jenis dokumen ini sudah memiliki dokumen sehingga tidak dapat dihapus. Nonaktifkan saja.');
        }

        try {
            (new DocumentTemplateModel())->delete($id);
        } catch (Throwable $e) {
            log_message('error', 'Document template delete error: ' . $e->getMessage());

            return redirect()->to(site_url('panel/dokumen-sk/jenis'))
                ->with('error', 'Gagal menghapus jenis dokumen.');
        }

        AuditLog::record('document.template.delete', 'document_template', $id, [
            'code' => (string) ($existing['code'] ?? ''),
        ]);

        return redirect()->to(site_url('panel/dokumen-sk/jenis'))
            ->with('success', 'Jenis dokumen berhasil dihapus.');
    }

    // ---------------------------------------------------------- template DOCX custom

    /**
     * Unggah versi baru template DOCX custom untuk satu jenis dokumen.
     * Berkas divalidasi (ZIP valid, tanpa makro/VBA, XML aman) lalu
     * disimpan privat sebagai versi immutable; versi baru langsung
     * menjadi versi aktif jenis ini. Dokumen lama tidak berubah
     * karena memakai snapshot template_version_id masing-masing.
     */
    public function uploadTemplateDocx(int $id)
    {
        helper(['url', 'form']);

        $tpl = (new DocumentTemplateModel())->find($id);
        if (! $tpl) {
            throw PageNotFoundException::forPageNotFound('Jenis dokumen tidak ditemukan.');
        }

        $back = site_url('panel/dokumen-sk/jenis/' . $id . '/edit');

        if (! DocumentTemplateDocxRenderer::zipAvailable()) {
            return redirect()->to($back)->with('error', 'Ekstensi PHP zip tidak tersedia di server sehingga template DOCX custom tidak dapat dipakai. Layout standar tetap berjalan.');
        }

        $file = $this->request->getFile('template_docx');
        if ($file === null || ! $file->isValid() || $file->hasMoved()) {
            return redirect()->to($back)->with('error', 'Berkas template DOCX tidak valid atau belum dipilih.');
        }
        if ($file->getSizeByUnit('kb') > 10240) {
            return redirect()->to($back)->with('error', 'Ukuran berkas template melebihi 10 MB.');
        }
        $origName = (string) $file->getClientName();
        if (strtolower(pathinfo($origName, PATHINFO_EXTENSION)) !== 'docx') {
            return redirect()->to($back)->with('error', 'Format berkas harus .docx (Word biasa tanpa makro).');
        }

        $renderer = new DocumentTemplateDocxRenderer();
        try {
            $info = $renderer->validateTemplateFile((string) $file->getTempName());
        } catch (\InvalidArgumentException $e) {
            return redirect()->to($back)->with('error', 'Template DOCX ditolak: ' . $e->getMessage());
        }

        $dir = WRITEPATH . self::TEMPLATE_DIR;
        if (! is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $newName = $file->getRandomName();
        try {
            $file->move($dir, $newName);
        } catch (Throwable $e) {
            log_message('error', 'Template DOCX upload move error: ' . $e->getMessage());

            return redirect()->to($back)->with('error', 'Gagal menyimpan berkas template.');
        }

        $creator = $this->creatorSnapshot();
        $versionModel = new DocumentTemplateVersionModel();
        try {
            $versionModel->insert([
                'template_id' => $id,
                'file_name_asli' => $origName,
                'file_path' => self::TEMPLATE_DIR . '/' . $newName,
                'file_size_bytes' => $info['size_bytes'],
                'sha256' => $info['sha256'],
                'detected_variables_json' => json_encode($info['variables'], JSON_UNESCAPED_SLASHES),
                'uploaded_by_employee_id' => $creator['id'],
                'uploaded_by_name' => $creator['name'],
            ]);
            $versionId = (int) $versionModel->getInsertID();
            (new DocumentTemplateModel())->update($id, ['current_template_version_id' => $versionId]);
        } catch (Throwable $e) {
            @unlink($dir . '/' . $newName);
            log_message('error', 'Template DOCX version insert error: ' . $e->getMessage());

            return redirect()->to($back)->with('error', 'Gagal menyimpan versi template.');
        }

        AuditLog::record('document.template_docx.upload', 'document_template_version', $versionId, [
            'template_id' => $id,
            'variables' => implode(',', $info['variables']),
            'unknown_variables' => implode(',', $info['unknown_variables']),
        ]);

        $msg = 'Template DOCX versi #' . $versionId . ' berhasil diunggah dan menjadi template aktif jenis ini. '
            . count($info['variables']) . ' variabel terdeteksi'
            . ($info['variables'] === [] ? ' (belum ada variabel {{...}}; dokumen akan tercetak persis seperti template).' : ': '
                . implode(', ', array_map(static fn (string $v): string => '{{' . $v . '}}', $info['variables'])) . '.');
        if ($info['unknown_variables'] !== []) {
            $msg .= ' Peringatan: variabel tidak dikenal tetap tercetak apa adanya: '
                . implode(', ', array_map(static fn (string $v): string => '{{' . $v . '}}', $info['unknown_variables'])) . '.';
        }

        return redirect()->to($back)->with('success', $msg);
    }

    /** Unduh berkas template DOCX versi tertentu (privat, berpermission). */
    public function downloadTemplateDocx(int $versionId)
    {
        $version = (new DocumentTemplateVersionModel())->find($versionId);
        $full = $version ? $this->templateFilePath($version) : null;
        if ($full === null) {
            throw PageNotFoundException::forPageNotFound('Berkas template tidak ditemukan.');
        }

        AuditLog::record('document.template_docx.download', 'document_template_version', $versionId, [
            'file' => (string) ($version['file_name_asli'] ?? ''),
        ]);

        return $this->response
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $this->safeFilename((string) ($version['file_name_asli'] ?? 'template.docx')) . '"')
            ->setHeader('Content-Length', (string) filesize($full))
            ->setHeader('Cache-Control', 'private, no-store')
            ->setBody(file_get_contents($full));
    }

    /**
     * Hapus satu versi template. Ditolak bila masih menjadi versi
     * aktif atau masih dipakai snapshot dokumen (draft/issued).
     */
    public function deleteTemplateDocx(int $versionId)
    {
        helper(['url']);

        $version = (new DocumentTemplateVersionModel())->find($versionId);
        if (! $version) {
            return redirect()->to(site_url('panel/dokumen-sk/jenis'))->with('error', 'Versi template tidak ditemukan.');
        }
        $tplId = (int) $version['template_id'];
        $back = site_url('panel/dokumen-sk/jenis/' . $tplId . '/edit');

        $usedCount = Database::connect()->table('documents')->where('template_version_id', $versionId)->countAllResults();
        if ($usedCount > 0) {
            return redirect()->to($back)->with('error', 'Versi template ini masih dipakai ' . $usedCount . ' dokumen (snapshot) sehingga tidak dapat dihapus.');
        }
        $tpl = (new DocumentTemplateModel())->find($tplId);
        if ($tpl && (int) ($tpl['current_template_version_id'] ?? 0) === $versionId) {
            return redirect()->to($back)->with('error', 'Versi ini sedang menjadi template aktif. Unggah versi baru atau nonaktifkan template DOCX terlebih dahulu.');
        }

        $full = $this->templateFilePath($version);
        try {
            (new DocumentTemplateVersionModel())->delete($versionId);
            if ($full !== null) {
                @unlink($full);
            }
        } catch (Throwable $e) {
            log_message('error', 'Template DOCX version delete error: ' . $e->getMessage());

            return redirect()->to($back)->with('error', 'Gagal menghapus versi template.');
        }

        AuditLog::record('document.template_docx.delete', 'document_template_version', $versionId, [
            'template_id' => $tplId,
        ]);

        return redirect()->to($back)->with('success', 'Versi template #' . $versionId . ' berhasil dihapus.');
    }

    /** Nonaktifkan template DOCX custom: jenis kembali ke layout standar. */
    public function deactivateTemplateDocx(int $id)
    {
        helper(['url']);

        $tpl = (new DocumentTemplateModel())->find($id);
        if (! $tpl) {
            throw PageNotFoundException::forPageNotFound('Jenis dokumen tidak ditemukan.');
        }

        (new DocumentTemplateModel())->update($id, ['current_template_version_id' => null]);

        AuditLog::record('document.template_docx.deactivate', 'document_template', $id, []);

        return redirect()->to(site_url('panel/dokumen-sk/jenis/' . $id . '/edit'))
            ->with('success', 'Template DOCX custom dinonaktifkan. Jenis ini kembali memakai layout standar dari kode. Dokumen yang sudah terbit tetap memakai versinya masing-masing.');
    }

    // ------------------------------------------------------------------ dokumen

    public function create()
    {
        helper(['url', 'form']);

        $tplId = trim((string) ($this->request->getGet('template') ?? ''));
        $tpl   = ($tplId !== '' && is_numeric($tplId))
            ? Database::connect()->table('document_templates')->where('id', (int) $tplId)->get()->getRowArray()
            : null;

        return view('panel/documents/form', [
            'title'       => 'Tambah Dokumen — Tata Kelola',
            'pageHeading' => 'Tambah Dokumen',
            'activeMenu'  => 'documents',
            'mode'        => 'create',
            'document'    => null,
            'prefill'     => $tpl,
            'templates'   => $this->templateOptions(),
            'employees'   => $this->activeEmployees(),
            'patterns'    => $this->patternOptions(),
        ]);
    }

    public function store()
    {
        helper(['url', 'form']);

        if (! $this->validate($this->documentRules(), $this->documentMessages())) {
            return redirect()->back()->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $tpl = $this->findTemplate((int) $this->request->getPost('template_id'));
        if (! $tpl) {
            return redirect()->back()->withInput()
                ->with('error', 'Jenis dokumen tidak ditemukan atau tidak aktif.');
        }

        $dateError = $this->validityOrderInvalid(
            $this->request->getPost('valid_from'),
            $this->request->getPost('valid_until')
        );
        if ($dateError !== '') {
            return redirect()->back()->withInput()->with('error', $dateError);
        }

        $signatory = $this->resolveSignatory(
            $this->request->getPost('signature_employee_id'),
            (string) ($tpl['default_signatory_position_text'] ?? '')
        );
        $creator = $this->creatorSnapshot();

        try {
            $model = new GenericDocumentModel();
            $model->insert([
                'template_id' => (int) $tpl['id'],
                'template_version_id' => $this->activeTemplateVersionId($tpl),
                'template_name_snapshot' => (string) $tpl['name'],
                'title' => trim((string) $this->request->getPost('title')),
                'document_date' => trim((string) $this->request->getPost('document_date')),
                'number_mode' => trim((string) $this->request->getPost('number_mode')) === 'auto' ? 'auto' : 'manual',
                'status' => 'draft',
                'valid_from' => $this->nullIfEmpty($this->request->getPost('valid_from')),
                'valid_until' => $this->nullIfEmpty($this->request->getPost('valid_until')),
                'legal_basis' => $this->nullIfEmpty($this->request->getPost('legal_basis')),
                'content_text' => $this->nullIfEmpty($this->request->getPost('content_text')),
                'considerations_text' => $this->nullIfEmpty($this->request->getPost('considerations_text')),
                'attachment_note' => $this->nullIfEmpty($this->request->getPost('attachment_note')),
                'notes' => $this->nullIfEmpty($this->request->getPost('notes')),
                'signature_employee_id' => $signatory['id'],
                'signature_name' => $signatory['name'] !== '' ? $signatory['name'] : null,
                'signature_nip' => $signatory['nip'],
                'signature_position' => $signatory['position'] !== '' ? $signatory['position'] : null,
                'created_by_employee_id' => $creator['id'],
                'created_by_name' => $creator['name'],
            ]);
            $docId = (int) $model->getInsertID();

            $this->saveMembersFromPost($docId, $this->request->getPost('members'));
        } catch (Throwable $e) {
            log_message('error', 'Generic document store error: ' . $e->getMessage());

            return redirect()->back()->withInput()
                ->with('error', 'Gagal menyimpan dokumen.');
        }

        AuditLog::record('document.create', 'document', $docId, [
            'template' => (string) $tpl['name'],
            'title' => trim((string) $this->request->getPost('title')),
        ]);

        return redirect()->to(site_url('panel/dokumen-sk/' . $docId))
            ->with('success', 'Draft dokumen berhasil ditambahkan. Terbitkan nomor dari halaman detail bila sudah final.');
    }

    public function show(int $id)
    {
        helper(['url', 'form']);

        $doc = $this->findDocument($id);
        if (! $doc) {
            throw PageNotFoundException::forPageNotFound('Dokumen tidak ditemukan.');
        }

        $members = (new DocumentMemberModel())
            ->where('document_id', $id)
            ->orderBy('sequence_no', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();

        $patterns = $this->patternOptions();

        $segTokensByPattern = [];
        $segmentsByPattern  = [];
        foreach ($patterns as $p) {
            $tokens = DocumentNumberService::segmentTokens((string) $p['template']);
            $segTokensByPattern[(int) $p['id']] = $tokens;
            if ($tokens !== []) {
                $segmentsByPattern[(int) $p['id']] = Database::connect()
                    ->table('document_number_segments')
                    ->where('pattern_id', (int) $p['id'])
                    ->where('is_active', 1)
                    ->orderBy('segment_code', 'ASC')
                    ->orderBy('value_code', 'ASC')
                    ->get()->getResultArray();
            }
        }

        $template = Database::connect()->table('document_templates')
            ->where('id', (int) $doc['template_id'])->get()->getRowArray();

        // Info template DOCX yang dipakai dokumen ini (snapshot/draft aktif).
        $templateVersion = $this->resolveDocumentTemplateVersion($doc);
        $templateVersionId = $templateVersion ? (int) $templateVersion['id'] : null;
        $templateFileExists = $templateVersion
            ? $this->templateFilePath($templateVersion) !== null
            : false;
        $templateIsCustom = $templateVersion !== null && $templateFileExists;

        return view('panel/documents/show', [
            'title'              => 'Detail Dokumen — Tata Kelola',
            'pageHeading'        => 'Detail Dokumen',
            'activeMenu'         => 'documents',
            'document'           => $doc,
            'members'            => $members,
            'template'           => $template,
            'employees'          => $this->activeEmployees(),
            'patterns'           => $patterns,
            'segTokensByPattern' => $segTokensByPattern,
            'segmentsByPattern'  => $segmentsByPattern,
            'validity'           => GenericDocumentModel::validityState($doc['valid_until'] ?? null),
            'locked'             => (string) ($doc['status'] ?? '') === 'issued',
            'templateVersion'    => $templateVersion,
            'templateVersionId'  => $templateVersionId,
            'templateIsCustom'   => $templateIsCustom,
        ]);
    }

    public function edit(int $id)
    {
        helper(['url', 'form']);

        $doc = $this->findDocument($id);
        if (! $doc) {
            throw PageNotFoundException::forPageNotFound('Dokumen tidak ditemukan.');
        }
        if ((string) ($doc['status'] ?? '') === 'issued') {
            return redirect()->to(site_url('panel/dokumen-sk/' . $id))
                ->with('error', 'Dokumen yang sudah diterbitkan tidak dapat diubah. Nomor dan isinya terkunci.');
        }

        $members = (new DocumentMemberModel())
            ->where('document_id', $id)
            ->orderBy('sequence_no', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();

        return view('panel/documents/form', [
            'title'       => 'Edit Dokumen — Tata Kelola',
            'pageHeading' => 'Edit Dokumen',
            'activeMenu'  => 'documents',
            'mode'        => 'edit',
            'document'    => $doc,
            'members'     => $members,
            'prefill'     => null,
            'templates'   => $this->templateOptions(),
            'employees'   => $this->activeEmployees(),
            'patterns'    => $this->patternOptions(),
        ]);
    }

    public function update(int $id)
    {
        helper(['url', 'form']);

        $existing = $this->findDocument($id);
        if (! $existing) {
            throw PageNotFoundException::forPageNotFound('Dokumen tidak ditemukan.');
        }
        if ((string) ($existing['status'] ?? '') === 'issued') {
            return redirect()->to(site_url('panel/dokumen-sk/' . $id))
                ->with('error', 'Dokumen yang sudah diterbitkan tidak dapat diubah. Nomor dan isinya terkunci.');
        }

        if (! $this->validate($this->documentRules(), $this->documentMessages())) {
            return redirect()->back()->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $tpl = $this->findTemplate((int) $this->request->getPost('template_id'));
        if (! $tpl) {
            return redirect()->back()->withInput()
                ->with('error', 'Jenis dokumen tidak ditemukan atau tidak aktif.');
        }

        $dateError = $this->validityOrderInvalid(
            $this->request->getPost('valid_from'),
            $this->request->getPost('valid_until')
        );
        if ($dateError !== '') {
            return redirect()->back()->withInput()->with('error', $dateError);
        }

        $signatory = $this->resolveSignatory(
            $this->request->getPost('signature_employee_id'),
            (string) ($tpl['default_signatory_position_text'] ?? ''),
            $existing
        );

        $db = Database::connect();
        try {
            $db->transStart();

            (new GenericDocumentModel())->update($id, [
                'template_id' => (int) $tpl['id'],
                'template_version_id' => $this->activeTemplateVersionId($tpl),
                'template_name_snapshot' => (string) $existing['template_name_snapshot'],
                'title' => trim((string) $this->request->getPost('title')),
                'document_date' => trim((string) $this->request->getPost('document_date')),
                'number_mode' => trim((string) $this->request->getPost('number_mode')) === 'auto' ? 'auto' : 'manual',
                'valid_from' => $this->nullIfEmpty($this->request->getPost('valid_from')),
                'valid_until' => $this->nullIfEmpty($this->request->getPost('valid_until')),
                'legal_basis' => $this->nullIfEmpty($this->request->getPost('legal_basis')),
                'content_text' => $this->nullIfEmpty($this->request->getPost('content_text')),
                'considerations_text' => $this->nullIfEmpty($this->request->getPost('considerations_text')),
                'attachment_note' => $this->nullIfEmpty($this->request->getPost('attachment_note')),
                'notes' => $this->nullIfEmpty($this->request->getPost('notes')),
                'signature_employee_id' => $signatory['id'],
                'signature_name' => $signatory['name'] !== '' ? $signatory['name'] : null,
                'signature_nip' => $signatory['nip'],
                'signature_position' => $signatory['position'] !== '' ? $signatory['position'] : null,
            ]);

            // Anggota diganti penuh dari form (hanya saat draft).
            $db->table('document_members')->where('document_id', $id)->delete();
            $this->saveMembersFromPost($id, $this->request->getPost('members'));

            $db->transComplete();
            if ($db->transStatus() === false) {
                throw new \RuntimeException('transaksi gagal');
            }
        } catch (Throwable $e) {
            log_message('error', 'Generic document update error: ' . $e->getMessage());

            return redirect()->back()->withInput()
                ->with('error', 'Gagal memperbarui dokumen.');
        }

        AuditLog::record('document.update', 'document', $id, [
            'title' => trim((string) $this->request->getPost('title')),
        ]);

        return redirect()->to(site_url('panel/dokumen-sk/' . $id))
            ->with('success', 'Dokumen berhasil diperbarui.');
    }

    public function duplicate(int $id)
    {
        helper(['url', 'form']);

        $src = $this->findDocument($id);
        if (! $src) {
            throw PageNotFoundException::forPageNotFound('Dokumen tidak ditemukan.');
        }

        $db = Database::connect();
        try {
            $db->transStart();

            $model = new GenericDocumentModel();
            $model->insert([
                'template_id' => (int) $src['template_id'],
                'template_version_id' => $this->activeTemplateVersionId($src),
                'template_name_snapshot' => (string) $src['template_name_snapshot'],
                'title' => trim((string) $src['title']) !== '' ? (string) $src['title'] : 'Dokumen (salinan)',
                'document_date' => date('Y-m-d'),
                'number_mode' => (string) ($src['number_mode'] ?? 'manual'),
                'status' => 'draft',
                'valid_from' => $src['valid_from'] ?? null,
                'valid_until' => $src['valid_until'] ?? null,
                'legal_basis' => $src['legal_basis'] ?? null,
                'content_text' => $src['content_text'] ?? null,
                'considerations_text' => $src['considerations_text'] ?? null,
                'attachment_note' => $src['attachment_note'] ?? null,
                'notes' => $src['notes'] ?? null,
                'signature_employee_id' => $src['signature_employee_id'] ?? null,
                'signature_name' => $src['signature_name'] ?? null,
                'signature_nip' => $src['signature_nip'] ?? null,
                'signature_position' => $src['signature_position'] ?? null,
                'created_by_employee_id' => $this->creatorSnapshot()['id'],
                'created_by_name' => $this->creatorSnapshot()['name'],
            ]);
            $newId = (int) $model->getInsertID();

            $members = (new DocumentMemberModel())
                ->where('document_id', $id)
                ->orderBy('sequence_no', 'ASC')
                ->orderBy('id', 'ASC')
                ->findAll();
            foreach ($members as $m) {
                unset($m['id'], $m['created_at'], $m['updated_at']);
                $m['document_id'] = $newId;
                (new DocumentMemberModel())->insert($m);
            }

            $db->transComplete();
            if ($db->transStatus() === false) {
                throw new \RuntimeException('transaksi gagal');
            }
        } catch (Throwable $e) {
            log_message('error', 'Generic document duplicate error: ' . $e->getMessage());

            return redirect()->to(site_url('panel/dokumen-sk/' . $id))
                ->with('error', 'Gagal menggandakan dokumen.');
        }

        AuditLog::record('document.duplicate', 'document', $newId, [
            'source_id' => $id,
            'source_number' => (string) ($src['number_text'] ?? ''),
        ]);

        return redirect()->to(site_url('panel/dokumen-sk/' . $newId . '/edit'))
            ->with('success', 'Dokumen berhasil digandakan sebagai draft baru (nomor kosong). Sesuaikan tanggal dan isi, lalu terbitkan.');
    }

    /**
     * Terbitkan dokumen: nomor manual (petugas) atau otomatis (pola).
     * Sekali untuk draft; issued terkunci sesudahnya.
     */
    public function issue(int $id)
    {
        helper(['url', 'form']);

        $doc = $this->findDocument($id);
        if (! $doc) {
            throw PageNotFoundException::forPageNotFound('Dokumen tidak ditemukan.');
        }
        if ((string) ($doc['status'] ?? '') === 'issued') {
            return redirect()->to(site_url('panel/dokumen-sk/' . $id . '#terbit'))
                ->with('error', 'Dokumen ini sudah diterbitkan dengan nomor ' . (string) ($doc['number_text'] ?? '') . '. Nomor dan isi terkunci.');
        }

        $mode = trim((string) ($doc['number_mode'] ?? 'manual'));
        $db   = Database::connect();

        try {
            $db->transStart();

            $fresh = $db->table('documents')->where('id', $id)->get()->getRowArray();
            if (! $fresh || (string) ($fresh['status'] ?? '') === 'issued') {
                throw new \RuntimeException('Dokumen ini sudah diterbitkan.');
            }

            $session    = session();
            $issuerName = trim((string) ($session->get('user_name') ?? ''));
            $issuerId   = $session->get('user_id') ? (int) $session->get('user_id') : null;
            $now        = date('Y-m-d H:i:s');

            // Kunci snapshot versi template aktif jenis saat diterbitkan.
            $tplRow = $db->table('document_templates')->where('id', (int) $fresh['template_id'])->get()->getRowArray();
            $lockedVersionId = $tplRow ? $this->activeTemplateVersionId($tplRow) : (isset($fresh['template_version_id']) && $fresh['template_version_id'] !== null ? (int) $fresh['template_version_id'] : null);

            if ($mode === 'auto') {
                $patternId = (int) ($this->request->getPost('number_pattern_id') ?? 0);
                if ($patternId <= 0) {
                    $db->transRollback();
                    return redirect()->to(site_url('panel/dokumen-sk/' . $id . '#terbit'))
                        ->with('error', 'Pilih pola penomoran terlebih dahulu untuk nomor otomatis.');
                }
                $pattern = $db->table('document_number_patterns')->where('id', $patternId)->get()->getRowArray();
                if (! $pattern || (int) ($pattern['is_active'] ?? 0) !== 1) {
                    $db->transRollback();
                    return redirect()->to(site_url('panel/dokumen-sk/' . $id . '#terbit'))
                        ->with('error', 'Pola penomoran tidak ditemukan atau tidak aktif.');
                }

                $segments = [];
                foreach (DocumentNumberService::segmentTokens((string) $pattern['template']) as $token) {
                    $v = trim((string) ($this->request->getPost('seg_' . $token) ?? ''));
                    if ($v !== '') {
                        $segments[$token] = $v;
                    }
                }

                $issued = (new DocumentNumberService())->issue(
                    $patternId,
                    (string) $fresh['document_date'],
                    $segments,
                    'generic_document',
                    $id
                );

                $db->table('documents')->where('id', $id)->update([
                    'number_text' => $issued['number_text'],
                    'template_version_id' => $lockedVersionId,
                    'number_pattern_id' => $patternId,
                    'number_year' => $issued['year'],
                    'number_sequence_no' => $issued['sequence_no'],
                    'number_issue_id' => $issued['issue_id'],
                    'segments_snapshot' => $issued['segments_snapshot'],
                    'status' => 'issued',
                    'issued_at' => $now,
                    'issued_by_user_id' => $issuerId,
                    'issued_by_name' => $issuerName !== '' ? $issuerName : null,
                    'updated_at' => $now,
                ]);
            } else {
                $manual = trim((string) ($this->request->getPost('manual_number') ?? ''));
                if ($manual === '') {
                    $db->transRollback();
                    return redirect()->to(site_url('panel/dokumen-sk/' . $id . '#terbit'))
                        ->with('error', 'Isi nomor dokumen manual terlebih dahulu.');
                }
                if (mb_strlen($manual) > 500) {
                    $db->transRollback();
                    return redirect()->to(site_url('panel/dokumen-sk/' . $id . '#terbit'))
                        ->with('error', 'Nomor dokumen maksimal 500 karakter.');
                }
                $dup = $db->table('documents')->where('number_text', $manual)->where('id !=', $id)->countAllResults();
                if ($dup > 0) {
                    $db->transRollback();
                    return redirect()->to(site_url('panel/dokumen-sk/' . $id . '#terbit'))
                        ->with('error', 'Nomor dokumen tersebut sudah digunakan dokumen lain.');
                }

                $db->table('documents')->where('id', $id)->update([
                    'number_text' => $manual,
                    'template_version_id' => $lockedVersionId,
                    'status' => 'issued',
                    'issued_at' => $now,
                    'issued_by_user_id' => $issuerId,
                    'issued_by_name' => $issuerName !== '' ? $issuerName : null,
                    'updated_at' => $now,
                ]);
                $issued = ['number_text' => $manual, 'sequence_no' => null, 'year' => (int) substr((string) $fresh['document_date'], 0, 4)];
            }

            $db->transComplete();
            if ($db->transStatus() === false) {
                throw new \RuntimeException('Transaksi penerbitan nomor gagal.');
            }
        } catch (Throwable $e) {
            log_message('error', 'Generic document issue error: ' . $e->getMessage());

            return redirect()->to(site_url('panel/dokumen-sk/' . $id . '#terbit'))
                ->with('error', 'Gagal menerbitkan nomor: ' . $e->getMessage());
        }

        AuditLog::record('document.issue', 'document', $id, [
            'number_text' => $issued['number_text'],
            'mode' => $mode,
            'template_version_id' => $lockedVersionId,
        ]);

        return redirect()->to(site_url('panel/dokumen-sk/' . $id))
            ->with('success', 'Nomor dokumen berhasil diterbitkan: ' . $issued['number_text'] . '. Nomor dan isi dokumen terkunci.');
    }

    public function delete(int $id)
    {
        $existing = $this->findDocument($id);
        if (! $existing) {
            return redirect()->to(site_url('panel/dokumen-sk'))
                ->with('error', 'Dokumen tidak ditemukan.');
        }
        if ((string) ($existing['status'] ?? '') === 'issued') {
            return redirect()->to(site_url('panel/dokumen-sk/' . $id))
                ->with('error', 'Dokumen yang sudah diterbitkan tidak dapat dihapus agar nomornya tetap tercatat.');
        }

        try {
            (new GenericDocumentModel())->delete($id);
        } catch (Throwable $e) {
            log_message('error', 'Generic document delete error: ' . $e->getMessage());

            return redirect()->to(site_url('panel/dokumen-sk'))
                ->with('error', 'Gagal menghapus dokumen.');
        }

        AuditLog::record('document.delete', 'document', $id, [
            'title' => (string) ($existing['title'] ?? ''),
        ]);

        return redirect()->to(site_url('panel/dokumen-sk'))
            ->with('success', 'Draft dokumen berhasil dihapus.');
    }

    // ------------------------------------------------------------------ Word

    public function word(int $id)
    {
        helper(['url']);

        $doc = $this->findDocument($id);
        if (! $doc) {
            throw PageNotFoundException::forPageNotFound('Dokumen tidak ditemukan.');
        }

        $members = (new DocumentMemberModel())
            ->where('document_id', $id)
            ->orderBy('sequence_no', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();

        $institution = $this->institutionData();
        $docx        = null;
        $docxCustom  = false;
        $templateVersionId = null;

        // Template DOCX custom dari snapshot dokumen (draft: versi
        // aktif jenis; issued: versi terkunci). Bila snapshot kosong
        // pada dokumen issued -> error jelas, tidak diam-diam ganti
        // layout standar.
        $snapshotVersion = $this->resolveDocumentTemplateVersion($doc);
        if ($snapshotVersion !== null) {
            $templateVersionId = (int) $snapshotVersion['id'];
            $full = $this->templateFilePath($snapshotVersion);
            if ($full === null) {
                if ((string) ($doc['status'] ?? '') === 'issued') {
                    throw new \RuntimeException('Berkas template DOCX snapshot dokumen ini tidak ditemukan sehingga dokumen yang sudah terbit tidak dapat dicetak ulang. Hubungi administrator.');
                }
                // Draft yang berkas templatenya hilang: jatuh ke standar.
            } else {
                try {
                    $docx = (new DocumentTemplateDocxRenderer())->render($full, $doc, $members, $institution);
                    $docxCustom = $docx !== null && $docx !== '';
                } catch (Throwable $e) {
                    if ((string) ($doc['status'] ?? '') === 'issued') {
                        throw $e;
                    }
                    log_message('error', 'Template DOCX render (draft) gagal, fallback standar: ' . $e->getMessage());
                    $docx = null;
                }
            }
        }

        if ($docx === null) {
            $docx = (new GenericDocumentDocx())->build($doc, $members, $institution);
        }
        $filename = 'Dokumen-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', trim((string) ($doc['number_text'] ?? '')) ?: ('ID-' . $id)) . '.docx';

        AuditLog::record('document.word', 'document', $id, [
            'number_text' => (string) ($doc['number_text'] ?? ''),
            'status' => (string) ($doc['status'] ?? ''),
            'template_version_id' => $templateVersionId,
            'layout' => $docxCustom ? 'custom' : 'standar',
        ]);

        return $this->docxResponse($docx, $filename);
    }

    // ------------------------------------------------------------------ helper

    private function findDocument(int $id): ?array
    {
        return (new GenericDocumentModel())->find($id);
    }

    /**
     * ID versi template DOCX aktif untuk satu baris jenis (atau baris
     * dokumen sumber gandakan): current_template_version_id valid
     * bila barisnya masih ada; selain itu versi terbesar template itu.
     *
     * @param array<string,mixed> $row baris document_templates / documents
     */
    private function activeTemplateVersionId(array $row): ?int
    {
        // Baris documents memuat template_id; baris document_templates tidak.
        $templateId = (int) ($row['template_id'] ?? $row['id'] ?? 0);
        if ($templateId <= 0) {
            return isset($row['template_version_id']) && $row['template_version_id'] !== null
                ? (int) $row['template_version_id']
                : null;
        }

        $current = isset($row['current_template_version_id']) && $row['current_template_version_id'] !== null
            ? (int) $row['current_template_version_id']
            : null;
        if ($current !== null && $current > 0) {
            $exists = (new DocumentTemplateVersionModel())->find($current);
            if ($exists) {
                return $current;
            }
        }

        $latest = Database::connect()->table('document_template_versions')
            ->select('id')
            ->where('template_id', $templateId)
            ->orderBy('id', 'DESC')
            ->get()
            ->getRowArray();

        return $latest ? (int) $latest['id'] : null;
    }

    /**
     * Baris versi template yang dipakai dokumen: snapshot dokumen
     * bila ada; untuk draft, versi aktif jenis saat ini. NULL bila
     * dokumen memakai layout standar.
     *
     * @param array<string,mixed> $doc
     */
    private function resolveDocumentTemplateVersion(array $doc): ?array
    {
        $versionId = isset($doc['template_version_id']) && $doc['template_version_id'] !== null
            ? (int) $doc['template_version_id']
            : null;

        if ((string) ($doc['status'] ?? '') !== 'issued') {
            $tpl = Database::connect()->table('document_templates')
                ->where('id', (int) ($doc['template_id'] ?? 0))
                ->get()
                ->getRowArray();
            if ($tpl) {
                $versionId = $this->activeTemplateVersionId($tpl);
            }
        }

        if ($versionId === null || $versionId <= 0) {
            return null;
        }

        return (new DocumentTemplateVersionModel())->find($versionId);
    }

    /**
     * Path absolut berkas template privat; NULL bila path tidak aman
     * atau berkas tidak ada. Path DB harus rel uploads/document-templates/.
     *
     * @param array<string,mixed> $version
     */
    private function templateFilePath(array $version): ?string
    {
        $rel = trim((string) ($version['file_path'] ?? ''));
        if ($rel === '' || str_contains($rel, '..') || str_starts_with($rel, '/')) {
            return null;
        }
        if (! str_starts_with($rel, self::TEMPLATE_DIR . '/')) {
            return null;
        }
        $full = WRITEPATH . $rel;
        $base = realpath(WRITEPATH . self::TEMPLATE_DIR);
        $real = realpath($full);
        if ($base === false || $real === false || ! str_starts_with($real, $base . DIRECTORY_SEPARATOR)) {
            return null;
        }

        return $real;
    }

    private function safeFilename(string $name): string
    {
        $base = basename(str_replace('\\', '/', $name));

        return preg_replace('/[^A-Za-z0-9._-]+/', '-', $base) ?: 'template.docx';
    }

    private function findTemplate(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $row = Database::connect()->table('document_templates')->where('id', $id)->where('is_active', 1)->get()->getRowArray();

        return $row ?: null;
    }

    private function templateOptions(): array
    {
        return Database::connect()->table('document_templates')
            ->select('id, code, name, document_kind, number_pattern_id, is_active')
            ->orderBy('is_active', 'DESC')
            ->orderBy('name', 'ASC')
            ->get()->getResultArray();
    }

    private function patternOptions(): array
    {
        return Database::connect()->table('document_number_patterns')
            ->where('is_active', 1)
            ->orderBy('name', 'ASC')
            ->get()->getResultArray();
    }

    /**
     * @param array<int,array<string,mixed>>|mixed $raw baris members[] dari form
     */
    private function saveMembersFromPost(int $docId, mixed $raw): void
    {
        if (! is_array($raw)) {
            return;
        }

        $empModel = new EmployeeModel();
        $seq = 1;
        foreach ($raw as $row) {
            if (! is_array($row)) {
                continue;
            }
            $role = trim((string) ($row['role_text'] ?? ''));
            $empId = isset($row['employee_id']) && is_numeric($row['employee_id']) ? (int) $row['employee_id'] : 0;
            $freeName = trim((string) ($row['member_name'] ?? ''));

            if ($role === '') {
                continue;
            }

            if ($empId > 0) {
                $emp = $this->findActiveEmployee($empId);
                if (! $emp) {
                    continue;
                }
                (new DocumentMemberModel())->insert([
                    'document_id' => $docId,
                    'employee_id' => (int) $emp['id'],
                    'role_text' => $role,
                    'sequence_no' => $seq,
                    'member_name' => $empModel->formatDisplayName($emp),
                    'member_nip' => trim((string) ($emp['nip'] ?? '')) !== '' ? (string) $emp['nip'] : null,
                    'member_rank_grade' => trim((string) ($emp['rank_grade'] ?? '')) !== '' ? (string) $emp['rank_grade'] : null,
                    'member_position_name' => trim((string) ($emp['position_name'] ?? '')) !== '' ? (string) $emp['position_name'] : null,
                    'member_work_unit_name' => trim((string) ($emp['work_unit_name'] ?? '')) !== '' ? (string) $emp['work_unit_name'] : null,
                ]);
            } elseif ($freeName !== '') {
                (new DocumentMemberModel())->insert([
                    'document_id' => $docId,
                    'employee_id' => null,
                    'role_text' => $role,
                    'sequence_no' => $seq,
                    'member_name' => $freeName,
                    'member_nip' => null,
                    'member_rank_grade' => null,
                    'member_position_name' => null,
                    'member_work_unit_name' => null,
                ]);
            } else {
                continue;
            }
            $seq++;
        }
    }

    private function validityOrderInvalid(mixed $from, mixed $until): string
    {
        $from = trim((string) ($from ?? ''));
        $until = trim((string) ($until ?? ''));
        if ($from !== '' && $until !== '' && $until < $from) {
            return 'Tanggal berlaku sampai tidak boleh lebih awal dari berlaku mulai.';
        }

        return '';
    }

    private function activeEmployees(): array
    {
        return Database::connect()->table('employees e')
            ->select('e.id, e.nip, e.full_name, e.front_title, e.back_title, e.rank_grade, p.name AS position_name, wu.name AS work_unit_name')
            ->join('positions p', 'p.id = e.position_id', 'left')
            ->join('work_units wu', 'wu.id = p.work_unit_id', 'left')
            ->where('e.is_active', 1)
            ->orderBy('e.full_name', 'ASC')
            ->get()
            ->getResultArray();
    }

    private function findActiveEmployee(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        return Database::connect()->table('employees e')
            ->select('e.id, e.nip, e.full_name, e.front_title, e.back_title, e.rank_grade, p.name AS position_name, wu.name AS work_unit_name')
            ->join('positions p', 'p.id = e.position_id', 'left')
            ->join('work_units wu', 'wu.id = p.work_unit_id', 'left')
            ->where('e.id', $id)
            ->where('e.is_active', 1)
            ->get()
            ->getRowArray();
    }

    /**
     * Penandatangan dipilih manual per dokumen. Kosong pada form edit
     * berarti tetap memakai snapshot lama (pola sama form keputusan cuti).
     *
     * @return array{id:int|null,name:string,nip:?string,position:string}
     */
    private function resolveSignatory(mixed $chosenId, string $fallbackPosition = '', ?array $existing = null): array
    {
        $chosenId = is_numeric($chosenId) ? (int) $chosenId : 0;
        if ($chosenId <= 0) {
            if ($existing !== null && ! empty($existing['signature_employee_id'])) {
                return [
                    'id' => (int) $existing['signature_employee_id'],
                    'name' => (string) ($existing['signature_name'] ?? ''),
                    'nip' => $existing['signature_nip'] ?? null,
                    'position' => (string) ($existing['signature_position'] ?? ''),
                ];
            }
            $pos = trim($fallbackPosition);

            return ['id' => null, 'name' => '', 'nip' => null, 'position' => $pos !== '' ? $pos : ''];
        }

        $emp = $this->findActiveEmployee($chosenId);
        if (! $emp) {
            return ['id' => null, 'name' => '', 'nip' => null, 'position' => ''];
        }

        $pos = trim((string) ($emp['position_name'] ?? ''));
        if ($pos === '') {
            $pos = trim($fallbackPosition);
        }

        return [
            'id' => (int) $emp['id'],
            'name' => (new EmployeeModel())->formatDisplayName($emp),
            'nip' => trim((string) ($emp['nip'] ?? '')) !== '' ? (string) $emp['nip'] : null,
            'position' => $pos !== '' ? $pos : 'Pejabat yang Berwenang',
        ];
    }

    /** @return array{id:int|null,name:?string} */
    private function creatorSnapshot(): array
    {
        $session = null;
        try {
            $session = session();
        } catch (Throwable) {
            $session = null;
        }
        if ($session === null) {
            return ['id' => null, 'name' => null];
        }

        $empId = $session->get('employee_id');
        $name  = trim((string) ($session->get('user_name') ?? ''));

        return [
            'id' => $empId ? (int) $empId : null,
            'name' => $name !== '' ? $name : null,
        ];
    }

    private function institutionData(): array
    {
        return [
            'name'    => institution('institution_name', app_name()),
            'parent_n1' => institution('parent_unit_n1_name'),
            'parent_n2' => institution('parent_unit_n2_name'),
            'address' => institution('address'),
            'city'    => institution('city'),
        ];
    }

    // ------------------------------------------------------------------ validasi

    /** @return array<string,string> */
    private function templateRules(?int $excludeId = null): array
    {
        $unique = $excludeId !== null
            ? 'required|regex_match[/^[a-z][a-z0-9_\\-]*$/]|max_length[100]|is_unique[document_templates.code,id,' . $excludeId . ']'
            : 'required|regex_match[/^[a-z][a-z0-9_\\-]*$/]|max_length[100]|is_unique[document_templates.code]';

        return [
            'code' => $unique,
            'name' => 'required|min_length[3]|max_length[255]',
            'document_kind' => 'permit_empty|max_length[100]',
            'number_pattern_id' => 'permit_empty|is_natural_no_zero',
            'default_signatory_employee_id' => 'permit_empty|is_natural_no_zero',
            'default_signatory_position_text' => 'permit_empty|max_length[255]',
            'default_validity_months' => 'permit_empty|is_natural|max_length[4]',
            'structure_text' => 'permit_empty|max_length[10000]',
            'notes' => 'permit_empty|max_length[5000]',
        ];
    }

    /** @return array<string,array<string,string>> */
    private function templateMessages(): array
    {
        return [
            'code' => [
                'required' => 'Kode jenis wajib diisi.',
                'regex_match' => 'Kode jenis harus huruf kecil, angka, garis bawah, atau hubung, dan diawali huruf.',
                'is_unique' => 'Kode jenis sudah digunakan jenis lain.',
            ],
            'name' => ['required' => 'Nama jenis wajib diisi.', 'min_length' => 'Nama jenis minimal 3 karakter.'],
            'number_pattern_id' => ['is_natural_no_zero' => 'Pola penomoran default tidak valid.'],
            'default_signatory_employee_id' => ['is_natural_no_zero' => 'Penandatangan default tidak valid.'],
            'default_validity_months' => ['is_natural' => 'Masa berlaku default harus bilangan bulat 0 atau lebih.'],
        ];
    }

    /** @return array<string,mixed> */
    private function templatePayload(): array
    {
        return [
            'code' => trim((string) $this->request->getPost('code')),
            'name' => trim((string) $this->request->getPost('name')),
            'document_kind' => $this->nullIfEmpty($this->request->getPost('document_kind')),
            'number_pattern_id' => $this->nullIfEmpty($this->request->getPost('number_pattern_id')),
            'default_signatory_employee_id' => $this->nullIfEmpty($this->request->getPost('default_signatory_employee_id')),
            'default_signatory_position_text' => $this->nullIfEmpty($this->request->getPost('default_signatory_position_text')),
            'default_validity_months' => (int) ($this->request->getPost('default_validity_months') ?? 0),
            'structure_text' => $this->nullIfEmpty($this->request->getPost('structure_text')),
            'notes' => $this->nullIfEmpty($this->request->getPost('notes')),
            'is_active' => $this->request->getPost('is_active') ? 1 : 0,
        ];
    }

    /** @return array<string,string> */
    private function documentRules(): array
    {
        return [
            'template_id' => 'required|is_natural_no_zero',
            'title' => 'required|min_length[3]|max_length[255]',
            'document_date' => 'required|valid_date[Y-m-d]',
            'number_mode' => 'required|in_list[manual,auto]',
            'valid_from' => 'permit_empty|valid_date[Y-m-d]',
            'valid_until' => 'permit_empty|valid_date[Y-m-d]',
            'legal_basis' => 'permit_empty|max_length[10000]',
            'content_text' => 'permit_empty|max_length[20000]',
            'considerations_text' => 'permit_empty|max_length[10000]',
            'attachment_note' => 'permit_empty|max_length[255]',
            'signature_employee_id' => 'permit_empty|is_natural_no_zero',
            'notes' => 'permit_empty|max_length[5000]',
        ];
    }

    /** @return array<string,array<string,string>> */
    private function documentMessages(): array
    {
        return [
            'template_id' => ['required' => 'Pilih jenis dokumen.', 'is_natural_no_zero' => 'Jenis dokumen tidak valid.'],
            'title' => ['required' => 'Judul dokumen wajib diisi.', 'min_length' => 'Judul dokumen minimal 3 karakter.'],
            'document_date' => ['required' => 'Tanggal dokumen wajib diisi.', 'valid_date' => 'Tanggal dokumen tidak valid.'],
            'number_mode' => ['in_list' => 'Cara penomoran tidak valid.'],
            'valid_from' => ['valid_date' => 'Tanggal berlaku mulai tidak valid.'],
            'valid_until' => ['valid_date' => 'Tanggal berlaku sampai tidak valid.'],
            'signature_employee_id' => ['is_natural_no_zero' => 'Penandatangan tidak valid.'],
        ];
    }

    private function nullIfEmpty(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));

        return $value !== '' ? $value : null;
    }

    private function docxResponse(string $docx, string $filename)
    {
        return $this->response
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setHeader('Content-Length', (string) strlen($docx))
            ->setHeader('Cache-Control', 'private, no-store')
            ->setBody($docx);
    }
}

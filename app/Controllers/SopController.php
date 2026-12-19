<?php

namespace App\Controllers;

use App\Libraries\AuditLog;
use App\Libraries\DocumentNumberService;
use App\Libraries\LeavePermitService;
use App\Libraries\SopDocumentDocx;
use App\Libraries\SopDocumentPdf;
use App\Models\SopAttachmentModel;
use App\Models\SopCategoryModel;
use App\Models\SopModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;
use Throwable;

/**
 * Panel Manajemen SOP (Standar Prosedur Operasional) — tanpa approval.
 *
 * Dua permission:
 *  - sop.manage (hr_verifier/admin): buat draft, terbitkan bernomor
 *    (manual/otomatis dari pola penomoran), revisi versi, arsip, kategori,
 *    dan lampiran prosedur.
 *  - sop.view (semua role): melihat SOP terbit + riwayat versi dan
 *    mengunduh berkas prosedur.
 *
 * Nomor milik rantai SOP: hanya row root (parent_id NULL) yang menyimpan
 * number_text; revisi (versi child) mewarisi nomor rantai. Nomor terkunci
 * setelah terbit — tiruan/pola MeetingController::issueInvitation.
 *
 * Route grup `panel/sop`: grup baca filter permission:sop.view, grup
 * kelola filter permission:sop.manage.
 */
class SopController extends Controller
{
    private const ATTACH_DIR     = 'uploads/sops';
    private const ATTACH_MAX_KB  = 10240;
    private const ATTACH_MIMES   = [
        'application/pdf',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'image/png',
        'image/jpeg',
        'text/plain',
    ];

    // ------------------------------------------------------------------ daftar

    public function index()
    {
        helper(['url', 'form']);

        $manage    = can('sop.manage');
        $keyword   = trim((string) ($this->request->getGet('q') ?? ''));
        $categoryId = (int) ($this->request->getGet('category_id') ?? 0);
        $status    = trim((string) ($this->request->getGet('status') ?? ''));

        $builder = (new SopModel())
            ->select('sops.*, c.name AS category_name, c.code AS category_code, w.name AS work_unit_name')
            ->join('sop_categories c', 'c.id = sops.category_id', 'left')
            ->join('work_units w', 'w.id = sops.work_unit_id', 'left');

        // Pemegang sop.view saja hanya melihat status terbit/digantikan.
        if (! $manage) {
            $builder->whereIn('sops.status', SopModel::VIEWABLE_STATUSES);
        } elseif (in_array($status, array_keys(SopModel::STATUS_LABELS), true)) {
            $builder->where('sops.status', $status);
        }

        if ($keyword !== '') {
            $builder->groupStart()
                ->like('sops.title', $keyword)
                ->orLike('sops.number_text', $keyword)
                ->groupEnd();
        }
        if ($categoryId > 0) {
            $builder->where('sops.category_id', $categoryId);
        }

        $sops = $builder->orderBy('sops.updated_at', 'DESC')->orderBy('sops.id', 'DESC')->findAll();

        $attachCounts = [];
        if ($sops !== []) {
            $rows = Database::connect()->table('sop_attachments')
                ->select('sop_id, COUNT(*) AS total')
                ->whereIn('sop_id', array_map(static fn ($s) => (int) $s['id'], $sops))
                ->groupBy('sop_id')
                ->get()->getResultArray();
            foreach ($rows as $row) {
                $attachCounts[(int) $row['sop_id']] = (int) $row['total'];
            }
        }

        // Kategori: pengelola melihat semua (untuk filter + kelola); viewer hanya aktif.
        $categoryQuery = (new SopCategoryModel())->orderBy('name', 'ASC');
        if (! $manage) {
            $categoryQuery = $categoryQuery->where('is_active', 1);
        }
        $categories = $categoryQuery->findAll();

        return view('panel/sops/index', [
            'title'         => 'SOP — Tata Kelola',
            'pageHeading'   => 'Standar Prosedur Operasional',
            'activeMenu'    => 'sops',
            'manage'        => $manage,
            'sops'          => $sops,
            'attachCounts'  => $attachCounts,
            'categories'    => $categories,
            'filters'       => ['q' => $keyword, 'category_id' => $categoryId, 'status' => $status],
            'statusLabels'  => SopModel::STATUS_LABELS,
        ]);
    }

    // ------------------------------------------------------------------ draft CRUD

    public function create()
    {
        helper(['url', 'form']);

        return view('panel/sops/form', [
            'title'      => 'Tambah SOP — Tata Kelola',
            'pageHeading' => 'Tambah SOP',
            'activeMenu' => 'sops',
            'mode'       => 'create',
            'sop'        => null,
            'categories' => $this->activeCategories(),
            'workUnits'  => $this->activeWorkUnits(),
        ]);
    }

    public function store()
    {
        helper(['url', 'form']);

        $data    = $this->sopPayload();
        $message = $this->validateSop($data);
        if ($message !== null) {
            return redirect()->back()->withInput()->with('error', $message);
        }

        $user = (int) (session()->get('user_id') ?? 0);
        $data['status']     = SopModel::STATUS_DRAFT;
        $data['version']    = 1;
        $data['created_by'] = $user > 0 ? $user : null;
        $data['updated_by'] = $user > 0 ? $user : null;

        $model = new SopModel();
        try {
            $model->insert($data);
            $sopId = (int) $model->getInsertID();
        } catch (Throwable $e) {
            log_message('error', 'SOP store error: ' . $e->getMessage());

            return redirect()->back()->withInput()->with('error', 'Gagal menyimpan SOP.');
        }

        AuditLog::record('sop.create', 'sop', $sopId, ['title' => $data['title']]);

        return redirect()->to(site_url('panel/sop/' . $sopId))
            ->with('success', 'Draft SOP berhasil dibuat. Terbitkan untuk menerbitkan nomor rantai.');
    }

    public function edit(int $id)
    {
        helper(['url', 'form']);

        $sop = $this->findSop($id);
        if ((string) $sop['status'] !== SopModel::STATUS_DRAFT) {
            return redirect()->to(site_url('panel/sop/' . $id))
                ->with('error', 'Hanya SOP berstatus draft yang dapat diubah. Versi terbit terkunci — gunakan Buat Versi Baru (revisi).');
        }

        return view('panel/sops/form', [
            'title'      => 'Edit SOP — Tata Kelola',
            'pageHeading' => 'Edit SOP',
            'activeMenu' => 'sops',
            'mode'       => 'edit',
            'sop'        => $sop,
            'categories' => $this->activeCategories(),
            'workUnits'  => $this->activeWorkUnits(),
        ]);
    }

    public function update(int $id)
    {
        helper(['url', 'form']);

        $sop = $this->findSop($id);
        if ((string) $sop['status'] !== SopModel::STATUS_DRAFT) {
            return redirect()->to(site_url('panel/sop/' . $id))
                ->with('error', 'Hanya SOP berstatus draft yang dapat diubah.');
        }

        $data    = $this->sopPayload();
        $message = $this->validateSop($data);
        if ($message !== null) {
            return redirect()->back()->withInput()->with('error', $message);
        }

        $data['updated_by'] = (int) (session()->get('user_id') ?? 0) ?: null;

        try {
            (new SopModel())->update($id, $data);
        } catch (Throwable $e) {
            log_message('error', 'SOP update error: ' . $e->getMessage());

            return redirect()->back()->withInput()->with('error', 'Gagal memperbarui SOP.');
        }

        AuditLog::record('sop.update', 'sop', $id, ['title' => $data['title']]);

        return redirect()->to(site_url('panel/sop/' . $id))
            ->with('success', 'SOP berhasil diperbarui.');
    }

    // ------------------------------------------------------------------ detail

    public function show(int $id)
    {
        helper(['url', 'form']);

        $sop  = $this->findSop($id);
        $manage = can('sop.manage');

        // Pemegang sop.view saja: hanya status terbit/digantikan yang terlihat.
        if (! $manage && ! in_array((string) $sop['status'], SopModel::VIEWABLE_STATUSES, true)) {
            throw PageNotFoundException::forPageNotFound('SOP tidak ditemukan.');
        }

        $sop   = $this->withNames($sop);
        $root = $this->chainRoot($sop);

        return view('panel/sops/show', [
            'title'         => 'Detail SOP — Tata Kelola',
            'pageHeading'   => 'Detail SOP',
            'activeMenu'    => 'sops',
            'manage'        => $manage,
            'sop'           => $sop,
            'root'          => $root,
            'chainNumber'   => (string) ($root['number_text'] ?? ''),
            'chain'         => $this->chainList($sop),
            'attachments'   => (new SopAttachmentModel())->where('sop_id', $id)->orderBy('id', 'ASC')->findAll(),
            'categories'    => $this->activeCategories(),
            'workUnits'     => $this->activeWorkUnits(),
            'patterns'      => $this->activeNumberPatterns(),
            'statusLabels'  => SopModel::STATUS_LABELS,
        ]);
    }

    // ------------------------------------------------------------------ terbit

    /**
     * Terbitkan SOP draft. Root rantai: nomor diterbitkan di sini (manual atau
     * otomatis dari pola) lalu terkunci. Versi revisi: mewarisi nomor rantai;
     * versi terbit sebelumnya digantikan (superseded).
     */
    public function issue(int $id)
    {
        helper(['url']);

        $sop = $this->findSop($id);
        if (! can('sop.manage')) {
            return redirect()->to(site_url('panel/sop/' . $id))->with('error', 'Hanya pengelola SOP yang dapat menerbitkan.');
        }
        if ((string) $sop['status'] !== SopModel::STATUS_DRAFT) {
            return redirect()->to(site_url('panel/sop/' . $id))
                ->with('error', 'SOP ini sudah terbit (nomor rantai terkunci). Untuk perubahan, gunakan Buat Versi Baru.');
        }

        $mode = trim((string) ($this->request->getPost('number_mode') ?: 'manual'));
        if (! in_array($mode, ['manual', 'auto'], true)) {
            $mode = 'manual';
        }

        $db = Database::connect();
        try {
            $db->transStart();

            $fresh = $db->table('sops')->where('id', $id)->get()->getRowArray();
            if (! $fresh || (string) $fresh['status'] !== SopModel::STATUS_DRAFT) {
                throw new \RuntimeException('SOP ini sudah terbitkan atau tidak dalam status draft.');
            }

            $session = session();
            $now     = date('Y-m-d H:i:s');
            $update  = [
                'status'            => SopModel::STATUS_ISSUED,
                'issued_at'         => $now,
                'issued_by_user_id' => $session->get('user_id') ? (int) $session->get('user_id') : null,
                'issued_by_name'    => trim((string) ($session->get('user_name') ?? '')) ?: null,
                'updated_at'        => $now,
            ];

            $isRoot = empty($fresh['parent_id']);
            if ($isRoot) {
                // Nomor rantai diterbitkan pada root lalu terkunci.
                if ($mode === 'auto') {
                    $patternId = (int) ($this->request->getPost('number_pattern_id') ?? 0);
                    if ($patternId <= 0) {
                        throw new \RuntimeException('Pilih pola penomoran terlebih dahulu untuk nomor otomatis.');
                    }
                    $pattern = $db->table('document_number_patterns')->where('id', $patternId)->get()->getRowArray();
                    if (! $pattern || (int) ($pattern['is_active'] ?? 0) !== 1) {
                        throw new \RuntimeException('Pola penomoran tidak ditemukan atau tidak aktif.');
                    }

                    $segments = [];
                    foreach (DocumentNumberService::segmentTokens((string) $pattern['template']) as $token) {
                        $v = trim((string) ($this->request->getPost('seg_' . $token) ?? ''));
                        if ($v !== '') {
                            $segments[$token] = $v;
                        }
                    }

                    $documentDate = trim((string) ($fresh['effective_date'] ?? '')) !== ''
                        ? (string) $fresh['effective_date']
                        : date('Y-m-d');

                    $issued = (new DocumentNumberService())->issue($patternId, $documentDate, $segments, 'sop', $id);

                    $update += [
                        'number_text'       => $issued['number_text'],
                        'number_mode'       => 'auto',
                        'pattern_id'        => $patternId,
                        'number_year'       => $issued['year'],
                        'sequence_no'       => $issued['sequence_no'],
                        'number_issue_id'   => $issued['issue_id'],
                        'segments_snapshot' => $issued['segments_snapshot'],
                    ];
                    $numberText = $issued['number_text'];
                } else {
                    $manual = trim((string) ($this->request->getPost('manual_number') ?? ''));
                    if ($manual === '') {
                        throw new \RuntimeException('Isi nomor SOP manual terlebih dahulu.');
                    }
                    if (mb_strlen($manual) > 100) {
                        throw new \RuntimeException('Nomor SOP maksimal 100 karakter.');
                    }
                    $dup = $db->table('sops')->where('number_text', $manual)->where('id !=', $id)->countAllResults();
                    if ($dup > 0) {
                        throw new \RuntimeException('Nomor SOP tersebut sudah digunakan rantai SOP lain.');
                    }
                    $update += [
                        'number_text'     => $manual,
                        'number_mode'     => 'manual',
                        'pattern_id'      => null,
                        'number_year'     => null,
                        'sequence_no'     => null,
                        'number_issue_id' => null,
                    ];
                    $numberText = $manual;
                }
            }
            // Versi revisi: nomor diwarisi dari root; tidak ada field nomor yang diubah.

            $db->table('sops')->where('id', $id)->update($update);

            // Versi terbit sebelumnya dalam rantai digantikan.
            if (! $isRoot && ! empty($fresh['parent_id'])) {
                $db->table('sops')
                    ->where('id', (int) $fresh['parent_id'])
                    ->where('status', SopModel::STATUS_ISSUED)
                    ->update(['status' => SopModel::STATUS_SUPERSEDED, 'updated_at' => $now]);
            }

            $db->transComplete();

            if ($db->transStatus() === false) {
                throw new \RuntimeException('Transaksi penerbitan SOP gagal.');
            }
        } catch (Throwable $e) {
            log_message('error', 'SOP issue error: ' . $e->getMessage());

            return redirect()->to(site_url('panel/sop/' . $id . '#terbit'))
                ->with('error', $e->getMessage() !== '' ? $e->getMessage() : 'Gagal menerbitkan SOP.');
        }

        AuditLog::record('sop.issue', 'sop', $id, [
            'number_text' => $numberText ?? '',
            'mode'        => $isRoot ? $mode : 'inherit',
            'version'     => (int) $sop['version'],
        ]);

        return redirect()->to(site_url('panel/sop/' . $id))
            ->with('success', 'SOP berhasil diterbitkan' . (($numberText ?? '') !== '' ? ' dengan nomor ' . $numberText : '') . '. Nomor rantai terkunci.');
    }

    // ------------------------------------------------------------------ revisi

    /**
     * Buat versi baru (draft) dari SOP terbit. Nomor rantai diwarisi root;
     * versi terbit lama tetap terbit sampai versi baru diterbitkan.
     */
    public function revise(int $id)
    {
        helper(['url']);

        $sop = $this->findSop($id);
        if (! can('sop.manage')) {
            return redirect()->to(site_url('panel/sop/' . $id))->with('error', 'Hanya pengelola SOP yang dapat membuat revisi.');
        }
        if ((string) $sop['status'] !== SopModel::STATUS_ISSUED) {
            return redirect()->to(site_url('panel/sop/' . $id))
                ->with('error', 'Hanya SOP berstatus terbit yang dapat direvisi.');
        }

        // Sudah ada draft child? Arahkan ke draft tersebut (satu draft aktif per rantai).
        $existingDraft = Database::connect()->table('sops')
            ->where('parent_id', $id)
            ->where('status', SopModel::STATUS_DRAFT)
            ->orderBy('id', 'DESC')
            ->get()->getRowArray();
        if ($existingDraft) {
            return redirect()->to(site_url('panel/sop/' . (int) $existingDraft['id']))
                ->with('error', 'Rantai SOP ini sudah punya draft revisi (versi ' . (int) $existingDraft['version'] . '). Selesaikan draft tersebut.');
        }

        // Versi maksimum di seluruh rantai (root → child saat ini).
        $chain      = $this->chainList($sop);
        $maxVersion = 0;
        foreach ($chain as $row) {
            $maxVersion = max($maxVersion, (int) $row['version']);
        }

        $user = (int) (session()->get('user_id') ?? 0);
        $now  = date('Y-m-d H:i:s');

        try {
            $model = new SopModel();
            $model->insert([
                'category_id'        => $sop['category_id'],
                'title'              => $sop['title'],
                'work_unit_id'       => $sop['work_unit_id'],
                'purpose'            => $sop['purpose'],
                'version'            => $maxVersion + 1,
                'parent_id'          => $id,
                'status'             => SopModel::STATUS_DRAFT,
                'effective_date'     => $sop['effective_date'],
                'review_date'        => $sop['review_date'],
                'signatory_position' => $sop['signatory_position'],
                'signatory_name'     => $sop['signatory_name'],
                'signatory_nip'      => $sop['signatory_nip'],
                'created_by'         => $user > 0 ? $user : null,
                'updated_by'         => $user > 0 ? $user : null,
                'created_at'         => $now,
                'updated_at'         => $now,
            ]);
            $newId = (int) $model->getInsertID();
        } catch (Throwable $e) {
            log_message('error', 'SOP revise error: ' . $e->getMessage());

            return redirect()->to(site_url('panel/sop/' . $id))->with('error', 'Gagal membuat revisi SOP.');
        }

        AuditLog::record('sop.revise', 'sop', $newId, [
            'parent_id'   => $id,
            'version'     => $maxVersion + 1,
            'chain_root'  => (int) $this->chainRoot($sop)['id'],
        ]);

        return redirect()->to(site_url('panel/sop/' . $newId))
            ->with('success', 'Draft revisi versi ' . ($maxVersion + 1) . ' dibuat. Nomor rantai diwarisi dari versi terbit.');
    }

    // ------------------------------------------------------------------ arsip & hapus

    public function archive(int $id)
    {
        $sop = $this->findSop($id);
        if (! in_array((string) $sop['status'], [SopModel::STATUS_ISSUED, SopModel::STATUS_SUPERSEDED], true)) {
            return redirect()->to(site_url('panel/sop/' . $id))
                ->with('error', 'Hanya SOP terbit/digantikan yang dapat diarsipkan.');
        }

        (new SopModel())->update($id, [
            'status'     => SopModel::STATUS_ARCHIVED,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        AuditLog::record('sop.archive', 'sop', $id, ['title' => (string) $sop['title']]);

        return redirect()->to(site_url('panel/sop/' . $id))
            ->with('success', 'SOP diarsipkan. Tidak terlihat oleh pemegang sop.view.');
    }

    public function delete(int $id)
    {
        $sop = $this->findSop($id);
        if ((string) $sop['status'] !== SopModel::STATUS_DRAFT) {
            return redirect()->to(site_url('panel/sop/' . $id))
                ->with('error', 'Hanya draft SOP yang dapat dihapus. SOP terbit diarsipkan, bukan dihapus.');
        }

        // Hapus berkas lampiran di disk (baris tabel ikut CASCADE FK).
        foreach ((new SopAttachmentModel())->where('sop_id', $id)->findAll() as $att) {
            $full = $this->attachmentFullPath($att);
            if ($full !== null) {
                @unlink($full);
            }
        }

        try {
            (new SopModel())->delete($id);
        } catch (Throwable $e) {
            log_message('error', 'SOP delete error: ' . $e->getMessage());

            return redirect()->to(site_url('panel/sop'))->with('error', 'Gagal menghapus SOP.');
        }

        AuditLog::record('sop.delete', 'sop', $id, ['title' => (string) $sop['title']]);

        return redirect()->to(site_url('panel/sop'))
            ->with('success', 'Draft SOP beserta lampirannya dihapus.');
    }

    // ------------------------------------------------------------------ kategori

    public function storeCategory()
    {
        helper(['url']);

        $code = strtoupper(trim((string) ($this->request->getPost('code') ?? '')));
        $code = (string) preg_replace('/[^A-Z0-9]+/', '-', $code);
        $code = trim($code, '-');
        $name = trim((string) ($this->request->getPost('name') ?? ''));
        $desc = trim((string) ($this->request->getPost('description') ?? ''));

        if ($code === '' || mb_strlen($code) > 50) {
            return redirect()->back()->withInput()->with('error', 'Kode kategori wajib diisi (maks 50 karakter, huruf/angka).');
        }
        if ($name === '' || mb_strlen($name) > 150) {
            return redirect()->back()->withInput()->with('error', 'Nama kategori wajib diisi (maks 150 karakter).');
        }
        if (mb_strlen($desc) > 500) {
            return redirect()->back()->withInput()->with('error', 'Deskripsi kategori maksimal 500 karakter.');
        }
        if ((new SopCategoryModel())->where('code', $code)->countAllResults() > 0) {
            return redirect()->back()->withInput()->with('error', 'Kode kategori tersebut sudah ada.');
        }

        $model = new SopCategoryModel();
        try {
            $model->insert([
                'code'        => $code,
                'name'        => $name,
                'description' => $desc !== '' ? $desc : null,
                'is_active'   => 1,
            ]);
            $catId = (int) $model->getInsertID();
        } catch (Throwable $e) {
            log_message('error', 'SOP category store error: ' . $e->getMessage());

            return redirect()->back()->withInput()->with('error', 'Gagal menyimpan kategori.');
        }

        AuditLog::record('sop.category.create', 'sop_category', $catId, ['code' => $code, 'name' => $name]);

        return redirect()->to(site_url('panel/sop'))->with('success', 'Kategori SOP ditambahkan.');
    }

    public function toggleCategory(int $id)
    {
        $category = (new SopCategoryModel())->find($id);
        if (! $category) {
            throw PageNotFoundException::forPageNotFound('Kategori tidak ditemukan.');
        }

        $active = empty($category['is_active']) ? 1 : 0;
        (new SopCategoryModel())->update($id, ['is_active' => $active, 'updated_at' => date('Y-m-d H:i:s')]);

        AuditLog::record($active === 1 ? 'sop.category.activate' : 'sop.category.deactivate', 'sop_category', $id, ['code' => (string) $category['code']]);

        return redirect()->to(site_url('panel/sop'))->with('success', $active === 1 ? 'Kategori diaktifkan.' : 'Kategori dinonaktifkan.');
    }

    // ------------------------------------------------------------------ lampiran

    public function storeAttachment(int $id)
    {
        helper(['url']);

        $sop = $this->findSop($id);
        if (! in_array((string) $sop['status'], [SopModel::STATUS_DRAFT, SopModel::STATUS_ISSUED], true)) {
            return redirect()->to(site_url('panel/sop/' . $id))->with('error', 'Lampiran hanya dapat dikelola pada SOP draft/terbit.');
        }

        $file = $this->request->getFile('attachment');
        if ($file === null || ! $file->isValid() || $file->hasMoved()) {
            return redirect()->to(site_url('panel/sop/' . $id . '#lampiran'))->with('error', 'Berkas lampiran tidak valid atau belum dipilih.');
        }
        if ($file->getSizeByUnit('kb') > self::ATTACH_MAX_KB) {
            return redirect()->to(site_url('panel/sop/' . $id . '#lampiran'))->with('error', 'Ukuran berkas lampiran melebihi 10 MB.');
        }
        $mime = (string) $file->getMimeType();
        if (! in_array($mime, self::ATTACH_MIMES, true)) {
            return redirect()->to(site_url('panel/sop/' . $id . '#lampiran'))
                ->with('error', 'Format berkas tidak diizinkan. Gunakan PDF, Word, Excel, gambar, atau teks.');
        }

        $label   = trim((string) ($this->request->getPost('label') ?? ''));
        $origName = (string) $file->getClientName();
        if ($label === '') {
            $label = $origName !== '' ? $origName : 'Berkas prosedur';
        }
        if (mb_strlen($label) > 150) {
            $label = mb_substr($label, 0, 150);
        }

        $targetDir = WRITEPATH . self::ATTACH_DIR . '/' . $id;
        if (! is_dir($targetDir)) {
            @mkdir($targetDir, 0755, true);
        }
        $newName = $file->getRandomName();

        try {
            $file->move($targetDir, $newName);
        } catch (Throwable $e) {
            log_message('error', 'SOP attachment move error: ' . $e->getMessage());

            return redirect()->to(site_url('panel/sop/' . $id . '#lampiran'))->with('error', 'Gagal menyimpan berkas lampiran.');
        }

        $session = session();
        $model   = new SopAttachmentModel();
        try {
            $model->insert([
                'sop_id'             => $id,
                'label'              => $label,
                'file_name_asli'     => $origName,
                'file_path'          => self::ATTACH_DIR . '/' . $id . '/' . $newName,
                'mime_type'          => $mime,
                'file_size_bytes'    => (int) $file->getSize(),
                'uploaded_by_user_id' => $session->get('user_id') ? (int) $session->get('user_id') : null,
                'uploaded_by_name'   => trim((string) ($session->get('user_name') ?? '')) ?: null,
            ]);
            $attId = (int) $model->getInsertID();
        } catch (Throwable $e) {
            @unlink($targetDir . '/' . $newName);
            log_message('error', 'SOP attachment insert error: ' . $e->getMessage());

            return redirect()->to(site_url('panel/sop/' . $id . '#lampiran'))->with('error', 'Gagal mencatat lampiran.');
        }

        AuditLog::record('sop.attachment.upload', 'sop_attachment', $attId, ['sop_id' => $id, 'label' => $label]);

        return redirect()->to(site_url('panel/sop/' . $id . '#lampiran'))
            ->with('success', 'Berkas prosedur berhasil diunggah.');
    }

    public function deleteAttachment(int $id, int $attachmentId)
    {
        $sop = $this->findSop($id);
        if (! in_array((string) $sop['status'], [SopModel::STATUS_DRAFT, SopModel::STATUS_ISSUED], true)) {
            return redirect()->to(site_url('panel/sop/' . $id))->with('error', 'Lampiran hanya dapat dikelola pada SOP draft/terbit.');
        }

        $attachment = (new SopAttachmentModel())->where('sop_id', $id)->find($attachmentId);
        if (! $attachment) {
            throw PageNotFoundException::forPageNotFound('Lampiran tidak ditemukan.');
        }

        $full = $this->attachmentFullPath($attachment);
        if ($full !== null) {
            @unlink($full);
        }
        (new SopAttachmentModel())->delete($attachmentId);

        AuditLog::record('sop.attachment.delete', 'sop', $id, ['attachment_id' => $attachmentId, 'label' => (string) $attachment['label']]);

        return redirect()->to(site_url('panel/sop/' . $id . '#lampiran'))->with('success', 'Lampiran dihapus.');
    }

    public function downloadAttachment(int $id, int $attachmentId)
    {
        $sop = $this->findSop($id);
        if (! can('sop.manage') && ! in_array((string) $sop['status'], SopModel::VIEWABLE_STATUSES, true)) {
            throw PageNotFoundException::forPageNotFound('SOP tidak ditemukan.');
        }

        $attachment = (new SopAttachmentModel())->where('sop_id', $id)->find($attachmentId);
        if (! $attachment) {
            throw PageNotFoundException::forPageNotFound('Lampiran tidak ditemukan.');
        }

        $full = $this->attachmentFullPath($attachment);
        if ($full === null) {
            throw PageNotFoundException::forPageNotFound('Berkas lampiran tidak tersedia.');
        }

        AuditLog::record('sop.attachment.download', 'sop_attachment', $attachmentId, ['sop_id' => $id]);

        $mime = trim((string) ($attachment['mime_type'] ?? '')) !== ''
            ? (string) $attachment['mime_type']
            : (mime_content_type($full) ?: 'application/octet-stream');

        return $this->response
            ->setHeader('Content-Type', $mime)
            ->setHeader('Content-Disposition', 'attachment; filename="' . $this->safeFilename((string) ($attachment['file_name_asli'] ?? 'lampiran')) . '"')
            ->setHeader('Content-Length', (string) filesize($full))
            ->setHeader('Cache-Control', 'private, no-store')
            ->setBody((string) file_get_contents($full));
    }

    // ------------------------------------------------------------------ cetak cover

    public function coverPdf(int $id)
    {
        helper(['url']);

        $sop = $this->withNames($this->findAccessibleSop($id));
        $root = $this->chainRoot($sop);

        $result = (new SopDocumentPdf())->renderCover(
            $sop,
            $this->institutionData(),
            (string) ($root['number_text'] ?? ''),
            $this->paper()
        );
        $filename = 'SOP-' . $this->filenameSlug((string) ($root['number_text'] ?? '') !== '' ? (string) $root['number_text'] : 'ID-' . $id) . '-v' . (int) $sop['version'] . '.pdf';

        AuditLog::record('sop.cover.pdf', 'sop', $id, ['number_text' => (string) ($root['number_text'] ?? '')]);

        return $this->pdfResponse($result, $filename);
    }

    public function coverWord(int $id)
    {
        helper(['url']);

        $sop = $this->withNames($this->findAccessibleSop($id));
        $root = $this->chainRoot($sop);

        $docx = (new SopDocumentDocx())->buildCover(
            $sop,
            $this->institutionData(),
            (string) ($root['number_text'] ?? ''),
            $this->paper()
        );
        $filename = 'SOP-' . $this->filenameSlug((string) ($root['number_text'] ?? '') !== '' ? (string) $root['number_text'] : 'ID-' . $id) . '-v' . (int) $sop['version'] . '.docx';

        AuditLog::record('sop.cover.word', 'sop', $id, ['number_text' => (string) ($root['number_text'] ?? '')]);

        return $this->docxResponse($docx, $filename);
    }

    // ------------------------------------------------------------------ helper

    private function findSop(int $id): array
    {
        $row = (new SopModel())->find($id);
        if (! $row) {
            throw PageNotFoundException::forPageNotFound('SOP tidak ditemukan.');
        }

        return $row;
    }

    /** SOP yang boleh diakses pemanggil (pengelola: semua; viewer: terbit/digantikan). */
    private function findAccessibleSop(int $id): array
    {
        $sop = $this->findSop($id);
        if (! can('sop.manage') && ! in_array((string) $sop['status'], SopModel::VIEWABLE_STATUSES, true)) {
            throw PageNotFoundException::forPageNotFound('SOP tidak ditemukan.');
        }

        return $sop;
    }

    /** SOP dengan nama kategori & unit kerja ter-resolve (untuk view/cetak). */
    private function withNames(array $sop): array
    {
        $db = Database::connect();
        if (! empty($sop['category_id'])) {
            $cat = $db->table('sop_categories')->select('name')->where('id', (int) $sop['category_id'])->get()->getRowArray();
            $sop['category_name'] = $cat['name'] ?? null;
        }
        if (! empty($sop['work_unit_id'])) {
            $wu = $db->table('work_units')->select('name')->where('id', (int) $sop['work_unit_id'])->get()->getRowArray();
            $sop['work_unit_name'] = $wu['name'] ?? null;
        }

        return $sop;
    }

    /** Root rantai SOP (parent_id NULL) dari baris mana pun. */
    private function chainRoot(array $sop): array
    {
        $db      = Database::connect();
        $current = $sop;
        $guard   = 0;
        while (! empty($current['parent_id']) && $guard++ < 100) {
            $parent = $db->table('sops')->where('id', (int) $current['parent_id'])->get()->getRowArray();
            if (! $parent) {
                break;
            }
            $current = $parent;
        }

        return $current;
    }

    /** Daftar versi dalam rantai (root → leaf), urut versi. */
    private function chainList(array $sop): array
    {
        $db      = Database::connect();
        $ids     = [];
        $current = $sop;
        $guard   = 0;
        while ($guard++ < 100) {
            array_unshift($ids, (int) $current['id']);
            if (empty($current['parent_id'])) {
                break;
            }
            $parent = $db->table('sops')->where('id', (int) $current['parent_id'])->get()->getRowArray();
            if (! $parent) {
                break;
            }
            $current = $parent;
        }
        if ($ids === []) {
            return [];
        }

        return $db->table('sops')
            ->select('sops.*, c.name AS category_name')
            ->join('sop_categories c', 'c.id = sops.category_id', 'left')
            ->whereIn('sops.id', $ids)
            ->orderBy('sops.version', 'ASC')
            ->get()->getResultArray();
    }

    /** @return array<string,mixed> Payload draft SOP dari form. */
    private function sopPayload(): array
    {
        $categoryId = (int) ($this->request->getPost('category_id') ?? 0);
        $workUnitId = (int) ($this->request->getPost('work_unit_id') ?? 0);

        return [
            'title'              => trim((string) $this->request->getPost('title')),
            'category_id'        => $categoryId > 0 ? $categoryId : null,
            'work_unit_id'       => $workUnitId > 0 ? $workUnitId : null,
            'purpose'            => $this->nullIfEmpty($this->request->getPost('purpose')),
            'effective_date'     => $this->dateOrNull($this->request->getPost('effective_date')),
            'review_date'        => $this->dateOrNull($this->request->getPost('review_date')),
            'signatory_position' => $this->nullIfEmpty($this->request->getPost('signatory_position')),
            'signatory_name'     => $this->nullIfEmpty($this->request->getPost('signatory_name')),
            'signatory_nip'      => $this->nullIfEmpty($this->request->getPost('signatory_nip')),
        ];
    }

    /** Validasi payload draft. Null = sah; string = alasan tolak. */
    private function validateSop(array $data): ?string
    {
        if ($data['title'] === '' || mb_strlen($data['title']) > 255) {
            return 'Judul SOP wajib diisi maksimal 255 karakter.';
        }
        if ($data['category_id'] !== null) {
            $exists = Database::connect()->table('sop_categories')->where('id', (int) $data['category_id'])->countAllResults();
            if ($exists === 0) {
                return 'Kategori SOP tidak valid.';
            }
        }
        if ($data['work_unit_id'] !== null) {
            $exists = Database::connect()->table('work_units')->where('id', (int) $data['work_unit_id'])->countAllResults();
            if ($exists === 0) {
                return 'Unit kerja tidak valid.';
            }
        }
        if ($data['purpose'] !== null && mb_strlen($data['purpose']) > 5000) {
            return 'Maksud/scope maksimal 5000 karakter.';
        }
        foreach (['effective_date', 'review_date'] as $dateKey) {
            if ($data[$dateKey] !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $data[$dateKey]) !== 1) {
                return 'Tanggal ' . ($dateKey === 'effective_date' ? 'berlaku' : 'tinjau') . ' tidak valid.';
            }
        }
        if ($data['signatory_position'] !== null && mb_strlen($data['signatory_position']) > 150) {
            return 'Jabatan penandatangan maksimal 150 karakter.';
        }
        if ($data['signatory_name'] !== null && mb_strlen($data['signatory_name']) > 150) {
            return 'Nama penandatangan maksimal 150 karakter.';
        }
        if ($data['signatory_nip'] !== null && mb_strlen($data['signatory_nip']) > 30) {
            return 'NIP penandatangan maksimal 30 karakter.';
        }

        return null;
    }

    /** @return list<array<string,mixed>> */
    private function activeCategories(): array
    {
        return (new SopCategoryModel())->where('is_active', 1)->orderBy('name', 'ASC')->findAll();
    }

    /** @return list<array<string,mixed>> */
    private function activeWorkUnits(): array
    {
        return Database::connect()->table('work_units')
            ->select('id, name')
            ->where('is_active', 1)
            ->orderBy('name', 'ASC')
            ->get()->getResultArray();
    }

    /** @return list<array<string,mixed>> Pola penomoran aktif + token segmen (untuk nomor otomatis). */
    private function activeNumberPatterns(): array
    {
        $rows = Database::connect()->table('document_number_patterns')
            ->select('id, code, name, template')
            ->where('is_active', 1)
            ->orderBy('name', 'ASC')
            ->get()->getResultArray();
        foreach ($rows as &$row) {
            $row['tokens'] = DocumentNumberService::segmentTokens((string) $row['template']);
        }

        return $rows;
    }

    /** Kertas cover: ikuti pengaturan leave.formPaper (F4 default folio / A4). */
    private function paper(): string
    {
        return LeavePermitService::normalizePaper((string) env('leave.formPaper', 'A4'));
    }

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

    private function nullIfEmpty(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));

        return $value !== '' ? $value : null;
    }

    private function dateOrNull(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : null;
    }

    /** Path absolut berkas lampiran, hanya di dalam writable/uploads/sops/. */
    private function attachmentFullPath(array $attachment): ?string
    {
        $rel = trim((string) ($attachment['file_path'] ?? ''));
        if ($rel === '' || ! str_starts_with($rel, self::ATTACH_DIR . '/')) {
            return null;
        }
        $full = WRITEPATH . $rel;

        return is_file($full) ? $full : null;
    }

    private function safeFilename(string $name): string
    {
        $name = basename(str_replace(['\\', '/', "\0"], '', $name));
        $name = (string) preg_replace('/[^A-Za-z0-9._ -]/', '_', $name);

        return trim($name) !== '' ? trim($name) : 'lampiran';
    }

    private function filenameSlug(string $text): string
    {
        $slug = (string) preg_replace('/[^A-Za-z0-9_-]+/', '-', trim($text));

        return trim($slug, '-') !== '' ? trim($slug, '-') : 'SOP';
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

    /**
     * @param array{output:string,isPdf:bool,fallback:bool} $result hasil DompdfRenderer
     */
    private function pdfResponse(array $result, string $filename)
    {
        if (! $result['isPdf']) {
            // Dompdf tidak tersedia di hosting: halaman cetak browser.
            return $this->response
                ->setHeader('Content-Type', 'text/html; charset=UTF-8')
                ->setHeader('Content-Length', (string) strlen($result['output']))
                ->setHeader('Cache-Control', 'private, no-store')
                ->setBody($result['output']);
        }

        return $this->response
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'inline; filename="' . $filename . '"')
            ->setHeader('Content-Length', (string) strlen($result['output']))
            ->setHeader('Cache-Control', 'private, no-store')
            ->setBody($result['output']);
    }
}
<?php

namespace App\Controllers;

use App\Libraries\AuditLog;
use App\Libraries\DocumentTemplateDocxRenderer;
use App\Libraries\SakipTemplateService;
use App\Models\SakipDocTemplateModel;
use App\Models\SakipDocTemplateVersionModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Throwable;

/**
 * Panel template DOCX cetakan Word modul Renja/RKA (matriks rencana kerja).
 *
 * Satu jenis dokumen ('iku_pk'); unggahan baru langsung menjadi aktif, versi
 * lama tetap tersimpan immutable (dapat diaktifkan kembali/diunduh).
 * Menonaktifkan = current_version_id NULL sehingga cetakan memakai layout
 * bawaan kode. Permission sama dengan modul SAKIP (sakip.manage — sudah
 * difilter route).
 */
class SakipTemplateController extends Controller
{
    // ------------------------------------------------------------------ daftar

    public function index()
    {
        helper(['url', 'form']);

        $deny = $this->requireManage();
        if ($deny !== null) {
            return $deny;
        }

        $service = new SakipTemplateService();
        $docs    = SakipTemplateService::variableDocs();
        $types   = [];

        foreach (SakipTemplateService::TYPE_LABELS as $type => $label) {
            $tpl      = (new SakipDocTemplateModel())->where('doc_type', $type)->first();
            $active   = $tpl !== null ? $service->activeVersion($type) : null;
            $versions = (new SakipDocTemplateVersionModel())
                ->where('template_id', (int) ($tpl['id'] ?? 0))
                ->orderBy('id', 'DESC')
                ->findAll();

            $total = count($versions);
            foreach ($versions as $i => $version) {
                $versions[$i]['urut'] = $total - $i; // v1 terlama ... vN terbaru
                $vars = json_decode((string) ($version['detected_variables_json'] ?? '[]'), true);
                $versions[$i]['variables'] = is_array($vars) ? $vars : [];
                $versions[$i]['is_active'] = $active !== null
                    && (int) $version['id'] === (int) $active['id'];
            }

            if ($active !== null) {
                foreach ($versions as $version) {
                    if ((int) $version['id'] === (int) $active['id']) {
                        $active['urut'] = (int) $version['urut'];
                        break;
                    }
                }
            }

            $types[$type] = [
                'label'    => $label,
                'docs'     => $docs[$type] ?? [],
                'tpl'      => $tpl,
                'active'   => $active,
                'versions' => $versions,
            ];
        }

        return view('panel/sakip/templates/index', [
            'title'       => 'Template Cetak SAKIP — Tata Kelola',
            'pageHeading' => 'SAKIP',
            'activeMenu'  => 'sakip_agreements',
            'types'       => $types,
        ]);
    }

    // ------------------------------------------------------------------ unggah

    /** Unggah versi baru template .docx untuk jenis 'iku_pk'. */
    public function upload(string $docType)
    {
        helper(['url', 'form']);

        $deny = $this->requireManage();
        if ($deny !== null) {
            return $deny;
        }
        $back = site_url('panel/sakip/templates');

        if (! isset(SakipTemplateService::TYPE_LABELS[$docType])) {
            throw PageNotFoundException::forPageNotFound('Jenis template tidak dikenal.');
        }
        $label = SakipTemplateService::TYPE_LABELS[$docType];

        $file = $this->request->getFile('template_file');
        if ($file === null || ! $file->getSize()) {
            return redirect()->to($back)->with('error', 'Berkas template DOCX belum dipilih.');
        }

        $origName = (string) $file->getClientName();
        if (strtolower(pathinfo($origName, PATHINFO_EXTENSION)) !== 'docx') {
            return redirect()->to($back)->with('error', 'Format berkas harus .docx (Word biasa tanpa makro).');
        }
        if ($file->getSizeByUnit('kb') > 10240) {
            return redirect()->to($back)->with('error', 'Ukuran berkas template melebihi 10 MB.');
        }

        $renderer = new DocumentTemplateDocxRenderer();
        try {
            $info = $renderer->validateTemplateFile(
                (string) $file->getTempName(),
                SakipTemplateService::TYPE_MODULES[$docType]
            );
        } catch (\InvalidArgumentException $e) {
            return redirect()->to($back)->with('error', 'Template DOCX ditolak: ' . $e->getMessage());
        }

        $dir = WRITEPATH . SakipTemplateService::TEMPLATE_DIR;
        if (! is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $newName = $file->getRandomName();
        try {
            $file->move($dir, $newName);
        } catch (Throwable $e) {
            log_message('error', 'Template SAKIP upload move error: ' . $e->getMessage());

            return redirect()->to($back)->with('error', 'Gagal menyimpan berkas template.');
        }

        $creator = $this->creatorSnapshot();
        $tplModel = new SakipDocTemplateModel();
        try {
            $tpl = $tplModel->where('doc_type', $docType)->first();
            if ($tpl === null) {
                $tplModel->insert(['doc_type' => $docType]);
                $tplId = (int) $tplModel->getInsertID();
            } else {
                $tplId = (int) $tpl['id'];
            }

            // getInsertID pada instance yang sama dengan insert() (pola BMN).
            $versionModel = new SakipDocTemplateVersionModel();
            $versionModel->insert([
                'template_id'             => $tplId,
                'file_name_asli'          => $origName,
                'file_path'               => SakipTemplateService::TEMPLATE_DIR . '/' . $newName,
                'file_size_bytes'         => $info['size_bytes'],
                'sha256'                  => $info['sha256'],
                'detected_variables_json' => json_encode($info['variables'], JSON_UNESCAPED_SLASHES),
                'uploaded_by_employee_id' => $creator['id'],
                'uploaded_by_name'        => $creator['name'],
            ]);
            $versionId = (int) $versionModel->getInsertID();

            $tplModel->update($tplId, [
                'current_version_id'     => $versionId,
                'updated_by_employee_id' => $creator['id'],
                'updated_by_name'        => $creator['name'],
            ]);
        } catch (Throwable $e) {
            @unlink($dir . '/' . $newName);
            log_message('error', 'Template SAKIP version insert error: ' . $e->getMessage());

            return redirect()->to($back)->with('error', 'Gagal menyimpan versi template.');
        }

        AuditLog::record('sakip.template_docx.upload', 'sakip_doc_template_version', $versionId, [
            'doc_type'          => $docType,
            'variables'         => implode(',', $info['variables']),
            'unknown_variables' => implode(',', $info['unknown_variables']),
        ]);

        $msg = 'Template ' . $label . ' berhasil diunggah dan menjadi template aktif. '
            . count($info['variables']) . ' variabel terdeteksi'
            . ($info['variables'] === []
                ? ' (belum ada variabel {{...}}; dokumen akan tercetak persis seperti template).'
                : ': ' . implode(', ', array_map(static fn (string $v): string => '{{' . $v . '}}', $info['variables'])) . '.');
        if ($info['unknown_variables'] !== []) {
            $msg .= ' Peringatan: variabel tidak dikenal tetap tercetak apa adanya: '
                . implode(', ', array_map(static fn (string $v): string => '{{' . $v . '}}', $info['unknown_variables'])) . '.';
        }

        return redirect()->to($back)->with('success', $msg);
    }

    // ------------------------------------------------------------------ aksi versi

    /** Aktifkan kembali versi lama sebagai template aktif. */
    public function activate(int $versionId)
    {
        helper(['url', 'form']);

        $deny = $this->requireManage();
        if ($deny !== null) {
            return $deny;
        }
        $back = site_url('panel/sakip/templates');

        $version = (new SakipDocTemplateVersionModel())->find($versionId);
        if ($version === null) {
            throw PageNotFoundException::forPageNotFound('Versi template tidak ditemukan.');
        }
        $tpl = (new SakipDocTemplateModel())->find((int) $version['template_id']);
        if ($tpl === null) {
            throw PageNotFoundException::forPageNotFound('Jenis template tidak ditemukan.');
        }
        $docType = (string) $tpl['doc_type'];
        $label   = SakipTemplateService::TYPE_LABELS[$docType] ?? $docType;

        if ((int) ($tpl['current_version_id'] ?? 0) === $versionId) {
            return redirect()->to($back)->with('error', 'Versi ini sudah menjadi template aktif ' . $label . '.');
        }

        $creator = $this->creatorSnapshot();
        (new SakipDocTemplateModel())->update((int) $tpl['id'], [
            'current_version_id'     => $versionId,
            'updated_by_employee_id' => $creator['id'],
            'updated_by_name'        => $creator['name'],
        ]);

        AuditLog::record('sakip.template_docx.activate', 'sakip_doc_template', (int) $tpl['id'], [
            'doc_type'   => $docType,
            'version_id' => $versionId,
        ]);

        return redirect()->to($back)->with('success', 'Versi #' . $versionId . ' diaktifkan sebagai template ' . $label . '.');
    }

    /** Nonaktifkan template: cetakan kembali ke layout bawaan aplikasi. */
    public function deactivate(string $docType)
    {
        helper(['url', 'form']);

        $deny = $this->requireManage();
        if ($deny !== null) {
            return $deny;
        }
        $back = site_url('panel/sakip/templates');

        if (! isset(SakipTemplateService::TYPE_LABELS[$docType])) {
            throw PageNotFoundException::forPageNotFound('Jenis template tidak dikenal.');
        }
        $label = SakipTemplateService::TYPE_LABELS[$docType];

        $tpl = (new SakipDocTemplateModel())->where('doc_type', $docType)->first();
        if ($tpl === null || (int) ($tpl['current_version_id'] ?? 0) <= 0) {
            return redirect()->to($back)->with('error', 'Belum ada template aktif untuk ' . $label . '; cetakan memakai layout bawaan.');
        }

        $creator = $this->creatorSnapshot();
        (new SakipDocTemplateModel())->update((int) $tpl['id'], [
            'current_version_id'     => null,
            'updated_by_employee_id' => $creator['id'],
            'updated_by_name'        => $creator['name'],
        ]);

        AuditLog::record('sakip.template_docx.deactivate', 'sakip_doc_template', (int) $tpl['id'], [
            'doc_type' => $docType,
        ]);

        return redirect()->to($back)->with('success', 'Template ' . $label . ' dinonaktifkan — cetakan kembali ke layout bawaan aplikasi.');
    }

    /** Unduh berkas versi template (privat, berpermission). */
    public function download(int $versionId)
    {

        $deny = $this->requireManage();
        if ($deny !== null) {
            return $deny;
        }
        $version = (new SakipDocTemplateVersionModel())->find($versionId);
        $full    = $version !== null ? WRITEPATH . ltrim((string) $version['file_path'], '/') : null;
        if ($full === null || ! is_file($full) || ! is_readable($full)) {
            throw PageNotFoundException::forPageNotFound('Berkas template tidak ditemukan.');
        }

        AuditLog::record('sakip.template_docx.download', 'sakip_doc_template_version', $versionId, [
            'file' => (string) ($version['file_name_asli'] ?? ''),
        ]);

        $bytes = file_get_contents($full);
        if ($bytes === false) {
            throw PageNotFoundException::forPageNotFound('Berkas template tidak dapat dibaca.');
        }

        return $this->response
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $this->safeFilename((string) ($version['file_name_asli'] ?? 'template.docx')) . '"')
            ->setHeader('Content-Length', (string) strlen($bytes))
            ->setHeader('Cache-Control', 'private, no-store')
            ->setBody($bytes);
    }

    // ------------------------------------------------------------------ helper

    /** Menolak non-pengelola SAKIP: semua aksi template khusus sakip.manage. */
    private function requireManage(): ?\CodeIgniter\HTTP\RedirectResponse
    {
        if (can('sakip.manage')) {
            return null;
        }

        return redirect()->to(site_url('panel/sakip'))->with('error', 'Hanya pengelola SAKIP yang dapat mengelola template cetak.');
    }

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
            'id'   => $empId ? (int) $empId : null,
            'name' => $name !== '' ? $name : null,
        ];
    }

    private function safeFilename(string $name): string
    {
        $clean = preg_replace('/[^A-Za-z0-9._-]+/', '-', $name) ?? '';
        $clean = trim($clean, '-.');

        return $clean !== '' ? $clean : 'template.docx';
    }
}

<?php

namespace App\Controllers;

use App\Libraries\AuditLog;
use App\Libraries\DocumentTemplateDocxRenderer;
use App\Libraries\TravelTemplateService;
use App\Models\TravelDocTemplateModel;
use App\Models\TravelDocTemplateVersionModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Throwable;

/**
 * Panel template DOCX cetakan Word modul Surat Tugas & SPPD.
 *
 * Satu template aktif per jenis (Surat Tugas / SPPD); unggahan baru
 * langsung menjadi aktif. Versi lama tetap tersimpan immutable — dapat
 * diaktifkan kembali atau diunduh untuk pemeriksaan. Menonaktifkan
 * template = current_version_id NULL sehingga cetakan kembali ke
 * layout bawaan TravelDocumentDocx.
 *
 * Permission sama dengan modul Travel (travel.manage — sudah difilter
 * route). Cetakan gabungan banyak SPPD tidak memakai template.
 */
class TravelTemplateController extends Controller
{
    // ------------------------------------------------------------------ daftar

    public function index()
    {
        helper(['url', 'form']);

        $service = new TravelTemplateService();
        $docs    = TravelTemplateService::variableDocs();
        $types   = [];

        foreach (TravelTemplateService::TYPE_LABELS as $type => $label) {
            $tpl      = (new TravelDocTemplateModel())->where('doc_type', $type)->first();
            $active   = $tpl !== null ? $service->activeVersion($type) : null;
            $versions = (new TravelDocTemplateVersionModel())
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

            // Baris aktif juga perlu nomor urut versi untuk tampilan.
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

        return view('panel/travel/templates/index', [
            'title'       => 'Template Cetak Surat Tugas & SPPD — Tata Kelola',
            'pageHeading' => 'Surat Tugas & SPPD',
            'activeMenu'  => 'surat-tugas-sppd',
            'types'       => $types,
        ]);
    }

    // ------------------------------------------------------------------ unggah

    /**
     * Unggah versi baru template .docx untuk satu jenis dokumen. Berkas
     * divalidasi (ZIP valid, tanpa makro/VBA, XML aman, variabel dikenal)
     * lalu disimpan privat sebagai versi immutable; versi baru langsung
     * menjadi aktif jenis ini.
     */
    public function upload(string $docType)
    {
        helper(['url', 'form']);
        $back = site_url('panel/surat-tugas-sppd/templates');

        if (! isset(TravelTemplateService::TYPE_LABELS[$docType])) {
            throw PageNotFoundException::forPageNotFound('Jenis template tidak dikenal.');
        }
        $label = TravelTemplateService::TYPE_LABELS[$docType];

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
                TravelTemplateService::TYPE_MODULES[$docType]
            );
        } catch (\InvalidArgumentException $e) {
            return redirect()->to($back)->with('error', 'Template DOCX ditolak: ' . $e->getMessage());
        }

        $dir = WRITEPATH . TravelTemplateService::TEMPLATE_DIR;
        if (! is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $newName = $file->getRandomName();
        try {
            $file->move($dir, $newName);
        } catch (Throwable $e) {
            log_message('error', 'Template Travel upload move error: ' . $e->getMessage());

            return redirect()->to($back)->with('error', 'Gagal menyimpan berkas template.');
        }

        $creator = $this->creatorSnapshot();
        $tplModel = new TravelDocTemplateModel();
        try {
            $tpl = $tplModel->where('doc_type', $docType)->first();
            if ($tpl === null) {
                $tplModel->insert(['doc_type' => $docType]);
                $tplId = (int) $tplModel->getInsertID();
            } else {
                $tplId = (int) $tpl['id'];
            }

            // getInsertID harus pada instance yang sama dengan insert()
            // (pola BmnTemplateController); instance baru dapat
            // mengembalikan 0 sehingga current_version_id ikut salah.
            $versionModel = new TravelDocTemplateVersionModel();
            $versionModel->insert([
                'template_id'             => $tplId,
                'file_name_asli'          => $origName,
                'file_path'               => TravelTemplateService::TEMPLATE_DIR . '/' . $newName,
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
            log_message('error', 'Template Travel version insert error: ' . $e->getMessage());

            return redirect()->to($back)->with('error', 'Gagal menyimpan versi template.');
        }

        AuditLog::record('travel.template_docx.upload', 'travel_doc_template_version', $versionId, [
            'doc_type'          => $docType,
            'variables'         => implode(',', $info['variables']),
            'unknown_variables' => implode(',', $info['unknown_variables']),
        ]);

        $msg = 'Template ' . $label . ' berhasil diunggah dan menjadi template aktif jenis ini. '
            . count($info['variables']) . ' variabel terdeteksi'
            . ($info['variables'] === []
                ? ' (belum ada variabel {{...}}; dokumen akan tercetak persis seperti template).'
                : ': ' . implode(', ', array_map(static fn (string $v): string => '{{' . $v . '}}', $info['variables'])) . '.');
        if ($info['unknown_variables'] !== []) {
            $msg .= ' Peringatan: variabel tidak dikenal tetap tercetak apa adanya: '
                . implode(', ', array_map(static fn (string $v): string => '{{' . $v . '}}', $info['unknown_variables'])) . '.';
        }
        if ($docType === TravelTemplateService::TYPE_ST) {
            $msg .= ' Daftar peserta dirender dari baris tabel berisi {{peserta.no}} ... {{peserta.unit}}.';
        }

        return redirect()->to($back)->with('success', $msg);
    }

    // ------------------------------------------------------------------ aksi versi

    /** Aktifkan kembali versi lama sebagai template aktif jenisnya. */
    public function activate(int $versionId)
    {
        helper(['url', 'form']);
        $back = site_url('panel/surat-tugas-sppd/templates');

        $version = (new TravelDocTemplateVersionModel())->find($versionId);
        if ($version === null) {
            throw PageNotFoundException::forPageNotFound('Versi template tidak ditemukan.');
        }
        $tpl = (new TravelDocTemplateModel())->find((int) $version['template_id']);
        if ($tpl === null) {
            throw PageNotFoundException::forPageNotFound('Jenis template tidak ditemukan.');
        }
        $docType = (string) $tpl['doc_type'];
        $label   = TravelTemplateService::TYPE_LABELS[$docType] ?? $docType;

        if ((int) ($tpl['current_version_id'] ?? 0) === $versionId) {
            return redirect()->to($back)->with('error', 'Versi ini sudah menjadi template aktif ' . $label . '.');
        }

        $creator = $this->creatorSnapshot();
        (new TravelDocTemplateModel())->update((int) $tpl['id'], [
            'current_version_id'     => $versionId,
            'updated_by_employee_id' => $creator['id'],
            'updated_by_name'        => $creator['name'],
        ]);

        AuditLog::record('travel.template_docx.activate', 'travel_doc_template', (int) $tpl['id'], [
            'doc_type'   => $docType,
            'version_id' => $versionId,
        ]);

        return redirect()->to($back)->with('success', 'Versi #' . $versionId . ' diaktifkan sebagai template ' . $label . '.');
    }

    /** Nonaktifkan template: cetakan kembali ke layout bawaan aplikasi. */
    public function deactivate(string $docType)
    {
        helper(['url', 'form']);
        $back = site_url('panel/surat-tugas-sppd/templates');

        if (! isset(TravelTemplateService::TYPE_LABELS[$docType])) {
            throw PageNotFoundException::forPageNotFound('Jenis template tidak dikenal.');
        }
        $label = TravelTemplateService::TYPE_LABELS[$docType];

        $tpl = (new TravelDocTemplateModel())->where('doc_type', $docType)->first();
        if ($tpl === null || (int) ($tpl['current_version_id'] ?? 0) <= 0) {
            return redirect()->to($back)->with('error', 'Belum ada template aktif untuk ' . $label . '; cetakan memakai layout bawaan.');
        }

        $creator = $this->creatorSnapshot();
        (new TravelDocTemplateModel())->update((int) $tpl['id'], [
            'current_version_id'     => null,
            'updated_by_employee_id' => $creator['id'],
            'updated_by_name'        => $creator['name'],
        ]);

        AuditLog::record('travel.template_docx.deactivate', 'travel_doc_template', (int) $tpl['id'], [
            'doc_type' => $docType,
        ]);

        return redirect()->to($back)->with('success', 'Template ' . $label . ' dinonaktifkan — cetakan kembali ke layout bawaan aplikasi.');
    }

    /** Unduh berkas versi template (privat, berpermission). */
    public function download(int $versionId)
    {
        $version = (new TravelDocTemplateVersionModel())->find($versionId);
        $full    = $version !== null ? WRITEPATH . ltrim((string) $version['file_path'], '/') : null;
        if ($full === null || ! is_file($full) || ! is_readable($full)) {
            throw PageNotFoundException::forPageNotFound('Berkas template tidak ditemukan.');
        }

        AuditLog::record('travel.template_docx.download', 'travel_doc_template_version', $versionId, [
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

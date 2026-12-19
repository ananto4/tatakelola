<?php

namespace App\Controllers;

use App\Libraries\AnjabTransferService;
use App\Libraries\AuditLog;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Transfer data Anjab antar-satker: ekspor/impor paket JSON (clone lossless)
 * dan ekspor/impor Excel (.xlsx, bisa diedit manual). Rute dilindungi filter
 * permission 'analisis.jabatan' seperti modul anjab pada umumnya.
 *
 * Impor selalu menghasilkan DRAFT — pengesahan tetap through human workflow.
 */
class AnjabTransferController extends Controller
{
    private ?AnjabTransferService $service = null;

    /** GET panel/anjab/{id}/ekspor/paket — unduh paket JSON. */
    public function exportPackage(int $id)
    {
        helper(['url']);

        $pkg = $this->service()->exportPackage($id);
        if ($pkg === null) {
            throw PageNotFoundException::forPageNotFound('Data anjab tidak ditemukan.');
        }

        $code = strtoupper((string) ($pkg['source']['position_code'] ?? 'ANJAB'));
        $file = 'Anjab-' . preg_replace('/[^A-Za-z0-9_-]/', '-', $code)
            . '-v' . (int) ($pkg['source']['anjab_version'] ?? 0) . '.json';

        AuditLog::record('job_analysis.export.package', 'job_analysis', $id, ['format' => 'json']);

        return $this->response
            ->setHeader('Content-Type', 'application/json; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $file . '"')
            ->setHeader('Cache-Control', 'private, no-store')
            ->setBody((string) json_encode($pkg, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** GET panel/anjab/{id}/ekspor/excel — unduh workbook Excel. */
    public function exportExcel(int $id)
    {
        helper(['url']);

        $pkg = $this->service()->exportPackage($id);
        if ($pkg === null) {
            throw PageNotFoundException::forPageNotFound('Data anjab tidak ditemukan.');
        }

        $tmp = tempnam(WRITEPATH, 'anjab-xlsx-');
        if ($tmp === false) {
            throw PageNotFoundException::forPageNotFound('Server gagal menyiapkan file ekspor.');
        }

        (new Xlsx($this->service()->buildWorkbook($pkg)))->save($tmp);
        $binary = (string) file_get_contents($tmp);
        @unlink($tmp);

        $code = strtoupper((string) ($pkg['source']['position_code'] ?? 'ANJAB'));
        $file = 'Anjab-' . preg_replace('/[^A-Za-z0-9_-]/', '-', $code)
            . '-v' . (int) ($pkg['source']['anjab_version'] ?? 0) . '.xlsx';

        AuditLog::record('job_analysis.export.package', 'job_analysis', $id, ['format' => 'xlsx']);

        return $this->response
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $file . '"')
            ->setHeader('Content-Length', (string) strlen($binary))
            ->setHeader('Cache-Control', 'private, no-store')
            ->setBody($binary);
    }

    /** POST panel/anjab/impor/paket — impor paket JSON. */
    public function importPackage()
    {
        helper(['url']);

        $file = $this->request->getFile('paket_file');
        if (! $this->isValidUpload($file, ['json'])) {
            return redirect()->to(site_url('panel/anjab'))
                ->with('error', (string) $this->uploadError($file, 'json'));
        }

        $raw  = (string) file_get_contents($file->getTempName());
        $pkg  = json_decode($raw, true);
        if (! is_array($pkg)) {
            return redirect()->to(site_url('panel/anjab'))
                ->with('error', 'File JSON tidak valid / tidak dapat dibaca.');
        }

        $result = $this->service()->importPackage($pkg, $this->actorId());

        AuditLog::record('job_analysis.import', 'job_analysis', (int) ($result['id'] ?? 0), [
            'ok'      => (bool) $result['ok'],
            'format'  => 'json',
            'message' => $result['message'],
        ]);

        return $this->importResult($result);
    }

    /** POST panel/anjab/impor/excel — impor workbook Excel. */
    public function importExcel()
    {
        helper(['url']);

        $file = $this->request->getFile('excel_file');
        if (! $this->isValidUpload($file, ['xlsx'])) {
            return redirect()->to(site_url('panel/anjab'))
                ->with('error', (string) $this->uploadError($file, 'xlsx'));
        }

        $parsed = $this->service()->parseWorkbook($file->getTempName());

        if (! isset($parsed['pkg'])) {
            AuditLog::record('job_analysis.import', 'job_analysis', 0, [
                'ok' => false, 'format' => 'xlsx', 'problems' => $parsed['problems'] ?? [],
            ]);

            return redirect()->to(site_url('panel/anjab'))
                ->with('error', 'Impor Excel dibatalkan — perbaiki masalah berikut:')
                ->with('errors', $parsed['problems'] ?? []);
        }

        $result = $this->service()->importPackage($parsed['pkg'], $this->actorId());

        AuditLog::record('job_analysis.import', 'job_analysis', (int) ($result['id'] ?? 0), [
            'ok'      => (bool) $result['ok'],
            'format'  => 'xlsx',
            'message' => $result['message'],
        ]);

        return $this->importResult($result, $parsed['problems'] ?? []);
    }

    // ------------------------------------------------------------------

    private function importResult(array $result, array $warnings = [])
    {
        if (! $result['ok']) {
            return redirect()->to(site_url('panel/anjab'))
                ->with('error', $result['message'])
                ->with('errors', $warnings);
        }

        $redirect = redirect()->to(site_url('panel/anjab/' . (int) $result['id']))
            ->with('success', $result['message']);

        if ($warnings !== []) {
            $redirect->with('errors', $warnings);
        }

        return $redirect;
    }

    /** @param list<string> $allowed */
    private function isValidUpload(mixed $file, array $allowed): bool
    {
        if (! $file instanceof \CodeIgniter\Files\File) {
            return false;
        }
        if (! $file->isValid() || $file->getError() !== UPLOAD_ERR_OK) {
            return false;
        }
        if ((int) $file->getSize() > 10 * 1024 * 1024) {
            return false;
        }

        $ext = strtolower(pathinfo((string) $file->getName(), PATHINFO_EXTENSION));

        return in_array($ext, $allowed, true);
    }

    /** @param list<string> $allowed */
    private function uploadError(mixed $file, string $allowed): string
    {
        if (! $file instanceof \CodeIgniter\Files\File || ! $file->isValid()) {
            return 'File tidak terunggah. Pilih file ' . $allowed . ' terlebih dahulu.';
        }
        if ((int) $file->getSize() > 10 * 1024 * 1024) {
            return 'Ukuran file melebihi 10 MB.';
        }

        return 'Format file tidak didukung. Gunakan file .' . $allowed . '.';
    }

    private function service(): AnjabTransferService
    {
        return $this->service ??= new AnjabTransferService();
    }

    private function actorId(): ?int
    {
        $id = (int) session()->get('employee_id');

        return $id > 0 ? $id : null;
    }
}
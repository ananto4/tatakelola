<?php

namespace App\Controllers;

use App\Libraries\AuditLog;
use App\Libraries\DatabaseBackup;
use Throwable;

/**
 * Backup Database (v1.0.72) — grup route panel/backup dengan filter
 * permission:system.backup. Keputusan inti dicek ulang di sini:
 * - restore wajib konfirmasi eksplisit (checkbox + ketik RESTORE),
 * - lock dijalankan library (satu proses dalam satu waktu),
 * - unduhan hanya berkas buatan modul di writable/backups/.
 *
 * Permission ini terpisah dari system.update agar pengelola backup
 * tidak otomatis bisa memakai Pembaruan Sistem.
 */
class BackupController extends BaseController
{
    public function index()
    {
        helper(['url', 'form']);

        $backup = new DatabaseBackup();

        return view('panel/backup/index', [
            'title'       => 'Backup Database — Tata Kelola',
            'pageHeading' => 'Backup Database',
            'activeMenu'  => 'backup',
            'backups'     => $backup->listBackups(),
            'dir'         => $backup->dir(),
        ]);
    }

    public function create()
    {
        helper(['url']);

        $label = trim((string) ($this->request->getPost('label') ?? ''));
        if ($label === '') {
            $label = null;
        }
        if ($label !== null && mb_strlen($label) > 120) {
            $label = mb_substr($label, 0, 120);
        }

        $backup = new DatabaseBackup();
        if (! $backup->acquireLock()) {
            return redirect()->to(site_url('panel/backup'))
                ->with('error', 'Proses backup/restore lain masih berjalan. Coba lagi sebentar.');
        }

        try {
            $m = $backup->create('manual', $label, true);
            AuditLog::record('backup.create', 'database_backup', $m['filename'], [
                'type'        => 'manual',
                'tables'      => $m['table_count'],
                'rows'        => $m['row_count'],
                'size_bytes'  => $m['size_bytes'],
                'sha256'      => $m['sha256'],
            ]);

            return redirect()->to(site_url('panel/backup'))
                ->with('success', 'Cadangan berhasil dibuat: ' . $m['filename']
                    . ' (' . number_format((int) $m['row_count']) . ' baris, '
                    . $this->humanSize((int) $m['size_bytes']) . ').'
                    . (! empty($m['notes']) ? ' Catatan: ' . $m['notes'] : ''));
        } catch (Throwable $e) {
            log_message('error', 'Backup manual gagal: ' . $e->getMessage());

            return redirect()->to(site_url('panel/backup'))
                ->with('error', 'Pembuatan cadangan gagal: ' . $e->getMessage());
        } finally {
            $backup->releaseLock();
        }
    }

    public function download(string $filename)
    {
        helper(['url']);

        $backup = new DatabaseBackup();
        try {
            $path = $backup->resolvePath($filename);
        } catch (Throwable $e) {
            return redirect()->to(site_url('panel/backup'))->with('error', $e->getMessage());
        }
        if (! is_file($path)) {
            return redirect()->to(site_url('panel/backup'))
                ->with('error', 'Berkas cadangan tidak ditemukan.');
        }

        AuditLog::record('backup.download', 'database_backup', basename($filename), [
            'size_bytes' => filesize($path),
        ]);

        $safe = preg_replace('/[^A-Za-z0-9._-]+/', '-', basename($filename));

        return $this->response
            ->setContentType(str_ends_with($filename, '.sql.gz') ? 'application/gzip' : 'application/octet-stream')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $safe . '"')
            ->setBody(file_get_contents($path));
    }

    public function restore(string $filename)
    {
        helper(['url', 'form']);

        $confirm  = trim((string) ($this->request->getPost('confirm_restore') ?? ''));
        $restoreFiles = $this->request->getPost('restore_files') !== null;
        $rollbackCode = $this->request->getPost('rollback_code') !== null;

        if (strtoupper($confirm) !== 'RESTORE') {
            return redirect()->to(site_url('panel/backup'))
                ->with('error', 'Konfirmasi restore tidak cocok. Ketik RESTORE untuk melanjutkan.');
        }

        $backup = new DatabaseBackup();
        if (! $backup->acquireLock()) {
            return redirect()->to(site_url('panel/backup'))
                ->with('error', 'Proses backup/restore lain masih berjalan. Coba lagi sebentar.');
        }

        try {
            $result = $backup->restore($filename, $restoreFiles, $rollbackCode, true);

            AuditLog::record('backup.restore', 'database_backup', basename($filename), [
                'sha256'        => $result['manifest']['sha256'] ?? null,
                'tables'        => $result['tables'],
                'rows'          => $result['rows'],
                'safety_file'   => $result['safety']['filename'] ?? null,
                'rollback_code' => $rollbackCode,
                'restore_files' => $restoreFiles,
            ]);

            return redirect()->to(site_url('panel/backup'))
                ->with('success', 'Restore selesai dari ' . basename($filename)
                    . ' (' . $result['tables'] . ' tabel, ' . $result['rows'] . ' INSERT). '
                    . 'Backup pengaman keadaan sebelumnya: ' . ($result['safety']['filename'] ?? '-'));
        } catch (Throwable $e) {
            log_message('error', 'Restore backup gagal: ' . $e->getMessage());

            return redirect()->to(site_url('panel/backup'))
                ->with('error', 'Restore gagal: ' . $e->getMessage()
                    . ' — bila sebagian sudah ter-eksekusi, pulihkan dari backup pengaman terbaru.');
        } finally {
            $backup->releaseLock();
        }
    }

    public function delete(string $filename)
    {
        helper(['url']);

        $backup = new DatabaseBackup();
        try {
            $ok = $backup->delete($filename);
        } catch (Throwable $e) {
            return redirect()->to(site_url('panel/backup'))->with('error', $e->getMessage());
        }
        if (! $ok) {
            return redirect()->to(site_url('panel/backup'))
                ->with('error', 'Cadangan tidak ditemukan.');
        }

        AuditLog::record('backup.delete', 'database_backup', basename($filename), []);

        return redirect()->to(site_url('panel/backup'))
            ->with('success', 'Cadangan ' . basename($filename) . ' berhasil dihapus.');
    }

    public function prune()
    {
        helper(['url']);

        $keep = (int) ($this->request->getPost('keep') ?? 10);
        if ($keep < 1) {
            $keep = 1;
        }
        if ($keep > 100) {
            $keep = 100;
        }

        $backup = new DatabaseBackup();
        $deleted = $backup->prune(null, $keep);

        AuditLog::record('backup.prune', 'database_backup', null, [
            'keep'    => $keep,
            'deleted' => count($deleted),
            'files'   => $deleted,
        ]);

        return redirect()->to(site_url('panel/backup'))
            ->with('success', 'Retensi selesai: ' . count($deleted) . ' cadangan lama dihapus (tersimpan ' . $keep . ' terbaru per jenis).');
    }

    private function humanSize(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        if ($bytes < 1024 * 1024) {
            return round($bytes / 1024, 1) . ' KB';
        }

        return round($bytes / (1024 * 1024), 2) . ' MB';
    }
}

<?php

namespace App\Libraries;

use Config\Release;
use RuntimeException;

class Updater
{
    public const MAX_N    = 400;
    public const MAX_FILE = 8388608;   // 8 MB
    public const MAX_ALL  = 62914560;  // 60 MB

    private Release $cfg;
    private VersionCheck $checker;

    public function __construct(?Release $cfg = null, ?VersionCheck $checker = null)
    {
        $this->cfg     = $cfg ?? config(Release::class);
        $this->checker = $checker ?? new VersionCheck($this->cfg);
    }

    public function allowedPath(string $path): bool
    {
        if ($path === '' || strlen($path) > 255 || str_contains($path, '..') || str_starts_with($path, '/')) {
            return false;
        }
        if (! preg_match('#^[A-Za-z0-9_\-./ ]+$#', $path)) {
            return false;
        }
        if (in_array($path, $this->cfg->allowFiles, true)) {
            return true;
        }
        foreach ($this->cfg->allowPrefixes as $prefix) {
            if ($prefix !== '' && str_starts_with($path, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{updated:bool,version:string,build:int,files_count:int,removed_count:int}
     */
    public function apply(): array
    {
        $local       = $this->checker->localVersion();
        $versionJson = $this->checker->fetchRaw('version.json');
        $integJson   = $this->checker->fetchRaw('integrity.json');
        $sigB64      = $this->checker->fetchRaw('version.sig');

        // 1. Verifikasi tanda tangan digital sebelum memproses apa pun
        $signed = Integrity::verified($versionJson, $integJson, $sigB64, $this->cfg->publicKeys);

        if ($signed['build'] <= $local['build']) {
            return [
                'updated'       => false,
                'version'       => $local['name'],
                'build'         => $local['build'],
                'files_count'   => 0,
                'removed_count' => 0,
            ];
        }

        $remote   = json_decode($versionJson, true);
        $releases = array_reverse($remote['releases'] ?? []);

        $toDownload = [];
        $toRemove   = [];

        // 2. Gabungkan selisih berkas dari build setelah versi lokal hingga build terbaru
        foreach ($releases as $rel) {
            if ((int) ($rel['build'] ?? 0) <= $local['build']) {
                continue;
            }
            foreach ($rel['files'] ?? [] as $f) {
                $toDownload[$f] = true;
                unset($toRemove[$f]);
            }
            foreach ($rel['removed'] ?? [] as $r) {
                $toRemove[$r] = true;
                unset($toDownload[$r]);
            }
        }

        $files   = array_keys($toDownload);
        $removed = array_keys($toRemove);

        if (count($files) > self::MAX_N) {
            throw new RuntimeException('Jumlah berkas rilis melebihi batas (' . self::MAX_N . ').');
        }

        foreach (array_merge($files, $removed) as $path) {
            if (! $this->allowedPath($path)) {
                throw new RuntimeException("Jalur berkas ditolak oleh kebijakan keamanan: {$path}");
            }
        }

        // 3. Unduh ke memori/staging dan verifikasi hash SHA-256 terhadap integrity.json
        $staged    = [];
        $totalSize = 0;

        foreach ($files as $path) {
            if (! isset($signed['files'][$path])) {
                throw new RuntimeException("Berkas {$path} tidak tercantum di integrity.json.");
            }

            $content = $this->checker->fetchRaw($path);
            $size    = strlen($content);

            if ($size > self::MAX_FILE) {
                throw new RuntimeException("Ukuran berkas {$path} melebihi batas.");
            }

            $totalSize += $size;
            if ($totalSize > self::MAX_ALL) {
                throw new RuntimeException('Total ukuran unduhan melebihi batas maksimum.');
            }

            if (Integrity::hash($content) !== $signed['files'][$path]) {
                throw new RuntimeException("Checksum SHA-256 tidak cocok untuk berkas: {$path}");
            }

            $staged[$path] = $content;
        }

        // 4. Tulis seluruh berkas terverifikasi ke disk
        foreach ($staged as $path => $content) {
            $target = ROOTPATH . $path;
            $dir    = dirname($target);
            if (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
                throw new RuntimeException("Gagal membuat direktori: {$dir}");
            }
            if (file_put_contents($target, $content) === false) {
                throw new RuntimeException("Gagal menulis berkas: {$path}");
            }
        }

        // 5. Hapus berkas yang dihapus di rilis
        foreach ($removed as $path) {
            $target = ROOTPATH . $path;
            if (is_file($target)) {
                @unlink($target);
            }
        }

        // 6. Perbarui metadata versi lokal
        file_put_contents(ROOTPATH . 'version.json', $versionJson);
        file_put_contents(ROOTPATH . 'integrity.json', $integJson);
        file_put_contents(ROOTPATH . 'version.sig', $sigB64);

        // 7. Jalankan migrasi database jika ada migrasi baru
        if (is_dir(APPPATH . 'Database/Migrations')) {
            try {
                \Config\Services::migrations()->latest();
            } catch (\Throwable $e) {
                log_message('error', 'Migrasi pasca-update gagal: ' . $e->getMessage());
            }
        }

        // 8. Daftarkan permission baru dari rilis (pemetaan peran yang sudah diatur admin tidak ditimpa)
        try {
            (new \App\Libraries\PermissionSync())->sync();
        } catch (\Throwable $e) {
            log_message('error', 'Sinkronisasi permission pasca-update gagal: ' . $e->getMessage());
        }

        return [
            'updated'       => true,
            'version'       => $signed['name'],
            'build'         => $signed['build'],
            'files_count'   => count($staged),
            'removed_count' => count($removed),
        ];
    }
}
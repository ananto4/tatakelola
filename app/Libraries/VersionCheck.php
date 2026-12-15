<?php

namespace App\Libraries;

use Config\Release;
use RuntimeException;

class VersionCheck
{
    private Release $cfg;

    public function __construct(?Release $cfg = null)
    {
        $this->cfg = $cfg ?? config(Release::class);
    }

    public function rawBaseUrl(): string
    {
        return sprintf(
            'https://raw.githubusercontent.com/%s/%s/%s',
            $this->cfg->repoOwner,
            $this->cfg->repoName,
            $this->cfg->branch
        );
    }

    /** URL raw untuk ref spesifik (branch atau commit SHA). */
    public function rawUrlFor(string $ref, string $relativePath): string
    {
        return sprintf(
            'https://raw.githubusercontent.com/%s/%s/%s/%s',
            $this->cfg->repoOwner,
            $this->cfg->repoName,
            $ref,
            ltrim($relativePath, '/')
        );
    }

    /**
     * Resolve SHA commit terkini dari branch rilis lewat GitHub API.
     * Mengambil berkas rilis dari SHA (immutable) menghindari cache CDN
     * per-URL branch yang bisa basi (max-age=300, query-string diabaikan
     * edge untuk URL branch). Null bila API tidak terjangkau/rate-limit.
     */
    public function resolveBranchSha(bool $fast = false): ?string
    {
        static $cache = null;
        static $tried = false;
        if ($tried) {
            return $cache;
        }
        $tried = true;

        $url = sprintf(
            'https://api.github.com/repos/%s/%s/branches/%s',
            $this->cfg->repoOwner,
            $this->cfg->repoName,
            rawurlencode($this->cfg->branch)
        );

        $body = $this->httpGet($url, ['Accept: application/vnd.github+json'], $fast ? [CURLOPT_CONNECTTIMEOUT => 2, CURLOPT_TIMEOUT => 4] : []);
        if ($body === null || $body === '') {
            return null;
        }

        $data = json_decode($body, true);
        $sha  = (string) ($data['commit']['sha'] ?? '');
        if (preg_match('/^[0-9a-f]{40}$/', $sha) === 1) {
            $cache = $sha;
        }

        return $cache;
    }

    /** Nabrak HTTP GET sederhana (dipakai resolveBranchSha). */
    private function httpGet(string $url, array $headers = [], array $options = []): ?string
    {
        if (! function_exists('curl_init')) {
            return null;
        }
        $isDev = defined('ENVIRONMENT') && ENVIRONMENT === 'development';
        $ch    = curl_init($url);
        if ($ch === false) {
            return null;
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 25,
            CURLOPT_USERAGENT      => 'Tatakelola-CI4-Updater/1.0',
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_SSL_VERIFYPEER => ! $isDev,
            CURLOPT_SSL_VERIFYHOST => $isDev ? 0 : 2,
        ] + $options);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return ($body !== false && $code === 200) ? (string) $body : null;
    }

    /**
     * @return array{build:int,name:string,version:string,releases:array}
     */
    public function localVersion(): array
    {
        $path = ROOTPATH . 'version.json';
        if (is_file($path)) {
            $data = json_decode((string) file_get_contents($path), true);
            if (is_array($data) && isset($data['build'])) {
                return [
                    'build'    => (int) $data['build'],
                    'name'     => (string) ($data['name'] ?? $this->cfg->baseVersion),
                    'version'  => (string) ($data['version'] ?? ''),
                    'releases' => is_array($data['releases'] ?? null) ? $data['releases'] : [],
                ];
            }
        }

        return [
            'build'    => $this->cfg->baseBuild,
            'name'     => $this->cfg->baseVersion,
            'version'  => '',
            'releases' => [],
        ];
    }

    /**
     * @return array{has_update:bool,local:array,remote:array,changelog:array}
     */
    public function check(bool $fast = false): array
    {
        $local = $this->localVersion();

        try {
            // Coba SHA immutable dulu (hindari cache CDN branch), lalu
            // fallback ke branch dengan cache-busting seperti Updater.
            $remoteJson = $this->fetchRaw('version.json', $this->resolveBranchSha($fast), $fast);
        } catch (\Throwable $e) {
            $this->recordUpdateInfo($local, null, $fast, $e->getMessage());
            throw $e;
        }

        $remote = json_decode($remoteJson, true);

        if (! is_array($remote) || ! isset($remote['build'])) {
            $msg = 'Respons version.json dari GitHub tidak valid.';
            $this->recordUpdateInfo($local, null, $fast, $msg);
            throw new RuntimeException($msg);
        }

        $remoteBuild = (int) $remote['build'];
        $hasUpdate   = $remoteBuild > $local['build'];
        $changelog   = [];

        if ($hasUpdate && is_array($remote['releases'] ?? null)) {
            foreach ($remote['releases'] as $rel) {
                if ((int) ($rel['build'] ?? 0) > $local['build']) {
                    $changelog[] = $rel;
                }
            }
        }

        return $this->recordUpdateInfo($local, $remote, $fast);
    }

    // ---------------------------------------------------------------
    // Cache hasil cek pembaruan untuk Dashboard (tanpa jaringan).
    // Berkas: writable/cache/update_check.json
    // Dashboard hanya membaca cache ini; cek jaringan hanya dipicu
    // bila cache basi (lihat Dashboard::index()) dan hasilnya selalu
    // dicatat di sini lewat recordUpdateInfo().
    // ---------------------------------------------------------------

    private function updateCachePath(): string
    {
        return WRITEPATH . 'cache/update_check.json';
    }

    private function updateCacheTtlSeconds(): int
    {
        $ttl = (int) ($this->cfg->updateCheckTtlSeconds ?? 3600);

        return $ttl > 0 ? $ttl : 3600;
    }

    /**
     * Baca cache cek pembaruan (tanpa jaringan). Bentuk:
     * ['checked_at'=>int,'stale'=>bool,'error'=>?string,
     *  'has_update'=>bool,'local'=>array,'remote'=>?array,'changelog'=>array]
     * Selalu mengembalikan array; bila tak ada cache, has_update=false
     * dan stale=true agar pemanggil bisa memicu cek latar belakang.
     */
    public function cachedUpdateInfo(): array
    {
        $empty = [
            'checked_at' => 0,
            'stale'      => true,
            'error'      => null,
            'has_update' => false,
            'local'      => $this->localVersion(),
            'remote'     => null,
            'changelog'  => [],
        ];

        $path = $this->updateCachePath();
        if (! is_file($path)) {
            return $empty;
        }

        $data = json_decode((string) @file_get_contents($path), true);
        if (! is_array($data) || ! isset($data['checked_at'])) {
            return $empty;
        }

        $checkedAt = (int) $data['checked_at'];

        return [
            'checked_at' => $checkedAt,
            'stale'      => (time() - $checkedAt) > $this->updateCacheTtlSeconds(),
            'error'      => isset($data['error']) && $data['error'] !== '' ? (string) $data['error'] : null,
            'has_update' => (bool) ($data['has_update'] ?? false),
            'local'      => is_array($data['local'] ?? null) ? $data['local'] : $this->localVersion(),
            'remote'     => is_array($data['remote'] ?? null) ? $data['remote'] : null,
            'changelog'  => is_array($data['changelog'] ?? null) ? $data['changelog'] : [],
        ];
    }

    /**
     * Catat hasil satu kali check() ke cache (atomik: tulis temp lalu
     * rename) dan kembalikan bentuk standar check(). Bila $remote null
     * (cek gagal), hasil lama yang masih masuk akal dipertahankan
     * agar Dashboard tidak kehilangan info hanya karena sesaat gagal
     * jaringan; hanya checked_at & error diperbarui. Gagal menulis
     * cache tidak pernah menggagalkan check() itu sendiri.
     */
    private function recordUpdateInfo(array $local, ?array $remote, bool $fast = false, ?string $error = null): array
    {
        $hasUpdate = false;
        $changelog = [];

        if ($remote !== null) {
            $remoteBuild = (int) ($remote['build'] ?? 0);
            $hasUpdate   = $remoteBuild > (int) ($local['build'] ?? 0);

            if ($hasUpdate && is_array($remote['releases'] ?? null)) {
                foreach ($remote['releases'] as $rel) {
                    if ((int) ($rel['build'] ?? 0) > (int) ($local['build'] ?? 0)) {
                        $changelog[] = $rel;
                    }
                }
            }

            // Rampingkan payload cache: cukup ringkasan rilis terbaru;
            // daftar berkas & seluruh riwayat tidak perlu disimpan.
            $remote = [
                'build'    => (int) ($remote['build'] ?? 0),
                'name'     => (string) ($remote['name'] ?? ''),
                'version'  => (string) ($remote['version'] ?? ''),
                'releases' => [],
            ];
            $changelog = array_map(static function (array $rel): array {
                return [
                    'build'   => (int) ($rel['build'] ?? 0),
                    'name'    => (string) ($rel['name'] ?? ''),
                    'version' => (string) ($rel['version'] ?? ''),
                    'notes'   => (string) ($rel['notes'] ?? ''),
                ];
            }, $changelog);
        } else {
            $prev = $this->cachedUpdateInfo();
            // Pertahankan info lama hanya bila berasal dari build lokal
            // yang masih sama; build berubah (sesudah update) = basi.
            if ((int) ($prev['local']['build'] ?? 0) === (int) ($local['build'] ?? 0)) {
                $hasUpdate = (bool) $prev['has_update'];
                $remote    = $prev['remote'];
                $changelog = $prev['changelog'];
            }
        }

        $result = [
            'has_update' => $hasUpdate,
            'local'      => $local,
            'remote'     => $remote,
            'changelog'  => $changelog,
        ];

        // Payload cache dirampingkan: cukup identitas build lokal,
        // tanpa seluruh riwayat releases (version.json lokal penuh).
        $payload = [
            'checked_at' => time(),
            'error'      => $error,
            'has_update' => $hasUpdate,
            'local'      => [
                'build'   => (int) ($local['build'] ?? 0),
                'name'    => (string) ($local['name'] ?? ''),
                'version' => (string) ($local['version'] ?? ''),
            ],
            'remote'     => $remote,
            'changelog'  => $changelog,
        ];

        $path = $this->updateCachePath();
        $dir  = dirname($path);
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $tmp = $path . '.tmp-' . getmypid();
        if (@file_put_contents($tmp, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n") !== false) {
            @rename($tmp, $path);
        }

        return $result;
    }

    /** Hapus cache cek pembaruan (dipakai sesudah update berhasil). */
    public function clearUpdateCache(): void
    {
        $path = $this->updateCachePath();
        if (is_file($path)) {
            @unlink($path);
        }
    }

    public function fetchRaw(string $relativePath, ?string $ref = null, bool $fast = false): string
    {
        // CDN raw GitHub meng-cache per-URL branch (max-age=300) dan
        // query-string/cache header TIDAK selalu melewati edge; sesaat
        // setelah push version.json bisa masih versi lama sementara
        // integrity.json sudah baru (terbukti 2026-12-14). Karena itu,
        // bila pemanggil memberi ref SHA (resolveBranchSha), ambil dari
        // SHA yang immutable. Tanpa ref, tetap sertakan cache-busting
        // sebagai upaya pertama.
        if ($ref !== null && preg_match('/^[0-9a-f]{40}$/', $ref) === 1) {
            $url = $this->rawUrlFor($ref, $relativePath);
        } else {
            $url = $this->rawBaseUrl() . '/' . ltrim($relativePath, '/')
                . '?v=' . time() . random_int(100, 999);
        }
        $isDev = defined('ENVIRONMENT') && ENVIRONMENT === 'development';

        $ch = curl_init($url);

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => $fast ? 3 : 10,
            CURLOPT_TIMEOUT        => $fast ? 6 : 25,
            CURLOPT_USERAGENT      => 'Tatakelola-CI4-Updater/1.0',
            CURLOPT_HTTPHEADER     => ['Cache-Control: no-cache', 'Pragma: no-cache'],
            CURLOPT_SSL_VERIFYPEER => ! $isDev,
            CURLOPT_SSL_VERIFYHOST => $isDev ? 0 : 2,
        ]);

        if (! $isDev) {
            $caCandidates = [
                ini_get('curl.cainfo') ?: '',
                ini_get('openssl.cafile') ?: '',
                dirname(PHP_BINARY) . '/extras/ssl/cacert.pem',
                dirname(PHP_BINARY) . '/cacert.pem',
                'C:/laragon/etc/ssl/cacert.pem',
                'C:/xampp/apache/bin/curl-ca-bundle.crt',
            ];

            foreach ($caCandidates as $ca) {
                if ($ca !== '' && is_file($ca)) {
                    curl_setopt($ch, CURLOPT_CAINFO, $ca);
                    break;
                }
            }
        }

        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($body === false || $code !== 200) {
            throw new RuntimeException("Gagal mengunduh {$relativePath} dari GitHub (HTTP {$code}): {$err}");
        }

        return (string) $body;
    }
}
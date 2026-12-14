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
    public function resolveBranchSha(): ?string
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

        $body = $this->httpGet($url, ['Accept: application/vnd.github+json']);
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
    private function httpGet(string $url, array $headers = []): ?string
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
        ]);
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
    public function check(): array
    {
        $local      = $this->localVersion();
        $remoteJson = $this->fetchRaw('version.json');
        $remote     = json_decode($remoteJson, true);

        if (! is_array($remote) || ! isset($remote['build'])) {
            throw new RuntimeException('Respons version.json dari GitHub tidak valid.');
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

        return [
            'has_update' => $hasUpdate,
            'local'      => $local,
            'remote'     => $remote,
            'changelog'  => $changelog,
        ];
    }

    public function fetchRaw(string $relativePath, ?string $ref = null): string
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
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 25,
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
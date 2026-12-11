<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Gerbang instalasi pertama. Status resmi terpasang = writable/installed.lock.
 *
 * - Belum terpasang (lock belum ada, .env belum ada): semua request web
 *   dialihkan ke /install, kecuali route install itu sendiri dan aset statis.
 * - .env sudah terbentuk tetapi lock belum ada (tengah instalasi):
 *   request non-install dialihkan ke /install/finish agar migrasi+seed
 *   diselesaikan dulu -- JANGAN ke /login (DB belum ada tabelnya).
 * - Sudah terpasang (lock ada): semua route /install/* ditutup ke /login.
 *
 * Deploy lama yang dipasang manual tanpa lock: bila .env ada dan tidak
 * ada token instalasi berjalan, lock dibuat otomatis agar wizard tidak
 * pernah merebut aplikasi yang sudah hidup.
 *
 * Filter ini sengaja TIDAK bergantung pada database, agar wizard tetap
 * bisa dibuka saat .env belum terbentuk sama sekali.
 */
class InstallGateFilter implements FilterInterface
{
    public static function isInstalled(): bool
    {
        return is_file(WRITEPATH . 'installed.lock');
    }

    public static function envExists(): bool
    {
        return is_file(ROOTPATH . '.env');
    }

    public static function installInProgress(): bool
    {
        return is_file(WRITEPATH . 'install.token');
    }

    public function before(RequestInterface $request, $arguments = null)
    {
        if (is_cli()) {
            return null;
        }

        $uri = trim((string) $request->getUri()->getPath(), '/');
        // Path bisa berawalan index.php tergantung konfigurasi server.
        if (str_starts_with($uri, 'index.php/')) {
            $uri = substr($uri, strlen('index.php/'));
        }

        $isInstallRoute = $uri === 'install' || str_starts_with($uri, 'install/');
        $isStaticAsset  = str_starts_with($uri, 'assets/') || $uri === 'favicon.ico';

        helper('url');

        if (self::isInstalled()) {
            if ($isInstallRoute) {
                return redirect()->to(site_url('login'));
            }

            return null;
        }

        if ($isInstallRoute || $isStaticAsset) {
            return null;
        }

        if (self::envExists() && self::installInProgress()) {
            $token = '';
            $data  = json_decode((string) @file_get_contents(WRITEPATH . 'install.token'), true);
            if (is_array($data) && isset($data['token'])) {
                $token = (string) $data['token'];
            }

            return redirect()->to(site_url('install/finish?token=' . $token));
        }

        if (self::envExists()) {
            // Deploy manual lama: buat lock agar wizard tidak merebut aplikasi.
            @file_put_contents(WRITEPATH . 'installed.lock', 'Dibuat otomatis (deploy lama).' . "\n");

            return null;
        }

        return redirect()->to(site_url('install'));
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}

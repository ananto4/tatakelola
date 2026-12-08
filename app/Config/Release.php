<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

class Release extends BaseConfig
{
    public string $repoOwner  = 'ananto4';
    public string $repoName   = 'tatakelola';
    public string $branch     = 'main';
    public string $appName    = 'Tata Kelola';
    public string $baseVersion = '1.0.0';
    public int    $baseBuild   = 1;

    /**
     * Kunci publik RSA (hasil dari `php deploy/buat-kunci.php`).
     * Hanya rilis yang ditandatangani dengan kunci privat pasangannya yang diterima.
     */
    public array $publicKeys = [
        <<<'PEM'
-----BEGIN PUBLIC KEY-----
TEMPEL_KUNCI_PUBLIK_ANDA_DI_SINI
-----END PUBLIC KEY-----
PEM,
    ];

    /**
     * Awalan folder yang diizinkan untuk ditulis/dihapus oleh Updater.
     */
    public array $allowPrefixes = [
        'app/',
        'public/assets/',
    ];

    /**
     * Berkas spesifik di root yang diizinkan untuk diperbarui.
     */
    public array $allowFiles = [
        'version.json',
        'integrity.json',
        'version.sig',
    ];
}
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
     * Umur maksimum (detik) hasil cache cek pembaruan di
     * writable/cache/update_check.json sebelum Dashboard/updater
     * mencobanya kembali secara latar belakang. Dashboard TIDAK
     * pernah menunggu jaringan: ia hanya membaca cache ini; cek
     * jaringan hanya dipicu bila cache basi (dan hanya untuk
     * pemegang permission system.update).
     */
    public int $updateCheckTtlSeconds = 3600;

    /**
     * Kunci publik RSA (hasil dari `php deploy/buat-kunci.php`).
     * Hanya rilis yang ditandatangani dengan kunci privat pasangannya yang diterima.
     */
    public array $publicKeys = [
        <<<'PEM'
-----BEGIN PUBLIC KEY-----
MIIBojANBgkqhkiG9w0BAQEFAAOCAY8AMIIBigKCAYEAo7k53rKsLVYje330p0FV
hI/mLHLI/xOLmBQzyVFm0ki6SwrINqaDrecRQqynI99YdQNTu9gkVsq1BGPMLuGF
NEdIYqpAo4LxZ2l2d8o3BT6R7IHnk0n9/4j/ZK9LgHZlNFfsDiVWzQ6nScKy97Gn
RZOYMZkLjZHN4MGXtXltwMBSmF/qkeJKlMgZIxhBCzTRQWQN6GjCeWjpD1uWsdIE
pGqzv+aUpM1gjY8xb/JUV/1inuT93r355mCSQnemc0FVuNgllSWA1vAg4lEKEDZG
b6pM9pqIx1pSxpmso8AKpZ+xGAyTRCO2Qto0tvn33ggqp08oIt6n7AFUPODbXwQx
qtjYyxlEGfv4HCcSXmhjgVWu6yMwOkNNuhlI4amiU8S2s32j4km6J9plnabDt+dx
iBqaV2C3PRK+AhnITG2juBiPL3TElFbEczolivx9rb+AtUVybAT89f6JyhqXlcEV
Y36UqtuJjfQCIu4JxZtYiSjyNNBRYcaCYOlt/FiP2QVNAgMBAAE=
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
     * README.md disertakan agar pembaruan dokumentasi ikut terunduh;
     * berkas teks biasa (tidak dieksekusi PHP) sehingga risiko rendah.
     * Berkas root lain (composer.*, spark, .env/env) SENGAJA tidak
     * diizinkan agar updater tidak bisa menimpanya.
     */
    public array $allowFiles = [
        'version.json',
        'integrity.json',
        'version.sig',
        'README.md',
    ];
}
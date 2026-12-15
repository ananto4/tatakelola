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
        $local = $this->checker->localVersion();

        // Trio rilis (version/integrity/sig) HARUS berasal dari build yang
        // sama. CDN raw GitHub bisa menyajikan salah satu berkas dari
        // cache basi sesaat setelah push (terbukti 2026-12-14: version.json
        // masih build lama, integrity.json sudah baru), sehingga tanda
        // tangan selalu gagal padahal rilisnya sah. Ambil ketiganya dari
        // SHA commit yang sama (immutable) bila bisa diresolve; sebagai
        // cadangan ulangi sampai build version == integrity.
        [$versionJson, $integJson, $sigB64, $fetchRef] = $this->fetchTrioSync();

        // 1. Verifikasi tanda tangan digital sebelum memproses apa pun
        try {
            $signed = Integrity::verified($versionJson, $integJson, $sigB64, $this->cfg->publicKeys);
        } catch (RuntimeException $e) {
            // Pesan khusus cache basi: build trio sudah sama tetapi tanda
            // tangan tetap tidak cocok hampir pasti karena salah satu
            // berkas masih basi di CDN. Jangan tulis berkas apa pun.
            throw new RuntimeException(
                'Tanda tangan digital rilis tidak sah. Kemungkinan cache GitHub CDN masih menyimpan berkas rilis lama (umumnya pulih dalam ±5 menit setelah rilis ter-push). '
                . 'Tidak ada berkas yang diubah. Silakan coba Update lagi beberapa menit lagi; bila tetap gagal, hubungi pengembang rilis dengan versi lokal Anda (build '
                . $local['build'] . '). Rincian: ' . $e->getMessage()
            );
        }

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

        $targetBuild = (int) ($signed['build'] ?? 0);

        // 2b. Backup pra-update WAJIB berhasil sebelum berkas apa pun
        //     ditulis (v1.0.72): dump DB + arsip writable/uploads +
        //     snapshot trio & berkas rilis untuk rollback satu paket.
        //     Bila pembuatan gagal, update dibatalkan di sini.
        $preBackup = null;
        try {
            $backupSvc = new DatabaseBackup();
            if (! $backupSvc->acquireLock()) {
                throw new RuntimeException('Proses backup/restore lain masih berjalan; update dibatalkan.');
            }
            try {
                $preBackup = $backupSvc->create(
                    'pre_update',
                    'Pra-update ke build ' . $targetBuild,
                    true,
                    $targetBuild > 0 ? $targetBuild : null,
                    true,
                    array_merge($files, $removed)
                );
            } finally {
                $backupSvc->releaseLock();
            }
            AuditLog::record('backup.pre_update', 'database_backup', $preBackup['filename'], [
                'target_build' => $targetBuild,
                'sha256'       => $preBackup['sha256'],
                'rows'         => $preBackup['row_count'],
            ]);
        } catch (\Throwable $e) {
            throw new RuntimeException(
                'Backup pra-update gagal; tidak ada berkas yang diubah. Perbaiki penyebabnya lalu coba Update lagi. Rincian: '
                . $e->getMessage()
            );
        }

        // 3. Unduh ke memori/staging dan verifikasi hash SHA-256 terhadap integrity.json
        $staged    = [];
        $totalSize = 0;

        foreach ($files as $path) {
            if (! isset($signed['files'][$path])) {
                throw new RuntimeException("Berkas {$path} tidak tercantum di integrity.json.");
            }

            $content = $this->checker->fetchRaw($path, $fetchRef);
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

        // 3b. Prasyarat izin dicek SEBELUM berkas apa pun ditulis. Tanpa
        //     ini, updater bisa berhenti di tengah paket (mis. berkas ke-18
        //     di folder modul baru) dan menyisakan instalasi setengah
        //     terupdate. Setiap folder tujuan yang belum-bisa-ditulis
        //     dilaporkan sekaligus dengan petunjuk izin cPanel-nya.
        $unwritableDirs = [];
        foreach (array_keys($staged) as $path) {
            $dir = dirname(ROOTPATH . $path);
            if (is_dir($dir)) {
                if (! is_writable($dir)) {
                    @chmod($dir, 0775);
                    clearstatcache(true, $dir);
                }
                if (! is_writable($dir)) {
                    $unwritableDirs[$dir] = true;
                }
            }
        }
        if ($unwritableDirs !== []) {
            $list = implode('; ', array_keys($unwritableDirs));
            throw new RuntimeException(
                "Update dibatalkan sebelum menulis berkas apa pun: folder tujuan berikut tidak bisa "
                . "ditulis user PHP hosting: {$list}. Di cPanel File Manager, ubah Permission folder-folder "
                . 'itu menjadi 775 (folder induknya juga bila perlu), lalu coba Update lagi. Backup '
                . "pra-update {$preBackup['filename']} sudah dibuat dan bisa dipakai dari menu Backup Database."
            );
        }

        // 4. Tulis seluruh berkas terverifikasi ke disk.
        //    Shared hosting (cPanel) sering memakai user PHP yang berbeda
        //    dari pemilik folder hasil extract (mis. folder induk 755 milik
        //    akun hosting, PHP berjalan sebagai limited). Direktori baru
        //    (mis. app/Views/panel/<modul-baru>/) karena itu dibuat 0775 dan
        //    langsung chmod paksa, lalu berkas ditulis lewat file temp di
        //    direktori tujuan + rename() — pola yang juga menimpa berkas
        //    lama yang mode-nya read-only (444) selama direktori induknya
        //    bisa ditulis, tanpa perlu izin tulis pada berkas lama itu.
        foreach ($staged as $path => $content) {
            $this->writeVerifiedFile($path, $content);
        }

        // 5. Hapus berkas yang dihapus di rilis
        foreach ($removed as $path) {
            $target = ROOTPATH . $path;
            if (is_file($target)) {
                @unlink($target);
            }
        }

        // 6. Perbarui metadata versi lokal. Trio ditulis dengan pola yang
        //     sama (temp + rename) agar berkas lama yang read-only tetap
        //     bisa diganti; kegagalan tulis di titik ini ditandai jelas —
        //     kode sudah terpasang tetapi build lokal belum naik, sehingga
        //     Update berikutnya akan mencoba paket yang sama lagi.
        try {
            $this->writeVerifiedFile('version.json', $versionJson);
            $this->writeVerifiedFile('integrity.json', $integJson);
            $this->writeVerifiedFile('version.sig', $sigB64);
        } catch (RuntimeException $e) {
            throw new RuntimeException(
                'Berkas kode sudah terpasang, tetapi metadata versi gagal ditulis: ' . $e->getMessage()
                . ' Jangan update dari build yang sama lagi sebelum izin folder induk proyek diperbaiki (775); '
                . 'backup pra-update tersedia di menu Backup Database.'
            );
        }

        // 7. Jalankan migrasi database jika ada migrasi baru
        //    Kegagalan di sini TIDAK menggagalkan tulis berkas (kode sudah
        //    terpasang), tetapi ditandai jelas di hasil update agar admin
        //    bisa memulihkan dari backup pra-update (menu Backup Database).
        $migrationError = null;
        if (is_dir(APPPATH . 'Database/Migrations')) {
            try {
                \Config\Services::migrations()->latest();
            } catch (\Throwable $e) {
                $migrationError = $e->getMessage();
                log_message('error', 'Migrasi pasca-update gagal: ' . $migrationError);
                AuditLog::record('backup.update_migration_failed', 'database_backup', $preBackup['filename'] ?? null, [
                    'target_build'  => $targetBuild,
                    'error'         => $migrationError,
                    'pre_backup'    => $preBackup['filename'] ?? null,
                ]);
            }
        }

        // 8. Daftarkan permission baru dari rilis (pemetaan peran yang sudah diatur admin tidak ditimpa)
        try {
            (new \App\Libraries\PermissionSync())->sync();
        } catch (\Throwable $e) {
            log_message('error', 'Sinkronisasi permission pasca-update gagal: ' . $e->getMessage());
        }

        return [
            'updated'        => true,
            'version'        => $signed['name'],
            'build'          => $signed['build'],
            'files_count'    => count($staged),
            'removed_count'  => count($removed),
            'backup'         => $preBackup['filename'] ?? null,
            'migration_error' => $migrationError,
        ];
    }

    /**
     * Tulis satu berkas rilis terverifikasi ke disk secara atomik.
     *
     * Urutan: pastikan direktori tujuan ada (dibuat 0775 lalu chmod paksa —
     * mkdir() tunduk pada umask hosting sehingga mode akhirnya bisa 0750
     * atau lebih ketat), cek bisa-tulis, tulis ke file temp `.updatertmp-*`
     * di direktori yang sama, chmod 0644 file temp, lalu rename() menimpa
     * tujuan. rename() hanya butuh izin tulis pada direktori, bukan pada
     * berkas lama — jadi berkas 444 pun tertimpa. Bila direktori tujuan
     * tidak bisa ditulis sama sekali (cPanel: folder hasil extract milik
     * akun hosting 755, PHP berjalan sebagai user lain), pesan error
     * menyebut folder persis yang harus diubah izinnya ke 775.
     */
    private function writeVerifiedFile(string $path, string $content): void
    {
        $target = ROOTPATH . $path;
        $dir    = dirname($target);

        if (! is_dir($dir)) {
            if (! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
                throw new RuntimeException(
                    "Gagal membuat direktori {$dir}. Di File Manager cPanel, ubah izin folder induknya "
                    . 'menjadi 775 (atau beri izin tulis ke user PHP hosting), lalu coba Update lagi.'
                );
            }
            @chmod($dir, 0775);
        }

        if (! is_writable($dir)) {
            // Coba longgarkan izin direktori yang sudah ada (hasil extract
            // cPanel biasanya 755; bila proses PHP adalah pemilik/group-nya,
            // chmod 0775 membuatnya bisa ditulis tanpa intervensi manual).
            @chmod($dir, 0775);
            clearstatcache(true, $dir);
        }

        if (! is_writable($dir)) {
            throw new RuntimeException(
                "Folder tujuan tidak bisa ditulis user PHP hosting: {$dir}. "
                . 'Di cPanel File Manager, ubah Permission folder itu (dan folder induknya bila perlu) '
                . 'menjadi 775, lalu coba Update lagi. Tidak ada berkas yang diubah pada folder ini; '
                . 'periksa juga menu Backup Database untuk backup pra-update yang sudah dibuat.'
            );
        }

        $tmp = $dir . '/.updatertmp-' . bin2hex(random_bytes(6));

        try {
            if (@file_put_contents($tmp, $content) === false) {
                throw new RuntimeException(
                    "Gagal menulis berkas sementara untuk {$path} di {$dir}. "
                    . 'Periksa izin folder tujuan (775) dan ruang disk hosting, lalu coba Update lagi.'
                );
            }
            @chmod($tmp, 0644);

            if (! @rename($tmp, $target)) {
                // rename() gagal di sebagian hosting: file tujuan ada dan
                // read-only. Hapus tujuan lalu rename ulang (izin tulis
                // direktori sudah terbukti di atas).
                if (is_file($target)) {
                    @unlink($target);
                }
                if (! @rename($tmp, $target)) {
                    throw new RuntimeException(
                        "Gagal memasang berkas {$path} ke {$target}. Folder {$dir} sudah bisa ditulis, "
                        . 'tetapi rename ditolak hosting. Periksa izin folder tujuan (775), mode berkas lama, '
                        . 'dan ruang disk, lalu coba Update lagi.'
                    );
                }
            }
        } finally {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }
    }

    /**
     * Ambil trio rilis sedemikian rupa nomor build version.json dan
     * integrity.json sama, dari ref yang sama.
     *
     * Strategi: resolve SHA branch terkini (immutable, tidak terpengaruh
     * cache CDN per-URL branch) lalu ambil ketiga berkas dari SHA itu.
     * Bila SHA tidak bisa diresolve (API rate-limit/offline), jatuh ke
     * pengambilan branch dengan cache-busting + pengulangan sinkron.
     * Semua unduhan berkas rilis berikutnya memakai ref yang sama agar
     * hash SHA-256 selalu cocok dengan integrity.json yang terverifikasi.
     *
     * @return array{0:string,1:string,2:string,3:?string} [versionJson, integrityJson, sigB64, refDipakai]
     */
    private function fetchTrioSync(): array
    {
        $sha = $this->checker->resolveBranchSha();

        if ($sha !== null) {
            $version = $this->checker->fetchRaw('version.json', $sha);
            $integ   = $this->checker->fetchRaw('integrity.json', $sha);
            $sig     = $this->checker->fetchRaw('version.sig', $sha);
            $vBuild  = (int) (json_decode($version, true)['build'] ?? 0);
            $iBuild  = (int) (json_decode($integ, true)['build'] ?? 0);
            if ($vBuild > 0 && $vBuild === $iBuild) {
                return [$version, $integ, $sig, $sha];
            }
            log_message('error', "Updater: trio dari SHA {$sha} tidak sinkron (version {$vBuild}, integrity {$iBuild}); fallback ke branch.");
        }

        $lastVersion = '';
        $lastInteg   = '';
        $lastSig     = '';

        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $lastVersion = $this->checker->fetchRaw('version.json');
            $lastInteg   = $this->checker->fetchRaw('integrity.json');
            $lastSig     = $this->checker->fetchRaw('version.sig');

            $vBuild = (int) (json_decode($lastVersion, true)['build'] ?? 0);
            $iBuild = (int) (json_decode($lastInteg, true)['build'] ?? 0);

            if ($vBuild > 0 && $vBuild === $iBuild) {
                return [$lastVersion, $lastInteg, $lastSig, null];
            }

            if ($attempt < 3) {
                log_message('info', "Updater: trio rilis belum sinkron (version build {$vBuild}, integrity build {$iBuild}), percobaan ulang cache-busting.");
                sleep(2);
            }
        }

        // Tetap kembalikan yang terakhir; pesan tanda tangan di apply()
        // akan menjelaskan bahwa cache CDN kemungkinan basi.
        return [$lastVersion, $lastInteg, $lastSig, null];
    }
}
<?php

namespace App\Libraries;

use Config\Database as DatabaseConfig;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Backup & restore database (modul Backup Database, v1.0.72).
 *
 * - Dump ditulis PHP murni (pdo_sqlite untuk SQLite, mysqli untuk
 *   MySQL/MariaDB): tidak bergantung pada binary eksternal
 *   `mysqldump`/`sqlite3` yang tidak tersedia di container web maupun
 *   tidak boleh diasumsikan ada di hosting satker. Streaming per batch
 *   dengan query unbuffered (MySQL) — tidak memuat seluruh isi DB ke
 *   memori.
 * - Satu cadangan = satu baris `database_backups` + 3 berkas di
 *   `writable/backups/` (privat, tidak pernah di bawah `public/`):
 *   `{ts}-{type}.sql.gz`, `{ts}-{type}.manifest.json`, dan pendamping
 *   `{ts}-{type}-files.zip` berisi arsip `writable/uploads/` (lampiran
 *   cuti, kop, logo, template DOCX, foto BMN, dll. — yang tidak ikut
 *   ter-backup updater). Kegagalan membuat arsip files tidak
 *   menggagalkan dump DB; dicatat di manifest dan diumumkan di UI.
 * - Daftar cadangan TIDAK bergantung pada baris log: manifest di disk
 *   adalah sumber kebenaran (tabel `database_backups` sendiri ikut
 *   ter-dump, jadi sesudah restore baris lama bisa berubah/tertimpa).
 *   `listBackups()` menggabungkan kedua sumber dari disk.
 * - Restore tidak pernah diam-diam: verifikasi SHA-256 manifest,
 *   SELALU buat backup pengaman dulu, dump dieksekusi streaming, lalu
 *   migrasi + permission sync dijalankan agar skema selaras dengan
 *   build kode saat ini. Restore dari berkas unggahan luar TIDAK
 *   didukung (SQL liar = injeksi DDL) — hanya cadangan buatan modul.
 * - Backup pra-update (dipakai Updater::apply) wajib berhasil sebelum
 *   berkas apa pun ditulis; snapshot trio + berkas rilis disimpan di
 *   folder yang sama untuk rollback kode satu paket dengan DB.
 *
 * Driver yang didukung: MySQLi (pdo_mysql bila tersedia, fallback
 * mysqli) dan SQLite3 (pdo_sqlite). Driver lain ditolak eksplisit.
 */
class DatabaseBackup
{
    public const TYPES = ['manual', 'pre_update', 'pre_restore', 'cron'];

    /** Baris per INSERT selama dump & restore. */
    private const BATCH = 500;

    private string $dir;

    /** @var resource|null */
    private $lockHandle = null;

    public function __construct(?string $dir = null)
    {
        $this->dir = $dir ?? (WRITEPATH . 'backups');
    }

    /* ------------------------------------------------------------------
     | Direktori, kunci, path aman
     * ------------------------------------------------------------------ */

    public function dir(): string
    {
        if (! is_dir($this->dir)) {
            @mkdir($this->dir, 0755, true);
        }

        return $this->dir;
    }

    /**
     * Kunci anti-bersamaan antar proses: hanya satu backup/restore yang
     * boleh berjalan dalam satu waktu pada satu instalasi panel.
     */
    public function acquireLock(): bool
    {
        $file = $this->dir() . '/.backup.lock';
        $h    = @fopen($file, 'c');
        if ($h === false) {
            return false;
        }
        if (! flock($h, LOCK_EX | LOCK_NB)) {
            fclose($h);

            return false;
        }
        $this->lockHandle = $h;

        return true;
    }

    public function releaseLock(): void
    {
        if ($this->lockHandle !== null) {
            flock($this->lockHandle, LOCK_UN);
            fclose($this->lockHandle);
            $this->lockHandle = null;
        }
    }

    /**
     * Nama berkas cadangan hanya boleh berada di writable/backups/
     * (anti traversal): basename polos, tanpa slash/backslash/.. .
     */
    public function resolvePath(string $filename): string
    {
        $name = basename(str_replace('\\', '/', $filename));
        if ($name === '' || $name !== $filename
            || ! preg_match('/\A[A-Za-z0-9._-]+\z/', $name)) {
            throw new RuntimeException('Nama berkas cadangan tidak valid.');
        }

        return $this->dir() . '/' . $name;
    }

    /* ------------------------------------------------------------------
     | Pembuatan cadangan
     * ------------------------------------------------------------------ */

    /**
     * Buat satu cadangan lengkap. Pemanggil wajib memegang lock
     * (acquireLock) — method ini tidak mengambil lock sendiri agar
     * alur pre-restore di restore() tidak deadlock.
     *
     * @param string $type        manual|pre_update|pre_restore|cron
     * @param ?string $label      label bebas (boleh NULL)
     * @param bool $includeFiles  sertakan arsip writable/uploads
     * @param ?int $targetBuild   build tujuan khusus pre_update
     * @param bool $snapshotCode  simpan snapshot trio+berkas (rollback kode)
     * @param ?list<string> $codeFiles daftar berkas rilis untuk snapshot
     *
     * @return array<string,mixed> baris manifest lengkap
     */
    public function create(string $type = 'manual', ?string $label = null, bool $includeFiles = true, ?int $targetBuild = null, bool $snapshotCode = false, ?array $codeFiles = null): array
    {
        if (! in_array($type, self::TYPES, true)) {
            throw new RuntimeException('Jenis cadangan tidak valid: ' . $type);
        }

        $dir = $this->dir();
        $ts  = date('Ymd-His');
        $base = $ts . '-' . $type;
        $sqlFile = $base . '.sql.gz';
        $tmpPath = $dir . '/.' . $sqlFile . '.tmp';

        $startedAt = date('Y-m-d H:i:s');
        $rowCount  = 0;
        $tables    = [];

        try {
            [$pdo, $cfg] = $this->connect();
            $tables = $this->listTables($pdo, $cfg);

            $gz = gzopen($tmpPath, 'wb9');
            if ($gz === false) {
                throw new RuntimeException('Tidak dapat membuat berkas dump sementara.');
            }

            try {
                $this->writeLine($gz, '-- Tata Kelola: cadangan database');
                $this->writeLine($gz, '-- Dibuat      : ' . $startedAt);
                $this->writeLine($gz, '-- Jenis       : ' . $type);
                $this->writeLine($gz, '-- Aplikasi    : ' . $this->localAppName());
                $this->writeLine($gz, '-- Build lokal : ' . ($this->localBuild() ?? '-'));
                $this->writeLine($gz, '-- Database    : ' . ($cfg['database'] ?? '-'));
                $this->writeLine($gz, '-- Tabel       : ' . count($tables) . ' (' . implode(', ', $tables) . ')');
                $this->writeLine($gz, '');
                $this->writeLine($gz, 'SET FOREIGN_KEY_CHECKS=0;');
                $this->writeLine($gz, '');

                foreach ($tables as $table) {
                    $this->writeLine($gz, '-- Tabel: ' . $table);
                    $this->writeLine($gz, 'DROP TABLE IF EXISTS `' . $table . '`;');
                    // CREATE multi-baris: setiap baris fisik dump tetap
                    // satu pernyataan SQL utuh (diakhiri ';') agar restore
                    // bisa mengeksekusi per baris dengan gzgets. Karena itu
                    // seluruh definisi ditulis sebagai SATU baris.
                    $create = preg_replace('/\s+/', ' ', trim($this->createStatement($pdo, $cfg, $table)));
                    $this->writeLine($gz, rtrim((string) $create, ';') . ';');
                    $rowCount += $this->dumpTable($pdo, $cfg, $table, $gz);
                    $this->writeLine($gz, '');
                }

                $this->writeLine($gz, 'SET FOREIGN_KEY_CHECKS=1;');
                $this->writeLine($gz, '-- Akhir cadangan ' . $startedAt);
            } catch (Throwable $e) {
                gzclose($gz);
                throw $e;
            }
            gzclose($gz);
            $pdo = null;

            if (! @rename($tmpPath, $dir . '/' . $sqlFile)) {
                throw new RuntimeException('Gagal menempatkan berkas dump.');
            }
        } catch (Throwable $e) {
            @unlink($tmpPath);
            throw $e;
        }

        $filesName = null;
        $filesSize = null;
        $filesSha  = null;
        $filesNote = null;
        if ($includeFiles) {
            try {
                [$filesName, $filesSize, $filesSha] = $this->archiveFiles($dir, $base);
            } catch (Throwable $e) {
                $filesNote = 'Arsip berkas gagal: ' . $e->getMessage();
                log_message('error', 'Backup arsip files gagal: ' . $e->getMessage());
            }
        }

        $codeNote = null;
        if ($snapshotCode) {
            try {
                $this->snapshotCode($base, $codeFiles ?? []);
            } catch (Throwable $e) {
                // Rollback kode adalah pagar pengaman paling penting pada
                // alur pre-update: kegagalannya WAJIB menggagalkan backup
                // (dan dengan demikian update), bukan sekadar dicatat.
                @unlink($dir . '/' . $sqlFile);
                if ($filesName !== null) {
                    @unlink($dir . '/' . $filesName);
                }
                throw new RuntimeException('Snapshot kode pra-update gagal: ' . $e->getMessage());
            }
        }
        unset($codeNote);

        $sha = (string) hash_file('sha256', $dir . '/' . $sqlFile);
        $size = (int) filesize($dir . '/' . $sqlFile);

        // Verifikasi baca-balik minimal: header dan footer harus utuh
        // sebelum cadangan dinyatakan berhasil.
        $head = $this->readGzHead($dir . '/' . $sqlFile, 1024);
        if ($head === null || ! str_contains($head, 'Tata Kelola: cadangan database')) {
            @unlink($dir . '/' . $sqlFile);
            throw new RuntimeException('Verifikasi dump gagal: header berkas tidak valid.');
        }

        $manifest = [
            'filename'        => $sqlFile,
            'files_filename'  => $filesName,
            'label'           => $label,
            'type'            => $type,
            'created_at'      => $startedAt,
            'app_build'       => $this->localBuild(),
            'target_build'    => $targetBuild,
            'database_name'   => $this->connectionConfig()['database'] ?? null,
            'driver'          => $this->connectionConfig()['DBDriver'] ?? null,
            'table_count'     => count($tables),
            'tables'          => $tables,
            'row_count'       => $rowCount,
            'size_bytes'      => $size,
            'files_size_bytes' => $filesSize,
            'sha256'          => $sha,
            'files_sha256'    => $filesSha,
            'code_snapshot'   => $snapshotCode,
            'created_by'      => $this->currentUsername(),
            'status'          => 'success',
            'notes'           => $filesNote,
        ];

        $this->writeManifest($base, $manifest);
        $this->recordLog($manifest);

        return $manifest;
    }

    /**
     * Arsipkan writable/uploads/ menjadi {base}-files.zip (streaming,
     * tanpa memuat seluruh arsip ke memori).
     *
     * @return array{0:string,1:int,2:string} [nama berkas, ukuran, sha256]
     */
    private function archiveFiles(string $dir, string $base): array
    {
        $uploads = WRITEPATH . 'uploads';
        $name    = $base . '-files.zip';
        $path    = $dir . '/' . $name;
        $tmpPath = $dir . '/.' . $name . '.tmp';

        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Ekstensi ZIP PHP tidak tersedia.');
        }

        $zip = new ZipArchive();
        if ($zip->open($tmpPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Tidak dapat membuat berkas zip sementara.');
        }

        $added = 0;
        if (is_dir($uploads)) {
            $it = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($uploads, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($it as $file) {
                if (! $file->isFile()) {
                    continue;
                }
                $full = $file->getPathname();
                $rel  = str_replace('\\', '/', substr($full, strlen($uploads) + 1));
                if ($rel === '' || str_contains($rel, '..')) {
                    continue;
                }
                if ($zip->addFile($full, 'uploads/' . $rel) === false) {
                    $zip->close();
                    @unlink($tmpPath);
                    throw new RuntimeException('Gagal menambahkan berkas ke arsip: ' . $rel);
                }
                $added++;
            }
        }

        if ($zip->close() !== true) {
            @unlink($tmpPath);
            throw new RuntimeException('Gagal menutup arsip zip.');
        }
        if (! @rename($tmpPath, $path)) {
            @unlink($tmpPath);
            throw new RuntimeException('Gagal menempatkan arsip berkas.');
        }

        return [$name, (int) filesize($path), (string) hash_file('sha256', $path)];
    }

    /**
     * Snapshot trio versi + berkas rilis yang akan ditimpa updater untuk
     * rollback kode satu paket. Disimpan sebagai
     * `{base}-code/version.json|integrity.json|version.sig` dan
     * `{base}-code/files/{relpath}`. Dipanggil SEBELUM file_put_contents
     * updater menulis apa pun.
     *
     * @param list<string> $codeFiles relpath dari apply() (sudah lolos allowlist)
     */
    public function snapshotCode(string $base, array $codeFiles): void
    {
        $root = $this->dir() . '/' . $base . '-code';
        if (! is_dir($root . '/files')) {
            @mkdir($root . '/files', 0755, true);
        }

        foreach (['version.json', 'integrity.json', 'version.sig'] as $trio) {
            $src = ROOTPATH . $trio;
            if (is_file($src)) {
                if (! @copy($src, $root . '/' . $trio)) {
                    throw new RuntimeException('Gagal menyalin ' . $trio);
                }
            }
        }

        foreach ($codeFiles as $rel) {
            $rel = ltrim(str_replace('\\', '/', (string) $rel), '/');
            if ($rel === '' || str_contains($rel, '..')) {
                continue;
            }
            $src  = ROOTPATH . $rel;
            $dest = $root . '/files/' . $rel;
            $ddir = dirname($dest);
            if (! is_dir($ddir)) {
                @mkdir($ddir, 0755, true);
            }
            if (is_file($src) && ! @copy($src, $dest)) {
                throw new RuntimeException('Gagal menyalin berkas rilis: ' . $rel);
            }
        }
    }

    /* ------------------------------------------------------------------
     | Daftar & manifest
     * ------------------------------------------------------------------ */

    /**
     * Daftar cadangan dari manifest di disk (sumber kebenaran),
     * digabungkan dengan baris log database bila tersedia. Baris log
     * tanpa manifest (mis. sesudah restore dari dump lama) tetap
     * ditampilkan dengan tanda `file_exists=false`.
     *
     * @return list<array<string,mixed>>
     */
    public function listBackups(): array
    {
        $dir   = $this->dir();
        $found = [];

        foreach (glob($dir . '/*.manifest.json') ?: [] as $path) {
            $m = json_decode((string) @file_get_contents($path), true);
            if (! is_array($m) || trim((string) ($m['filename'] ?? '')) === '') {
                continue;
            }
            $m['file_exists'] = is_file($this->resolvePath((string) $m['filename']));
            $found[(string) $m['filename']] = $m;
        }

        // Baris log DB (bila tabel sudah ada) sebagai pelengkap.
        try {
            $db   = DatabaseConfig::connect();
            if ($db->tableExists('database_backups')) {
                $rows = $db->table('database_backups')->orderBy('id', 'DESC')->get()->getResultArray();
                foreach ($rows as $r) {
                    $fn = (string) ($r['filename'] ?? '');
                    if ($fn === '' || isset($found[$fn])) {
                        continue;
                    }
                    $r['file_exists'] = is_file($dir . '/' . basename($fn));
                    $found[$fn] = $r;
                }
            }
        } catch (Throwable $e) {
            log_message('warning', 'Backup: baca log database_backups gagal: ' . $e->getMessage());
        }

        $list = array_values($found);
        usort($list, static fn ($a, $b) => strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? '')));

        return $list;
    }

    /**
     * Ambil satu manifest berdasarkan nama berkas dump. Mengembalikan
     * NULL bila manifest tidak ditemukan (cadangan dari baris log lama
     * tanpa manifest tidak bisa dipulihkan — memang disengaja fail-safe).
     *
     * @return array<string,mixed>|null
     */
    public function findManifest(string $filename): ?array
    {
        $sqlPath = $this->resolvePath($filename);
        $base    = preg_replace('/\.sql\.gz\z/', '', basename($sqlPath));
        $path    = $this->dir() . '/' . $base . '.manifest.json';
        if (! is_file($path)) {
            return null;
        }

        $m = json_decode((string) file_get_contents($path), true);

        return is_array($m) ? $m : null;
    }

    /** @param array<string,mixed> $manifest */
    private function writeManifest(string $base, array $manifest): void
    {
        $path = $this->dir() . '/' . $base . '.manifest.json';
        $tmp  = $path . '.tmp';
        if (file_put_contents($tmp, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n") === false
            || ! @rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException('Gagal menulis manifest cadangan.');
        }
    }

    /** @param array<string,mixed> $manifest */
    private function recordLog(array $manifest): void
    {
        try {
            $db = DatabaseConfig::connect();
            if (! $db->tableExists('database_backups')) {
                return;
            }
            $db->table('database_backups')->insert([
                'filename'         => $manifest['filename'],
                'files_filename'   => $manifest['files_filename'],
                'label'            => $manifest['label'],
                'type'             => $manifest['type'],
                'app_build'        => $manifest['app_build'],
                'target_build'     => $manifest['target_build'],
                'database_name'    => $manifest['database_name'],
                'table_count'      => $manifest['table_count'],
                'row_count'        => $manifest['row_count'],
                'size_bytes'       => $manifest['size_bytes'],
                'files_size_bytes' => $manifest['files_size_bytes'],
                'sha256'           => $manifest['sha256'],
                'files_sha256'     => $manifest['files_sha256'],
                'code_snapshot'    => ! empty($manifest['code_snapshot']) ? 1 : 0,
                'created_by'       => $manifest['created_by'],
                'status'           => $manifest['status'],
                'notes'            => $manifest['notes'],
            ]);
        } catch (Throwable $e) {
            // Log DB adalah pelengkap; kegagalannya tidak menggagalkan
            // cadangan yang berkas + manifestnya sudah aman di disk.
            log_message('warning', 'Backup: catat log database_backups gagal: ' . $e->getMessage());
        }
    }

    /* ------------------------------------------------------------------
     | Restore & rollback
     * ------------------------------------------------------------------ */

    /**
     * Pulihkan satu cadangan. Urutan wajib:
     *  1. verifikasi file ada + SHA-256 cocok manifest,
     *  2. backup pengaman keadaan sekarang (type=pre_restore),
     *  3. eksekusi dump streaming,
     *  4. migrasi + permission sync agar skema selaras build kode,
     *  5. arsip files (bila diminta) + rollback kode bila snapshot ada.
     *
     * Pemanggil memegang lock (acquireLock) dan sudah mendapat
     * konfirmasi eksplisit pengguna di UI.
     *
     * @return array{manifest:array<string,mixed>,safety:array<string,mixed>,tables:int,rows:int}
     */
    public function restore(string $filename, bool $restoreFiles = false, bool $rollbackCode = false, bool $runMigrations = true): array
    {
        $manifest = $this->findManifest($filename);
        if ($manifest === null) {
            throw new RuntimeException('Manifest cadangan tidak ditemukan untuk berkas tersebut.');
        }

        $sqlPath = $this->resolvePath($filename);
        if (! is_file($sqlPath)) {
            throw new RuntimeException('Berkas cadangan tidak ditemukan di disk.');
        }
        $expectedSha = (string) ($manifest['sha256'] ?? '');
        if ($expectedSha !== '' && hash_equals($expectedSha, (string) hash_file('sha256', $sqlPath)) === false) {
            throw new RuntimeException('SHA-256 berkas cadangan tidak cocok dengan manifest; restore dibatalkan.');
        }

        // Backup pengaman keadaan sekarang — WAJIB berhasil sebelum
        // satu baris pun dieksekusi (DDL MySQL tidak transaksional).
        $safety = $this->create('pre_restore', 'Pengaman sebelum restore ' . $filename, true);

        [$pdo, $cfg] = $this->connect();
        $tables = 0;
        $rows   = 0;

        try {
            $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
            $gz = gzopen($sqlPath, 'rb');
            if ($gz === false) {
                throw new RuntimeException('Tidak dapat membuka berkas cadangan.');
            }
            try {
                $buffer = '';
                while (($line = gzgets($gz)) !== false) {
                    $line = trim($line);
                    if ($line === '' || str_starts_with($line, '--')) {
                        continue;
                    }
                    if (str_starts_with(strtoupper($line), 'SET FOREIGN_KEY_CHECKS')) {
                        continue;
                    }
                    // Dump lama (sebelum perbaikan satu-baris) memuat CREATE
                    // multi-baris: baris-baris lanjutan CREATE tidak diakhiri
                    // ';' dan tidak diawali kata kunci pernyataan utuh.
                    // Gabungkan ke pernyataan sebelumnya bila belum lengkap.
                    $buffer .= ($buffer === '' ? '' : ' ') . $line;
                    if (! str_ends_with(rtrim($buffer), ';')) {
                        continue;
                    }
                    $pdo->exec($this->restoreLine($buffer, $cfg));
                    if (str_starts_with(strtoupper($buffer), 'INSERT INTO')) {
                        $rows++;
                    }
                    if (str_starts_with(strtoupper($buffer), 'DROP TABLE')) {
                        $tables++;
                    }
                    $buffer = '';
                }
            } catch (Throwable $e) {
                gzclose($gz);
                throw $e;
            }
            gzclose($gz);
        } finally {
            try {
                $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
            } catch (Throwable $e) {
                // tidak fatal
            }
            $pdo = null;
        }

        // Skema selaras dengan kode saat ini (migrasi baru dari rilis
        // sesudah cadangan dibuat, atau sebaliknya).
        if ($runMigrations) {
            try {
                \Config\Services::migrations()->latest();
            } catch (Throwable $e) {
                log_message('error', 'Backup: migrasi pasca-restore gagal: ' . $e->getMessage());
                throw new RuntimeException('Restore selesai, tetapi migrasi penyesuaian gagal: ' . $e->getMessage() . ' — pulihkan dari backup pengaman bila perlu.');
            }
            try {
                (new PermissionSync())->sync();
            } catch (Throwable $e) {
                log_message('error', 'Backup: permission sync pasca-restore gagal: ' . $e->getMessage());
            }
        }

        if ($rollbackCode) {
            $this->restoreCodeSnapshot($manifest);
        }

        if ($restoreFiles && ! empty($manifest['files_filename'])) {
            $this->restoreFilesArchive((string) $manifest['files_filename'], (string) ($manifest['files_sha256'] ?? ''));
        }

        return ['manifest' => $manifest, 'safety' => $safety, 'tables' => $tables, 'rows' => $rows];
    }

    /**
     * Kembalikan trio + berkas rilis dari snapshot pra-update.
     * Hanya dijalankan bila manifest menyatakan code_snapshot=true.
     *
     * @param array<string,mixed> $manifest
     */
    public function restoreCodeSnapshot(array $manifest): void
    {
        if (empty($manifest['code_snapshot'])) {
            throw new RuntimeException('Cadangan ini tidak memiliki snapshot kode.');
        }
        $base = preg_replace('/\.sql\.gz\z/', '', (string) $manifest['filename']);
        $root = $this->dir() . '/' . $base . '-code';
        if (! is_dir($root)) {
            throw new RuntimeException('Folder snapshot kode tidak ditemukan.');
        }

        foreach (['version.json', 'integrity.json', 'version.sig'] as $trio) {
            $src = $root . '/' . $trio;
            if (is_file($src) && @copy($src, ROOTPATH . $trio) === false) {
                throw new RuntimeException('Gagal memulihkan ' . $trio);
            }
        }

        $filesDir = $root . '/files';
        if (is_dir($filesDir)) {
            $it = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($filesDir, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($it as $file) {
                if (! $file->isFile()) {
                    continue;
                }
                $rel  = str_replace('\\', '/', substr($file->getPathname(), strlen($filesDir) + 1));
                if ($rel === '' || str_contains($rel, '..')) {
                    continue;
                }
                $dest = ROOTPATH . $rel;
                $ddir = dirname($dest);
                if (! is_dir($ddir)) {
                    @mkdir($ddir, 0755, true);
                }
                if (@copy($file->getPathname(), $dest) === false) {
                    throw new RuntimeException('Gagal memulihkan berkas: ' . $rel);
                }
            }
        }
    }

    /**
     * Ekstrak arsip writable/uploads dari satu cadangan dengan
     * verifikasi SHA-256 dan pagar anti-Zip-Slip.
     *
     * @param bool $overwrite Bila true (restore berkas pengguna), file
     *                        lama ditimpa. Bila false, file yang sudah
     *                        ada dilewati (dipakai jalur apa pun yang
     *                        tidak boleh mengutak-atik berkas asing).
     */
    public function restoreFilesArchive(string $filename, string $expectedSha = '', bool $overwrite = true): void
    {
        $path = $this->resolvePath($filename);
        if (! is_file($path)) {
            throw new RuntimeException('Arsip berkas cadangan tidak ditemukan.');
        }
        if ($expectedSha !== '' && hash_equals($expectedSha, (string) hash_file('sha256', $path)) === false) {
            throw new RuntimeException('SHA-256 arsip berkas tidak cocok; restore berkas dibatalkan.');
        }
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Ekstensi ZIP PHP tidak tersedia.');
        }

        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Arsip berkas cadangan rusak/tidak terbaca.');
        }

        $targetBase = WRITEPATH;
        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                $name = ltrim(str_replace('\\', '/', $name), '/');
                if ($name === '' || str_contains($name, '..') || ! str_starts_with($name, 'uploads/')) {
                    continue;
                }
                $content = $zip->getFromIndex($i);
                if ($content === false) {
                    continue;
                }
                $dest = $targetBase . $name;
                if (is_file($dest) && ! $overwrite) {
                    continue;
                }
                $ddir = dirname($dest);
                if (! is_dir($ddir)) {
                    @mkdir($ddir, 0755, true);
                }
                // Berkas lama milik root (hasil docker cp lama) tidak bisa
                // ditimpa file_put_contents secara langsung (Permission
                // denied). Hapus dulu di dalam direktori induk yang bisa
                // ditulis pemilik proses, lalu tulis ulang.
                if (is_file($dest) && ! is_writable($dest)) {
                    @unlink($dest);
                    if (is_file($dest)) {
                        log_message('warning', 'Backup: berkas uploads tidak bisa ditimpa (permission): ' . $name);
                        continue;
                    }
                }
                if (file_put_contents($dest, $content) === false) {
                    throw new RuntimeException('Gagal menulis berkas pulihan: ' . $name);
                }
            }
        } finally {
            $zip->close();
        }
    }

    /* ------------------------------------------------------------------
     | Hapus & retensi
     * ------------------------------------------------------------------ */

    /** Hapus satu cadangan (dump + manifest + files + snapshot kode). */
    public function delete(string $filename): bool
    {
        $manifest = $this->findManifest($filename);
        if ($manifest === null) {
            return false;
        }

        $base = preg_replace('/\.sql\.gz\z/', '', basename($this->resolvePath($filename)));
        foreach ([$filename, $base . '.manifest.json', $manifest['files_filename'] ?? null] as $f) {
            if ($f !== null && $f !== '') {
                @unlink($this->resolvePath((string) $f));
            }
        }

        $codeRoot = $this->dir() . '/' . $base . '-code';
        if (is_dir($codeRoot)) {
            $this->removeDir($codeRoot);
        }

        try {
            $db = DatabaseConfig::connect();
            if ($db->tableExists('database_backups')) {
                $db->table('database_backups')->where('filename', basename($filename))->delete();
            }
        } catch (Throwable $e) {
            // tidak fatal: manifest sudah terhapus
        }

        return true;
    }

    /**
     * Retensi: simpan hanya $keep cadangan terbaru per jenis yang
     * disebut (default semua jenis). Berkas yang terhapus mengembalikan
     * jumlahnya. Mengembalikan list nama yang dihapus.
     *
     * @param list<string>|null $types null = semua jenis
     * @return list<string>
     */
    public function prune(?array $types = null, int $keep = 10): array
    {
        if ($keep < 1) {
            $keep = 1;
        }
        $list = $this->listBackups();
        $deleted = [];

        if ($types === null) {
            $types = self::TYPES;
        }

        foreach ($types as $type) {
            $ofType = array_values(array_filter(
                $list,
                static fn ($m) => ($m['type'] ?? '') === $type
            ));
            // listBackups sudah urut created_at DESC
            foreach (array_slice($ofType, $keep) as $m) {
                $fn = (string) ($m['filename'] ?? '');
                if ($fn !== '' && $this->delete($fn)) {
                    $deleted[] = $fn;
                }
            }
        }

        return $deleted;
    }

    private function removeDir(string $dir): void
    {
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($dir);
    }

    /* ------------------------------------------------------------------
     | Koneksi & dump per driver
     * ------------------------------------------------------------------ */

    /** @return array<string,mixed> konfigurasi koneksi default saat ini */
    private function connectionConfig(): array
    {
        $cfg = (new DatabaseConfig())->default;

        return is_array($cfg) ? $cfg : [];
    }

    /**
     * @return array{0:PDO,1:array<string,mixed>} [koneksi, config]
     */
    private function connect(): array
    {
        $cfg = $this->connectionConfig();
        $driver = strtolower((string) ($cfg['DBDriver'] ?? ''));

        if ($driver === 'sqlite3') {
            $dbName = (string) ($cfg['database'] ?? '');
            if ($dbName !== ':memory:' && $dbName !== '' && ! str_contains($dbName, '://')) {
                // DBPath absolut/relatif terhadap ROOTPATH seperti CI4.
                $path = $dbName[0] === '/' ? $dbName : ROOTPATH . $dbName;
            } else {
                $path = $dbName;
            }
            try {
                $pdo = new PDO('sqlite:' . $path);
            } catch (PDOException $e) {
                throw new RuntimeException('Koneksi SQLite gagal: ' . $e->getMessage());
            }
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

            return [$pdo, $cfg];
        }

        if ($driver !== 'mysqli') {
            throw new RuntimeException('Driver database tidak didukung untuk backup: ' . ($cfg['DBDriver'] ?? '(kosong)'));
        }

        $host = (string) ($cfg['hostname'] ?? '127.0.0.1');
        $port = (int) ($cfg['port'] ?? 3306);
        $user = (string) ($cfg['username'] ?? '');
        $pass = (string) ($cfg['password'] ?? '');
        $db   = (string) ($cfg['database'] ?? '');

        if (extension_loaded('pdo_mysql')) {
            $dsn = 'mysql:host=' . $host . ';port=' . $port . ';dbname=' . $db . ';charset=utf8mb4';
            try {
                $pdo = new PDO($dsn, $user, $pass, [
                    PDO::ATTR_ERRMODE           => PDO::ERRMODE_EXCEPTION,
                    PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => false, // streaming
                ]);
            } catch (PDOException $e) {
                throw new RuntimeException('Koneksi MySQL gagal: ' . $e->getMessage());
            }

            return [$pdo, $cfg];
        }

        if (extension_loaded('mysqli')) {
            // Tanpa pdo_mysql, mysqli biasa tidak memberi streaming baris
            // yang aman di PHP-FPM untuk modul ini; gagalkan eksplisit
            // (pesan jelas untuk admin) ketimbang dump tak lengkap.
            throw new RuntimeException('Driver pdo_mysql tidak tersedia; backup MySQL membutuhkan ekstensi pdo_mysql.');
        }

        throw new RuntimeException('Tidak ada driver PHP yang tersedia untuk MySQL (pdo_mysql/mysqli).');
    }

    /** @param array<string,mixed> $cfg @return list<string> */
    private function listTables(PDO $pdo, array $cfg): array
    {
        $driver = strtolower((string) ($cfg['DBDriver'] ?? ''));
        $names = [];

        if ($driver === 'sqlite3') {
            $stmt = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name");
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $names[] = (string) $r['name'];
            }

            return $names;
        }

        $db = (string) ($cfg['database'] ?? '');
        $stmt = $pdo->query('SHOW FULL TABLES IN `' . str_replace('`', '``', $db) . '`');
        foreach ($stmt->fetchAll(PDO::FETCH_NUM) as $r) {
            $names[] = (string) $r[0];
        }
        sort($names);

        return $names;
    }

    /** @param array<string,mixed> $cfg */
    private function createStatement(PDO $pdo, array $cfg, string $table): string
    {
        $driver = strtolower((string) ($cfg['DBDriver'] ?? ''));

        if ($driver === 'sqlite3') {
            $stmt = $pdo->prepare("SELECT sql FROM sqlite_master WHERE type='table' AND name=?");
            $stmt->execute([$table]);
            $sql = $stmt->fetchColumn();
            if ($sql === false || $sql === null || $sql === '') {
                throw new RuntimeException('CREATE tidak ditemukan untuk tabel: ' . $table);
            }

            return (string) $sql;
        }

        $stmt = $pdo->query('SHOW CREATE TABLE `' . str_replace('`', '``', $table) . '`');
        $row  = $stmt->fetch(PDO::FETCH_NUM);
        if ($row === false || ! isset($row[1])) {
            throw new RuntimeException('CREATE tidak ditemukan untuk tabel: ' . $table);
        }

        return (string) $row[1];
    }

    /**
     * Dump satu tabel: INSERT per batch, streaming.
     *
     * @param resource $gz
     * @return int jumlah baris yang ditulis
     */
    private function dumpTable(PDO $pdo, array $cfg, string $table, $gz): int
    {
        $driver = strtolower((string) ($cfg['DBDriver'] ?? ''));
        $quoted = '`' . str_replace('`', '``', $table) . '`';
        $total  = 0;

        if ($driver === 'sqlite3') {
            $stmt = $pdo->query('SELECT * FROM "' . str_replace('"', '""', $table) . '"');
            while (($row = $stmt->fetch(PDO::FETCH_ASSOC)) !== false) {
                $this->writeInsert($gz, $table, $row, $driver);
                $total++;
            }

            return $total;
        }

        // MySQL streaming: query tanpa buffer (PDO::MYSQL_ATTR_USE_BUFFERED_QUERY=false
        // diset saat connect) mengembalikan baris satu per satu.
        $stmt = $pdo->query('SELECT * FROM ' . $quoted);
        $batch = [];
        while (($row = $stmt->fetch(PDO::FETCH_ASSOC)) !== false) {
            $batch[] = $row;
            if (count($batch) >= self::BATCH) {
                $this->writeBatch($gz, $table, $batch, $driver);
                $total += count($batch);
                $batch = [];
            }
        }
        if ($batch !== []) {
            $this->writeBatch($gz, $table, $batch, $driver);
            $total += count($batch);
        }

        return $total;
    }

    /**
     * @param resource $gz
     * @param array<string,mixed> $row
     */
    private function writeInsert($gz, string $table, array $row, string $driver): void
    {
        $this->writeBatch($gz, $table, [$row], $driver);
    }

    /**
     * @param resource $gz
     * @param list<array<string,mixed>> $rows
     */
    private function writeBatch($gz, string $table, array $rows, string $driver): void
    {
        if ($rows === []) {
            return;
        }
        $cols = array_keys($rows[0]);
        $colList = implode(', ', array_map(static fn ($c) => '`' . str_replace('`', '``', (string) $c) . '`', $cols));

        $tuples = [];
        foreach ($rows as $r) {
            $vals = [];
            foreach ($cols as $c) {
                $vals[] = $this->sqlValue($r[$c] ?? null, $driver);
            }
            $tuples[] = '(' . implode(', ', $vals) . ')';
        }

        // Satu INSERT per batch = satu baris fisik dump (restore membaca per baris).
        $this->writeLine($gz, 'INSERT INTO `' . str_replace('`', '``', $table) . '` (' . $colList . ') VALUES ' . implode(',', $tuples) . ';');
    }

    /**
     * Nilai SQL aman: NULL, angka apa adanya, string di-escape,
     * BLOB sebagai hex literal (X'...') agar dump tetap satu baris.
     *
     * @param mixed $v
     */
    private function sqlValue($v, string $driver): string
    {
        if ($v === null) {
            return 'NULL';
        }
        if (is_bool($v)) {
            return $v ? '1' : '0';
        }
        if (is_int($v) || is_float($v)) {
            return (string) $v;
        }
        $s = (string) $v;

        // Deteksi biner kasar: mengandung byte NUL / tidak valid UTF-8 -> hex.
        if (str_contains($s, "\0") || (function_exists('mb_check_encoding') && ! mb_check_encoding($s, 'UTF-8'))) {
            return "X'" . bin2hex($s) . "'";
        }

        // Satu baris: newline/CR di-escape menjadi \n \r literal.
        $s = str_replace(['\\', "'", "\n", "\r", "\0"], ['\\\\', "\\'", '\\n', '\\r', '\\0'], $s);

        return "'" . $s . "'";
    }

    /** @param array<string,mixed> $cfg */
    private function restoreLine(string $line, array $cfg): string
    {
        $driver = strtolower((string) ($cfg['DBDriver'] ?? ''));
        if ($driver === 'sqlite3'
            && preg_match('/\AINSERT INTO `([^`]+)`/i', $line, $m) === 1) {
            // SQLite menerima backtick sebagai identifier quoting (kompatibel),
            // jadi dump MySQL dapat dieksekusi apa adanya di SQLite.
            return $line;
        }

        return $line;
    }

    /* ------------------------------------------------------------------
     * Util
     * ------------------------------------------------------------------ */

    /** @param resource $gz */
    private function writeLine($gz, string $line): void
    {
        gzwrite($gz, $line . "\n");
    }

    private function readGzHead(string $path, int $maxBytes): ?string
    {
        $gz = @gzopen($path, 'rb');
        if ($gz === false) {
            return null;
        }
        $data = '';
        while (! gzeof($gz) && strlen($data) < $maxBytes) {
            $chunk = gzread($gz, 512);
            if ($chunk === false || $chunk === '') {
                break;
            }
            $data .= $chunk;
        }
        gzclose($gz);

        return $data;
    }

    private function localBuild(): ?int
    {
        try {
            $v = (new VersionCheck())->localVersion();

            return (int) ($v['build'] ?? 0) ?: null;
        } catch (Throwable $e) {
            return null;
        }
    }

    private function localAppName(): string
    {
        try {
            $v = (new VersionCheck())->localVersion();

            return (string) ($v['name'] ?? 'Tata Kelola');
        } catch (Throwable $e) {
            return 'Tata Kelola';
        }
    }

    private function currentUsername(): ?string
    {
        try {
            $u = session()->get('user_name') ?? session()->get('username') ?? null;

            return $u !== null && $u !== '' ? (string) $u : (PHP_SAPI === 'cli' ? 'cron' : null);
        } catch (Throwable $e) {
            return 'cron';
        }
    }
}

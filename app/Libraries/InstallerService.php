<?php

namespace App\Libraries;

use App\Filters\InstallGateFilter;
use Config\Database as DatabaseConfig;
use Config\Migrations as MigrationsConfig;
use Config\Services;
use Throwable;

/**
 * Mesin instalasi pertama (deploy bersih tanpa .env).
 *
 * Alur: cek required -> tes koneksi DB -> tulis .env atomik -> redirect
 * (request baru membaca .env) -> migrasi + seed -> installed.lock.
 *
 * Semua kegagalan dilempar sebagai RuntimeException dengan pesan Bahasa
 * Indonesia yang aman ditampilkan ke pengguna wizard.
 */
class InstallerService
{
    public const TOKEN_FILE='install.token';

    /**
     * Pemeriksaan sistem minimum sebelum wizard formulir dibuka.
     *
     * @return list<array{key:string,label:string,ok:bool,detail:string,hint:string}>
     */
    public function requirements(): array
    {
        $checks   = [];
        $add      = static function (string $key, string $label, bool $ok, string $detail, string $hint = '') use (&$checks): void {
            $checks[] = ['key' => $key, 'label' => $label, 'ok' => $ok, 'detail' => $detail, 'hint' => $hint];
        };

        $add(
            'php',
            'Versi PHP',
            version_compare(PHP_VERSION, '8.2', '>='),
            'PHP ' . PHP_VERSION . ' (minimum 8.2)',
            'Pasang PHP 8.2 atau lebih baru.'
        );

        foreach (['mysqli', 'mbstring', 'intl', 'gd', 'zip', 'xml', 'openssl', 'curl'] as $ext) {
            $add(
                'ext_' . $ext,
                'Ekstensi ' . $ext,
                extension_loaded($ext),
                extension_loaded($ext) ? 'tersedia' : 'tidak ditemukan',
                'Aktifkan ekstensi ' . $ext . ' di php.ini.'
            );
        }

        $writableDirs = [
            'writable'         => WRITEPATH,
            'writable/cache'   => WRITEPATH . 'cache',
            'writable/logs'    => WRITEPATH . 'logs',
            'writable/session' => WRITEPATH . 'session',
            'writable/uploads' => WRITEPATH . 'uploads',
        ];
        foreach ($writableDirs as $label => $dir) {
            $exists  = is_dir($dir);
            $writable = $exists && is_writable($dir);
            $add(
                'dir_' . str_replace('/', '_', $label),
                'Folder ' . $label . ' bisa ditulis',
                $writable,
                $exists ? ($writable ? 'bisa ditulis web server' : 'tidak bisa ditulis web server') : 'folder tidak ditemukan',
                'Jalankan: chmod 775 ' . $label . ' dan pastikan pemiliknya user web server (www-data).'
            );
        }

        $rootWritable = is_writable(ROOTPATH);
        $add(
            'root_env',
            'Folder utama bisa ditulis (untuk .env)',
            $rootWritable,
            $rootWritable ? 'bisa ditulis web server' : 'tidak bisa ditulis web server',
            'Beri izin tulis user web server pada folder utama proyek.'
        );

        $vendorOk = is_file(ROOTPATH . 'vendor/autoload.php');
        $add(
            'vendor',
            'Dependensi composer terpasang',
            $vendorOk,
            $vendorOk ? 'vendor/autoload.php ditemukan' : 'vendor/autoload.php tidak ditemukan',
            'Jalankan: composer install'
        );

        $add(
            'env_absent',
            'Belum terpasang',
            ! InstallGateFilter::isInstalled(),
            InstallGateFilter::isInstalled() ? 'sudah terpasang' : 'belum ada penanda instalasi'
        );

        return $checks;
    }

    /** @param list<array{ok?:bool}> $checks */
    public function allRequirementsOk(array $checks): bool
    {
        foreach ($checks as $c) {
            if (! ($c['ok'] ?? false)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Uji koneksi database (dan buat database bila diminta).
     * Mengembalikan pesan sukses; RuntimeException bila gagal.
     *
     * @param array{host:string,port:int,database:string,username:string,password:string,create_db:bool,prefix?:string} $cfg
     */
    public function testConnection(array $cfg): string
    {
        $host     = trim((string) $cfg['host']);
        $port     = (int) ($cfg['port'] ?? 3306);
        $database = trim((string) $cfg['database']);
        $username = trim((string) $cfg['username']);
        $password = (string) ($cfg['password'] ?? '');
        $createDb = ! empty($cfg['create_db']);

        if ($host === '' || $database === '' || $username === '') {
            throw new \RuntimeException('Hostname, nama database, dan username wajib diisi.');
        }
        if (! preg_match('/^[A-Za-z0-9_]+$/', $database)) {
            throw new \RuntimeException('Nama database hanya boleh berisi huruf, angka, dan underscore.');
        }

        $mysqli = @new \mysqli($host, $username, $password, null, $port);
        if ($mysqli->connect_errno) {
            throw new \RuntimeException('Gagal terhubung ke server database: ' . $mysqli->connect_error);
        }

        $exists = $mysqli->query("SHOW DATABASES LIKE '" . $mysqli->real_escape_string($database) . "'")->num_rows > 0;
        if (! $exists) {
            if (! $createDb) {
                $mysqli->close();

                throw new \RuntimeException('Database "' . $database . '" belum ada. Centang pilihan buat database, atau buat manual terlebih dahulu.');
            }
            $sql = 'CREATE DATABASE `' . str_replace('`', '``', $database) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
            if (! $mysqli->query($sql)) {
                $error = $mysqli->error;
                $mysqli->close();

                throw new \RuntimeException('Gagal membuat database: ' . $error);
            }
        }

        if (! $mysqli->select_db($database)) {
            $error = $mysqli->error;
            $mysqli->close();

            throw new \RuntimeException('Tidak bisa membuka database terpilih: ' . $error);
        }

        $version = $mysqli->server_info;
        $mysqli->close();

        return 'Terhubung ke ' . $host . ':' . $port . ' / ' . $database . ' (server ' . $version . ')';
    }

    /**
     * Susun dan tulis file .env secara atomik (.env.tmp -> rename), 0600.
     *
     * @param array{db_host:string,db_port:int,db_database:string,db_username:string,db_password:string,db_prefix:string,base_url:string,environment:string,form_city:string,form_paper:string} $data
     * @return string path .env absolut
     */
    public function writeEnv(array $data): string
    {
        $envPath = ROOTPATH . '.env';
        $tmpPath = ROOTPATH . '.env.tmp';

        $lines = [
            '# Dibuat otomatis oleh wizard instalasi Tata Kelola. Jangan dibagikan.',
            'CI_ENVIRONMENT = ' . $this->envValue((string) $data['environment']),
            '',
            'app.baseURL = ' . $this->envValue(rtrim((string) $data['base_url'], '/') . '/'),
            'app.forceGlobalSecureRequests = false',
            '',
            'database.default.hostname = ' . $this->envValue((string) $data['db_host']),
            'database.default.database = ' . $this->envValue((string) $data['db_database']),
            'database.default.username = ' . $this->envValue((string) $data['db_username']),
            'database.default.password = ' . $this->envValue((string) $data['db_password']),
            'database.default.DBDriver = MySQLi',
            'database.default.DBPrefix = ' . $this->envValue((string) $data['db_prefix']),
            'database.default.port = ' . (int) $data['db_port'],
            '',
            'encryption.key = hex2bin:' . bin2hex(random_bytes(32)),
            '',
            'leave.formCity = ' . $this->envValue((string) $data['form_city']),
            'leave.formPaper = ' . $this->envValue((string) $data['form_paper']),
            '',
            '# Push FCM (Firebase Cloud Messaging) — opsional. Isi dari Firebase Console',
            '# proyek yang sama, lalu letakkan file JSON service account di writable/.',
            '# Tanpa ini inbox internal tetap berjalan; push aktif setelah lengkap.',
            '# fcm.project_id =',
            '# fcm.api_key =',
            '# fcm.auth_domain =',
            '# fcm.storage_bucket =',
            '# fcm.messaging_sender_id =',
            '# fcm.web_app_id =',
            '# fcm.vapid_public_key =',
            '# fcm.service_account_file = writable/firebase-service-account.json',
            '',
        ];

        $content = implode("\n", $lines);
        if (file_put_contents($tmpPath, $content, LOCK_EX) === false) {
            throw new \RuntimeException('Gagal menulis file sementara .env. Periksa izin tulis folder utama.');
        }
        @chmod($tmpPath, 0600);
        if (! rename($tmpPath, $envPath)) {
            @unlink($tmpPath);

            throw new \RuntimeException('Gagal menyimpan file .env. Periksa izin tulis folder utama.');
        }
        @chmod($envPath, 0600);

        return $envPath;
    }

    private function envValue(string $value): string
    {
        $value = str_replace(["\r", "\n"], '', $value);
        if (preg_match('/[\s#\'"]/', $value) === 1) {
            return "'" . str_replace("'", "\\'", $value) . "'";
        }

        return $value;
    }

    /** Token satu kali pakai selama proses instalasi (finish). */
    public function createToken(array $payload): string
    {
        $token = bin2hex(random_bytes(24));
        $data  = $payload + ['token' => $token, 'created_at' => date('Y-m-d H:i:s')];
        if (file_put_contents(WRITEPATH . self::TOKEN_FILE, json_encode($data), LOCK_EX) === false) {
            throw new \RuntimeException('Gagal menyimpan sesi instalasi. Periksa izin folder writable.');
        }
        @chmod(WRITEPATH . self::TOKEN_FILE, 0600);

        return $token;
    }

    /** @return array<string,mixed>|null */
    public function readToken(): ?array
    {
        $path = WRITEPATH . self::TOKEN_FILE;
        if (! is_file($path)) {
            return null;
        }
        $json = json_decode((string) file_get_contents($path), true);

        return is_array($json) ? $json : null;
    }

    public function discardToken(): void
    {
        @unlink(WRITEPATH . self::TOKEN_FILE);
    }

    public function markInstalled(): void
    {
        $content = 'Terpasang pada ' . date('Y-m-d H:i:s') . ' oleh wizard instalasi.' . "\n";
        if (file_put_contents(WRITEPATH . 'installed.lock', $content, LOCK_EX) === false) {
            throw new \RuntimeException('Gagal menulis penanda instalasi (installed.lock).');
        }
    }

    /**
     * Jalankan migrasi + seed berdasarkan payload token. Idempotent:
     * aman dipanggil ulang bila proses sebelumnya gagal di tengah.
     *
     * @param array<string,mixed> $payload
     * @return array{migrated:int,seeded:list<string>}
     */
    public function runMigrationsAndSeed(array $payload): array
    {
        // Refresh koneksi agar konfigurasi .env yang baru tertulis terbaca.
        $config = new DatabaseConfig();
        $db     = DatabaseConfig::connect('default', false);
        $runner = Services::migrations(new MigrationsConfig(), $db, false);
        $runner->setGroup('default');
        $runner->latest();
        $history  = $runner->getHistory('default');
        $migrated = 0;
        foreach ($history as $row) {
            $batch = is_array($row) ? ($row['batch'] ?? 0) : ($row->batch ?? 0);
            $migrated = max($migrated, (int) $batch);
        }

        $seeder = new \App\Database\Seeds\InstallSeeder($config, $db, $payload);
        $seeder->setSilent(true);
        $seeder->run();
        $seeded = ['InstallSeeder'];

        if (! empty($payload['seed_organization'])) {
            $org = new \App\Database\Seeds\OrganisasiSeeder($config, $db);
            $org->setSilent(true);
            $org->run();
            $seeded[] = 'OrganisasiSeeder';
        }

        // Samakan DB permission saat ini (roles bisa jadi baru dari migrasi).
        (new PermissionSync())->sync();
        $seeded[] = 'PermissionSync';

        return ['migrated' => $migrated, 'seeded' => $seeded];
    }
}

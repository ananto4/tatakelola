<?php

namespace App\Controllers;

use App\Filters\InstallGateFilter;
use App\Libraries\InstallerService;
use CodeIgniter\Controller;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

/**
 * Wizard instalasi pertama (deploy bersih tanpa .env).
 *
 * Urutan: /install (cek required) -> /install/form -> POST /install/run
 * (.env terbentuk, token dibuat) -> /install/finish (migrasi+seed, GET)
 * -> /install/selesai. Gate filter menutup semua route ini setelah
 * installed.lock ada. Tidak ada auth: wizard hanya hidup sebelum
 * aplikasi terpasang.
 */
class InstallController extends Controller
{
    private InstallerService $svc;

    public function __construct()
    {
        $this->svc = new InstallerService();
    }

    public function index(): string|ResponseInterface
    {
        if (InstallGateFilter::isInstalled()) {
            return redirect()->to(site_url('login'));
        }

        $checks = $this->svc->requirements();

        return view('install/requirements', [
            'title' => 'Instalasi Tata Kelola — Pemeriksaan Sistem',
            'checks' => $checks,
            'allOk' => $this->svc->allRequirementsOk($checks),
        ]);
    }

    public function form(): string|ResponseInterface
    {
        if (InstallGateFilter::isInstalled()) {
            return redirect()->to(site_url('login'));
        }

        $checks = $this->svc->requirements();
        if (! $this->svc->allRequirementsOk($checks)) {
            return redirect()->to(site_url('install'))
                ->with('error', 'Penuhi dulu semua pemeriksaan sistem sebelum melanjutkan instalasi.');
        }

        return view('install/form', [
            'title' => 'Instalasi Tata Kelola — Formulir',
            'baseUrlSuggestion' => $this->suggestBaseUrl(),
            'old' => session()->getFlashdata('old') ?? [],
            'errors' => session()->getFlashdata('errors') ?? [],
        ]);
    }

    public function testDatabase(): ResponseInterface
    {
        helper('url');
        if (InstallGateFilter::isInstalled()) {
            return $this->json(['ok' => false, 'message' => 'Aplikasi sudah terpasang.'], 410);
        }

        try {
            $cfg = [
                'host' => (string) $this->request->getPost('db_host'),
                'port' => (int) $this->request->getPost('db_port'),
                'database' => (string) $this->request->getPost('db_database'),
                'username' => (string) $this->request->getPost('db_username'),
                'password' => (string) $this->request->getPost('db_password'),
                'create_db' => $this->request->getPost('db_create') === '1',
            ];
            $message = $this->svc->testConnection($cfg);

            return $this->json(['ok' => true, 'message' => $message]);
        } catch (Throwable $e) {
            return $this->json(['ok' => false, 'message' => $e->getMessage()]);
        }
    }

    public function run(): ResponseInterface
    {
        if (InstallGateFilter::isInstalled()) {
            return redirect()->to(site_url('login'));
        }

        $checks = $this->svc->requirements();
        if (! $this->svc->allRequirementsOk($checks)) {
            return redirect()->to(site_url('install'))
                ->with('error', 'Pemeriksaan sistem belum terpenuhi. Install dibatalkan.');
        }

        $post = $this->request->getPost();
        unset($post['csrf_test_name']);
        $old = $post;
        unset($old['admin_password'], $old['admin_password_confirm'], $old['db_password']);

        $errors = $this->validateInput($post);
        if ($errors !== []) {
            return redirect()->to(site_url('install/form'))
                ->with('errors', $errors)
                ->with('old', $old);
        }

        try {
            // Tes koneksi terakhir sebelum .env ditulis (sekali klik tetap aman).
            $this->svc->testConnection([
                'host' => (string) $post['db_host'],
                'port' => (int) $post['db_port'],
                'database' => (string) $post['db_database'],
                'username' => (string) $post['db_username'],
                'password' => (string) $post['db_password'],
                'create_db' => ($post['db_create'] ?? '') === '1',
            ]);

            $baseUrl = trim((string) ($post['base_url'] ?? ''));
            if ($baseUrl === '') {
                $baseUrl = $this->suggestBaseUrl();
            }

            $this->svc->writeEnv([
                'db_host' => (string) $post['db_host'],
                'db_port' => (int) $post['db_port'],
                'db_database' => (string) $post['db_database'],
                'db_username' => (string) $post['db_username'],
                'db_password' => (string) $post['db_password'],
                'db_prefix' => (string) ($post['db_prefix'] ?? ''),
                'base_url' => $baseUrl,
                'environment' => (string) ($post['environment'] ?? 'production'),
                'form_city' => (string) ($post['form_city'] ?? ''),
                'form_paper' => (string) ($post['form_paper'] ?? 'A4'),
            ]);

            // Payload seed di token (di luar web root, 0600). Password admin
            // hanya hidup di token ini selama proses finish, lalu dihapus.
            $token = $this->svc->createToken([
                'admin_name' => trim((string) $post['admin_name']),
                'admin_username' => trim((string) $post['admin_username']),
                'admin_email' => trim((string) $post['admin_email']),
                'admin_nip' => trim((string) ($post['admin_nip'] ?? '')),
                'admin_password' => (string) $post['admin_password'],
                'app_name' => trim((string) ($post['app_name'] ?? '')) ?: 'Tata Kelola',
                'institution_name' => trim((string) $post['institution_name']),
                'address' => trim((string) ($post['address'] ?? '')),
                'city' => trim((string) ($post['form_city'] ?? '')),
                'seed_organization' => ($post['seed_organization'] ?? '') === '1',
            ]);
        } catch (Throwable $e) {
            log_message('error', 'Install run error: ' . $e->getMessage());

            return redirect()->to(site_url('install/form'))
                ->with('errors', ['install' => $e->getMessage()])
                ->with('old', $old);
        }

        return redirect()->to(site_url('install/finish?token=' . $token));
    }

    public function finish(): string|ResponseInterface
    {
        if (InstallGateFilter::isInstalled()) {
            return redirect()->to(site_url('login'));
        }

        $token   = (string) ($this->request->getGet('token') ?? '');
        $payload = $this->svc->readToken();
        if ($payload === null || $token === '' || ! hash_equals((string) ($payload['token'] ?? ''), $token)) {
            return redirect()->to(site_url('install'))
                ->with('error', 'Sesi instalasi tidak ditemukan atau sudah kedaluwarsa. Mulai lagi dari awal.');
        }

        $error = null;
        $result = null;
        try {
            $result = $this->svc->runMigrationsAndSeed($payload);
            $this->svc->markInstalled();
            $this->svc->discardToken();
        } catch (Throwable $e) {
            log_message('error', 'Install finish error: ' . $e->getMessage());
            $error = $e->getMessage();
        }

        return view('install/finish', [
            'title' => 'Instalasi Tata Kelola — Menyelesaikan',
            'error' => $error,
            'result' => $result,
            'token' => $token,
            'adminUsername' => (string) ($payload['admin_username'] ?? ''),
        ]);
    }

    public function done(): string|ResponseInterface
    {
        if (! InstallGateFilter::isInstalled()) {
            return redirect()->to(site_url('install'));
        }

        return view('install/done', [
            'title' => 'Instalasi Tata Kelola — Selesai',
        ]);
    }

    /** @param array<string,mixed> $post @return array<string,string> */
    private function validateInput(array $post): array
    {
        $errors = [];
        $req = static function (string $key, string $label) use ($post, &$errors): string {
            $v = trim((string) ($post[$key] ?? ''));
            if ($v === '') {
                $errors[$key] = $label . ' wajib diisi.';
            }

            return $v;
        };

        $req('db_host', 'Hostname database');
        $req('db_database', 'Nama database');
        $req('db_username', 'Username database');
        $port = (string) ($post['db_port'] ?? '');
        if ($port === '' || ! ctype_digit($port) || (int) $port < 1 || (int) $port > 65535) {
            $errors['db_port'] = 'Port database harus angka 1-65535.';
        }
        $dbName = trim((string) ($post['db_database'] ?? ''));
        if ($dbName !== '' && ! preg_match('/^[A-Za-z0-9_]+$/', $dbName)) {
            $errors['db_database'] = 'Nama database hanya boleh huruf, angka, dan underscore.';
        }
        $prefix = trim((string) ($post['db_prefix'] ?? ''));
        if ($prefix !== '' && ! preg_match('/^[A-Za-z0-9_]*$/', $prefix)) {
            $errors['db_prefix'] = 'Prefix hanya boleh huruf, angka, dan underscore.';
        }

        $req('admin_name', 'Nama administrator');
        $username = $req('admin_username', 'Username administrator');
        if ($username !== '' && ! preg_match('/^[A-Za-z0-9_.\-]{3,50}$/', $username)) {
            $errors['admin_username'] = 'Username 3-50 karakter (huruf, angka, titik, underscore, strip).';
        }
        $email = $req('admin_email', 'Email administrator');
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['admin_email'] = 'Format email administrator tidak valid.';
        }

        $password = (string) ($post['admin_password'] ?? '');
        $confirm  = (string) ($post['admin_password_confirm'] ?? '');
        if (strlen($password) < 8) {
            $errors['admin_password'] = 'Kata sandi administrator minimal 8 karakter.';
        }
        if ($password !== $confirm) {
            $errors['admin_password_confirm'] = 'Konfirmasi kata sandi tidak sama.';
        }

        $req('institution_name', 'Nama resmi satuan kerja');

        $env = (string) ($post['environment'] ?? 'production');
        if (! in_array($env, ['production', 'development'], true)) {
            $errors['environment'] = 'Environment hanya production atau development.';
        }
        $paper = (string) ($post['form_paper'] ?? 'A4');
        if (! in_array(strtoupper($paper), ['A4', 'F4'], true)) {
            $errors['form_paper'] = 'Ukuran kertas formulir hanya A4 atau F4.';
        }

        return $errors;
    }

    private function suggestBaseUrl(): string
    {
        // CI4: base_url() membaca config app.baseURL (.env belum ada saat
        // wizard jalan, jadi nilai default config). Lengkapi dari request
        // bila host pada config tidak cocok dengan host kedatangan.
        $configured = rtrim((string) base_url(), '/') . '/';
        $host = (string) ($this->request->getHeaderLine('Host') ?: '');
        if ($host === '') {
            return $configured;
        }
        $scheme = $this->request->isSecure() ? 'https' : 'http';

        return $scheme . '://' . $host . '/';
    }

    /** @param array<string,mixed> $data */
    private function json(array $data, int $status = 200): ResponseInterface
    {
        // CSRF di aplikasi ini regenerate=true: setiap POST yang lolos
        // mengganti token. Sertakan token baru di header agar halaman
        // dapat memperbarui field tersembunyi — tanpa ini klik
        // "Tes Koneksi" membuat submit utama selalu 403
        // ("The action you requested is not allowed.").
        try {
            $security = service('security');
            $this->response->setHeader($security->getHeaderName(), $security->getHash());
            $this->response->setHeader('X-CSRF-TOKEN-NAME', $security->getTokenName());
        } catch (Throwable) {
            // Header token tidak krusial; abaikan kegagalan kecil ini.
        }

        return $this->response->setStatusCode($status)
            ->setHeader('Content-Type', 'application/json')
            ->setBody(json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}');
    }
}

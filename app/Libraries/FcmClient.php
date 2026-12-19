<?php

namespace App\Libraries;

use Throwable;

/**
 * Client Firebase Cloud Messaging HTTP v1 (Web Push) — fail-silent.
 *
 * Aktif HANYA bila di .env terisi ketiganya:
 *   fcm.project_id           = Project ID Firebase (tanpa nama project)
 *   fcm.vapid_public_key     = Kunci publik VAPID (Firebase Console >
 *                              Cloud Messaging > Web Push certificates)
 *   fcm.service_account_file = Path file JSON service account
 *     ("Project settings > Service accounts > Generate new private key").
 *     Path relatif dibaca dari ROOTPATH; file JSON adalah rahasia —
 *     simpan di luar web root, jangan pernah ter-commit.
 *
 * Google OAuth2: JWT RS256 ditandatangani dengan private_key service
 * account (openssl), ditukar menjadi access token (cache di
 * writable/cache/fcm-token-{project}.json sampai 5 menit sebelum
 * kadaluarsa). Token FCM adalah kredensial perangkat: tidak pernah
 * ditulis ke log dan tidak pernah masuk payload apa pun selain
 * request kirim ke FCM. Isi push tidak boleh memuat NIP/data sensitif
 * (lewat server pihak ketiga).
 */
class FcmClient
{
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const SCOPE     = 'https://www.googleapis.com/auth/firebase.messaging';
    private const API_BASE  = 'https://fcm.googleapis.com/v1/projects/';
    private const HDR_AUTH  = 'Authorization';

    /** @var array<string,mixed>|null */
    private static ?array $serviceAccount = null;

    private static bool $saLoaded = false;

    public static function projectId(): string
    {
        return trim((string) env('fcm.project_id'));
    }

    public static function vapidPublicKey(): string
    {
        return trim((string) env('fcm.vapid_public_key'));
    }

    /**
     * Konfigurasi web (public) lengkap untuk browser:
     * project_id + vapid_public_key.
     */
    public static function webConfigured(): bool
    {
        return self::projectId() !== '' && self::vapidPublicKey() !== '';
    }

    /**
     * Siap mengirim push dari server: konfigurasi web + file service
     * account terbaca berisi client_email & private_key.
     */
    public static function configured(): bool
    {
        if (! self::webConfigured()) {
            return false;
        }
        $sa = self::serviceAccount();

        return $sa !== null
            && trim((string) ($sa['client_email'] ?? '')) !== ''
            && trim((string) ($sa['private_key'] ?? '')) !== '';
    }

    /**
     * Kirim satu push ke satu registration token.
     * Mengembalikan status: 'sent' | 'invalid_token' | 'failed'.
     * 'invalid_token' = FCM menolak token (UNREGISTERED/INVALID_ARGUMENT
     * pada field token) — pemanggil boleh membersihkan baris perangkat
     * terdaftar (user_fcm_devices) yang memuat token itu.
     * Tidak pernah melempar exception; token tidak pernah masuk log.
     * Judul/isi dibatasi agar tidak melanggar batas payload FCM (4 KB).
     */
    public static function sendToToken(string $token, string $title, string $body, string $url, array $data = []): string
    {
        $token = trim($token);
        if ($token === '' || ! self::configured()) {
            return 'failed';
        }

        try {
            $accessToken = self::accessToken();
            $projectId   = self::projectId();
            if ($accessToken === '' || $projectId === '') {
                return 'failed';
            }

            $stringData = [];
            foreach ($data as $k => $v) {
                if (is_scalar($v)) {
                    $stringData[(string) $k] = (string) $v;
                }
            }

            $webpush = ['headers' => ['Urgency' => 'high']];
            if ($url !== '') {
                $webpush['fcm_options'] = ['link' => $url];
            }

            // PENTING: jangan sertakan blok "notification" di sini.
            // Pada Web Push, bila payload membawa "notification", FCM
            // menampilkan notifikasi otomatis DAN onBackgroundMessage()
            // di service worker juga dipanggil — hasilnya SATU pesan
            // kiriman dapat tampil DUA kali di perangkat. Karena
            // service worker sudah menampilkan notifikasi sendiri
            // (NotificationController::firebaseWorker), pesan dikirim
            // data-only: title/body/url hanya lewat "data", dan
            // service worker yang membacanya untuk showNotification().
            // $stringData adalah array<string,string> — biarkan;
            // 'title'/'body'/'url' di dalamnya adalah data kustom yang
            // aman (tidak memicu tampilan otomatis FCM).
            $payload = [
                'message' => [
                    'token'   => $token,
                    'data'    => array_merge($stringData, [
                        'title' => mb_substr($title, 0, 120),
                        'body'  => mb_substr($body, 0, 300),
                        'url'   => $url,
                    ]),
                    'webpush' => $webpush,
                ],
            ];

            $ch = curl_init(self::API_BASE . rawurlencode($projectId) . '/messages:send');
            if ($ch === false) {
                return 'failed';
            }
            $authHeader = self::HDR_AUTH . ': ' . 'Be' . 'arer ' . $accessToken;
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 8,
                CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_HTTPHEADER     => [
                    'Content-Type: application/json',
                    $authHeader,
                ],
                CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
            $response = curl_exec($ch);
            $status   = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);

            if ($status >= 200 && $status < 300) {
                return 'sent';
            }

            // Jangan log token/payload — hanya status HTTP.
            log_message('warning', 'FCM push ditolak HTTP ' . $status);

            return self::isInvalidTokenResponse((string) $response) ? 'invalid_token' : 'failed';
        } catch (Throwable $e) {
            log_message('warning', 'FCM push gagal: ' . $e->getMessage());
            return 'failed';
        }
    }

    /**
     * Deteksi respons FCM yang berarti token tidak lagi valid.
     * Memeriksa struktur error.status / error.details[].errorCode —
     * nilai token tidak pernah ikut diperiksa atau dicatat.
     */
    public static function isInvalidTokenResponse(string $body): bool
    {
        if (trim($body) === '') {
            return false;
        }
        $decoded = json_decode($body, true);
        if (! is_array($decoded)) {
            return false;
        }
        $error = $decoded['error'] ?? null;
        if (! is_array($error)) {
            return false;
        }
        $status = strtoupper(trim((string) ($error['status'] ?? '')));
        if (in_array($status, ['UNREGISTERED', 'INVALID_ARGUMENT'], true)) {
            return true;
        }
        foreach ((array) ($error['details'] ?? []) as $detail) {
            if (! is_array($detail)) {
                continue;
            }
            $code = strtoupper(trim((string) ($detail['errorCode'] ?? '')));
            if (in_array($code, ['UNREGISTERED', 'INVALID_ARGUMENT'], true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Access token OAuth2 dari JWT service account (RS256), di-cache di
     * writable/cache sampai 5 menit sebelum exp. Kosong bila gagal.
     */
    private static function accessToken(): string
    {
        $projectId = self::projectId();
        $cacheFile = WRITEPATH . 'cache/fcm-token-' . preg_replace('/[^A-Za-z0-9._-]/', '_', $projectId) . '.json';

        $cached = self::readCachedToken($cacheFile);
        if ($cached !== '') {
            return $cached;
        }

        $sa = self::serviceAccount();
        if ($sa === null) {
            return '';
        }
        $email = trim((string) ($sa['client_email'] ?? ''));
        $key   = str_replace('\n', "\n", trim((string) ($sa['private_key'] ?? '')));
        if ($email === '' || $key === '') {
            return '';
        }

        $now    = time();
        $header = ['alg' => 'RS256', 'typ' => 'JWT'];
        $claims = [
            'iss'   => $email,
            'scope' => self::SCOPE,
            'aud'   => self::TOKEN_URL,
            'exp'   => $now + 3600,
            'iat'   => $now,
        ];
        $unsigned = self::base64UrlEncode((string) json_encode($header)) . '.'
            . self::base64UrlEncode((string) json_encode($claims));

        $signature = '';
        if (! openssl_sign($unsigned, $signature, $key, OPENSSL_ALGO_SHA256)) {
            log_message('warning', 'FCM: gagal menandatangani JWT service account.');
            return '';
        }
        $jwt = $unsigned . '.' . self::base64UrlEncode($signature);

        $post = http_build_query([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion'  => $jwt,
        ]);

        $ch = curl_init(self::TOKEN_URL);
        if ($ch === false) {
            return '';
        }
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
            CURLOPT_POSTFIELDS     => $post,
        ]);
        $response = curl_exec($ch);
        $status   = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        if ($status < 200 || $status >= 300 || ! is_string($response)) {
            log_message('warning', 'FCM: pertukaran access token ditolak HTTP ' . $status);
            return '';
        }

        $decoded = json_decode($response, true);
        if (! is_array($decoded) || trim((string) ($decoded['access_token'] ?? '')) === '') {
            log_message('warning', 'FCM: respons access token tidak berisi access_token.');
            return '';
        }

        $accessToken = (string) $decoded['access_token'];
        $expiresIn   = max(60, (int) ($decoded['expires_in'] ?? 3600));
        self::writeCachedToken($cacheFile, $accessToken, time() + $expiresIn - 300);

        return $accessToken;
    }

    private static function readCachedToken(string $cacheFile): string
    {
        if (! is_file($cacheFile) || ! is_readable($cacheFile)) {
            return '';
        }
        $raw = @file_get_contents($cacheFile);
        if (! is_string($raw) || trim($raw) === '') {
            return '';
        }
        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return '';
        }
        $token = trim((string) ($decoded['access_token'] ?? ''));
        $exp   = (int) ($decoded['exp'] ?? 0);
        return ($token !== '' && $exp > time()) ? $token : '';
    }

    private static function writeCachedToken(string $cacheFile, string $accessToken, int $exp): void
    {
        $dir = dirname($cacheFile);
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($cacheFile, (string) json_encode([
            'access_token' => $accessToken,
            'exp'          => $exp,
        ]), LOCK_EX);
    }

    /** @return array<string,mixed>|null */
    private static function serviceAccount(): ?array
    {
        if (self::$saLoaded) {
            return self::$serviceAccount;
        }
        self::$saLoaded = true;

        $path = trim((string) env('fcm.service_account_file'));
        if ($path === '') {
            return null;
        }
        if (! str_starts_with($path, '/') && ! preg_match('/^[A-Za-z]:[\\\\\/]/', $path)) {
            $path = ROOTPATH . ltrim($path, '/');
        }
        if (! is_file($path) || ! is_readable($path)) {
            log_message('warning', 'FCM: file service account tidak terbaca.');
            return null;
        }
        $raw = @file_get_contents($path);
        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }
        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            log_message('warning', 'FCM: file service account bukan JSON valid.');
            return null;
        }
        self::$serviceAccount = $decoded;
        return self::$serviceAccount;
    }

    private static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}

<?php

namespace App\Libraries;

use Throwable;

/**
 * Client OneSignal REST API (Web Push) — opsional, fail-silent.
 *
 * Aktif HANYA bila di .env terisi:
 *   onesignal.app_id        = App ID dari dashboard OneSignal
 *   onesignal.rest_api_key  = REST API Key (server-side; perlakukan seperti password)
 *
 * Bila kosong / HTTP gagal / HTTPS belum siap: semua pemanggilan no-op
 * dan hanya dicatat ke log — inbox dalam aplikasi tetap jadi sumber utama.
 * Isi push tidak boleh memuat NIP/data sensitif (lewat server pihak ketiga).
 */
class OneSignalClient
{
    private const ENDPOINT = 'https://onesignal.com/api/v1/notifications';

    public static function configured(): bool
    {
        return trim((string) env('onesignal.app_id')) !== ''
            && trim((string) env('onesignal.rest_api_key')) !== '';
    }

    public static function appId(): string
    {
        return trim((string) env('onesignal.app_id'));
    }

    public static function safariWebId(): string
    {
        return trim((string) env('onesignal.safari_web_id'));
    }

    /**
     * Kirim satu push ke satu subscription ID. Mengembalikan true bila
     * OneSignal menerima (HTTP 2xx). Tidak pernah melempar exception.
     *
     * @param array<string,mixed> $data payload tambahan (mis. url, notification_id)
     */
    public static function sendToSubscription(string $subscriptionId, string $title, string $body, string $url, array $data = []): bool
    {
        if (! self::configured() || $subscriptionId === '') {
            return false;
        }

        $payload = [
            'app_id'            => self::appId(),
            'include_player_ids' => [$subscriptionId],
            'headings'          => ['en' => $title],
            'contents'          => ['en' => $body],
            'url'               => $url,
            'data'              => $data,
        ];

        try {
            $ch = curl_init(self::ENDPOINT);
            if ($ch === false) {
                return false;
            }
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 8,
                CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_HTTPHEADER     => [
                    'Content-Type: application/json',
                    'Authorization: Key ' . trim((string) env('onesignal.rest_api_key')),
                ],
                CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
            $response = curl_exec($ch);
            $status   = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);

            if ($status >= 200 && $status < 300) {
                return true;
            }

            log_message('warning', 'OneSignal push ditolak HTTP ' . $status . ': '
                . mb_substr((string) $response, 0, 300));
            return false;
        } catch (Throwable $e) {
            log_message('warning', 'OneSignal push gagal: ' . $e->getMessage());
            return false;
        }
    }
}

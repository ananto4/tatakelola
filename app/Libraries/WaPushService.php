<?php

namespace App\Libraries;

use Config\Database;
use Throwable;

/**
 * Push WhatsApp keluar — aplikasi -> bot wa-client (whatsapp-client-2).
 *
 * Mengirim pesan lewat endpoint bot POST /api/whatsapp/send1 {number, message}
 * dengan Bearer token. Master toggle & URL API dibaca dari panel
 * (WaSettingService, tabel wa_settings); token Bearer SELALU dari env
 * wa.bot.token (kredensial tidak disimpan di DB). Setiap upaya dicatat ke
 * wa_push_log.
 *
 * Pustaka ini TIDAK melempar exception: kegagalan push tidak boleh
 * menggagalkan aktivitas utama (Notifier inbox/FCM tetap kanal primer;
 * WA adalah kanal tambahan bila nomor pegawai terdaftar).
 */
class WaPushService
{
    /**
     * Kirim pesan WA ke pegawai — hanya bila modul aktif, nomornya terdaftar,
     * dan pegawai aktif.
     *
     * @return array{ok: bool, status: string, detail: string}
     */
    public static function sendToEmployee(int $employeeId, string $message): array
    {
        if ($employeeId <= 0 || trim($message) === '') {
            return ['ok' => false, 'status' => 'skipped', 'detail' => 'parameter tidak valid'];
        }

        $row = Database::connect()->table('employees')
            ->select('whatsapp_number')
            ->where('id', $employeeId)
            ->where('is_active', 1)
            ->get()
            ->getRowArray();

        $phone = trim((string) ($row['whatsapp_number'] ?? ''));
        if ($phone === '') {
            return ['ok' => false, 'status' => 'skipped', 'detail' => 'nomor WA belum terdaftar'];
        }

        return self::dispatch($phone, $message, $employeeId);
    }

    /**
     * Kirim pesan WA ke nomor polos — mis. tombol "Kirim Pesan Uji" di panel.
     * Nomor dinormalisasi; tetap menghormati master toggle + konfigurasi.
     *
     * @return array{ok: bool, status: string, detail: string}
     */
    public static function sendToPhone(string $phone, string $message): array
    {
        helper('whatsapp');

        $normalized = normalize_whatsapp_number($phone);
        if ($normalized === null || trim($message) === '') {
            return ['ok' => false, 'status' => 'skipped', 'detail' => 'nomor/pesan tidak valid'];
        }

        return self::dispatch($normalized, $message, null);
    }

    /**
     * @return array{ok: bool, status: string, detail: string}
     */
    private static function dispatch(string $phone, string $message, ?int $employeeId): array
    {
        // Master toggle modul (panel) — mati = push dilewati. Toggle ini
        // mengontrol push keluar maupun endpoint chat masuk (WaApiController).
        if (! WaSettingService::isEnabled()) {
            self::log($employeeId, $phone, $message, false, null, 'modul whatsapp nonaktif');

            return ['ok' => false, 'status' => 'skipped', 'detail' => 'modul whatsapp nonaktif'];
        }

        // Provider: saat ini hanya 'bot' (wa-client send1) yang diimplementasi.
        $provider = WaSettingService::provider();
        if ($provider !== 'bot') {
            self::log($employeeId, $phone, $message, false, null, 'provider belum didukung: ' . $provider);

            return ['ok' => false, 'status' => 'skipped', 'detail' => 'provider ' . $provider . ' belum didukung'];
        }

        // URL: DB (panel) bila terisi, jika tidak fallback env wa.bot.url.
        $url   = WaSettingService::apiUrl();
        $token = trim((string) env('wa.bot.token', ''));

        if ($url === '' || $token === '') {
            self::log($employeeId, $phone, $message, false, null, 'konfigurasi url/token WA belum lengkap');

            return ['ok' => false, 'status' => 'skipped', 'detail' => 'konfigurasi url/token WA belum lengkap'];
        }

        // Skema auth dipisah ke variabel: spasi wajib antara "Bearer" dan token
        // (format standar), dan perakitan ini aman terhadap edit file afterward.
        $scheme = 'Bearer';

        try {
            $ch = curl_init($url . '/api/whatsapp/send1');
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => json_encode(['number' => $phone, 'message' => $message], JSON_UNESCAPED_UNICODE),
                CURLOPT_HTTPHEADER     => [
                    'Content-Type: application/json',
                    'Authorization: ' . $scheme . ' ' . $token,
                ],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 8,
                CURLOPT_CONNECTTIMEOUT => 4,
            ]);
            $body  = curl_exec($ch);
            $code  = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $errNo = curl_errno($ch);
            $err   = $errNo !== 0 ? (string) curl_error($ch) : '';
            curl_close($ch);

            $ok     = $errNo === 0 && $code === 200;
            $detail = $ok ? '' : mb_substr($err !== '' ? $err : ('HTTP ' . $code), 0, 200);
            self::log($employeeId, $phone, $message, $ok, $code > 0 ? $code : null, $detail);

            return ['ok' => $ok, 'status' => $ok ? 'sent' : 'failed', 'detail' => $detail];
        } catch (Throwable $e) {
            $detail = mb_substr($e->getMessage(), 0, 200);
            self::log($employeeId, $phone, $message, false, null, $detail);

            return ['ok' => false, 'status' => 'failed', 'detail' => $detail];
        }
    }

    private static function log(?int $employeeId, string $phone, string $message, bool $ok, ?int $httpCode, string $error): void
    {
        try {
            Database::connect()->table('wa_push_log')->insert([
                'employee_id' => $employeeId,
                'phone'       => $phone,
                'message'     => mb_substr($message, 0, 1000),
                'ok'          => $ok ? 1 : 0,
                'http_code'   => $httpCode,
                'error'       => $error !== '' ? $error : null,
                'created_at'  => date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $e) {
            log_message('warning', 'WaPushService: gagal menulis wa_push_log: ' . $e->getMessage());
        }
    }
}
<?php

namespace App\Libraries;

use Throwable;

/**
 * Klien API Tanggal Merah Indonesia (upset.dev) — sumber impor hari libur.
 *
 * Endpoint:
 *  - GET https://tanggalmerah.upset.dev/api/years
 *  - GET https://tanggalmerah.upset.dev/api/holidays?year=YYYY
 *
 * Kegagalan jaringan/API TIDAK melempar exception ke pemanggil; selalu
 * dikembalikan sebagai struktur ['ok' => false, 'message' => '...'] agar
 * controller bisa menampilkan pesan Bahasa Indonesia yang jelas.
 */
class TanggalMerahClient
{
    private const BASE_URL = 'https://tanggalmerah.upset.dev';
    private const TIMEOUT = 8;
    private const CONNECT_TIMEOUT = 5;

    /**
     * @return array{ok:bool,message?:string,years?:list<int>}
     */
    public function years(): array
    {
        $result = $this->getJson('/api/years');
        if (! $result['ok']) {
            return $result;
        }

        $years = [];
        foreach ((array) ($result['data']['data'] ?? []) as $year) {
            $year = (int) $year;
            if ($year >= 2000 && $year <= 2100) {
                $years[] = $year;
            }
        }
        sort($years, SORT_NUMERIC);

        return ['ok' => true, 'years' => $years];
    }

    /**
     * @return array{ok:bool,message?:string,items?:list<array{holiday_date:string,description:string,day:string,type:string}>}
     */
    public function holidays(int $year): array
    {
        $result = $this->getJson('/api/holidays?year=' . $year);
        if (! $result['ok']) {
            return $result;
        }

        $items = [];
        foreach ((array) ($result['data']['data'] ?? []) as $row) {
            if (! is_array($row)) {
                continue;
            }

            $date = trim((string) ($row['date'] ?? ''));
            $name = trim((string) ($row['name'] ?? ''));
            $type = trim((string) ($row['type'] ?? ''));

            if (! $this->isValidDate($date) || $name === '') {
                continue;
            }

            if ($type !== 'holiday' && $type !== 'leave') {
                continue;
            }

            // Potong pada batas kolom description (255) tanpa memotong multibyte di tengah.
            $name = mb_substr($name, 0, 255);

            $items[] = [
                'holiday_date' => $date,
                'description'  => $name,
                'day'          => trim((string) ($row['day'] ?? '')),
                'type'         => $type,
            ];
        }

        usort($items, static fn (array $a, array $b): int => strcmp($a['holiday_date'], $b['holiday_date']));

        return ['ok' => true, 'items' => $items];
    }

    /**
     * @return array{ok:bool,message?:string,data?:array}
     */
    private function getJson(string $path): array
    {
        $url = self::BASE_URL . $path;

        try {
            if (! function_exists('curl_init')) {
                return ['ok' => false, 'message' => 'Ekstensi cURL tidak tersedia di server sehingga impor tidak dapat dilakukan.'];
            }

            $handle = curl_init($url);
            if ($handle === false) {
                return ['ok' => false, 'message' => 'Gagal menyiapkan koneksi ke sumber hari libur.'];
            }

            curl_setopt_array($handle, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => self::TIMEOUT,
                CURLOPT_CONNECTTIMEOUT => self::CONNECT_TIMEOUT,
                CURLOPT_HTTPHEADER     => [
                    'Accept: application/json',
                    'User-Agent: TataKelola-HolidayImport/1.0',
                ],
                // Verifikasi TLS tetap aktif (default cURL).
            ]);

            $body  = curl_exec($handle);
            $error = curl_error($handle);
            $code  = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
            curl_close($handle);
        } catch (Throwable $e) {
            log_message('error', 'TanggalMerahClient gagal: ' . $e->getMessage());

            return ['ok' => false, 'message' => 'Tidak dapat terhubung ke sumber hari libur. Periksa koneksi internet server lalu coba lagi.'];
        }

        if ($body === false || $error !== '') {
            log_message('error', 'TanggalMerahClient curl error untuk ' . $path . ': ' . $error);

            return ['ok' => false, 'message' => 'Tidak dapat terhubung ke sumber hari libur (' . $error . '). Periksa koneksi internet server lalu coba lagi.'];
        }

        if ($code !== 200) {
            log_message('error', 'TanggalMerahClient HTTP ' . $code . ' untuk ' . $path);

            return ['ok' => false, 'message' => 'Sumber hari libur membalas HTTP ' . $code . '. Coba lagi nanti.'];
        }

        $decoded = json_decode((string) $body, true);
        if (! is_array($decoded) || ($decoded['success'] ?? false) !== true || ! array_key_exists('data', $decoded)) {
            log_message('error', 'TanggalMerahClient respons tidak valid untuk ' . $path);

            return ['ok' => false, 'message' => 'Respons sumber hari libur tidak valid. Impor dibatalkan.'];
        }

        return ['ok' => true, 'data' => $decoded];
    }

    private function isValidDate(string $date): bool
    {
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)) {
            return false;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }
}

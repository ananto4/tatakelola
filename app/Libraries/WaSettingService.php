<?php

namespace App\Libraries;

use App\Models\WaSettingModel;
use Config\Database;

/**
 * Akses konfigurasi modul integrasi WhatsApp (tabel wa_settings, singleton).
 *
 * Prioritas URL: nilai DB (panel) bila terisi, jika tidak fallback env
 * wa.bot.url. Token Bearer SELALU dari env (wa.bot.token) — kredensial tidak
 * disimpan di DB. Provider selain 'bot' belum didukung (push di-skip).
 *
 * Pustaka ini tidak melempar exception untuk urusan kirim; lihat WaPushService.
 */
class WaSettingService
{
    /** Baris singleton — dibuat otomatis bila belum ada (default nonaktif). */
    public static function settings(): array
    {
        $db  = Database::connect();
        $row = $db->table('wa_settings')->orderBy('id', 'ASC')->get()->getRowArray();

        if ($row === null) {
            $db->table('wa_settings')->insert([
                'enabled'      => 0,
                'api_provider' => 'bot',
                'created_at'   => date('Y-m-d H:i:s'),
            ]);
            $row = $db->table('wa_settings')->orderBy('id', 'ASC')->get()->getRowArray();
        }

        return is_array($row) ? $row : [];
    }

    /** Modul aktif? (master toggle — mengontrol push keluar & endpoint chat). */
    public static function isEnabled(): bool
    {
        return (int) (self::settings()['enabled'] ?? 0) === 1;
    }

    /** URL API: DB (panel) bila terisi, jika tidak env wa.bot.url. Tanpa slash akhir. */
    public static function apiUrl(): string
    {
        $url = trim((string) (self::settings()['api_url'] ?? ''));
        if ($url === '') {
            $url = (string) env('wa.bot.url', '');
        }

        return rtrim($url, '/');
    }

    /** Provider kirim aktif (default 'bot'). */
    public static function provider(): string
    {
        $p = trim((string) (self::settings()['api_provider'] ?? ''));

        return $p !== '' ? $p : 'bot';
    }

    /** Nomor uji kirim (panel), ternormalisasi atau ''. */
    public static function testNumber(): string
    {
        return trim((string) (self::settings()['test_number'] ?? ''));
    }

    /** Simpan konfigurasi singleton (filter allowedFields model + timestamps). */
    public static function save(array $data): void
    {
        $model = new WaSettingModel();
        $id    = (int) (self::settings()['id'] ?? 0);

        if ($id > 0) {
            $model->update($id, $data);
        } else {
            $model->insert($data);
        }
    }
}
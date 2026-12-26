<?php

namespace App\Libraries;

use App\Models\WaMenuItemModel;

/**
 * Menu kustom WhatsApp — pengelolaan item menu nomor 5+.
 *
 * Menu sistem (1-4) tetap hardcoded di WaApiController. Item di tabel
 * wa_menu_items hanya untuk nomor 5 ke atas dan dikelola admin dari panel.
 *
 * Validasi ketat:
 *   - menu_number harus >= 5 (angka 1-4 dipesan untuk menu sistem).
 *   - menu_number harus unik.
 *   - label wajib diisi (maks 100 karakter).
 *   - action_type: 'link' (action_value harus URL valid) atau 'text'
 *     (action_value wajib diisi, maks 1000 karakter).
 */
class WaMenuService
{
    /** Nomor minimum untuk menu kustom (1-4 = menu sistem). */
    public const MIN_CUSTOM_NUMBER = 5;

    /** Batas panjang field. */
    public const MAX_LABEL  = 100;
    public const MAX_VALUE  = 1000;

    /** Tipe aksi yang didukung. */
    public const ACTION_TYPES = ['link', 'text'];

    protected static ?WaMenuItemModel $model = null;

    protected static function model(): WaMenuItemModel
    {
        return self::$model ??= new WaMenuItemModel();
    }

    /** Normalisasi input nomor (cast ke int). */
    public static function normalizeNumber(mixed $raw): int
    {
        return (int) $raw;
    }

    /**
     * Validasi kandidat item menu sebelum simpan.
     *
     * @return list<string> daftar galat; kosong = valid.
     */
    public static function validate(mixed $numberRaw, mixed $labelRaw, mixed $typeRaw, mixed $valueRaw, int $excludeId = 0): array
    {
        $number = self::normalizeNumber($numberRaw);
        $label  = trim((string) $labelRaw);
        $type   = trim((string) $typeRaw);
        $value  = trim((string) $valueRaw);
        $err    = [];

        // Nomor harus >= 5 (1-4 dipesan untuk menu sistem).
        if ($number < self::MIN_CUSTOM_NUMBER) {
            $err[] = 'Nomor menu kustom minimal ' . self::MIN_CUSTOM_NUMBER . ' (nomor 1-4 dipesan untuk menu sistem: cuti, helpdesk, keluar, data).';
        }
        if ($number > 99) {
            $err[] = 'Nomor menu maksimal 99.';
        }
        if ($number > 0 && self::model()->isNumberTaken($number, $excludeId)) {
            $err[] = 'Nomor menu ' . $number . ' sudah dipakai item lain.';
        }

        if ($label === '' || mb_strlen($label) > self::MAX_LABEL) {
            $err[] = 'Label wajib diisi, maksimal ' . self::MAX_LABEL . ' karakter.';
        }

        if (! in_array($type, self::ACTION_TYPES, true)) {
            $err[] = 'Tipe aksi tidak valid — pilih "link" atau "text".';
        } elseif ($value === '') {
            $err[] = $type === 'link'
                ? 'URL wajib diisi untuk aksi link.'
                : 'Teks balasan wajib diisi untuk aksi text.';
        } elseif (mb_strlen($value) > self::MAX_VALUE) {
            $err[] = 'Nilai aksi maksimal ' . self::MAX_VALUE . ' karakter.';
        } elseif ($type === 'link' && ! filter_var($value, FILTER_VALIDATE_URL)) {
            $err[] = 'URL tidak valid — gunakan URL lengkap (http/https).';
        }

        return $err;
    }

    /** Semua item (untuk tabel kelola panel), urut sort_order. */
    public static function all(): array
    {
        return self::model()
            ->orderBy('sort_order', 'ASC')
            ->orderBy('menu_number', 'ASC')
            ->findAll();
    }

    /** Satu item berdasarkan id (null bila tidak ada). */
    public static function find(int $id): ?array
    {
        return self::model()->find($id) ?: null;
    }

    /** Item aktif untuk ditampilkan di menu fallback bot. */
    public static function activeItems(): array
    {
        return self::model()->getActiveItems();
    }

    /** Cari item aktif berdasarkan nomor yang diketik pegawai. */
    public static function findByNumber(int $number): ?array
    {
        if ($number < self::MIN_CUSTOM_NUMBER) {
            return null; // 1-4 = menu sistem, ditangani WaApiController
        }

        return self::model()->findByNumber($number);
    }

    /** Nomor tertinggi dipakai (untuk suggestion di form). */
    public static function nextSuggestedNumber(): int
    {
        return max(self::MIN_CUSTOM_NUMBER, self::model()->getMaxNumber() + 1);
    }
}

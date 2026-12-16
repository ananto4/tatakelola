<?php

/**
 * Helper identitas aplikasi & satuan kerja dari tabel institution_settings.
 *
 * Semua accessor punya fallback hardcoded agar tampilan tetap jalan
 * sebelum baris setting pertama dibuat (database kosong / migrasi belum jalan).
 */

use App\Models\InstitutionSettingModel;

if (! function_exists('institution_setting')) {
    /**
     * Baris setting aktif (is_active=1), terbaru. Null bila belum ada.
     *
     * @return array<string,mixed>|null
     */
    function institution_setting(): ?array
    {
        static $cache = null;
        static $loaded = false;

        if ($loaded) {
            return $cache;
        }
        $loaded = true;

        try {
            $model = new InstitutionSettingModel();
            $cache = $model->where('is_active', 1)->orderBy('id', 'DESC')->first();
        } catch (Throwable $e) {
            $cache = null;
        }

        return $cache;
    }
}

if (! function_exists('institution')) {
    /**
     * Baca satu kunci setting dengan fallback.
     */
    function institution(string $key, string $default = ''): string
    {
        $row = institution_setting();
        if ($row === null) {
            return $default;
        }

        $val = trim((string) ($row[$key] ?? ''));

        return $val !== '' ? $val : $default;
    }
}

if (! function_exists('app_name')) {
    function app_name(): string
    {
        return institution('app_name', 'Tata Kelola');
    }
}

if (! function_exists('app_short_name')) {
    function app_short_name(): string
    {
        return institution('app_short_name', 'TK');
    }
}

if (! function_exists('app_tagline')) {
    function app_tagline(): string
    {
        return institution('app_tagline', 'Sistem Manajemen Kepegawaian');
    }
}

if (! function_exists('institution_logo_url')) {
    /**
     * URL logo satker. Kosong bila belum ada logo terunggah.
     */
    function institution_logo_url(): string
    {
        $path = institution('logo_path');
        if ($path === '') {
            return '';
        }

        return site_url('pengaturan/logo');
    }
}

if (! function_exists('institution_letterhead_url')) {
    /**
     * URL pratinjau kop image satker (mode image). Kosong bila kop
     * image belum diunggah. Dipakai pratinjau di Pengaturan Satker.
     */
    function institution_letterhead_url(): string
    {
        $path = institution('letterhead_path');
        if ($path === '') {
            return '';
        }

        return site_url('pengaturan/kop');
    }
}

if (! function_exists('institution_location')) {
    /**
     * Titik kantor tersimpan (latitude/longitude/location_name).
     * Dipakai sebagai default lokasi Jadwal Absensi.
     *
     * @return array{latitude:?float,longitude:?float,location_name:string}
     */
    function institution_location(): array
    {
        $row = institution_setting();

        $lat = $row['latitude'] ?? null;
        $lng = $row['longitude'] ?? null;

        return [
            'latitude'      => ($lat === null || $lat === '') ? null : (float) $lat,
            'longitude'     => ($lng === null || $lng === '') ? null : (float) $lng,
            'location_name' => trim((string) ($row['location_name'] ?? '')),
        ];
    }
}

if (! function_exists('active_year')) {
    /**
     * Tahun aktif satker untuk NILAI BAWAAAN filter tahun
     * (Dashboard, Hari Libur, Saldo Cuti, SAKIP).
     *
     * Urutan: setting `active_year` (2000–2099) bila terisi sah;
     * selain itu tahun kalender berjalan. Bukan pengunci — halaman
     * tetap menerima parameter tahun eksplisit dari pengguna.
     */
    function active_year(): int
    {
        $row  = institution_setting();
        $year = $row['active_year'] ?? null;

        if ($year === null || $year === '' || $year === 0 || $year === '0000') {
            return (int) date('Y');
        }

        $year = (int) $year;

        return ($year >= 2000 && $year <= 2099) ? $year : (int) date('Y');
    }
}

if (! function_exists('active_year_stale')) {
    /**
     * True bila tahun aktif setting sudah tidak sama dengan tahun
     * kalender (mis. masih 2026 padahal sudah Januari 2027) — dipakai
     * untuk pengingat di Dashboard agar admin memperbarui ปี aktif.
     */
    function active_year_stale(): bool
    {
        $row  = institution_setting();
        $year = $row['active_year'] ?? null;

        if ($year === null || $year === '' || $year === 0 || $year === '0000') {
            return false; // belum diatur: helper memakai tahun kalender, tidak basi
        }

        $year = (int) $year;
        if ($year < 2000 || $year > 2099) {
            return false;
        }

        return $year !== (int) date('Y');
    }
}

if (! function_exists('institution_parents')) {
    /**
     * Nama unit induk di atas satker (teks bebas dari Pengaturan Satker).
     * n1 = satu tingkat di atas satker, n2 = dua tingkat di atas satker.
     * Aman sebelum migrasi 000052 jalan (kunci tidak ada → string kosong).
     *
     * @return array{n1:string,n2:string}
     */
    function institution_parents(): array
    {
        return [
            'n1' => institution('parent_unit_n1_name'),
            'n2' => institution('parent_unit_n2_name'),
        ];
    }
}

if (! function_exists('institution_city')) {
    /**
     * Kota untuk kop dokumen. Prioritas: setting admin, lalu .env lama.
     */
    function institution_city(): string
    {
        $city = institution('city');
        if ($city !== '') {
            return $city;
        }

        return trim((string) env('leave.formCity', ''));
    }
}

<?php

namespace App\Libraries;

/**
 * Allowl target link/modul notifikasi custom terjadwal.
 *
 * Modul disimpan sebagai kode allowlist tetap, bukan path bebas.
 * Link disimpan dengan validasi ketat; resolve saat dispatch/click.
 */
class ReminderTargets
{
    /** Kode modul allowlist => label UI dan path relatif panel (tanpa leading slash, kontrak Notifier). */
    private const MODULES = [
        'anjab' => ['label' => 'Analisis Jabatan', 'path' => 'panel/anjab'],
        'abk' => ['label' => 'Analisis Beban Kerja', 'path' => 'panel/abk'],
        'notifikasi' => ['label' => 'Notifikasi', 'path' => 'panel/notifikasi'],
        'cuti' => ['label' => 'Pengajuan Cuti', 'path' => 'panel/cuti'],
        'izin-keluar' => ['label' => 'Izin Keluar Kantor', 'path' => 'panel/izin-keluar'],
        'sakip' => ['label' => 'SAKIP', 'path' => 'panel/sakip'],
        'absensi' => ['label' => 'Absensi Saya', 'path' => 'panel/absensi'],
        'buku-tamu' => ['label' => 'Buku Tamu', 'path' => 'panel/buku-tamu'],
        'pegawai' => ['label' => 'Data Pegawai', 'path' => 'panel/pegawai'],
        'persediaan' => ['label' => 'Persediaan', 'path' => 'panel/persediaan'],
        'surat-keluar' => ['label' => 'Surat Keluar', 'path' => 'panel/surat-keluar'],
        'surat-tugas-sppd' => ['label' => 'Surat Tugas & SPPD', 'path' => 'panel/surat-tugas-sppd'],
        'rapat' => ['label' => 'Rapat', 'path' => 'panel/rapat'],
        'dokumen-sk' => ['label' => 'Dokumen & SK', 'path' => 'panel/dokumen-sk'],
        'profil' => ['label' => 'Profil Saya', 'path' => 'panel/profil'],
    ];

    /** Daftar kode modul untuk dropdown UI. @return list<string> */
    public static function moduleCodes(): array
    {
        return array_keys(self::MODULES);
    }

    /** Label modul, null bila kode tidak ada. */
    public static function moduleLabel(string $code): ?string
    {
        return self::MODULES[$code]['label'] ?? null;
    }

    /** Path relatif panel dari kode modul, null bila tidak ada. */
    public static function modulePath(string $code): ?string
    {
        return self::MODULES[$code]['path'] ?? null;
    }

    /**
     * Validasi target. Null = sah; string = alasan tolak.
     */
    public static function validateTarget(string $targetType, string $value): ?string
    {
        $value = trim($value);

        if ($value === '') {
            return 'Target tidak boleh kosong.';
        }

        if ($targetType === 'module') {
            return self::modulePath($value) === null ? 'Modul tidak diizinkan.' : null;
        }

        if ($targetType !== 'link') {
            return 'Jenis target tidak valid.';
        }

        if (preg_match('#^https://#i', $value) === 1) {
            $parts = parse_url($value);
            $host = is_array($parts) ? ($parts['host'] ?? '') : '';
            if (! is_string($host) || $host === '') {
                return 'Tautan eksternal tidak valid.';
            }
            if (isset($parts['user']) || isset($parts['pass'])) {
                return 'Tautan tidak boleh memuat kredensial.';
            }
            return null;
        }

        if (str_starts_with($value, '/')) {
            if (preg_match('#^//#', $value) === 1) {
                return 'Tautan relatif protokol tidak diizinkan.';
            }
            if (str_contains($value, "\0")) {
                return 'Tautan mengandung null byte.';
            }
            $decoded = rawurldecode($value);
            $lower = strtolower($decoded);
            if (str_contains($lower, 'javascript:') || str_contains($lower, 'data:') || str_contains($lower, 'vbscript:')) {
                return 'Skema berbahaya tidak diizinkan.';
            }
            if (preg_match('#(^|[/\\\\])\\.\\.([/\\\\]|$)#', $decoded) === 1) {
                return 'Traversal path tidak diizinkan.';
            }
            if (str_contains($decoded, '\\')) {
                return 'Backslash tidak diizinkan di tautan internal.';
            }
            return null;
        }

        return 'Tautan internal harus diawali /. Eksternal hanya https://.';
    }

    /**
     * Resolve URL kirim Notifier: null bila target tidak sah.
     */
    public static function resolveTargetUrl(string $targetType, string $value): ?string
    {
        $value = trim($value);

        if (self::validateTarget($targetType, $value) !== null) {
            return null;
        }

        if ($targetType === 'module') {
            return self::modulePath($value);
        }

        if (preg_match('#^https://#i', $value) === 1) {
            return $value;
        }

        return ltrim($value, '/');
    }

    /**
     * Bersihkan NIP dari judul/body sebelum simpan/kirim.
     */
    public static function stripNip(string $text): string
    {
        if ($text === '') {
            return $text;
        }
        $text = preg_replace('/NIP\.?\s*\d[\d\.]*/i', '[NIP]', $text) ?? $text;
        $text = preg_replace('/\b\d{18}\b/', '[NIP]', $text) ?? $text;
        return trim($text);
    }
}

<?php

namespace App\Libraries;

use Throwable;

/**
 * Kop dokumen PDF — model HYBRID (v1.0.64).
 *
 * Default: teks terstruktur dari Pengaturan Satker (unit induk n+2/n+1
 * bila terisi + nama resmi + alamat + logo opsional). Satker yang sudah punya kop grafis resmi dapat
 * mengunggah gambar kop penuh; bila `letterhead_mode=image` dan berkas
 * kop ada, semua generator PDF memakai gambar tsb (lebar penuh konten,
 * tinggi dibatasi) dan mengabaikan kop teks.
 *
 * Kelas ini satu-satunya tempat logika kop PDF. Generator cukup
 * memanggil renderForPdf($institution) dan menaruh hasilnya di awal
 * body; CSS kop lama per-generator tidak dipakai lagi untuk mode image.
 * DOCX/Word sengaja tetap teks (cakupan fitur ini hanya PDF).
 */
class InstitutionLetterhead
{
    /**
     * @param array<string,mixed> $institution kunci: letterhead_mode, letterhead_path,
     *                                        name, address, logo_path, parent_n1, parent_n2
     *                                        (semua opsional; parent_n1/n2 = nama unit induk
     *                                        eselon n+1/n+2 dari Pengaturan Satker)
     * @param string $nameFallback nama teratas bila mode teks dan name kosong
     * @return array{mode:string, html:string, image:bool}
     */
    public static function resolve(array $institution, string $nameFallback = ''): array
    {
        $mode = strtolower(trim((string) ($institution['letterhead_mode'] ?? '')));
        $path = trim((string) ($institution['letterhead_path'] ?? ''));

        if ($mode === 'image' && $path !== '') {
            $uri = self::fileDataUri($path, WRITEPATH . 'uploads/letterheads');
            if ($uri !== '') {
                $html = '<div class="kop-image-wrap"><img class="kop-image" src="' . htmlspecialchars($uri, ENT_QUOTES, 'UTF-8') . '" alt=""></div>';

                return ['mode' => 'image', 'html' => $html, 'image' => true];
            }
        }

        $name  = trim((string) ($institution['name'] ?? ''));
        if ($name === '') {
            $name = trim($nameFallback);
        }
        // Unit induk di atas satker (urutan kop resmi: n+2, lalu n+1).
        $parentN2 = trim((string) ($institution['parent_n2'] ?? ''));
        $parentN1 = trim((string) ($institution['parent_n1'] ?? ''));
        $addr  = trim((string) ($institution['address'] ?? ''));
        $logo  = self::fileDataUri(trim((string) ($institution['logo_path'] ?? '')), null);

        $esc = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');

        $text = '';
        if ($parentN2 !== '') {
            $text .= '<div class="parent-unit">' . $esc(mb_strtoupper($parentN2)) . '</div>';
        }
        if ($parentN1 !== '') {
            $text .= '<div class="parent-unit">' . $esc(mb_strtoupper($parentN1)) . '</div>';
        }
        if ($name !== '') {
            $text .= '<div class="inst">' . $esc(mb_strtoupper($name)) . '</div>';
        }
        if ($addr !== '') {
            $text .= '<div class="addr">' . $esc($addr) . '</div>';
        }

        $inner = '';
        if ($logo !== '') {
            $inner .= '<img class="kop-logo" src="' . $esc($logo) . '" alt="">';
        }
        $inner .= '<div class="kop-text">' . $text . '</div>';

        $html = '<div class="kop kop-text-wrap"><div class="kop-row">' . $inner . '</div></div>';

        return ['mode' => 'text', 'html' => $html, 'image' => false];
    }

    /**
     * Blok HTML kop untuk PDF (mode image bila aktif & valid, else teks+logo).
     *
     * @param array<string,mixed> $institution
     */
    public static function renderForPdf(array $institution, string $nameFallback = ''): string
    {
        return self::resolve($institution, $nameFallback)['html'];
    }

    /**
     * Data URI dari berkas di writable/ dengan batas traversal.
     * $mustBeUnderDir: bila diisi, realpath harus berada di bawahnya.
     */
    public static function fileDataUri(string $relativePath, ?string $mustBeUnderDir): string
    {
        $relativePath = trim($relativePath);
        if ($relativePath === '') {
            return '';
        }
        $normalized = ltrim(str_replace('\\', '/', $relativePath), '/');
        if (str_starts_with($normalized, 'writable/')) {
            $normalized = substr($normalized, strlen('writable/'));
        }

        $base = $mustBeUnderDir !== null ? realpath($mustBeUnderDir) : null;

        $candidates = [WRITEPATH . $normalized];
        if ($mustBeUnderDir !== null) {
            $candidates[] = $mustBeUnderDir . '/' . basename($normalized);
        }

        foreach ($candidates as $file) {
            try {
                $real = realpath($file);
            } catch (Throwable $e) {
                $real = false;
            }
            if ($real === false || ! is_file($real)) {
                continue;
            }
            if ($base !== false && $base !== null && strpos($real, $base) !== 0) {
                continue;
            }

            $ext = strtolower(pathinfo($real, PATHINFO_EXTENSION));
            $mime = match ($ext) {
                'png' => 'image/png',
                'jpg', 'jpeg' => 'image/jpeg',
                'webp' => 'image/webp',
                'svg' => 'image/svg+xml',
                default => null,
            };
            if ($mime === null) {
                continue;
            }

            $data = @file_get_contents($real);
            if ($data === false || $data === '') {
                continue;
            }

            return 'data:' . $mime . ';base64,' . base64_encode($data);
        }

        return '';
    }

    /**
     * CSS bersama kop PDF. Mode image: lebar konten penuh, tinggi maks.
     * Mode teks: baris logo + nama/alamat, garis bawah ganda (pola lama).
     */
    public static function css(): string
    {
        return '.kop { margin-bottom: 10px; padding-bottom: 6px; border-bottom: 2px solid #111; }'
            . '.kop-image-wrap { text-align: center; margin-bottom: 10px; }'
            . '.kop-image { width: 100%; max-height: 44mm; object-fit: contain; }'
            . '.kop-row { display: flex; align-items: center; justify-content: center; gap: 14px; }'
            . '.kop-logo { max-height: 52px; max-width: 72px; object-fit: contain; }'
            . '.kop-text { text-align: center; }'
            . '.kop-text .inst { font-size: 15pt; font-weight: bold; text-transform: uppercase; line-height: 1.25; }'
            . '.kop-text .parent-unit { font-size: 12pt; font-weight: bold; text-transform: uppercase; line-height: 1.3; }'
            . '.kop-text .addr { font-size: 9.5pt; color: #444; margin-top: 2px; line-height: 1.35; }';
    }
}

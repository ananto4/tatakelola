<?php

/**
 * Helper nomor WhatsApp pegawai — normalisasi ke bentuk kanonik 62xxxxxxxxxx.
 *
 * Dipakai EmployeeController (input admin) dan API WA (pencocokan pengirim bot)
 * agar penyimpanan & pencocokan memakai bentuk nomor yang sama.
 */

if (! function_exists('normalize_whatsapp_number')) {
    /**
     * Normalisasi nomor WhatsApp ke digits-only berawalan negara 62.
     *
     * Menangani: "08xx" → "628xx", "+62 8xx-xxxx" → "628xxxx", "628xx" tetap,
     * "8xx" → "628xx". Non-digit dibuang.
     *
     * @return string|null Nomor kanonik (10–15 digit) atau null bila tidak wajar.
     */
    function normalize_whatsapp_number(string $raw): ?string
    {
        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '62')) {
            $norm = $digits;
        } elseif (str_starts_with($digits, '0')) {
            $norm = '62' . substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $norm = '62' . $digits;
        } else {
            // Kode negara lain / tak dikenal: simpan digits apa adanya (length-check di bawah).
            $norm = $digits;
        }

        $len = strlen($norm);
        if ($len < 10 || $len > 15) {
            return null;
        }

        return $norm;
    }
}

<?php

namespace App\Libraries;

use Throwable;

/**
 * QR Buku Tamu sebagai halaman HTML cetak (pengganti PDF Dompdf).
 *
 * QR utamanya dibuat di browser memakai JavaScript lokal
 * (public/assets/js/qrcode.min.js — pola yang sama dengan surat izin
 * cuti dan QR sesi absensi), BUKAN library PHP chillerlan: di shared
 * hosting folder vendor hasil extract kadang tidak utuh / autoloader
 * belum ter-refresh, sehingga class QROptions "not found" dan halaman
 * QR gagal total. QR dari browser tidak bergantung vendor server sama
 * sekali. Bila library PHP kebetulan tersedia (container dev),
 * qrDataUri() tetap bisa dipakai sebagai fallback server-side.
 */
class GuestbookQrHtml
{
    /**
     * Data-URI PNG dari library PHP bila tersedia; '' bila tidak
     * (pemanggil memakai QR JavaScript). Tidak pernah melempar
     * exception hanya karena class vendor tidak ada.
     */
    public function qrDataUri(string $url): string
    {
        try {
            // class_exists() dengan autoload hidup juga bisa melempar
            // ErrorException di CI4 bila berkas vendor hilang (warning
            // include diubah handler CI menjadi exception) — seluruh
            // pemeriksaan masuk try agar tidak pernah menggagalkan
            // halaman; QR utama memang digambar JavaScript.
            if (! class_exists(\chillerlan\QRCode\QRCode::class) || ! class_exists(\chillerlan\QRCode\QROptions::class)) {
                return '';
            }

            $options = new \chillerlan\QRCode\QROptions([
                'outputType'  => \chillerlan\QRCode\QRCode::OUTPUT_IMAGE_PNG,
                'eccLevel'    => \chillerlan\QRCode\QRCode::ECC_M,
                'imageBase64' => false,
                'scale'       => 8,
            ]);
            $png = (new \chillerlan\QRCode\QRCode($options))->render($url);
        } catch (Throwable $e) {
            log_message('error', 'QR buku tamu (server fallback) gagal: ' . $e->getMessage());

            return '';
        }

        return 'data:image/png;base64,' . base64_encode((string) $png);
    }

    public function formatDateTime(string $v): string
    {
        $ts = strtotime($v);
        if ($ts === false) {
            return $v;
        }
        $months = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

        return date('d', $ts) . ' ' . $months[(int) date('n', $ts)] . ' ' . date('Y', $ts) . ' pukul ' . date('H:i', $ts) . ' WITA';
    }
}

<?php

namespace App\Libraries;

use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Throwable;

/**
 * QR Buku Tamu sebagai halaman HTML cetak (pengganti PDF Dompdf).
 *
 * Dompdf di shared hosting sering gagal (font cache/temp tidak bisa
 * ditulis, memori kecil), sehingga cetak QR cukup berupa satu halaman
 * HTML A4 dengan QR besar (data-URI PNG, pola LeavePermitPdf/BmnCard)
 * dan tombol window.print() di browser petugas. QR yang sama persis
 * dengan versi PDF lama — hanya media tampilannya yang berubah.
 */
class GuestbookQrHtml
{
    public function qrDataUri(string $url): string
    {
        $options = new QROptions([
            'outputType'  => QRCode::OUTPUT_IMAGE_PNG,
            'eccLevel'    => QRCode::ECC_M,
            'imageBase64' => false,
            'scale'       => 8,
        ]);

        try {
            $png = (new QRCode($options))->render($url);
        } catch (Throwable $e) {
            log_message('error', 'QR buku tamu (HTML) gagal: ' . $e->getMessage());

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

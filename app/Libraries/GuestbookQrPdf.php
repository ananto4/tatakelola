<?php

namespace App\Libraries;

use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Dompdf\Dompdf;
use Dompdf\Options;
use Throwable;

/**
 * PDF QR Buku Tamu: selembar A4 dengan QR besar menuju form publik
 * (token sesi aktif petugas), untuk ditempel di meja resepsionis/lobby.
 * Mengikuti pola LeavePermitPdf (chillerlan QR PNG data-URI) dan
 * AttendanceReportPdf (Dompdf 3, remote dimatikan).
 */
class GuestbookQrPdf
{
    /**
     * @param array{name:string,address:string,city:string,logo_path:string} $institution
     * @return string bytes PDF
     */
    public function render(string $publicUrl, array $institution, string $expiresAt): string
    {
        $html = $this->html($publicUrl, $institution, $expiresAt);

        $options = new Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'sans-serif');

        $dompdf = new Dompdf($options);
        $dompdf->addInfo('Title', 'QR Buku Tamu — ' . ($institution['name'] ?? ''));
        $dompdf->addInfo('Author', (string) ($institution['name'] ?? 'Tata Kelola'));
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        $bytes = $dompdf->output();
        if ($bytes === false || $bytes === '') {
            throw new \RuntimeException('Gagal membuat PDF QR buku tamu.');
        }

        return $bytes;
    }

    private function html(string $publicUrl, array $institution, string $expiresAt): string
    {
        $qr    = $this->qrDataUri($publicUrl);
        $name  = htmlspecialchars((string) ($institution['name'] ?? 'Instansi'), ENT_QUOTES, 'UTF-8');
        $addr  = htmlspecialchars(trim((string) ($institution['address'] ?? '')), ENT_QUOTES, 'UTF-8');
        $city  = htmlspecialchars(trim((string) ($institution['city'] ?? '')), ENT_QUOTES, 'UTF-8');
        $exp   = htmlspecialchars($this->formatDateTime($expiresAt), ENT_QUOTES, 'UTF-8');
        $url   = htmlspecialchars($publicUrl, ENT_QUOTES, 'UTF-8');

        $kop = '<div style="text-align:center; margin-bottom:18px;">'
            . '<div style="font-size:15pt; font-weight:bold; text-transform:uppercase;">' . $name . '</div>'
            . ($addr !== '' ? '<div style="font-size:10.5pt;">' . $addr . '</div>' : '')
            . ($city !== '' ? '<div style="font-size:10.5pt;">' . $city . '</div>' : '')
            . '</div>';

        $qrImg = $qr !== ''
            ? '<img src="' . $qr . '" style="width:230pt; height:230pt;" />'
            : '<div style="width:230pt;height:230pt;border:2px solid #111;margin:0 auto;"></div>';

        return '<!doctype html><html lang="id"><head><meta charset="utf-8">'
            . '<style>body{font-family:sans-serif;color:#111;margin:36pt;}'
            . '.box{border:2px solid #111;padding:24pt;text-align:center;}'
            . 'h1{font-size:20pt;margin:6pt 0 2pt;} .sub{font-size:11pt;color:#444;}'
            . '.url{font-size:9.5pt;color:#555;word-break:break-all;margin-top:10pt;}'
            . '.exp{font-size:9.5pt;color:#b3261e;margin-top:6pt;}</style></head><body>'
            . $kop
            . '<div class="box">'
            . '<h1>BUKU TAMU DIGITAL</h1>'
            . '<div class="sub">Pindai QR code ini untuk mengisi buku tamu.<br>Posisi Anda harus berada di lingkungan kantor (radius 100 meter).</div>'
            . '<div style="margin:16pt auto 4pt;">' . $qrImg . '</div>'
            . '<div class="url">' . $url . '</div>'
            . '<div class="exp">Tautan aktif sampai: ' . $exp . ' — setelah itu minta petugas mengaktifkan kembali.</div>'
            . '</div>'
            . '</body></html>';
    }

    private function qrDataUri(string $url): string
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
            log_message('error', 'QR buku tamu gagal: ' . $e->getMessage());

            return '';
        }

        return 'data:image/png;base64,' . base64_encode((string) $png);
    }

    private function formatDateTime(string $v): string
    {
        $ts = strtotime($v);
        if ($ts === false) {
            return $v;
        }
        $months = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

        return date('d', $ts) . ' ' . $months[(int) date('n', $ts)] . ' ' . date('Y', $ts) . ' pukul ' . date('H:i', $ts) . ' WITA';
    }
}

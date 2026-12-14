<?php

namespace App\Libraries;

use App\Models\OfficeExitPermitModel;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Dompdf\Dompdf;
use Dompdf\Options;
use Throwable;

/**
 * PDF Surat Izin Keluar Kantor — A4 portrait, Dompdf server-side.
 * Pola sama StockBonPdf; seluruh isi dari snapshot office_exit_permits
 * agar dokumen tetap benar walau master pegawai berubah kemudian.
 *
 * QR verifikasi publik tertanam server-side (base64 PNG, pola sama
 * LeavePermitPdf/BmnCardPdf): memuat URL verify-exitpermit/{token}.
 * Isi QR ($verifyUrl) dihitung di html() dari $permit['verify_token'];
 * bila token kosong, QR tidak digambar (controller memastikan token
 * dibuat sebelum render untuk izin approved).
 *
 * @see ExitPermitDocx untuk versi Word dari data yang sama (tanpa QR).
 */
class ExitPermitPdf
{
    public const PAPER        = 'a4';
    public const ORIENTATION  = 'portrait';

    /**
     * @param array<string,mixed> $permit baris office_exit_permits (+ employee fields bila ada)
     * @param array{name:string,address:string,city:string,logo_path:string} $institution
     */
    public function render(array $permit, array $institution): string
    {
        $html = $this->html($permit, $institution);

        $options = new Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', false);

        $dompdf = new Dompdf($options);
        $dompdf->addInfo('Title', 'Surat Izin Keluar Kantor — ' . trim((string) ($permit['snapshot_employee_name'] ?? '')));
        $dompdf->addInfo('Author', (string) ($institution['name'] ?? ''));
        $dompdf->addInfo('Subject', 'Surat Izin Keluar Kantor');
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper(self::PAPER, self::ORIENTATION);
        $dompdf->render();

        $bytes = $dompdf->output();
        if ($bytes === false || $bytes === '') {
            throw new \RuntimeException('Gagal membuat PDF surat izin keluar.');
        }

        return $bytes;
    }

    /** @param array{name:string,address:string,city:string,logo_path:string} $institution */
    private function html(array $permit, array $institution): string
    {
        $esc     = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $fmtDate = static fn (?string $d): string => LeaveFormDocx::formatDate((string) ($d ?? ''));

        $verifyToken = trim((string) ($permit['verify_token'] ?? ''));
        $verifyUrl   = $verifyToken !== '' ? site_url('verify-exitpermit/' . $verifyToken) : '';
        $qrDataUri   = $verifyUrl !== '' ? $this->qrDataUri($verifyUrl) : '';

        $instName = trim((string) ($institution['name'] ?? ''));
        $instAddr = trim((string) ($institution['address'] ?? ''));
        $logoUri  = $this->logoDataUri((string) ($institution['logo_path'] ?? ''));

        $kop = '';
        if ($instName !== '') {
            $kop .= '<div class="kop-name">' . $esc(mb_strtoupper($instName)) . '</div>';
        }
        if ($instAddr !== '') {
            $kop .= '<div class="kop-addr">' . $esc($instAddr) . '</div>';
        }
        $kop .= '<div class="kop-sep"></div>';
        $logoHtml = $logoUri !== '' ? '<img class="logo" src="' . $logoUri . '" alt="">' : '';

        $typeLbl  = OfficeExitPermitModel::typeLabels()[(string) ($permit['type'] ?? '')] ?? (string) ($permit['type'] ?? '-');
        $catLbl   = OfficeExitPermitModel::categoryLabels()[(string) ($permit['category'] ?? '')] ?? (string) ($permit['category'] ?? '-');
        $status   = (string) ($permit['status'] ?? '');
        $statusLbl = OfficeExitPermitModel::statusLabels()[$status] ?? $status;

        $exitTime = substr((string) ($permit['exit_time'] ?? ''), 0, 5);
        $returnTime = substr((string) ($permit['expected_return_time'] ?? ''), 0, 5);
        $window = $exitTime !== '' ? $exitTime : '-';
        if (($permit['type'] ?? '') === 'sementara' && $returnTime !== '') {
            $window .= ' s/d ' . $returnTime;
        } elseif (($permit['type'] ?? '') === 'pulang_awal') {
            $window .= ' (pulang)';
        }

        $employeeLine = trim((string) ($permit['snapshot_employee_name'] ?? ''));
        if (! empty($permit['snapshot_position_name'])) {
            $employeeLine .= ' — ' . trim((string) $permit['snapshot_position_name']);
        }
        if (! empty($permit['snapshot_work_unit_name'])) {
            $employeeLine .= ' (' . trim((string) $permit['snapshot_work_unit_name']) . ')';
        }

        $body = '<div class="title">SURAT IZIN KELUAR KANTOR</div>'
            . '<table class="meta">'
            . '<tr><td class="k">Tanggal Izin</td><td>: ' . $esc($fmtDate($permit['exit_date'] ?? '')) . '</td>'
            . '<td class="k">Jam Keluar</td><td>: ' . $esc($window) . ' WITA</td></tr>'
            . '<tr><td class="k">Pegawai</td><td colspan="3">: ' . $esc($employeeLine !== '' ? $employeeLine : '—')
            . (! empty($permit['snapshot_employee_nip']) ? ' &bull; NIP. ' . $esc((string) $permit['snapshot_employee_nip']) : '') . '</td></tr>'
            . '<tr><td class="k">Jenis / Keperluan</td><td colspan="3">: ' . $esc($typeLbl) . ' &bull; ' . $esc($catLbl) . '</td></tr>'
            . '<tr><td class="k">Tujuan</td><td colspan="3">: ' . $esc(trim((string) ($permit['destination'] ?? '')) !== '' ? (string) $permit['destination'] : '—') . '</td></tr>'
            . '<tr><td class="k">Alasan</td><td colspan="3">: ' . $esc(trim((string) ($permit['reason'] ?? '')) !== '' ? (string) $permit['reason'] : '—') . '</td></tr>'
            . '<tr><td class="k">Status</td><td colspan="3">: ' . $esc($statusLbl !== '' ? $statusLbl : '—') . '</td></tr>'
            . '</table>'
            . '<p class="note">Surat ini diterbitkan berdasarkan persetujuan atasan langsung dan berlaku hanya pada tanggal dan jam sebagaimana tercantum di atas. Pegawai wajib kembali ke kantor sesuai waktu yang disetujui (untuk izin sementara).</p>'
            . ($qrDataUri !== '' ? '<div class="verify"><img class="qr" src="' . $esc($qrDataUri) . '" alt="QR Verifikasi"><div class="qr-caption">Pindai untuk verifikasi keaslian surat ini</div><div class="qr-url">' . $esc($verifyUrl) . '</div></div>' : '')
            . '<div class="sign-grid">'
            . '<div class="sign"><div>Pegawai yang Bersangkutan,</div><div class="sign-space"></div>'
            . '<div class="sign-name">' . $esc((string) ($permit['snapshot_employee_name'] ?? '…………………………')) . '</div>'
            . (! empty($permit['snapshot_employee_nip']) ? '<div>NIP. ' . $esc((string) $permit['snapshot_employee_nip']) . '</div>' : '') . '</div>'
            . '<div class="sign"><div>Menyetujui, Atasan Langsung,</div><div class="sign-space"></div>'
            . '<div class="sign-name">' . $esc((string) ($permit['snapshot_supervisor_name'] ?? '…………………………')) . '</div>'
            . (! empty($permit['snapshot_supervisor_nip']) ? '<div>NIP. ' . $esc((string) $permit['snapshot_supervisor_nip']) . '</div>' : '') . '</div>'
            . '</div>';

        $css = '<style>'
            . '@page { margin: 14mm 14mm 12mm 14mm; }'
            . 'body { font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: #111; margin: 0; }'
            . '.logo { position: absolute; left: 0; top: 0; width: 62px; height: 62px; object-fit: contain; }'
            . '.kop-wrap { position: relative; text-align: center; margin-left: 70px; margin-right: 70px; }'
            . '.kop-name { font-size: 16pt; font-weight: bold; text-transform: uppercase; }'
            . '.kop-addr { font-size: 9.5pt; color: #222; margin-top: 2px; }'
            . '.kop-sep { border-top: 2.5px solid #111; margin-top: 8px; padding-top: 1px; border-bottom: 1px solid #111; height: 2px; }'
            . '.title { text-align: center; font-size: 15pt; font-weight: bold; margin: 18px 0 4px 0; letter-spacing: 0.3px; }'
            . '.subtitle { text-align: center; font-size: 10.5pt; margin-bottom: 16px; }'
            . 'table.meta { width: 100%; border-collapse: collapse; margin-bottom: 10px; }'
            . 'table.meta td { padding: 4px 6px; vertical-align: top; }'
            . 'table.meta td.k { width: 22%; font-weight: bold; }'
            . '.note { font-size: 9.5pt; color: #333; margin: 10px 0 4px 0; text-align: justify; }'
            . '.verify { margin-top: 10px; }'
            . '.qr { width: 84px; height: 84px; border: 1px solid #999; padding: 2px; background: #fff; }'
            . '.qr-caption { font-size: 8pt; color: #444; margin-top: 3px; }'
            . '.qr-url { font-size: 7.5pt; color: #555; word-break: break-all; margin-top: 2px; }'
            . '.sign-grid { display: table; width: 100%; margin-top: 34px; }'
            . '.sign { display: table-cell; width: 50%; text-align: center; vertical-align: top; padding: 0 12px; }'
            . '.sign-space { height: 64px; }'
            . '.sign-name { font-weight: bold; text-decoration: underline; }'
            . '</style>';

        return '<!doctype html><html><head><meta charset="utf-8">' . $css . '</head><body>'
            . $logoHtml
            . '<div class="kop-wrap">' . $kop . '</div>'
            . $body
            . '</body></html>';
    }

    private function qrDataUri(string $url): string
    {
        $options = new QROptions([
            'outputType'  => QRCode::OUTPUT_IMAGE_PNG,
            'eccLevel'    => QRCode::ECC_M,
            'imageBase64' => false,
            'scale'       => 6,
        ]);

        try {
            $png = (new QRCode($options))->render($url);
        } catch (Throwable $e) {
            log_message('error', 'QR izin keluar gagal: ' . $e->getMessage());

            return '';
        }

        return 'data:image/png;base64,' . base64_encode((string) $png);
    }

    private function logoDataUri(string $relativePath): string
    {
        $relativePath = trim($relativePath);
        if ($relativePath === '') {
            return '';
        }
        $candidates = [
            WRITEPATH . ltrim($relativePath, '/'),
            WRITEPATH . 'uploads/branding/' . basename($relativePath),
        ];
        foreach ($candidates as $file) {
            if (! is_file($file)) {
                continue;
            }
            $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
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
            $data = @file_get_contents($file);
            if ($data === false || $data === '') {
                continue;
            }
            return 'data:' . $mime . ';base64,' . base64_encode($data);
        }
        return '';
    }
}

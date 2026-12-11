<?php

namespace App\Libraries;

use App\Models\LeavePermitModel;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Dompdf\Dompdf;
use Dompdf\Options;
use Throwable;

/**
 * Membangun PDF Surat Izin Cuti dengan format mengikuti Formulir Word
 * (LeaveFormDocx): kop satker, judul, tabel data, blok keputusan, tanda tangan.
 *
 * QR Code verifikasi tertanam DALAM file PDF (server-side, base64 PNG),
 * bukan digambar JavaScript browser. Logo satker (bila ada di writable)
 * juga tertanam sebagai data URI agar PDF self-contained.
 *
 * File disimpan privat di writable/uploads/permits/{id}.pdf dan SHA-256
 * dicatat ke leave_permits.pdf_sha256_hash untuk bukti integritas.
 */
class LeavePermitPdf
{
    private LeavePermitModel $permits;

    public function __construct()
    {
        $this->permits = new LeavePermitModel();
    }

    /**
     * Generate (atau regenerate) PDF untuk permit yang sudah terbit.
     *
     * @param array<string,mixed> $permit baris leave_permits
     * @param array<string,mixed> $request baris leave_requests (+ leave_type_name, employee fields)
     * @param array<string,mixed> $signatory ['name' => ?, 'nip' => ?]
     * @param array<string,mixed> $institution ['name' =>, 'address' =>, 'city' =>, 'logo_path' =>]
     * @param string $verifyUrl URL publik verifikasi (isi QR)
     * @return array{path:string, sha256:string, size:int}
     */
    public function renderAndStore(array $permit, array $request, array $signatory, array $institution, string $verifyUrl): array
    {
        $qrDataUri = $this->qrDataUri($verifyUrl);
        $logoDataUri = $this->logoDataUri((string) ($institution['logo_path'] ?? ''));

        $html = $this->html($permit, $request, $signatory, $institution, $qrDataUri, $logoDataUri, $verifyUrl);

        $paper = strtoupper((string) env('leave.formPaper', 'A4'));
        if (! in_array($paper, ['A4', 'F4'], true)) {
            $paper = 'A4';
        }

        $options = new Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', false);

        $dompdf = new Dompdf($options);
        $dompdf->addInfo('Title', 'Surat Izin Cuti ' . (string) ($permit['permit_number'] ?? ''));
        $dompdf->addInfo('Author', (string) ($institution['name'] ?? ''));
        $dompdf->addInfo('Subject', 'Surat Izin Cuti ' . (string) ($request['request_number'] ?? ''));
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper($paper);
        $dompdf->render();

        $bytes = $dompdf->output();
        if ($bytes === false || $bytes === '') {
            throw new \RuntimeException('Gagal membuat PDF surat izin cuti.');
        }

        $dir = WRITEPATH . 'uploads/permits';
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $filename = (int) $permit['id'] . '.pdf';
        $path = $dir . '/' . $filename;
        if (file_put_contents($path, $bytes) === false) {
            throw new \RuntimeException('Gagal menyimpan file PDF surat izin cuti.');
        }
        @chmod($path, 0644);

        $sha256 = hash('sha256', $bytes);

        $this->permits->update((int) $permit['id'], [
            'pdf_file_path'   => 'writable/uploads/permits/' . $filename,
            'pdf_sha256_hash' => $sha256,
        ]);

        return [
            'path'   => $path,
            'sha256' => $sha256,
            'size'   => strlen($bytes),
        ];
    }

    /** Path PDF tersimpan, atau null bila belum pernah digenerate. */
    public function storedPath(array $permit): ?string
    {
        $rel = trim((string) ($permit['pdf_file_path'] ?? ''));
        if ($rel === '') {
            return null;
        }
        // Hanya izinkan path relatif di dalam writable/uploads/permits/
        $base = realpath(WRITEPATH . 'uploads/permits');
        if ($base === false) {
            return null;
        }
        $full = realpath(WRITEPATH . ltrim($rel, '/'));
        if ($full === false || strpos($full, $base) !== 0 || ! is_file($full)) {
            return null;
        }

        return $full;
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
            log_message('error', 'QR permit gagal: ' . $e->getMessage());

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
                'png'   => 'image/png',
                'jpg', 'jpeg' => 'image/jpeg',
                'webp'  => 'image/webp',
                'svg'   => 'image/svg+xml',
                default => null,
            };
            if ($mime === null) {
                continue;
            }
            $data = file_get_contents($file);
            if ($data === false || $data === '') {
                continue;
            }

            return 'data:' . $mime . ';base64,' . base64_encode($data);
        }

        return '';
    }

    /**
     * @param array<string,mixed> $permit
     * @param array<string,mixed> $request
     * @param array<string,mixed> $signatory
     * @param array<string,mixed> $institution
     */
    private function html(array $permit, array $request, array $signatory, array $institution, string $qrDataUri, string $logoDataUri, string $verifyUrl): string
    {
        $fmt = static fn (?string $d): string => LeaveFormDocx::formatDate($d);
        $esc = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

        $instName = trim((string) ($institution['name'] ?? '')) ?: 'Satuan Kerja';
        $instAddr = trim((string) ($institution['address'] ?? ''));
        $instCity = trim((string) ($institution['city'] ?? ''));
        $cityLine = $instCity !== '' ? $instCity : 'Tempat';
        $issuedText = $fmt((string) ($permit['issued_date'] ?? date('Y-m-d'))) ?: '-';

        $permitNumber = (string) ($permit['permit_number'] ?? '-');
        $requestNumber = (string) ($request['request_number'] ?? '-');
        $employeeName = (string) ($request['display_name'] ?? $request['full_name'] ?? '-');
        $employeeNip = (string) ($request['nip'] ?? '-');
        $position = trim((string) ($request['snapshot_position_name'] ?? ''));
        $unit = trim((string) ($request['snapshot_work_unit_name'] ?? ''));
        $leaveType = (string) ($request['leave_type_name'] ?? '-');
        $startText = $fmt((string) ($request['start_date'] ?? '')) ?: '-';
        $endText = $fmt((string) ($request['end_date'] ?? '')) ?: '-';
        $days = (string) ($request['working_days_count'] ?? '-');
        $reason = trim((string) ($request['reason'] ?? '')) ?: '-';
        $address = trim((string) ($request['leave_address'] ?? '')) ?: '-';
        $phone = trim((string) ($request['phone_number'] ?? '')) ?: '-';

        $sigPos = trim((string) ($permit['signatory_position_snapshot'] ?? '')) ?: 'Pejabat Berwenang';
        $sigName = trim((string) ($signatory['name'] ?? '')) ?: '-';
        $sigNip = trim((string) ($signatory['nip'] ?? ''));

        $status = (string) ($permit['document_status'] ?? 'ACTIVE');

        $logoHtml = $logoDataUri !== ''
            ? '<img class="logo" src="' . $esc($logoDataUri) . '" alt="">'
            : '';

        $qrHtml = $qrDataUri !== ''
            ? '<img class="qr" src="' . $esc($qrDataUri) . '" alt="QR Verifikasi">'
            : '<div class="qr-missing">QR tidak tersedia</div>';

        $revokedHtml = '';
        if ($status === 'REVOKED') {
            $revokedHtml = '<div class="revoked">SURAT INI TELAH DICABUT — TIDAK BERLAKU</div>';
        }

        return <<<HTML
<!doctype html>
<html lang="id"><head><meta charset="utf-8">
<style>
  @page { margin: 2cm 2cm 1.8cm 2cm; }
  body { font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: #111; margin: 0; }
  .kop { text-align: center; border-bottom: 3px double #111; padding-bottom: 10px; margin-bottom: 14px; }
  .kop .logo { width: 64px; height: 64px; }
  .kop .inst { font-size: 14pt; font-weight: bold; text-transform: uppercase; margin-top: 4px; }
  .kop .addr { font-size: 9pt; color: #333; margin-top: 2px; }
  .title { text-align: center; margin: 16px 0 6px 0; }
  .title h1 { font-size: 13pt; text-decoration: underline; text-transform: uppercase; margin: 0; }
  .title .no { margin-top: 4px; font-size: 11pt; }
  .revoked { border: 2px solid #b91c1c; color: #b91c1c; font-weight: bold; text-align: center; padding: 6px; margin: 10px 0; }
  p { line-height: 1.6; text-align: justify; margin: 6px 0; }
  table.data { width: 100%; border-collapse: collapse; margin: 10px 0; }
  table.data td { padding: 4px 6px; vertical-align: top; }
  table.data td.k { width: 170px; }
  .sign { width: 100%; margin-top: 28px; }
  .sign td { vertical-align: top; }
  .qr-box { text-align: center; width: 150px; }
  .qr { width: 110px; height: 110px; border: 1px solid #999; padding: 4px; background: #fff; }
  .qr-missing { border: 1px dashed #999; padding: 10px; font-size: 8pt; color: #666; }
  .qr-caption { font-size: 8pt; color: #444; margin-top: 4px; }
  .sig-space { height: 64px; }
  .sig-name { font-weight: bold; text-decoration: underline; }
  .sig-nip { margin-top: 2px; }
  .footer-note { font-size: 8pt; color: #555; margin-top: 18px; text-align: center; }
</style>
</head><body>
  <div class="kop">
    $logoHtml
    <div class="inst">{$esc($instName)}</div>
    <div class="addr">{$esc($instAddr)}</div>
  </div>

  <div class="title">
    <h1>Surat Izin Cuti</h1>
    <div class="no">Nomor: {$esc($permitNumber)}</div>
  </div>

  $revokedHtml

  <p>Berdasarkan pengajuan cuti nomor <strong>{$esc($requestNumber)}</strong>, dengan ini diberikan
  izin cuti kepada pegawai berikut:</p>

  <table class="data">
    <tr><td class="k">Nama</td><td>: {$esc($employeeName)}</td></tr>
    <tr><td class="k">NIP</td><td>: {$esc($employeeNip)}</td></tr>
    <tr><td class="k">Jabatan</td><td>: {$esc($position !== '' ? $position : '-')}</td></tr>
    <tr><td class="k">Unit Kerja</td><td>: {$esc($unit !== '' ? $unit : '-')}</td></tr>
    <tr><td class="k">Jenis Cuti</td><td>: {$esc($leaveType)}</td></tr>
    <tr><td class="k">Masa Cuti</td><td>: {$esc($startText)} s.d. {$esc($endText)} ({$esc($days)} hari kerja)</td></tr>
    <tr><td class="k">Alasan Cuti</td><td>: {$esc($reason)}</td></tr>
    <tr><td class="k">Alamat Selama Cuti</td><td>: {$esc($address)}</td></tr>
    <tr><td class="k">Telepon</td><td>: {$esc($phone)}</td></tr>
    <tr><td class="k">Tanggal Terbit</td><td>: {$esc($issuedText)}</td></tr>
  </table>

  <p>Selama menjalani cuti, yang bersangkutan agar menjaga nama baik instansi dan dapat dihubungi kembali
  apabila diperlukan. Demikian surat izin ini diterbitkan untuk dipergunakan sebagaimana mestinya.</p>

  <table class="sign">
    <tr>
      <td class="qr-box">
        $qrHtml
        <div class="qr-caption">Pindai untuk verifikasi keaslian surat</div>
      </td>
      <td style="width: 260px;">
        <div>{$esc($cityLine)}, {$esc($issuedText)}</div>
        <div>{$esc($sigPos)},</div>
        <div class="sig-space"></div>
        <div class="sig-name">{$esc($sigName)}</div>
        <div class="sig-nip">{$esc($sigNip !== '' ? 'NIP. ' . $sigNip : 'NIP. ........................')}</div>
      </td>
    </tr>
  </table>

  <div class="footer-note">Dokumen elektronik sistem {$esc($instName)}. Verifikasi: {$esc($verifyUrl)}</div>
</body></html>
HTML;
    }
}

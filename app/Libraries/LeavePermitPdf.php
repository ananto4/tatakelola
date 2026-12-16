<?php

namespace App\Libraries;

use App\Models\LeavePermitModel;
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
     * Bila Dompdf tidak tersedia di hosting (vendor tidak utuh), method
     * melempar RuntimeException dengan petunjuk perbaikan upload vendor
     * dompdf — PDF tersimpan palsu tidak pernah ditulis, hash SHA-256
     * tidak pernah ditimpa. Controller memakai storedPath() untuk
     * mengunduh PDF lama yang sudah ada.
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
        $paper = self::paperOf($permit);
        $qrDataUri = $this->qrDataUri($verifyUrl);
        $html = $this->html($permit, $request, $signatory, $institution, $qrDataUri, $verifyUrl, $paper);

        $result = DompdfRenderer::render(
            $html,
            'Surat Izin Cuti ' . (string) ($permit['permit_number'] ?? ''),
            (string) ($institution['name'] ?? ''),
            'Surat Izin Cuti ' . (string) ($request['request_number'] ?? ''),
            $paper,
            'portrait'
        );

        if (! $result['isPdf']) {
            throw new \RuntimeException(
                'Pembuat PDF server (Dompdf) tidak tersedia di hosting ini. '
                . 'Unggah ulang folder vendor/dompdf dari paket aplikasi, lalu coba lagi. '
                . 'PDF yang sudah tersimpan sebelumnya tetap dapat diunduh.'
            );
        }

        $bytes = $result['output'];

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

    /** Pilihan kertas tersimpan per permit (F4 folio default; A4 bila dipilih petugas). */
    public static function paperOf(array $permit): string
    {
        return LeavePermitService::normalizePaper((string) ($permit['pdf_paper'] ?? 'F4'));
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
        try {
            // Guard vendor chillerlan: class_exists ber-autoload bisa
            // melempar ErrorException di CI4 bila berkas vendor hilang
            // di shared hosting — jadi seluruh badan masuk try/catch.
            // QR kegagalan -> '' (gambar QR absen, URL verifikasi tetap
            // tercetak di dokumen); PDF tidak pernah gagal karena QR.
            if (! class_exists(\chillerlan\QRCode\QRCode::class) || ! class_exists(\chillerlan\QRCode\QROptions::class)) {
                return '';
            }

            $options = new \chillerlan\QRCode\QROptions([
                'outputType'  => \chillerlan\QRCode\QRCode::OUTPUT_IMAGE_PNG,
                'eccLevel'    => \chillerlan\QRCode\QRCode::ECC_M,
                'imageBase64' => false,
                'scale'       => 6,
            ]);
            $png = (new \chillerlan\QRCode\QRCode($options))->render($url);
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
    private function html(array $permit, array $request, array $signatory, array $institution, string $qrDataUri, string $verifyUrl, string $paper = 'F4'): string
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
        $tenure = trim((string) ($request['tenure'] ?? ''));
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

        $qrHtml = $qrDataUri !== ''
            ? '<img class="qr" src="' . $esc($qrDataUri) . '" alt="QR Verifikasi">'
            : '<div class="qr-missing">QR tidak tersedia</div>';

        $revokedHtml = '';
        if ($status === 'REVOKED') {
            $revokedHtml = '<div class="revoked">SURAT INI TELAH DICABUT — TIDAK BERLAKU</div>';
        }

        // ---- Seksi II: jenis cuti (centang mengikuti kode Word) ----
        $typeNo = ['CT' => 1, 'CB' => 2, 'CS' => 3, 'CM' => 4, 'CAP' => 5, 'CLTN' => 6];
        $selType = $typeNo[strtoupper((string) ($request['leave_type_code'] ?? ''))] ?? 0;
        $typeLabels = [
            1 => 'Cuti Tahunan', 2 => 'Cuti Besar', 3 => 'Cuti Sakit',
            4 => 'Cuti Melahirkan', 5 => 'Cuti Karena Alasan Penting', 6 => 'Cuti di Luar Tanggungan Negara',
        ];
        $check = static fn (bool $on): string => $on ? 'X' : '';
        $ln = static fn (string $v): string => trim($v) !== '' ? $esc($v) : '…………………………';

        // ---- Seksi V: catatan cuti ----
        $bal = $request['balances'] ?? [];
        $balRow = static function (int $i) use ($bal, $esc): string {
            $b = $bal[$i] ?? ['label' => '', 'sisa' => '', 'ket' => ''];

            return '<tr><td>' . $esc((string) ($b['label'] ?? '')) . '</td><td style="text-align:center;">'
                . $esc((string) ($b['sisa'] ?? '')) . '</td><td>' . $esc((string) ($b['ket'] ?? '')) . '</td></tr>';
        };

        // ---- Seksi VII & VIII: keputusan ----
        $decisionCell = static function (array $s, string $key) use ($check): string {
            return '<td class="chk">' . $check(($s['decision'] ?? '') === $key) . '</td>';
        };
        $sigCell = static function (string $name, string $nip, string $notes = '') use ($esc): string {
            $o = '<td class="sigcell">';
            if ($notes !== '') {
                $o .= '<div class="sig-notes"><em>Alasan / catatan:</em><br>' . $esc($notes) . '</div>';
            }
            $o .= '<div class="sig-space"></div>'
                . '<div class="sig-name">(' . $esc($name !== '' ? $name : '………………………………..…………') . ')</div>'
                . '<div class="sig-nip">NIP. ' . $esc($nip !== '' ? $nip : '…………………………') . '</div></td>';

            return $o;
        };

        $supervisor = $request['supervisor'] ?? [];
        $approver = $request['approver'] ?? [];

        $headBlock = '<div class="head-block">'
            . '<div>' . $esc($cityLine) . ', ' . $esc($issuedText) . '</div>'
            . '<div>Kepada</div><div>Yth. ' . $esc($sigPos) . '</div><div>di</div><div class="head-place">Tempat</div>'
            . '</div>';

        // Skala per kertas: F4 (folio) = layout normal; A4 lebih pendek,
        // jadi font & ruang dikecilkan agar tetap pas 1 halaman.
        $compact = strtoupper($paper) === 'A4';
        $px = static function (float $px, float $factor = 1.0): string {
            return ((string) (int) round($px * $factor)) . 'px';
        };
        $f  = $compact ? 0.82 : 1.0;
        $bodyFs   = $px(9, $f) === '9px' ? '9pt' : '8.5pt';
        $cellFs   = $compact ? '8.5pt' : '9.5pt';
        $headFs   = $compact ? '9pt' : '10pt';
        $titleFs  = $compact ? '11pt' : '12pt';
        $smallFs  = $compact ? '7.5pt' : '8.5pt';
        $padY     = $compact ? '1px' : '2px';
        $tallH    = $compact ? '12px' : '18px';
        $sigHMt   = $compact ? '20px' : '26px';
        $sigHCell = $compact ? '14px' : '20px';
        $qrPx     = $compact ? '52px' : '64px';
        $pageRule = $compact
            ? '@page { margin: 0.6cm 0.9cm 0.4cm 0.9cm; size: A4 portrait; }'
            : '@page { margin: 0.7cm 1.0cm 0.5cm 1.0cm; size: F4 portrait; }';
        unset($px);

        return <<<HTML
<!doctype html>
<html lang="id"><head><meta charset="utf-8">
<style>
  {$pageRule}
  body { font-family: Arial, Helvetica, sans-serif; font-size: {$bodyFs}; color: #111; margin: 0; line-height: 1.22; }
  .head-block { margin-left: 55%; font-size: {$headFs}; line-height: 1.3; margin-bottom: 2px; }
  .head-place { padding-left: 2.2em; }
  .title { text-align: center; margin: 6px 0 4px 0; }
  .title h1 { font-size: {$titleFs}; text-transform: uppercase; margin: 0; }
  .title .no { margin-top: 2px; font-size: 10pt; }
  .revoked { border: 2px solid #b91c1c; color: #b91c1c; font-weight: bold; text-align: center; padding: 4px; margin: 6px 0; }
  table.form { width: 100%; border-collapse: collapse; table-layout: fixed; }
  table.form td { border: 1px solid #111; padding: {$padY} 5px; vertical-align: middle; font-size: {$cellFs}; line-height: 1.28; }
  tr.sect td { font-weight: bold; padding: 3px 5px 3px 18px; }
  .chk { text-align: center; font-size: 12pt; width: 44px; }
  .small { font-size: {$smallFs}; }
  .strike { text-decoration: line-through; }
  .tall td { height: {$tallH}; }
  .sig-space { height: {$sigHMt}; }
  .sigcell { vertical-align: top; }
  .sigcell .sig-space { height: {$sigHCell}; }
  .sigcell .sig-name, .sigcell .sig-nip { text-align: center; line-height: 1.3; }
  .sigcell .sig-name { font-weight: bold; }
  .sig-notes { font-size: 9pt; margin-bottom: 2px; line-height: 1.3; }
  .verify { width: 100%; margin-top: 5px; border-top: 1px solid #999; padding-top: 4px; }
  .verify td { vertical-align: top; }
  .qr-box { width: 150px; text-align: center; }
  .qr { width: {$qrPx}; height: {$qrPx}; border: 1px solid #999; padding: 2px; background: #fff; }
  .qr-missing { border: 1px dashed #999; padding: 8px; font-size: 8pt; color: #666; }
  .qr-caption { font-size: 7.5pt; color: #444; margin-top: 3px; }
  .verify .vtext { font-size: 8pt; color: #444; line-height: 1.5; }
  .vurl { word-wrap: break-word; font-size: 7.5pt; }
</style>
</head><body>
  $headBlock

  <div class="title">
    <h1>Surat Izin Cuti</h1>
    <div class="no">Nomor: {$esc($permitNumber)}</div>
  </div>

  $revokedHtml

  <table class="form">
    <tr class="sect"><td colspan="12">I.&emsp;DATA&nbsp;&nbsp;PEGAWAI</td></tr>
    <tr>
      <td colspan="2">Nama</td><td colspan="5">{$ln($employeeName)}</td>
      <td colspan="2">NIP</td><td colspan="3">{$ln($employeeNip)}</td>
    </tr>
    <tr>
      <td colspan="2">Jabatan</td><td colspan="5">{$ln($position)}</td>
      <td colspan="2">Masa Kerja</td><td colspan="3">{$ln($tenure)}</td>
    </tr>
    <tr><td colspan="2">Unit Kerja</td><td colspan="10">{$ln($unit)}</td></tr>

    <tr class="sect"><td colspan="12">II.&emsp;JENIS CUTI YANG DIAMBIL</td></tr>
    <tr>
      <td colspan="5">1.&emsp;Cuti Tahunan</td><td class="chk">{$check($selType === 1)}</td>
      <td colspan="5">2.&emsp;Cuti Besar</td><td class="chk">{$check($selType === 2)}</td>
    </tr>
    <tr>
      <td colspan="5">3.&emsp;Cuti Sakit</td><td class="chk">{$check($selType === 3)}</td>
      <td colspan="5">4.&emsp;Cuti Melahirkan</td><td class="chk">{$check($selType === 4)}</td>
    </tr>
    <tr>
      <td colspan="5">5.&emsp;Cuti Karena Alasan Penting</td><td class="chk">{$check($selType === 5)}</td>
      <td colspan="5">6.&emsp;Cuti di Luar Tanggungan Negara</td><td class="chk">{$check($selType === 6)}</td>
    </tr>

    <tr class="sect"><td colspan="12">III.&emsp;ALASAN CUTI</td></tr>
    <tr class="tall"><td colspan="12">{$esc($reason)}</td></tr>

    <tr class="sect"><td colspan="12">IV.&emsp;LAMANYA CUTI</td></tr>
    <tr>
      <td colspan="2" class="small">Selama</td>
      <td colspan="3" class="small">{$esc($days)} hari</td>
      <td colspan="2" class="small">Mulai Tanggal</td>
      <td colspan="2" class="small">{$esc($startText)}</td>
      <td class="small" style="text-align:center;">s/d</td>
      <td colspan="2" class="small">{$esc($endText)}</td>
    </tr>

    <tr class="sect"><td colspan="12">V.&emsp;CATATAN&nbsp;&nbsp;CUTI</td></tr>
    <tr>
      <td colspan="5">1.&emsp;CUTI TAHUNAN</td>
      <td colspan="6">2.&emsp;CUTI BESAR</td><td></td>
    </tr>
    <tr>
      <td>Tahun</td><td>Sisa</td><td colspan="3">Keterangan</td>
      <td colspan="6"><span class="small">3.&emsp;CUTI SAKIT</span></td><td></td>
    </tr>
    <tr>
      <td>{$esc((string) ($bal[0]['label'] ?? ''))}</td><td style="text-align:center;">{$esc((string) ($bal[0]['sisa'] ?? ''))}</td><td colspan="3" class="small">{$esc((string) ($bal[0]['ket'] ?? ''))}</td>
      <td colspan="6"><span class="small">4.&emsp;CUTI MELAHIRKAN</span></td><td></td>
    </tr>
    <tr>
      <td>{$esc((string) ($bal[1]['label'] ?? ''))}</td><td style="text-align:center;">{$esc((string) ($bal[1]['sisa'] ?? ''))}</td><td colspan="3" class="small">{$esc((string) ($bal[1]['ket'] ?? ''))}</td>
      <td colspan="6"><span class="small">5.&emsp;CUTI KARENA ALASAN PENTING</span></td><td></td>
    </tr>
    <tr>
      <td>{$esc((string) ($bal[2]['label'] ?? ''))}</td><td style="text-align:center;">{$esc((string) ($bal[2]['sisa'] ?? ''))}</td><td colspan="3" class="small">{$esc((string) ($bal[2]['ket'] ?? ''))}</td>
      <td colspan="6"><span class="small">6.&emsp;CUTI DI LUAR TANGGUNGAN NEGARA</span></td><td></td>
    </tr>

    <tr class="sect"><td colspan="12">VI.&emsp;ALAMAT SELAMA MENJALANKAN CUTI</td></tr>
    <tr class="tall">
      <td colspan="6" rowspan="2" style="vertical-align:top;">{$esc($address)}</td>
      <td colspan="2">TELP</td><td colspan="4">{$ln($phone)}</td>
    </tr>
    <tr>
      <td colspan="6" class="sigcell" style="border-left:1px solid #111;">
        <div style="text-align:center;">Hormat Saya,</div>
        <div class="sig-space"></div>
        <div class="sig-name">({$ln($employeeName)})</div>
        <div class="sig-nip">NIP. {$ln($employeeNip)}</div>
      </td>
    </tr>

    <tr class="sect"><td colspan="12">VII.&emsp;PERTIMBANGAN ATASAN LANGSUNG</td></tr>
    <tr>
      <td colspan="3" style="text-align:center;" class="small"><strong>DISETUJUI</strong></td>
      <td colspan="3" style="text-align:center;" class="small"><strong>PERUBAHAN</strong></td>
      <td colspan="3" style="text-align:center;" class="small"><strong>DITANGGUHKAN</strong></td>
      <td colspan="3" style="text-align:center;" class="small"><strong>TIDAK DISETUJUI</strong></td>
    </tr>
    <tr><td colspan="3" class="chk">{$check(($supervisor['decision'] ?? '') === 'approved')}</td><td colspan="3" class="chk">{$check(($supervisor['decision'] ?? '') === 'change')}</td><td colspan="3" class="chk">{$check(($supervisor['decision'] ?? '') === 'postponed')}</td><td colspan="3" class="chk">{$check(($supervisor['decision'] ?? '') === 'rejected')}</td></tr>
    <tr>
      <td colspan="6" class="sigcell">
        <div class="sig-notes"><em>Alasan / catatan:</em><br>{$esc((string) ($supervisor['notes'] ?? ''))}</div>
      </td>
      <td colspan="6" class="sigcell">
        <div class="sig-space"></div>
        <div class="sig-name">({$ln((string) ($supervisor['name'] ?? ''))})</div>
        <div class="sig-nip">NIP. {$ln((string) ($supervisor['nip'] ?? ''))}</div>
      </td>
    </tr>

    <tr class="sect"><td colspan="12">VIII.&emsp;KEPUTUSAN PEJABAT YANG BERWENANG MEMBERIKAN CUTI</td></tr>
    <tr>
      <td colspan="3" style="text-align:center;" class="small"><strong>DISETUJUI</strong></td>
      <td colspan="3" style="text-align:center;" class="small"><strong>PERUBAHAN</strong></td>
      <td colspan="3" style="text-align:center;" class="small"><strong>DITANGGUHKAN</strong></td>
      <td colspan="3" style="text-align:center;" class="small"><strong>TIDAK DISETUJUI</strong></td>
    </tr>
    <tr><td colspan="3" class="chk">{$check(($approver['decision'] ?? '') === 'approved')}</td><td colspan="3" class="chk">{$check(($approver['decision'] ?? '') === 'change')}</td><td colspan="3" class="chk">{$check(($approver['decision'] ?? '') === 'postponed')}</td><td colspan="3" class="chk">{$check(($approver['decision'] ?? '') === 'rejected')}</td></tr>
    <tr>
      <td colspan="6" class="sigcell">
        <div class="sig-notes"><em>Alasan / catatan:</em><br>{$esc((string) ($approver['notes'] ?? ''))}</div>
      </td>
      <td colspan="6" class="sigcell">
        <div class="sig-space"></div>
        <div class="sig-name">({$ln($sigName)})</div>
        <div class="sig-nip">NIP. {$ln($sigNip)}</div>
      </td>
    </tr>
  </table>

  <table class="verify">
    <tr>
      <td class="qr-box">
        $qrHtml
        <div class="qr-caption">Pindai untuk verifikasi keaslian surat</div>
      </td>
      <td class="vtext">
        <strong>Surat Izin Cuti Nomor {$esc($permitNumber)}</strong><br>
        Pengajuan cuti nomor {$esc($requestNumber)} — diterbitkan di {$esc($cityLine)}, {$esc($issuedText)}<br>
        oleh {$esc($sigPos)} a.n. {$esc($instName)}.<br>
        Verifikasi keaslian: <span class="vurl">{$esc($verifyUrl)}</span><br>
        Dokumen elektronik sistem {$esc($instName)}. Setiap akses verifikasi tercatat di sistem.
      </td>
    </tr>
  </table>
</body></html>
HTML;
    }
}

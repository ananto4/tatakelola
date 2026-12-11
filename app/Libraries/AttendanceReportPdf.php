<?php

namespace App\Libraries;

use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Membangun PDF Laporan/Rekap Absensi dari baris hasil reportRows()
 * (AttendanceAdminController). Stream langsung ke response — tidak
 * disimpan ke disk, karena laporan adalah snapshot periode terpilih.
 *
 * Mengikuti pola LeavePermitPdf: Dompdf 3, isRemoteEnabled=false,
 * metadata via addInfo() sebelum loadHtml().
 */
class AttendanceReportPdf
{
    /**
     * @param list<array<string,mixed>> $rows baris reportRows()
     * @param array{from:string,to:string,kindLabel:string,employeeLabel:string,scheduleLabel?:string,groupedBySchedule?:bool} $period
     * @param array{institutionName:string,institutionAddress:string,generatedAt:string,paper:string} $meta
     * @return string bytes PDF
     */
    public function render(array $rows, array $period, array $meta): string
    {
        // Dompdf: ukuran & orientasi adalah parameter TERPISAH.
        // 'A4 landscape' sebagai satu string TIDAK dikenal (fallback ke
        // letter portrait) — pecah menjadi size + orientation.
        $paperSpec = (string) ($meta['paper'] ?? 'A4 landscape');
        $parts     = preg_split('/\s+/', trim($paperSpec)) ?: ['A4'];
        $paperSize = $parts[0] !== '' ? $parts[0] : 'A4';
        $paperOrient = (isset($parts[1]) && strtolower((string) $parts[1]) === 'landscape') ? 'landscape' : 'portrait';
        $html = $this->html($rows, $period, $meta);

        $options = new Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', false);
        // Font bawaan Dompdf (default serif) tidak cocok untuk tabel data;
        // Arial/Helvetica tersedia sebagai sans-serif generik di Dompdf.
        $options->set('defaultFont', 'sans-serif');

        $dompdf = new Dompdf($options);
        $title  = 'Laporan Absensi ' . ($period['from'] ?? '') . ' s.d. ' . ($period['to'] ?? '');
        $dompdf->addInfo('Title', $title);
        $dompdf->addInfo('Author', (string) ($meta['institutionName'] ?? 'Tata Kelola'));
        $dompdf->addInfo('Subject', 'Rekap absensi pegawai');
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper($paperSize, $paperOrient);
        $dompdf->render();

        $bytes = $dompdf->output();
        if ($bytes === false || $bytes === '') {
            throw new \RuntimeException('Gagal membuat PDF laporan absensi.');
        }

        return $bytes;
    }

    /**
     * @param list<array<string,mixed>> $rows
     * @param array{from:string,to:string,kindLabel:string,employeeLabel:string,scheduleLabel?:string,groupedBySchedule?:bool} $period
     * @param array{institutionName:string,institutionAddress:string,generatedAt:string,paper:string} $meta
     */
    private function html(array $rows, array $period, array $meta): string
    {
        $institution = trim((string) ($meta['institutionName'] ?? ''));
        if ($institution === '') {
            $institution = 'Tata Kelola';
        }
        $address = trim((string) ($meta['institutionAddress'] ?? ''));

        $statusLabels = [
            'present'        => 'Hadir',
            'late'           => 'Terlambat',
            'early_checkout' => 'Pulang Awal',
            'late_early'     => 'Terlambat + Pulang Awal',
            'absent'         => 'Tidak Absen',
        ];
        $methodLabels = [
            'qr'     => 'QR',
            'geo'   => 'GPS',
            'both'   => 'QR+GPS',
            'manual' => 'Manual',
        ];
        $kindLabels = [
            'rapat'        => 'Rapat',
            'masuk_keluar' => 'Masuk/Keluar',
            'apel_pagi'    => 'Apel Pagi',
            'apel_sore'    => 'Apel Sore',
        ];

        $grouped = ! empty($period['groupedBySchedule']);

        // Ringkasan per status untuk kepala laporan.
        $summary = ['total' => count($rows), 'present' => 0, 'late' => 0, 'early_checkout' => 0, 'late_early' => 0, 'absent' => 0];
        foreach ($rows as $r) {
            $st = (string) ($r['status'] ?? 'present');
            if (isset($summary[$st])) {
                $summary[$st]++;
            }
        }

        $fmtTime = static function ($v): string {
            $v = trim((string) ($v ?? ''));
            if ($v === '') {
                return '-';
            }
            // '2026-12-11 07:30:00' -> '07:30'
            return strlen($v) >= 16 ? substr($v, 11, 5) : $v;
        };
        $fmtDist = static function ($v): string {
            if ($v === null || $v === '') {
                return '-';
            }
            $n = (float) $v;
            return (is_finite($n) ? rtrim(rtrim(number_format($n, 1, '.', ''), '0'), '.') : (string) $v) . ' m';
        };

        ob_start();
        ?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 1.2cm 1.0cm 1.4cm 1.0cm; }
    body { font-family: sans-serif; font-size: 8.5pt; color: #111; margin: 0; }
    .kop { text-align: center; border-bottom: 2px solid #111; padding-bottom: 6px; margin-bottom: 10px; }
    .kop .inst { font-size: 13pt; font-weight: bold; text-transform: uppercase; letter-spacing: .02em; }
    .kop .addr { font-size: 9pt; margin-top: 2px; }
    h1 { font-size: 13pt; margin: 0 0 2px 0; text-align: center; }
    .sub { text-align: center; font-size: 9.5pt; margin-bottom: 8px; }
    .meta { font-size: 9pt; margin-bottom: 8px; }
    .meta table { border-collapse: collapse; }
    .meta td { padding: 1px 6px 1px 0; vertical-align: top; }
    .meta td.k { color: #444; }
    table.data { width: 100%; border-collapse: collapse; font-size: 8pt; }
    table.data th, table.data td { border: 0.5pt solid #555; padding: 3px 4px; vertical-align: top; }
    table.data th { background: #e8edf2; text-align: left; font-size: 8pt; }
    table.data tr:nth-child(even) td { background: #f7f9fb; }
    .c { text-align: center; }
    .r { text-align: right; }
    .muted { color: #555; font-size: 7.5pt; }
    .summary { font-size: 9pt; margin-bottom: 8px; }
    .gtitle { font-size: 11pt; font-weight: bold; margin: 12px 0 4px 0; page-break-after: avoid; }
    .gsub { font-size: 8.5pt; margin: 4px 0 10px 0; }
    .empty { text-align: center; padding: 16px; color: #444; border: 0.5pt solid #555; }
    .footer { position: fixed; bottom: -0.9cm; left: 0; right: 0; font-size: 7.5pt; color: #555; text-align: center; }
    .pagenum:after { content: counter(page); }
</style>
</head>
<body>
<div class="kop">
    <div class="inst"><?= $this->e($institution) ?></div>
    <?php if ($address !== ''): ?><div class="addr"><?= $this->e($address) ?></div><?php endif; ?>
</div>

<h1>LAPORAN ABSENSI PEGAWAI</h1>
<div class="sub">Periode <?= $this->e($this->fmtDate((string) ($period['from'] ?? ''))) ?> s.d. <?= $this->e($this->fmtDate((string) ($period['to'] ?? ''))) ?></div>

<div class="meta">
<table>
    <tr><td class="k">Jadwal absensi</td><td>: <?= $this->e((string) ($period['scheduleLabel'] ?? 'Semua Jadwal')) ?></td></tr>
    <tr><td class="k">Jenis absensi</td><td>: <?= $this->e((string) ($period['kindLabel'] ?? 'Semua Jenis')) ?></td></tr>
    <tr><td class="k">Pegawai</td><td>: <?= $this->e((string) ($period['employeeLabel'] ?? 'Semua Pegawai')) ?></td></tr>
    <tr><td class="k">Dicetak pada</td><td>: <?= $this->e((string) ($meta['generatedAt'] ?? '')) ?> WITA</td></tr>
</table>
</div>

<div class="summary">
    Total data: <strong><?= (int) $summary['total'] ?></strong> &nbsp;|&nbsp;
    Hadir: <strong><?= (int) $summary['present'] ?></strong> &nbsp;|&nbsp;
    Terlambat: <strong><?= (int) $summary['late'] ?></strong> &nbsp;|&nbsp;
    Pulang Awal: <strong><?= (int) $summary['early_checkout'] ?></strong> &nbsp;|&nbsp;
    Terlambat + Pulang Awal: <strong><?= (int) $summary['late_early'] ?></strong>
    <?php if ($grouped): ?> &nbsp;|&nbsp; Tidak Absen: <strong><?= (int) $summary['absent'] ?></strong><?php endif; ?>
</div>

<?php if ($rows === []): ?>
    <div class="empty">Tidak ada data absensi pada periode ini.</div>
<?php elseif ($grouped): ?>
<?php
    // Mode per jadwal: kelompokkan per jadwal (biasanya satu jadwal,
    // tetap aman bila label berisi lebih dari satu) dengan subtotalnya.
    $groups = [];
    foreach ($rows as $r) {
        $key = (string) ($r['schedule_name'] ?? '') . '|' . (string) ($r['kind'] ?? '');
        $groups[$key][] = $r;
    }
?>
<?php $gno = 1; foreach ($groups as $key => $grows): ?>
<?php [$gname, $gkind] = array_pad(explode('|', $key, 2), 2, ''); ?>
<div class="gtitle"><?= $gno ?>. <?= $this->e($gname) ?> <span class="muted">(<?= $this->e($kindLabels[$gkind] ?? $gkind) ?>)</span></div>
<table class="data">
    <thead>
    <tr>
        <th style="width:3%">No</th>
        <th style="width:10%">Tanggal</th>
        <th style="width:18%">Pegawai</th>
        <th style="width:11%">NIP</th>
        <th style="width:8%">Masuk</th>
        <th style="width:8%">Keluar</th>
        <th style="width:9%">Metode</th>
        <th style="width:10%">Jarak</th>
        <th style="width:10%">Status</th>
        <th style="width:13%">Catatan</th>
    </tr>
    </thead>
    <tbody>
    <?php $no = 1; $gHad = 0; $gLate = 0; $gEarly = 0; $gLateEarly = 0; $gAbs = 0; foreach ($grows as $r): ?>
        <?php
        $st = (string) ($r['status'] ?? 'present');
        if ($st === 'present') { $gHad++; } elseif ($st === 'late') { $gLate++; } elseif ($st === 'early_checkout') { $gEarly++; } elseif ($st === 'late_early') { $gLateEarly++; } elseif ($st === 'absent') { $gAbs++; }
        $methodIn  = $methodLabels[(string) ($r['checkin_method'] ?? '')] ?? (string) ($r['checkin_method'] ?? '-');
        $methodOut = $methodLabels[(string) ($r['checkout_method'] ?? '')] ?? (string) ($r['checkout_method'] ?? '');
        $method = ($st === 'absent') ? '-' : $methodIn . ($methodOut !== '' ? ' / ' . $methodOut : '');
        $distIn  = $fmtDist($r['checkin_distance_m'] ?? null);
        $distOut = $fmtDist($r['checkout_distance_m'] ?? null);
        $dist = ($distIn === '-' && $distOut === '-') ? '-' : ($distIn . ($distOut !== '-' ? ' / ' . $distOut : ''));
        ?>
        <tr>
            <td class="c"><?= $no++ ?></td>
            <td class="c"><?= $this->e($this->fmtDate((string) ($r['session_date'] ?? ''))) ?></td>
            <td><?= $this->e((string) ($r['employee_name'] ?? '-')) ?></td>
            <td><?= $this->e((string) ($r['nip'] ?? '')) ?></td>
            <td class="c"><?= $st === 'absent' ? '-' : $this->e($fmtTime($r['checkin_at'] ?? null)) ?></td>
            <td class="c"><?= $st === 'absent' ? '-' : $this->e($fmtTime($r['checkout_at'] ?? null)) ?></td>
            <td class="c"><?= $this->e($method) ?></td>
            <td class="r"><?= $this->e($dist) ?></td>
            <td class="c"><?= $this->e($statusLabels[$st] ?? $st) ?></td>
            <td><?= $this->e((string) ($r['manual_note'] ?? '')) ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<div class="gsub">Subtotal <?= $this->e($gname) ?>: Hadir <strong><?= $gHad ?></strong> | Terlambat <strong><?= $gLate ?></strong> | Pulang Awal <strong><?= $gEarly ?></strong> | Terlambat + Pulang Awal <strong><?= $gLateEarly ?></strong> | Tidak Absen <strong><?= $gAbs ?></strong></div>
<?php $gno++; endforeach; ?>
<?php else: ?>
<table class="data">
    <thead>
    <tr>
        <th style="width:3%">No</th>
        <th style="width:8%">Tanggal</th>
        <th style="width:12%">Jenis</th>
        <th style="width:14%">Jadwal</th>
        <th style="width:16%">Pegawai</th>
        <th style="width:9%">NIP</th>
        <th style="width:7%">Masuk</th>
        <th style="width:7%">Keluar</th>
        <th style="width:8%">Metode</th>
        <th style="width:9%">Jarak</th>
        <th style="width:7%">Status</th>
        <th style="width:10%">Catatan</th>
    </tr>
    </thead>
    <tbody>
    <?php $no = 1; foreach ($rows as $r): ?>
        <?php
        $st = (string) ($r['status'] ?? 'present');
        $methodIn  = $methodLabels[(string) ($r['checkin_method'] ?? '')] ?? (string) ($r['checkin_method'] ?? '-');
        $methodOut = $methodLabels[(string) ($r['checkout_method'] ?? '')] ?? (string) ($r['checkout_method'] ?? '');
        $method = $methodIn . ($methodOut !== '' ? ' / ' . $methodOut : '');
        $distIn  = $fmtDist($r['checkin_distance_m'] ?? null);
        $distOut = $fmtDist($r['checkout_distance_m'] ?? null);
        $dist = ($distIn === '-' && $distOut === '-') ? '-' : ($distIn . ($distOut !== '-' ? ' / ' . $distOut : ''));
        ?>
        <tr>
            <td class="c"><?= $no++ ?></td>
            <td class="c"><?= $this->e($this->fmtDate((string) ($r['session_date'] ?? ''))) ?></td>
            <td><?= $this->e($kindLabels[(string) ($r['kind'] ?? '')] ?? (string) ($r['kind'] ?? '')) ?></td>
            <td><?= $this->e((string) ($r['schedule_name'] ?? '')) ?></td>
            <td><?= $this->e((string) ($r['employee_name'] ?? '-')) ?></td>
            <td><?= $this->e((string) ($r['nip'] ?? '')) ?></td>
            <td class="c"><?= $this->e($fmtTime($r['checkin_at'] ?? null)) ?></td>
            <td class="c"><?= $this->e($fmtTime($r['checkout_at'] ?? null)) ?></td>
            <td class="c"><?= $this->e($method) ?></td>
            <td class="r"><?= $this->e($dist) ?></td>
            <td class="c"><?= $this->e($statusLabels[$st] ?? $st) ?></td>
            <td><?= $this->e((string) ($r['manual_note'] ?? '')) ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>

<div class="footer">Laporan Absensi — <?= $this->e($institution) ?> &nbsp;|&nbsp; Halaman <span class="pagenum"></span></div>

</body>
</html>
        <?php
        $html = ob_get_clean();

        return $html === false ? '' : $html;
    }

    private function fmtDate(string $v): string
    {
        $v = trim($v);
        if ($v === '') {
            return '-';
        }
        $ts = strtotime($v);
        if ($ts === false) {
            return $v;
        }
        // Nama hari/bulan Indonesia sederhana (hindari dependensi locale server).
        static $days = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];
        static $months = [1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'];
        $dow = (int) date('N', $ts);
        $dom = (int) date('j', $ts);
        $mon = (int) date('n', $ts);
        $yr  = date('Y', $ts);
        return ($days[$dow] ?? '') . ', ' . $dom . ' ' . ($months[$mon] ?? '') . ' ' . $yr;
    }

    private function e(string $v): string
    {
        return htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
    }
}

<?php

namespace App\Libraries;

/**
 * PDF Dokumen Analisis Beban Kerja (ABK) per periode — A4 landscape.
 * Mengikuti pola AttendanceReportPdf: DompdfRenderer (fallback halaman
 * cetak HTML bila vendor dompdf tidak tersedia di hosting).
 */
class WorkloadReportPdf
{
    /**
     * @param array<string,mixed>            $period hasil JobWorkloadService::loadPeriod()
     * @param array<int,array<string,mixed>> $rows   $period['positions']
     * @param array<string,string>           $meta   institutionName, generatedAt, statusLabel, city
     * @return array{output:string, isPdf:bool, fallback:bool}
     */
    public function render(array $period, array $rows, array $meta): array
    {
        $html = $this->html($period, $rows, $meta);

        return DompdfRenderer::render(
            $html,
            'Dokumen ABK ' . (string) ($period['work_unit_name'] ?? '') . ' ' . (string) ($period['year'] ?? ''),
            (string) ($meta['institutionName'] ?? 'Tata Kelola'),
            'Dokumen Analisis Beban Kerja',
            'A4',
            'landscape',
            'sans-serif'
        );
    }

    /**
     * @param array<string,mixed>            $period
     * @param array<int,array<string,mixed>> $rows
     * @param array<string,string>           $meta
     */
    private function html(array $period, array $rows, array $meta): string
    {
        $recLabels = ['kurang' => 'Kurang', 'cukup' => 'Cukup', 'lebih' => 'Lebih'];

        $available = (float) $period['effective_minutes_per_year'] * (1 + (float) $period['allowance_percent'] / 100);

        $totBeban = 0.0;
        $totRounded = 0;
        $totExisting = 0;
        foreach ($rows as $p) {
            $totBeban    += (float) $p['total_workload_minutes'];
            $totRounded  += (int) $p['rounded_headcount'];
            $totExisting += (int) $p['existing_headcount'];
        }

        ob_start();
        ?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 1.1cm 1.0cm 1.3cm 1.0cm; }
    body { font-family: sans-serif; font-size: 9pt; color: #111; margin: 0; }
    .kop { text-align: center; border-bottom: 2px solid #111; padding-bottom: 6px; margin-bottom: 12px; }
    .kop .inst { font-size: 13pt; font-weight: bold; text-transform: uppercase; letter-spacing: .02em; }
    .kop .addr { font-size: 9pt; margin-top: 2px; }
    h1 { font-size: 13pt; margin: 0 0 2px 0; text-align: center; }
    .sub { text-align: center; font-size: 10pt; margin-bottom: 10px; }
    .meta { font-size: 9pt; margin-bottom: 10px; }
    .meta table { border-collapse: collapse; }
    .meta td { padding: 1px 8px 1px 0; vertical-align: top; }
    .meta td.k { color: #444; }
    table.data { width: 100%; border-collapse: collapse; font-size: 8.5pt; }
    table.data th, table.data td { border: 0.5pt solid #555; padding: 3px 5px; vertical-align: top; }
    table.data th { background: #e8edf2; text-align: left; }
    table.data tr:nth-child(even) td { background: #f7f9fb; }
    table.data td.r, table.data td.c { text-align: right; }
    table.data th.r, table.data th.c { text-align: center; }
    table.data tfoot td { font-weight: bold; background: #eef2f6; }
    .code { color: #555; font-size: 7.5pt; }
    .formula { border: 0.5pt solid #555; padding: 6px 8px; font-size: 8.5pt; margin-top: 10px; }
    .sign { margin-top: 26px; width: 100%; }
    .sign table { width: 45%; margin-left: 55%; border-collapse: collapse; font-size: 9pt; }
    .sign td { padding: 1px 0; }
    .sign .gap { height: 64px; }
    .footer { position: fixed; bottom: -0.9cm; left: 0; right: 0; font-size: 7.5pt; color: #555; text-align: center; }
    .pagenum:after { content: counter(page); }
</style>
</head>
<body>
<div class="kop">
    <div class="inst"><?= $this->e((string) ($meta['institutionName'] ?? 'Tata Kelola')) ?></div>
    <?php if (! empty($meta['institutionAddress'])): ?><div class="addr"><?= $this->e((string) $meta['institutionAddress']) ?></div><?php endif; ?>
</div>

<h1>DOKUMEN ANALISIS BEBAN KERJA</h1>
<div class="sub">Unit Kerja: <?= $this->e((string) ($period['work_unit_name'] ?? '-')) ?> &mdash; Tahun <?= (int) ($period['year'] ?? 0) ?></div>

<div class="meta">
<table>
    <tr><td class="k">Status dokumen</td><td>: <?= $this->e((string) ($meta['statusLabel'] ?? '-')) ?></td>
        <td class="k">Jumlah jabatan</td><td>: <?= count($rows) ?></td></tr>
    <tr><td class="k">Menit efektif / tahun</td><td>: <?= $this->num($period['effective_minutes_per_year'] ?? 0, 0) ?> menit</td>
        <td class="k">Faktor kelonggaran</td><td>: <?= $this->num($period['allowance_percent'] ?? 0, 2) ?>%</td></tr>
    <tr><td class="k">Waktu tersedia / pegawai</td><td>: <?= $this->num($available, 0) ?> menit</td>
        <td class="k">Dicetak pada</td><td>: <?= $this->e((string) ($meta['generatedAt'] ?? '')) ?> WITA</td></tr>
</table>
</div>

<?php if ($rows === []): ?>
    <div style="text-align:center; padding:16px; border:0.5pt solid #555;">Belum ada jabatan dalam periode ini.</div>
<?php else: ?>
<table class="data">
    <thead>
    <tr>
        <th class="c" style="width:3%">No</th>
        <th style="width:24%">Jabatan</th>
        <th class="c" style="width:6%">Anjab</th>
        <th class="r" style="width:13%">Beban Kerja (menit/tahun)</th>
        <th class="r" style="width:9%">Kebutuhan</th>
        <th class="r" style="width:8%">Dibulatkan</th>
        <th class="r" style="width:9%">Eksisting</th>
        <th class="r" style="width:7%">Gap</th>
        <th class="c" style="width:11%">Rekomendasi</th>
    </tr>
    </thead>
    <tbody>
    <?php $no = 1; foreach ($rows as $p): ?>
        <?php $rec = (string) ($p['recommendation'] ?? ''); $gap = (int) $p['gap']; ?>
        <tr>
            <td class="c"><?= $no++ ?></td>
            <td>
                <?= $this->e((string) ($p['position_name'] ?? '-')) ?>
                <?php if (! empty($p['position_code'])): ?><div class="code"><?= $this->e((string) $p['position_code']) ?></div><?php endif; ?>
            </td>
            <td class="c">v<?= (int) ($p['anjab_version'] ?? 0) ?></td>
            <td class="r"><?= $this->num($p['total_workload_minutes'] ?? 0, 2) ?></td>
            <td class="r"><?= $this->num($p['required_headcount'] ?? 0, 2) ?></td>
            <td class="r"><?= (int) ($p['rounded_headcount'] ?? 0) ?></td>
            <td class="r"><?= (int) ($p['existing_headcount'] ?? 0) ?></td>
            <td class="r"><?= $gap > 0 ? '+' : '' ?><?= $gap ?></td>
            <td class="c"><?= $this->e($recLabels[$rec] ?? ($rec !== '' ? $rec : '-')) ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot>
    <tr>
        <td colspan="3">TOTAL</td>
        <td class="r"><?= $this->num($totBeban, 2) ?></td>
        <td colspan="2"></td>
        <td class="r"><?= $totExisting ?></td>
        <td colspan="2"></td>
    </tr>
    </tfoot>
</table>
<?php endif; ?>

<div class="formula">
    <strong>Catatan perhitungan:</strong>
    Kebutuhan pegawai = Total beban kerja &divide; waktu tersedia per pegawai, dengan
    waktu tersedia = menit efektif &times; (1 + kelonggaran/100). Kebutuhan dibulatkan ke atas.
    Gap = kebutuhan dibulatkan &minus; pegawai eksisting (positif = kurang, nol = cukup, negatif = lebih).
</div>

<div class="sign">
<table>
    <tr><td><?= $this->e((string) ($meta['city'] ?? '')) ?>, <?= $this->e((string) ($meta['printedDate'] ?? date('d-m-Y'))) ?></td></tr>
    <tr><td><strong>Pejabat yang Berwenang</strong></td></tr>
    <tr><td class="gap"></td></tr>
    <tr><td><strong><u>……………………………………</strong></td></tr>
    <tr><td>NIP. ………………………………</td></tr>
</table>
</div>

<div class="footer">Dokumen Analisis Beban Kerja — <?= $this->e((string) ($period['work_unit_name'] ?? '')) ?> <?= (int) ($period['year'] ?? 0) ?> &nbsp;|&nbsp; Halaman <span class="pagenum"></span></div>

</body>
</html>
        <?php
        $html = ob_get_clean();

        return $html === false ? '' : $html;
    }

    private function num(mixed $v, int $d): string
    {
        return number_format((float) $v, $d, ',', '.');
    }

    private function e(mixed $v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    }
}

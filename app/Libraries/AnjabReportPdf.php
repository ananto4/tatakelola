<?php

namespace App\Libraries;

/**
 * PDF printout Formulir Analisis Jabatan (Anjab) per anjab — A4 portrait.
 * Mengikuti pola WorkloadReportPdf: DompdfRenderer (fallback halaman
 * cetak HTML bila vendor dompdf tidak tersedia di hosting).
 */
class AnjabReportPdf
{
    /**
     * @param array<string,mixed> $ja hasil JobAnalysisService::load()
     * @param array<string,string> $meta institutionName, institutionAddress, city, statusLabel, generatedAt, printedDate
     * @return array{output:string, isPdf:bool, fallback:bool}
     */
    public function render(array $ja, array $meta): array
    {
        $html = $this->html($ja, $meta);

        return DompdfRenderer::render(
            $html,
            'Formulir Analisis Jabatan ' . trim((string) ($ja['position_name'] ?? '')) . ' v' . (int) ($ja['version'] ?? 0),
            (string) ($meta['institutionName'] ?? 'Tata Kelola'),
            'Formulir Analisis Jabatan',
            'A4',
            'portrait',
            'sans-serif'
        );
    }

    /**
     * @param array<string,mixed> $ja
     * @param array<string,string> $meta
     */
    private function html(array $ja, array $meta): string
    {
        $labels  = \App\Libraries\JobAnalysisService::STATUS_LABELS;
        $cTypes  = \App\Libraries\JobAnalysisService::COMPONENT_TYPES;
        $cPurp   = \App\Libraries\JobAnalysisService::COMPONENT_PURPOSE_LABELS;
        $reqCats = \App\Libraries\JobAnalysisService::REQUIREMENT_CATEGORIES;
        $status  = (string) ($ja['status'] ?? 'draft');

        $totalLoad = 0.0;
        foreach ((array) ($ja['tasks'] ?? []) as $t) {
            $totalLoad += (float) ($t['annual_output_volume'] ?? 0) * (float) ($t['completion_time_minutes'] ?? 0);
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
    .kop { text-align: center; border-bottom: 2px solid #111; padding-bottom: 6px; margin-bottom: 10px; }
    .kop .inst { font-size: 12pt; font-weight: bold; text-transform: uppercase; letter-spacing: .02em; }
    .kop .addr { font-size: 8pt; margin-top: 2px; }
    h1 { font-size: 13pt; margin: 0 0 2px 0; text-align: center; }
    .sub { text-align: center; font-size: 10pt; margin-bottom: 8px; font-weight: bold; }
    .meta { font-size: 9pt; margin-bottom: 8px; }
    .meta table { border-collapse: collapse; width: 100%; }
    .meta td { padding: 1px 8px 1px 0; vertical-align: top; }
    .meta td.k { color: #444; white-space: nowrap; }
    h2 { font-size: 10pt; margin: 10px 0 3px 0; font-weight: bold; }
    .pre { white-space: pre-line; }
    table.data { width: 100%; border-collapse: collapse; font-size: 8pt; margin-bottom: 6px; }
    table.data th, table.data td { border: 0.5pt solid #555; padding: 2px 4px; vertical-align: top; }
    table.data th { background: #e8edf2; text-align: left; }
    table.data td.r, table.data th.r { text-align: right; }
    table.data td.c, table.data th.c { text-align: center; }
    table.data tr:nth-child(even) td { background: #f7f9fb; }
    ol.steps { margin: 0; padding-left: 14px; font-size: 7.5pt; color: #555; }
    ul.comp { margin: 0; padding-left: 14px; }
    dl.env { margin: 0; }
    dl.env dt { font-weight: bold; }
    dl.env dd { margin: 0 0 2px 14px; }
    .req dt { font-weight: bold; float: left; clear: left; width: 170px; }
    .req dd { margin: 0 0 2px 180px; }
    .sign { margin-top: 20px; width: 100%; }
    .sign table { width: 45%; margin-left: 55%; border-collapse: collapse; font-size: 9pt; }
    .sign td { padding: 1px 0; }
    .sign .gap { height: 56px; }
    .footer { position: fixed; bottom: -0.9cm; left: 0; right: 0; font-size: 7pt; color: #555; text-align: center; }
    .pagenum:after { content: counter(page); }
</style>
</head>
<body>
<div class="kop">
    <div class="inst"><?= $this->e((string) ($meta['institutionName'] ?? 'Tata Kelola')) ?></div>
    <?php if (! empty($meta['institutionAddress'])): ?><div class="addr"><?= $this->e((string) $meta['institutionAddress']) ?></div><?php endif; ?>
</div>

<h1>FORMULIR ANALISIS JABATAN</h1>
<div class="sub"><?= $this->e((string) ($ja['position_name'] ?? '-')) ?></div>

<h2>Identitas Jabatan</h2>
<table class="meta">
    <tr><td class="k">Nama Jabatan</td><td>: <?= $this->e((string) ($ja['position_name'] ?? '-')) ?></td>
        <td class="k">Versi / Tahun</td><td>: v<?= (int) ($ja['version'] ?? 1) ?> / <?= (int) ($ja['year'] ?? 0) ?></td></tr>
    <tr><td class="k">Kode Jabatan</td><td>: <?= $this->e((string) ($ja['position_code'] ?? '-')) ?></td>
        <td class="k">Berlaku Sejak</td><td>: <?= $this->e((string) ($ja['effective_date'] ?: '-')) ?></td></tr>
    <tr><td class="k">Unit Kerja</td><td>: <?= $this->e((string) ($ja['work_unit_name'] ?? '-')) ?></td>
        <td class="k">Atasan Langsung</td><td>: <?= $this->e((string) ($ja['parent_position_name'] ?? '-')) ?></td></tr>
    <tr><td class="k">Eselon</td><td>: <?= $this->e((string) ($ja['echelon_level'] ?: '-')) ?></td>
        <td class="k">Jenis Jabatan</td><td>: <?= $this->e((string) ($ja['job_type'] ?: '-')) ?></td></tr>
    <tr><td class="k">Pemangku Jabatan</td><td>: <?= (int) ($ja['existing_headcount'] ?? 0) ?> pegawai aktif</td>
        <td class="k">Status Dokumen</td><td>: <?= $this->e((string) ($labels[$status] ?? $status)) ?></td></tr>
</table>

<h2>Ikhtisar Jabatan</h2>
<div class="pre"><?= $this->e((string) ($ja['job_summary'] ?: '-')) ?></div>

<h2>Uraian Tugas</h2>
<?php if (empty($ja['tasks'])): ?>
    <div>Belum ada uraian tugas.</div>
<?php else: ?>
<table class="data">
    <thead>
    <tr>
        <th class="c" style="width:4%">No</th>
        <th style="width:38%">Uraian Tugas & Tahapan</th>
        <th style="width:18%">Hasil Kerja</th>
        <th class="r" style="width:11%">Volume / Tahun</th>
        <th class="r" style="width:13%">Waktu / Satuan (menit)</th>
        <th class="r" style="width:16%">Beban (menit / tahun)</th>
    </tr>
    </thead>
    <tbody>
    <?php $no = 1; foreach ((array) ($ja['tasks'] ?? []) as $t): ?>
        <tr>
            <td class="c"><?= $no++ ?></td>
            <td>
                <div><?= $this->e((string) ($t['description'] ?? '')) ?></div>
                <?php if (! empty($t['steps'])): ?>
                    <ol class="steps">
                    <?php foreach ((array) $t['steps'] as $s): ?>
                        <li><?= $this->e((string) ($s['description'] ?? '')) ?> (<?= $this->num((float) ($s['duration_minutes'] ?? 0)) ?> mnt)</li>
                    <?php endforeach; ?>
                    </ol>
                <?php endif; ?>
                <?php if ((int) ($t['is_main_task'] ?? 1) === 0): ?><div><em>Tugas tambahan</em></div><?php endif; ?>
            </td>
            <td><?= $this->e((string) ($t['output_name'] ?: '-')) ?><?= ! empty($t['output_unit']) ? ' (' . $this->e((string) $t['output_unit']) . ')' : '' ?></td>
            <td class="r"><?= $this->num((float) ($t['annual_output_volume'] ?? 0)) ?></td>
            <td class="r"><?= $this->num((float) ($t['completion_time_minutes'] ?? 0)) ?></td>
            <td class="r"><?= $this->num((float) ($t['annual_output_volume'] ?? 0) * (float) ($t['completion_time_minutes'] ?? 0)) ?></td>
        </tr>
    <?php endforeach; ?>
    <tr>
        <td colspan="5" class="r" style="font-weight:bold">Total beban kerja</td>
        <td class="r" style="font-weight:bold"><?= $this->num($totalLoad) ?></td>
    </tr>
    </tbody>
</table>
<?php endif; ?>

<h2>Komponen Jabatan</h2>
<?php foreach ($cTypes as $type => $label): ?>
    <div><strong><?= $this->e($label) ?></strong></div>
    <?php $items = (array) (($ja['components'] ?? [])[$type] ?? []); ?>
    <?php if ($items === []): ?>
        <div style="margin-left:14px">-</div>
    <?php else: ?>
        <ul class="comp">
        <?php foreach ($items as $c): ?>
            <li><?= $this->e((string) ($c['description'] ?? '')) ?><?= ! empty($c['purpose']) ? ' — ' . $this->e((string) $c['purpose']) : '' ?></li>
        <?php endforeach; ?>
        </ul>
    <?php endif; ?>
<?php endforeach; ?>

<h2>Korelasi Jabatan</h2>
<?php if (empty($ja['correlations'])): ?>
    <div>Belum ada korelasi jabatan.</div>
<?php else: ?>
<table class="data">
    <thead><tr><th>Jabatan / Pihak Terkait</th><th>Dalam Hal</th></tr></thead>
    <tbody>
    <?php foreach ((array) ($ja['correlations'] ?? []) as $c): ?>
        <tr><td><?= $this->e((string) ($c['related_position_name'] ?: ($c['related_party'] ?: '-'))) ?></td><td><?= $this->e((string) ($c['regarding'] ?: '-')) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>

<h2>Lingkungan Kerja</h2>
<?php if (empty($ja['environments'])): ?>
    <div>Belum diisi.</div>
<?php else: ?>
    <dl class="env">
    <?php foreach ((array) ($ja['environments'] ?? []) as $env): ?>
        <dt><?= $this->e((string) ($env['aspect'] ?? '-')) ?></dt>
        <dd><?= $this->e((string) ($env['condition'] ?: '-')) ?></dd>
    <?php endforeach; ?>
    </dl>
<?php endif; ?>

<h2>Syarat Jabatan</h2>
<dl class="req">
<?php foreach ($reqCats as $key => $label): ?>
    <?php $items = (array) (($ja['requirements'] ?? [])[$key] ?? []); ?>
    <?php $value = $items === [] ? '-' : implode('; ', array_map(static fn ($r) => trim((string) ($r['description'] ?? '')), $items)); ?>
    <dt><?= $this->e($label) ?></dt>
    <dd><?= $this->e($value) ?></dd>
<?php endforeach; ?>
</dl>

<div class="sign">
<table>
    <tr><td><?= $this->e((string) ($meta['city'] ?? '')) ?>, <?= $this->e((string) ($meta['printedDate'] ?? date('d-m-Y'))) ?></td></tr>
    <tr><td><strong>Pejabat yang Berwenang</strong></td></tr>
    <tr><td class="gap"></td></tr>
    <tr><td><strong><u>……………………………………</u></strong></td></tr>
    <tr><td>NIP. ………………………………</td></tr>
</table>
</div>

<div class="footer">Formulir Analisis Jabatan — <?= $this->e((string) ($ja['position_name'] ?? '')) ?> v<?= (int) ($ja['version'] ?? 0) ?> &nbsp;|&nbsp; Halaman <span class="pagenum"></span></div>

</body>
</html>
        <?php
        $html = ob_get_clean();

        return $html === false ? '' : $html;
    }

    private function num(mixed $v): string
    {
        return number_format((float) $v, 2, ',', '.');
    }

    private function e(mixed $v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    }
}

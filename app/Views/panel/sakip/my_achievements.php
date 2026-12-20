<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<?php
$monthNames = \App\Libraries\SakipService::MONTH_NAMES;
$statusMap = [
    'draft'      => ['badge-warning', 'Draft'],
    'submitted'  => ['badge-primary', 'Menunggu Verifikasi'],
    'verified'   => ['badge-success', 'Terverifikasi'],
    'correction' => ['badge-danger', 'Perlu Koreksi'],
    'cancelled'  => ['badge-danger', 'Dibatalkan'],
];
?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">Capaian Bulanan Saya — <?= esc($monthNames[$month] ?? '') ?> <?= esc((string) $year) ?></h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                <?php if (empty($agreement)): ?>
                    Belum ada Perjanjian Kinerja untuk tahun ini.
                <?php elseif (! empty($periodOpen)): ?>
                    Periode <strong>dibuka</strong><?= ! empty($period['deadline']) ? ' s/d ' . esc((string) $period['deadline']) : '' ?> — isi realisasi lalu buka detail untuk unggah bukti &amp; ajukan.
                <?php else: ?>
                    Periode belum dibuka/sudah lewat deadline — pengisian &amp; pengajuan ditutup untuk bulan ini.
                    <?php if (! empty($period)): ?>(status: <?= esc((string) ($period['status'] ?? '')) ?>)<?php endif; ?>
                <?php endif; ?>
            </p>
        </div>
        <a class="btn btn-outline btn-sm" href="<?= site_url('panel/sakip') ?>">Kembali ke SAKIP</a>
    </div>

    <form method="get" action="<?= site_url('panel/sakip/capaian-saya') ?>" class="flex wrap gap-2" style="margin-top: 1rem; align-items: end;">
        <div style="flex: 0 1 150px;">
            <label class="form-label" for="year" style="display:block;margin-bottom:.3rem;">Tahun</label>
            <input class="form-control" id="year" name="year" type="number" min="2024" max="2100" value="<?= esc((string) $year, 'attr') ?>">
        </div>
        <div style="flex: 0 1 180px;">
            <label class="form-label" for="month" style="display:block;margin-bottom:.3rem;">Bulan</label>
            <select class="form-control" id="month" name="month">
                <?php for ($m = 1; $m <= 12; $m++): ?>
                    <option value="<?= $m ?>" <?= $month === $m ? 'selected' : '' ?>><?= esc($monthNames[$m]) ?></option>
                <?php endfor; ?>
            </select>
        </div>
        <div class="flex gap-1"><button class="btn btn-primary" type="submit">Tampilkan</button></div>
    </form>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead><tr><th>IKU</th><th>Target Bulan Ini</th><th>Bulan Lalu (Terakhir Terverifikasi)</th><th>Realisasi Bulan Ini</th><th>Status</th><th style="text-align:right;">Isi / Detail</th></tr></thead>
        <tbody>
        <?php if (($rows ?? []) === []): ?>
            <tr><td colspan="6" style="text-align:center;padding:1.75rem;color:var(--text-muted);">
                <?php if (empty($agreement)): ?>Belum ada Perjanjian Kinerja untuk tahun ini — pengelola SAKIP perlu membuatnya lebih dulu.
                <?php else: ?>Tidak ada IKU yang di-PIC-kan kepada Anda pada Perjanjian Kinerja tahun ini.<?php endif; ?>
            </td></tr>
        <?php else: ?>
            <?php foreach ($rows as $row): ?>
                <?php
                $t = $row['target'];
                $a = $row['achievement'];
                $st = $a['status'] ?? null;
                ?>
                <tr>
                    <td><strong><?= esc((string) $t['code_snapshot']) ?></strong> — <?= esc((string) $t['name_snapshot']) ?><div style="font-size:0.8rem;color:var(--text-muted);"><?= esc((string) $t['unit_snapshot']) ?></div></td>
                    <td><?= esc($svc->fmt((float) $row['month_target'])) ?></td>
                    <td><?= $row['prev_value'] === null || $row['prev_value'] === '' ? '—' : esc($svc->fmt((float) $row['prev_value'])) . ' <span style="color:var(--text-muted);font-size:0.8rem;">(' . esc($monthNames[(int) $row['prev_month']] ?? '') . ')</span>' ?></td>
                    <td>
                        <?php if ($a && $st && in_array($st, ['draft', 'correction'], true) && ! empty($periodOpen)): ?>
                            <form method="post" action="<?= site_url('panel/sakip/capaian-saya/simpan') ?>" class="flex gap-1" style="align-items:center;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="target_id" value="<?= (int) $t['id'] ?>">
                                <input type="hidden" name="period_year" value="<?= (int) $year ?>">
                                <input type="hidden" name="period_month" value="<?= (int) $month ?>">
                                <?php if ((string) ($t['aggregation_snapshot'] ?? '') === 'ratio'): ?>
                                    <input class="form-control" name="component_value" style="width:110px;" value="<?= esc((string) ($a['component_value'] ?? ''), 'attr') ?>" placeholder="pembilang" title="Komponen pembilang (rasio)"> /
                                    <input class="form-control" name="realization_value" style="width:110px;" value="<?= esc((string) ($a['realization_value'] ?? ''), 'attr') ?>" placeholder="penyebut" title="Nilai penyebut">
                                <?php else: ?>
                                    <input class="form-control" name="realization_value" style="width:130px;" value="<?= esc((string) ($a['realization_value'] ?? ''), 'attr') ?>" placeholder="0">
                                <?php endif; ?>
                                <button class="btn btn-outline btn-sm" type="submit">Simpan</button>
                            </form>
                        <?php elseif ($a && ($a['realization_value'] ?? null) !== null && $a['realization_value'] !== ''): ?>
                            <?php if ((string) ($t['aggregation_snapshot'] ?? '') === 'ratio'): ?>
                                <?= esc($svc->fmt((float) ($a['component_value'] ?? 0))) ?> / <?= esc($svc->fmt((float) $a['realization_value'])) ?>
                                <div style="font-size:0.8rem;color:var(--text-muted);">rasio bulanan<?= (float) $a['realization_value'] > 0 ? ' = ' . esc(number_format((float) ($a['component_value'] ?? 0) / (float) $a['realization_value'] * 100, 1, ',', '.')) . '%' : '' ?></div>
                            <?php else: ?>
                                <?= esc($svc->fmt((float) $a['realization_value'])) ?>
                                <?php if ($row['month_target'] > 0): ?><div style="font-size:0.8rem;color:var(--text-muted);"><?= esc(number_format($svc->percentage((float) $a['realization_value'], (float) $row['month_target']) ?? 0, 1, ',', '.')) ?>% dari target</div><?php endif; ?>
                            <?php endif; ?>
                        <?php elseif (! empty($periodOpen) && ! $a): ?>
                            <form method="post" action="<?= site_url('panel/sakip/capaian-saya/simpan') ?>" class="flex gap-1" style="align-items:center;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="target_id" value="<?= (int) $t['id'] ?>">
                                <input type="hidden" name="period_year" value="<?= (int) $year ?>">
                                <input type="hidden" name="period_month" value="<?= (int) $month ?>">
                                <?php if ((string) ($t['aggregation_snapshot'] ?? '') === 'ratio'): ?>
                                    <input class="form-control" name="component_value" style="width:110px;" placeholder="pembilang"> /
                                    <input class="form-control" name="realization_value" style="width:110px;" placeholder="penyebut">
                                <?php else: ?>
                                    <input class="form-control" name="realization_value" style="width:130px;" placeholder="0">
                                <?php endif; ?>
                                <button class="btn btn-outline btn-sm" type="submit">Isi</button>
                            </form>
                        <?php else: ?>—<?php endif; ?>
                    </td>
                    <td>
                        <?php if ($a && $st): ?>
                            <span class="badge <?= esc($statusMap[$st][0] ?? 'badge-warning') ?>"><?= esc($statusMap[$st][1] ?? $st) ?></span>
                            <?php if ($st === 'correction' && ! empty($a['verification_note'])): ?>
                                <div style="font-size:0.8rem;color:#b91c1c;margin-top:0.2rem;"><?= esc((string) $a['verification_note']) ?></div>
                            <?php endif; ?>
                        <?php else: ?>
                            <span style="color:var(--text-muted);">Belum lapor</span>
                        <?php endif; ?>
                    </td>
                    <td style="text-align:right;">
                        <?php if ($a): ?>
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/sakip/capaian/' . (int) $a['id']) ?>">Detail</a>
                        <?php elseif (! empty($periodOpen)): ?>
                            <span style="font-size:0.82rem;color:var(--text-muted);">Isi angka di kiri, lalu Simpan</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</section>

<?= $this->endSection() ?>

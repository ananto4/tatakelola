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
$curY = (int) date('Y');
?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">Verifikasi Capaian Bulanan</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                <?= (int) ($pendingCount ?? 0) ?> laporan menunggu verifikasi Anda &bull; urut bulan &amp; waktu ajukan terlama di atas.
                Klik <strong>Periksa &amp; Putuskan</strong> untuk membuka detail.
            </p>
        </div>
        <a class="btn btn-outline btn-sm" href="<?= site_url('panel/sakip') ?>">Ringkasan SAKIP</a>
    </div>

    <form method="get" action="<?= site_url('panel/sakip/verifikasi') ?>" class="flex wrap gap-2" style="margin-top: 1rem; align-items: end;">
        <div style="flex: 0 1 150px;">
            <label class="form-label" for="year" style="display:block;margin-bottom:.3rem;">Tahun</label>
            <input class="form-control" id="year" name="year" type="number" min="2024" max="2100" value="<?= esc((string) ($year ?? $curY), 'attr') ?>">
        </div>
        <div style="flex: 0 1 180px;">
            <label class="form-label" for="month" style="display:block;margin-bottom:.3rem;">Bulan</label>
            <select class="form-control" id="month" name="month">
                <option value="0">Semua Bulan</option>
                <?php for ($m = 1; $m <= 12; $m++): ?>
                    <option value="<?= $m ?>" <?= (int) ($month ?? 0) === $m ? 'selected' : '' ?>><?= esc($monthNames[$m]) ?></option>
                <?php endfor; ?>
            </select>
        </div>
        <div class="flex gap-1"><button class="btn btn-primary" type="submit">Filter</button></div>
    </form>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead><tr><th>Periode &amp; IKU</th><th>PIC</th><th>Target / Realisasi</th><th>Diajukan</th><th style="text-align:right;">Aksi</th></tr></thead>
        <tbody>
        <?php if (($rows ?? []) === []): ?>
            <tr><td colspan="5" style="text-align:center;padding:1.75rem;color:var(--text-muted);">Tidak ada laporan yang menunggu verifikasi Anda.</td></tr>
        <?php else: ?>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td>
                        <div style="font-size:0.8rem;color:var(--text-muted);"><?= esc($monthNames[(int) $r['period_month']] ?? '') ?> <?= esc((string) $r['period_year']) ?></div>
                        <strong><?= esc((string) ($r['code_snapshot'] ?? '')) ?></strong> — <?= esc((string) ($r['name_snapshot'] ?? '')) ?>
                    </td>
                    <td><?= esc((string) ($r['pic_name_snapshot'] ?? ($r['submitted_by_name'] ?? '-'))) ?></td>
                    <td>
                        <?php if (($r['aggregation_snapshot'] ?? '') === 'ratio'): ?>
                            <strong><?= esc($svc->fmt(isset($r['component_value']) ? (float) $r['component_value'] : null)) ?> / <?= esc($svc->fmt(isset($r['realization_value']) ? (float) $r['realization_value'] : null)) ?></strong>
                            <div style="font-size:0.78rem;color:var(--text-muted);">pembilang / penyebut</div>
                        <?php else: ?>
                            <?= esc($svc->fmt(isset($r['target_month_snapshot']) ? (float) $r['target_month_snapshot'] : null)) ?> / <strong><?= esc($svc->fmt(isset($r['realization_value']) ? (float) $r['realization_value'] : null)) ?></strong> <?= esc((string) ($r['unit_snapshot'] ?? '')) ?>
                        <?php endif; ?>
                    </td>
                    <td><?= esc((string) ($r['submitted_at'] ?? '-')) ?></td>
                    <td style="text-align:right;">
                        <a class="btn btn-primary btn-sm" href="<?= site_url('panel/sakip/capaian/' . (int) $r['id'] . '?from=approvals') ?>">Periksa &amp; Putuskan</a>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</section>

<?= $this->endSection() ?>

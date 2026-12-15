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
$curM = (int) date('n');
?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">Kinerja SAKIP <?= esc((string) ($year ?? $curY)) ?></h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Pengumpulan capaian bulanan per IKU dari Perjanjian Kinerja.
                <?php if (! empty($agreement)): ?>
                    PK: <strong><?= esc((string) ($agreement['title'] ?? '')) ?></strong>
                    <span class="badge <?= ($agreement['status'] ?? '') === 'active' ? 'badge-success' : 'badge-warning' ?>"><?= esc((string) ($agreement['status'] ?? '')) ?></span>
                <?php else: ?>
                    Belum ada Perjanjian Kinerja untuk tahun ini.
                <?php endif; ?>
                <?php if (! empty($currentPeriod)): ?>
                    &bull; Periode berjalan: <strong><?= esc($monthNames[(int) $currentPeriod['period_month']] ?? '-') ?> <?= esc((string) $currentPeriod['period_year']) ?></strong>
                    (<?= ($currentPeriod['status'] ?? '') === 'open' ? 'dibuka' : 'ditutup' ?>)
                <?php endif; ?>
            </p>
        </div>
        <div class="flex gap-1 wrap">
            <?php if (! empty($canManage)): ?>
                <a class="btn btn-outline btn-sm" href="<?= site_url('panel/sakip/perjanjian-kerja') ?>">Perjanjian Kinerja</a>
                <a class="btn btn-outline btn-sm" href="<?= site_url('panel/sakip/periode') ?>">Periode</a>
                <a class="btn btn-outline btn-sm" href="<?= site_url('panel/sakip/rekap?year=' . (int) ($year ?? $curY)) ?>">Rekap</a>
            <?php endif; ?>
            <?php if (! empty($canReport)): ?>
                <a class="btn btn-primary btn-sm" href="<?= site_url('panel/sakip/capaian-saya') ?>">Capaian Bulanan Saya</a>
            <?php endif; ?>
            <?php if (! empty($canVerify)): ?>
                <a class="btn btn-outline btn-sm" href="<?= site_url('panel/sakip/verifikasi') ?>">Verifikasi<?= ! empty($myPendingVerify) ? ' (' . (int) $myPendingVerify . ')' : '' ?></a>
            <?php endif; ?>
        </div>
    </div>

    <form method="get" action="<?= site_url('panel/sakip') ?>" class="flex wrap gap-2" style="margin-top: 1rem; align-items: end;">
        <div style="flex: 0 1 180px;">
            <label class="form-label" for="year" style="display: block; margin-bottom: 0.3rem;">Tahun</label>
            <input class="form-control" id="year" name="year" type="number" min="2024" max="2100" value="<?= esc((string) ($year ?? $curY), 'attr') ?>">
        </div>
        <div class="flex gap-1"><button class="btn btn-primary" type="submit">Tampilkan</button></div>
    </form>
</section>

<?php if (! empty($canReport) && ! empty($myTargets)): ?>
<section class="card" style="margin-bottom: 1.25rem;" aria-label="IKU Saya">
    <h2 style="margin: 0 0 0.6rem; font-size: 1.05rem;">IKU yang Saya PIC-kan (<?= esc((string) ($year ?? $curY)) ?>)</h2>
    <ul style="margin: 0; padding-left: 1.1rem;">
        <?php foreach ($myTargets as $t): ?>
            <li style="margin-bottom: 0.4rem; font-size: 0.92rem;">
                <strong><?= esc((string) ($t['code_snapshot'] ?? '')) ?></strong> — <?= esc((string) ($t['name_snapshot'] ?? '')) ?>
                (target tahunan <?= esc($svc->fmt((float) ($t['target_year'] ?? 0))) ?> <?= esc((string) ($t['unit_snapshot'] ?? '')) ?>)
            </li>
        <?php endforeach; ?>
    </ul>
    <p style="margin: 0.6rem 0 0;"><a href="<?= site_url('panel/sakip/capaian-saya?year=' . (int) ($year ?? $curY) . '&month=' . $curM) ?>">Isi capaian bulan ini &raquo;</a></p>
</section>
<?php endif; ?>

<?php if (! empty($canManage) || ! empty($canVerify)): ?>
<section class="card" aria-label="Ringkasan IKU">
    <div class="flex-between wrap gap-2" style="margin-bottom: 1rem;">
        <h2 style="margin: 0; font-size: 1.05rem;">Ringkasan per Sasaran Strategis</h2>
        <span style="font-size: 0.86rem; color: var(--text-muted);">Realisasi = agregasi bulanan terverifikasi (sesuai metode IKU)</span>
    </div>

    <?php if (($recap ?? []) === []): ?>
        <p style="margin: 0; color: var(--text-muted);">
            <?php if (empty($agreement)): ?>Belum ada Perjanjian Kinerja untuk tahun ini.<?php else: ?>Belum ada IKU pada Perjanjian Kinerja ini.<?php endif; ?>
        </p>
    <?php else: ?>
        <?php
        $byGoal = [];
        foreach ($recap as $r) {
            $key = ($r['goal_code'] ?? '') . '|' . ($r['goal_title'] ?? '');
            $byGoal[$key][] = $r;
        }
        ?>
        <?php foreach ($byGoal as $key => $items): ?>
            <?php [$gCode, $gTitle] = explode('|', $key, 2); ?>
            <h3 style="margin: 1rem 0 0.5rem; font-size: 0.98rem;">
                <?= esc($gCode !== '' ? $gCode . ' — ' : '') ?><?= esc($gTitle !== '' ? $gTitle : 'Tanpa Sasaran Strategis') ?>
            </h3>
            <div class="table-wrap">
                <table class="data-table">
                    <thead><tr><th>IKU</th><th>Target Tahunan</th><th>Realisasi</th><th>Capaian</th><th>PIC</th></tr></thead>
                    <tbody>
                    <?php foreach ($items as $r): ?>
                        <tr>
                            <td><strong><?= esc($r['code']) ?></strong> — <?= esc($r['name']) ?><div style="font-size:0.8rem;color:var(--text-muted);"><?= esc($r['unit']) ?> &bull; <?= esc((string) ($r['reported'] ?? 0)) ?> bulan terlapor</div></td>
                            <td><?= esc($svc->fmt((float) $r['target_year'])) ?></td>
                            <td><?= $r['realization'] === null ? '<span style="color:var(--text-muted);">Belum lapor</span>' : esc($svc->fmt((float) $r['realization'])) ?></td>
                            <td>
                                <?php if ($r['percentage'] === null): ?>—<?php else: ?>
                                    <?php $pct = (float) $r['percentage']; $w = min(100, max(0, $pct)); ?>
                                    <strong><?= esc(number_format($pct, 1, ',', '.')) ?>%</strong>
                                    <div style="height:6px;background:#e5e7eb;border-radius:999px;margin-top:0.25rem;min-width:90px;"><div style="height:6px;width:<?= esc((string) $w) ?>%;background:<?= $pct >= 100 ? '#059669' : '#f59e0b' ?>;border-radius:999px;"></div></div>
                                <?php endif; ?>
                            </td>
                            <td><?= esc((string) ($r['pic_name'] ?? '-')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</section>
<?php endif; ?>

<?= $this->endSection() ?>

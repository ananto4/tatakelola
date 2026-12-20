<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<?php $curY = (int) date('Y'); ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">Rekap Capaian SAKIP</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Hanya realisasi <strong>terverifikasi</strong> yang masuk rekap; agregasi mengikuti metode tiap IKU (sum/average/latest/ratio).
                <?php if (! empty($agreement)): ?>PK: <?= esc((string) $agreement['title']) ?> (<?= esc((string) $agreement['status']) ?>)<?php endif; ?>
            </p>
        </div>
        <div class="flex gap-1 wrap">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/sakip') ?>">Ringkasan</a>
            <?php if (! empty($agreement)): ?>
                <a class="btn btn-primary btn-sm" href="<?= site_url('panel/sakip/rekap.csv?year=' . (int) ($year ?? $curY) . '&quarter=' . (int) ($quarter ?? 0)) ?>">Unduh CSV</a>
            <?php endif; ?>
        </div>
    </div>

    <form method="get" action="<?= site_url('panel/sakip/rekap') ?>" class="flex wrap gap-2" style="margin-top: 1rem; align-items: end;">
        <div style="flex: 0 1 150px;">
            <label class="form-label" for="year" style="display:block;margin-bottom:.3rem;">Tahun</label>
            <input class="form-control" id="year" name="year" type="number" min="2024" max="2100" value="<?= esc((string) ($year ?? $curY), 'attr') ?>">
        </div>
        <div style="flex: 0 1 200px;">
            <label class="form-label" for="quarter" style="display:block;margin-bottom:.3rem;">Rentang</label>
            <select class="form-control" id="quarter" name="quarter">
                <option value="0" <?= (int) ($quarter ?? 0) === 0 ? 'selected' : '' ?>>Tahunan (Jan–Des)</option>
                <?php for ($q = 1; $q <= 4; $q++): ?>
                    <option value="<?= $q ?>" <?= (int) ($quarter ?? 0) === $q ? 'selected' : '' ?>>Triwulan <?= $q ?></option>
                <?php endfor; ?>
            </select>
        </div>
        <div class="flex gap-1"><button class="btn btn-primary" type="submit">Tampilkan</button></div>
    </form>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead><tr><th>Sasaran / IKU</th><th>Target Periode</th><th>Realisasi</th><th>Capaian</th><th>PIC / Verifikator</th><th>Status</th></tr></thead>
        <tbody>
        <?php if (($rows ?? []) === []): ?>
            <tr><td colspan="6" style="text-align:center;padding:1.75rem;color:var(--text-muted);">
                <?php if (empty($agreement)): ?>Belum ada Perjanjian Kinerja untuk tahun ini.
                <?php else: ?>Tidak ada IKU dalam rentang ini.<?php endif; ?>
            </td></tr>
        <?php else: ?>
            <?php
            $lastGoal = '';
            foreach ($rows as $r):
                $showGoal = (($r['goal_code'] ?? '') . '|' . ($r['goal_title'] ?? '')) !== $lastGoal;
                $lastGoal = ($r['goal_code'] ?? '') . '|' . ($r['goal_title'] ?? '');
            ?>
                <?php if ($showGoal): ?>
                <tr><td colspan="6" style="background:#f8fafc;font-weight:700;"><?= esc(($r['goal_code'] ?? '') !== '' ? $r['goal_code'] . ' — ' : '') ?><?= esc(($r['goal_title'] ?? '') !== '' ? $r['goal_title'] : 'Tanpa Sasaran Strategis') ?></td></tr>
                <?php endif; ?>
                <tr>
                    <td><strong><?= esc($r['code']) ?></strong> — <?= esc($r['name']) ?><div style="font-size:0.8rem;color:var(--text-muted);"><?= esc($r['unit']) ?> &bull; <?= esc((string) ($r['aggregation'] ?? '')) ?></div></td>
                    <td><?= esc($svc->fmt((float) $r['target_period'])) ?><?php if (($r['aggregation'] ?? '') === 'ratio'): ?><div style="font-size:0.78rem;color:var(--text-muted);">ambang</div><?php endif; ?></td>
                    <td>
                        <?php if ($r['realization'] === null): ?>—<?php elseif (($r['aggregation'] ?? '') === 'ratio'): ?>
                            <strong><?= esc($svc->fmt((float) ($r['numerator'] ?? 0))) ?> / <?= esc($svc->fmt((float) ($r['denominator'] ?? 0))) ?></strong>
                            <div style="font-size:0.78rem;color:var(--text-muted);">pembilang / penyebut</div>
                        <?php else: ?><?= esc($svc->fmt((float) $r['realization'])) ?><?php endif; ?>
                    </td>
                    <td>
                        <?php if ($r['percentage'] === null): ?>—<?php else: ?>
                            <?php $pct = (float) $r['percentage']; $w = min(100, max(0, $pct)); ?>
                            <strong><?= esc(number_format($pct, 1, ',', '.')) ?>%</strong>
                            <div style="height:6px;background:#e5e7eb;border-radius:999px;margin-top:0.25rem;min-width:90px;"><div style="height:6px;width:<?= esc((string) $w) ?>%;background:<?= $pct >= 100 ? '#059669' : '#f59e0b' ?>;border-radius:999px;"></div></div>
                        <?php endif; ?>
                    </td>
                    <td><?= esc((string) ($r['pic_name'] ?? '-')) ?> / <?= esc((string) ($r['verifier_name'] ?? '-')) ?></td>
                    <td><?= $r['realization'] === null ? '<span class="badge badge-warning">Belum lapor</span>' : '<span class="badge badge-success">Terlapor (' . (int) $r['reported'] . ' bln)</span>' ?></td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</section>

<?= $this->endSection() ?>

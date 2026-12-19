<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php use App\Libraries\JobWorkloadService as W; ?>

<?php
$fmt    = static fn(mixed $n, int $d = 0): string => number_format((float) $n, $d, ',', '.');
$status = (string) $period['status'];
$errors = session()->getFlashdata('errors') ?? [];

$totalRequired = 0; $totalExisting = 0; $totalBeban = 0.0;
foreach ($period['positions'] as $p) {
    $totalRequired += (int) $p['rounded_headcount'];
    $totalExisting += (int) $p['existing_headcount'];
    $totalBeban    += (float) $p['total_workload_minutes'];
}
?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<?php if ($errors !== []): ?>
    <div class="alert alert-danger" role="alert">
        <ul style="margin: 0; padding-left: 1.2rem;">
            <?php foreach ($errors as $err): ?><li><?= esc((string) $err) ?></li><?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2" style="margin-bottom: 1rem;">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;"><?= esc((string) ($period['work_unit_name'] ?? '-')) ?> — Tahun <?= (int) $period['year'] ?></h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Dibuat oleh: <?= esc((string) ($period['creator_name'] ?? '-')) ?>
                <?php if ($period['approver_name']): ?> &bull; Disahkan oleh: <?= esc((string) $period['approver_name']) ?><?php endif; ?>
            </p>
        </div>
        <div class="flex gap-1" style="align-items: center;">
            <span class="<?= esc(W::STATUS_BADGES[$status] ?? 'badge', 'attr') ?>"><?= esc(W::STATUS_LABELS[$status] ?? $status) ?></span>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/abk/' . (int) $period['id'] . '/word') ?>" title="Cetak printout Word (.docx) dokumen ABK periode ini">Cetak Word</a>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/abk/' . (int) $period['id'] . '/pdf') ?>" title="Cetak printout PDF dokumen ABK periode ini">Cetak PDF</a>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/abk') ?>">&larr; Kembali</a>
        </div>
    </div>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 1rem; font-size: 0.9rem;">
        <div><div style="color: var(--text-muted); font-size: .8rem;">Menit Efektif / Tahun</div><strong><?= $fmt($period['effective_minutes_per_year']) ?> menit</strong></div>
        <div><div style="color: var(--text-muted); font-size: .8rem;">Faktor Kelonggaran</div><strong><?= $fmt($period['allowance_percent'], 2) ?>%</strong></div>
        <div><div style="color: var(--text-muted); font-size: .8rem;">Waktu Tersedia / Pegawai</div><strong><?= $fmt($period['effective_minutes_per_year'] * (1 + (float) $period['allowance_percent'] / 100)) ?> menit</strong></div>
    </div>
</section>

<?php if ($status === 'draft' || $availableTransitions !== []): ?>
<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 .75rem; font-size: 1.05rem;">Tindakan</h2>
    <div class="flex wrap gap-2" style="align-items: center; margin-bottom: <?= $availableTransitions !== [] ? '1rem' : '0' ?>;">
        <?php if ($status === 'draft'): ?>
            <form action="<?= site_url('panel/abk/' . (int) $period['id'] . '/hitung') ?>" method="post" style="display: inline;">
                <?= csrf_field() ?>
                <button class="btn btn-primary btn-sm" type="submit">Hitung Ulang Semua Jabatan</button>
            </form>
        <?php endif; ?>
    </div>

    <?php if ($availableTransitions !== []): ?>
        <form method="post" action="<?= site_url('panel/abk/' . (int) $period['id'] . '/status') ?>">
            <?= csrf_field() ?>
            <div class="form-group">
                <label class="form-label" for="notes">Catatan (wajib bila mengembalikan ke Draft)</label>
                <textarea class="form-control" id="notes" name="notes" rows="2" placeholder="Tuliskan alasan atau catatan..."></textarea>
            </div>
            <div class="flex wrap gap-1">
                <?php foreach ($availableTransitions as $to): ?>
                    <?php if ($to === 'draft'): ?>
                        <button class="btn btn-outline btn-sm" type="submit" name="to" value="draft" style="color: var(--danger, #dc2626); border-color: #fecaca;"
                            onclick="return confirm('Kembalikan periode ini ke Draft?')">
                            <?= esc(W::ACTION_LABELS[$to]) ?>
                        </button>
                    <?php else: ?>
                        <button class="btn btn-primary btn-sm" type="submit" name="to" value="<?= esc($to, 'attr') ?>"
                            onclick="return confirm('<?= esc(W::ACTION_LABELS[$to], 'js') ?> periode ABK ini?')">
                            <?= esc(W::ACTION_LABELS[$to]) ?>
                        </button>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        </form>
    <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($status === 'draft'): ?>
<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 .75rem; font-size: 1.05rem;">Tambah Jabatan (berbasis Anjab Disahkan)</h2>
    <?php if ($availablePositions === []): ?>
        <p style="margin: 0; font-size: .88rem; color: var(--text-muted);">
            Tidak ada jabatan lagi pada unit kerja ini yang memiliki Anjab <strong>Disahkan</strong> dan belum dimasukkan ke periode.
            <?php if ((int) $period['work_unit_id'] > 0): ?>
                <a href="<?= site_url('panel/anjab') ?>">Lengkapi Anjab &rarr;</a>
            <?php endif; ?>
        </p>
    <?php else: ?>
        <form method="post" action="<?= site_url('panel/abk/' . (int) $period['id'] . '/posisi') ?>" class="flex wrap gap-2" style="align-items: end;">
            <?= csrf_field() ?>
            <div style="flex: 1 1 320px;">
                <label class="form-label" for="position_id">Pilih jabatan</label>
                <select class="form-control" id="position_id" name="position_id" required>
                    <option value="">-- Pilih Jabatan --</option>
                    <?php foreach ($availablePositions as $pos): ?>
                        <option value="<?= (int) $pos['id'] ?>">
                            <?= esc((string) $pos['name']) ?> (Anjab v<?= (int) $pos['anjab_version'] ?><?= $pos['echelon_level'] ? ', ' . esc((string) $pos['echelon_level']) : '' ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button class="btn btn-primary" type="submit">+ Tambah &amp; Hitung</button>
        </form>
    <?php endif; ?>
</section>
<?php endif; ?>

<section class="table-wrap" style="margin-bottom: 1.25rem;">
    <table class="data-table">
        <thead>
            <tr>
                <th>Jabatan</th>
                <th>Anjab</th>
                <th style="text-align: right;">Beban (menit/thn)</th>
                <th style="text-align: right;">Kebutuhan</th>
                <th style="text-align: right;">Eksisting</th>
                <th style="text-align: right;">Gap</th>
                <th>Rekomendasi</th>
                <th style="text-align: right;">Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($period['positions'] === []): ?>
                <tr><td colspan="8" style="text-align: center; padding: 1.75rem; color: var(--text-muted);">Belum ada jabatan dalam periode ini.</td></tr>
            <?php else: ?>
                <?php foreach ($period['positions'] as $p): ?>
                    <?php
                    $rec = (string) ($p['recommendation'] ?? '');
                    $gap = (int) $p['gap'];
                    ?>
                    <tr>
                        <td>
                            <div style="font-weight: 700;"><?= esc((string) $p['position_name']) ?></div>
                            <div style="font-size: .82rem; color: var(--text-muted);"><?= esc((string) ($p['position_code'] ?? '')) ?></div>
                        </td>
                        <td>v<?= (int) ($p['anjab_version'] ?? 0) ?></td>
                        <td style="text-align: right;"><?= $fmt($p['total_workload_minutes'], 2) ?></td>
                        <td style="text-align: right;"><?= $fmt($p['required_headcount'], 2) ?> &rarr; <strong><?= (int) $p['rounded_headcount'] ?></strong></td>
                        <td style="text-align: right;"><?= (int) $p['existing_headcount'] ?></td>
                        <td style="text-align: right; font-weight: 700; color: <?= $gap > 0 ? 'var(--danger, #dc2626)' : ($gap < 0 ? '#d97706' : 'inherit') ?>;">
                            <?= $gap > 0 ? '+' : '' ?><?= $gap ?>
                        </td>
                        <td>
                            <?php if ($rec !== ''): ?>
                                <span class="<?= esc(W::RECOMMENDATION_BADGES[$rec] ?? 'badge', 'attr') ?>"><?= esc(W::RECOMMENDATION_LABELS[$rec] ?? $rec) ?></span>
                            <?php else: ?>
                                <span style="color: var(--text-muted);">-</span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align: right; white-space: nowrap;">
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/abk/posisi/' . (int) $p['id']) ?>">Hitung</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <tr>
                    <td colspan="2" style="text-align: right; font-weight: 700;">Total</td>
                    <td style="text-align: right; font-weight: 700;"><?= $fmt($totalBeban, 2) ?></td>
                    <td style="text-align: right; font-weight: 700;"><?= $totalRequired ?></td>
                    <td style="text-align: right; font-weight: 700;"><?= $totalExisting ?></td>
                    <td colspan="3"></td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<section class="card">
    <h2 style="margin: 0 0 .75rem; font-size: 1.05rem;">Riwayat Status</h2>
    <div class="table-wrap">
        <table class="data-table">
            <thead><tr><th>Waktu</th><th>Perubahan</th><th>Oleh</th><th>Catatan</th></tr></thead>
            <tbody>
                <?php if ($history === []): ?>
                    <tr><td colspan="4" style="text-align: center; color: var(--text-muted);">Belum ada riwayat.</td></tr>
                <?php else: ?>
                    <?php foreach ($history as $h): ?>
                        <tr>
                            <td style="white-space: nowrap;"><?= esc((string) $h['created_at']) ?></td>
                            <td>
                                <?= esc($h['old_status'] ? (W::STATUS_LABELS[$h['old_status']] ?? $h['old_status']) : '—') ?>
                                &rarr; <strong><?= esc(W::STATUS_LABELS[$h['new_status']] ?? (string) $h['new_status']) ?></strong>
                            </td>
                            <td><?= esc((string) ($h['actor_name'] ?: '-')) ?></td>
                            <td><?= esc((string) ($h['notes'] ?: '-')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?= $this->endSection() ?>

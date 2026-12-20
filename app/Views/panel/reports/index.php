<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2" style="margin-bottom: 1rem;">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">Register &amp; Tracking Laporan</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Laporan wajib satker dengan periodisitas dan tenggat periode berjalan. Saat ditandai
                <strong>Diserahkan</strong>, tenggat dapat dimajukan otomatis ke periode berikutnya
                (status kembali Belum Disusun).
            </p>
        </div>
        <a class="btn btn-primary btn-sm" href="<?= site_url('panel/laporan/tambah') ?>">+ Tambah Register</a>
    </div>

    <div class="flex wrap gap-2" style="margin-bottom: 1rem; font-size: 0.84rem;">
        <span class="badge badge-primary">Total: <?= (int) $counts['total'] ?></span>
        <?php if ((int) $counts['overdue'] > 0): ?>
            <span class="badge badge-danger">Terlambat: <?= (int) $counts['overdue'] ?></span>
        <?php endif; ?>
        <?php if ((int) $counts['soon'] > 0): ?>
            <span class="badge badge-warning">Jatuh tempo ≤7 hari: <?= (int) $counts['soon'] ?></span>
        <?php endif; ?>
    </div>

    <form method="get" action="<?= site_url('panel/laporan') ?>" class="flex wrap gap-2" style="align-items: end;">
        <div style="flex: 1 1 240px;">
            <label class="form-label" for="q">Cari Judul / Kategori</label>
            <input class="form-control" id="q" name="q" type="text" value="<?= esc($filters['q'] ?? '', 'attr') ?>" placeholder="Contoh: LKjIP...">
        </div>
        <div style="flex: 0 1 170px;">
            <label class="form-label" for="status">Status</label>
            <select class="form-control" id="status" name="status">
                <option value="">Semua</option>
                <?php foreach ($statusLabels as $key => $label): ?>
                    <option value="<?= esc($key, 'attr') ?>" <?= ($filters['status'] ?? '') === $key ? 'selected' : '' ?>><?= esc($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div style="flex: 0 1 170px;">
            <label class="form-label" for="periodicity">Periodisitas</label>
            <select class="form-control" id="periodicity" name="periodicity">
                <option value="">Semua</option>
                <?php foreach ($periodicityLabels as $key => $label): ?>
                    <option value="<?= esc($key, 'attr') ?>" <?= ($filters['periodicity'] ?? '') === $key ? 'selected' : '' ?>><?= esc($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div style="flex: 0 1 170px;">
            <label class="form-label" for="due">Tenggat</label>
            <select class="form-control" id="due" name="due">
                <option value="">Semua</option>
                <option value="segera" <?= ($filters['due'] ?? '') === 'segera' ? 'selected' : '' ?>>≤7 hari</option>
                <option value="terlambat" <?= ($filters['due'] ?? '') === 'terlambat' ? 'selected' : '' ?>>Terlambat</option>
            </select>
        </div>
        <div class="flex gap-1">
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-outline" href="<?= site_url('panel/laporan') ?>">Reset</a>
        </div>
    </form>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Laporan</th>
                <th>Periodisitas</th>
                <th>Tenggat Berikutnya</th>
                <th>Penanggung Jawab</th>
                <th>Status</th>
                <th>Berkas</th>
                <th style="text-align: right;">Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($registers === []): ?>
                <tr>
                    <td colspan="7" style="text-align: center; padding: 1.75rem; color: var(--text-muted);">
                        Belum ada register laporan.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($registers as $r): ?>
                    <?php
                    $rid      = (int) $r['id'];
                    $rStatus  = (string) $r['status'];
                    $rDue     = $r['due_date'] !== null && $r['due_date'] !== '' ? (string) $r['due_date'] : null;
                    $isLate   = $rDue !== null && $rDue < $today && $rStatus !== 'diserahkan';
                    $isSoon   = $rDue !== null && !$isLate && $rDue <= date('Y-m-d', strtotime($today . ' +7 days'));
                    $sBadge = match ($rStatus) {
                        'diserahkan' => 'badge-success',
                        'disusun'    => 'badge-primary',
                        default      => 'badge-warning',
                    };
                    ?>
                    <tr>
                        <td>
                            <div><strong><?= esc((string) $r['title']) ?></strong></div>
                            <?php if (($r['category'] ?? null) !== null && $r['category'] !== ''): ?>
                                <div style="font-size: 0.82rem; color: var(--text-muted);"><?= esc((string) $r['category']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td style="font-size: 0.85rem;"><?= esc((string) ($periodicityLabels[$r['periodicity']] ?? $r['periodicity'])) ?></td>
                        <td style="white-space: nowrap;">
                            <?= $rDue !== null ? esc(date('d M Y', strtotime($rDue))) : '<span style="color: var(--text-muted);">—</span>' ?>
                            <?php if ($isLate): ?>
                                <span class="badge badge-danger" style="margin-left: 4px;">Terlambat</span>
                            <?php elseif ($rDue === $today): ?>
                                <span class="badge badge-warning" style="margin-left: 4px;">Hari ini</span>
                            <?php elseif ($isSoon): ?>
                                <span class="badge badge-warning" style="margin-left: 4px;">≤7 hari</span>
                            <?php endif; ?>
                        </td>
                        <td style="font-size: 0.85rem;"><?= esc((string) ($r['assigned_name'] ?? '—')) ?></td>
                        <td><span class="badge <?= $sBadge ?>"><?= esc((string) ($statusLabels[$rStatus] ?? $rStatus)) ?></span></td>
                        <td><span class="badge badge-primary"><?= (int) ($fileCounts[$rid] ?? 0) ?> berkas</span></td>
                        <td style="text-align: right; white-space: nowrap;">
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/laporan/' . $rid) ?>">Detail</a>
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/laporan/' . $rid . '/edit') ?>">Edit</a>
                            <form action="<?= site_url('panel/laporan/' . $rid . '/hapus') ?>" method="post" style="display: inline;" onsubmit="return confirm('Hapus register laporan beserta seluruh berkasnya?');">
                                <?= csrf_field() ?>
                                <button class="btn btn-outline btn-sm" type="submit" style="color: var(--danger); border-color: #fecaca;">Hapus</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<?= $this->endSection() ?>

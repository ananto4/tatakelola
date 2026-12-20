<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">Matriks Rencana Kerja / RKA</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Satu matriks per tahun anggaran: kegiatan, indikator kinerja, target, pagu indikatif &amp; realisasi.
                Ekspor Excel dan cetak Word tersedia per matriks. Tanpa approval — status ditandai manual.
            </p>
        </div>
        <div class="flex gap-1">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/renja/templates') ?>">Template Cetak</a>
            <a class="btn btn-primary btn-sm" href="<?= site_url('panel/renja/tambah') ?>">+ Tambah Matriks</a>
        </div>
    </div>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <form class="flex wrap gap-2" method="get" action="<?= site_url('panel/renja') ?>" style="align-items: end;">
        <div>
            <label class="form-label" for="f-tahun">Tahun</label>
            <input class="form-control" id="f-tahun" type="number" name="tahun" min="<?= (int) $yearMin ?>" max="<?= (int) $yearMax ?>"
                   value="<?= $filters['tahun'] !== null ? (int) $filters['tahun'] : '' ?>" placeholder="Semua tahun" style="width: 9rem;">
        </div>
        <div>
            <label class="form-label" for="f-status">Status</label>
            <select class="form-control" id="f-status" name="status" style="min-width: 10rem;">
                <option value="">Semua status</option>
                <?php foreach ($statusLabels as $key => $label): ?>
                    <option value="<?= esc($key, 'attr') ?>" <?= $filters['status'] === $key ? 'selected' : '' ?>><?= esc($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button class="btn btn-outline" type="submit">Filter</button>
        <a class="btn btn-link" href="<?= site_url('panel/renja') ?>">Reset</a>
    </form>
</section>

<section class="card">
    <?php if ($matrices === []): ?>
        <p style="color: var(--text-muted); margin: 0;">Belum ada matriks Renja<?= $filters['tahun'] !== null ? ' untuk tahun ' . (int) $filters['tahun'] : '' ?>. Klik <strong>+ Tambah Matriks</strong> untuk memulai.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Tahun</th>
                        <th>Nomor / Tanggal</th>
                        <th>Unit Kerja</th>
                        <th>Penanggung Jawab</th>
                        <th>Kegiatan</th>
                        <th>Status</th>
                        <th style="text-align: right;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($matrices as $m): ?>
                        <?php $id = (int) $m['id']; ?>
                        <tr>
                            <td><strong><?= (int) $m['fiscal_year'] ?></strong></td>
                            <td>
                                <?= $m['number_text'] !== null && $m['number_text'] !== '' ? esc((string) $m['number_text']) : '<span style="color: var(--text-muted);">—</span>' ?>
                                <?php if (! empty($m['issued_date'])): ?>
                                    <div style="font-size: 0.8rem; color: var(--text-muted);"><?= esc(date('d/m/Y', strtotime((string) $m['issued_date'])) ?: '-') ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= $m['unit_kerja'] !== null && $m['unit_kerja'] !== '' ? esc((string) $m['unit_kerja']) : '<span style="color: var(--text-muted);">—</span>' ?></td>
                            <td><?= $m['assigned_name'] !== null ? esc((string) $m['assigned_name']) : '<span style="color: var(--text-muted);">—</span>' ?></td>
                            <td><?= (int) ($counts[$id] ?? 0) ?> baris</td>
                            <td>
                                <span class="badge badge-<?= $m['status'] === \App\Models\RenjaMatrixModel::STATUS_APPROVED ? 'success' : 'warning' ?>">
                                    <?= esc($statusLabels[(string) $m['status']] ?? (string) $m['status']) ?>
                                </span>
                            </td>
                            <td style="text-align: right; white-space: nowrap;">
                                <a class="btn btn-outline btn-sm" href="<?= site_url('panel/renja/' . $id) ?>">Detail</a>
                                <a class="btn btn-outline btn-sm" href="<?= site_url('panel/renja/' . $id . '/ekspor/excel') ?>">Excel</a>
                                <a class="btn btn-outline btn-sm" href="<?= site_url('panel/renja/' . $id . '/cetak/word') ?>">Word</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?= $this->endSection() ?>

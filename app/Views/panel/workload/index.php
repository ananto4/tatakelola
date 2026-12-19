<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php use App\Libraries\JobWorkloadService as W; ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div style="margin-bottom: 1rem;">
        <h2 style="margin: 0; font-size: 1.15rem;">Analisis Beban Kerja (ABK)</h2>
        <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
            Periode ABK dihitung per unit kerja per tahun, berbasis Analisis Jabatan (Anjab) yang sudah
            <strong>Disahkan</strong>. Kebutuhan pegawai = total beban kerja &divide; waktu kerja efektif per tahun (dengan faktor kelonggaran).
        </p>
    </div>

    <form method="post" action="<?= site_url('panel/abk/simpan') ?>" class="flex wrap gap-2" style="align-items: end; margin-bottom: 1.25rem;">
        <?= csrf_field() ?>
        <div style="flex: 2 1 240px;">
            <label class="form-label" for="work_unit_id">Unit Kerja</label>
            <select class="form-control" id="work_unit_id" name="work_unit_id" required>
                <option value="">-- Pilih Unit Kerja --</option>
                <?php foreach ($workUnits as $wu): ?>
                    <option value="<?= (int) $wu['id'] ?>"><?= esc((string) $wu['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div style="flex: 0 1 110px;">
            <label class="form-label" for="year">Tahun</label>
            <input class="form-control" id="year" name="year" type="number" min="2000" max="2100" value="<?= (int) $defaultYear ?>" required>
        </div>
        <div style="flex: 0 1 160px;">
            <label class="form-label" for="effective_minutes_per_year">Menit Efektif / Tahun</label>
            <input class="form-control" id="effective_minutes_per_year" name="effective_minutes_per_year" type="number" min="60" step="1" value="75000">
        </div>
        <div style="flex: 0 1 120px;">
            <label class="form-label" for="allowance_percent">Kelonggaran (%)</label>
            <input class="form-control" id="allowance_percent" name="allowance_percent" type="number" min="0" max="100" step="0.01" value="0">
        </div>
        <button class="btn btn-primary" type="submit">+ Buat Periode</button>
    </form>

    <form method="get" action="<?= site_url('panel/abk') ?>" class="flex wrap gap-2" style="align-items: end;">
        <div style="flex: 1 1 240px;">
            <label class="form-label" for="q">Cari Unit Kerja / Tahun</label>
            <input class="form-control" id="q" name="q" type="text" value="<?= esc((string) ($filters['q'] ?? ''), 'attr') ?>" placeholder="Ketik kata kunci...">
        </div>
        <div style="flex: 0 1 240px;">
            <label class="form-label" for="unit">Unit Kerja</label>
            <select class="form-control" id="unit" name="unit">
                <option value="">Semua Unit</option>
                <?php foreach ($workUnits as $wu): ?>
                    <option value="<?= (int) $wu['id'] ?>" <?= (int) ($filters['unit'] ?? 0) === (int) $wu['id'] ? 'selected' : '' ?>><?= esc((string) $wu['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="flex gap-1">
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-outline" href="<?= site_url('panel/abk') ?>">Reset</a>
        </div>
    </form>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Unit Kerja</th>
                <th>Tahun</th>
                <th>Status</th>
                <th style="text-align: right;">Jabatan</th>
                <th style="text-align: right;">Kebutuhan (bulat)</th>
                <th style="text-align: right;">Eksisting</th>
                <th style="text-align: right;">Gap</th>
                <th style="text-align: right;">Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($periods === []): ?>
                <tr><td colspan="8" style="text-align: center; padding: 1.75rem; color: var(--text-muted);">Belum ada periode ABK. Buat periode pertama di atas.</td></tr>
            <?php else: ?>
                <?php foreach ($periods as $row): ?>
                    <?php
                    $st   = (string) $row['status'];
                    $gap  = (int) $row['total_required'] - (int) $row['total_existing'];
                    ?>
                    <tr>
                        <td style="font-weight: 700;"><?= esc((string) ($row['work_unit_name'] ?? '-')) ?></td>
                        <td><?= (int) $row['year'] ?></td>
                        <td><span class="<?= esc(W::STATUS_BADGES[$st] ?? 'badge', 'attr') ?>"><?= esc(W::STATUS_LABELS[$st] ?? $st) ?></span></td>
                        <td style="text-align: right;"><?= (int) $row['position_count'] ?></td>
                        <td style="text-align: right;"><?= (int) $row['total_required'] ?></td>
                        <td style="text-align: right;"><?= (int) $row['total_existing'] ?></td>
                        <td style="text-align: right; font-weight: 700; color: <?= $gap > 0 ? 'var(--danger, #dc2626)' : ($gap < 0 ? '#d97706' : 'inherit') ?>;">
                            <?= $gap > 0 ? '+' : '' ?><?= $gap ?>
                        </td>
                        <td style="text-align: right; white-space: nowrap;">
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/abk/' . (int) $row['id']) ?>">Detail</a>
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/abk/' . (int) $row['id'] . '/word') ?>" title="Cetak printout Word (.docx) dokumen ABK periode ini">Cetak Word</a>
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/abk/' . (int) $row['id'] . '/pdf') ?>" title="Cetak printout PDF dokumen ABK periode ini">Cetak PDF</a>
                            <?php if ($st === 'draft'): ?>
                                <form action="<?= site_url('panel/abk/' . (int) $row['id'] . '/hapus') ?>" method="post" style="display: inline;"
                                    onsubmit="return confirm('Hapus periode ABK ini beserta seluruh perhitungannya?');">
                                    <?= csrf_field() ?>
                                    <button class="btn btn-outline btn-sm" type="submit" style="color: var(--danger, #dc2626); border-color: #fecaca;">Hapus</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<?= $this->endSection() ?>

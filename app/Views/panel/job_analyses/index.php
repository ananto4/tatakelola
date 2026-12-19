<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php use App\Libraries\JobAnalysisService as S; ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert">
        <?= esc((string) session()->getFlashdata('success')) ?>
    </div>
<?php endif; ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert">
        <?= esc((string) session()->getFlashdata('error')) ?>
    </div>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div style="margin-bottom: 1rem;">
        <h2 style="margin: 0; font-size: 1.15rem;">Analisis Jabatan (Anjab)</h2>
        <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
            Satu jabatan hanya boleh memiliki satu anjab yang sedang diproses. Anjab yang sudah disahkan tidak dapat diubah;
            revisi dilakukan dengan membuat versi baru.
            <?php if ((int) $withoutAnjab > 0): ?>
                <strong><?= (int) $withoutAnjab ?></strong> jabatan aktif belum pernah dibuatkan anjab.
            <?php endif; ?>
        </p>
    </div>

    <form method="post" action="<?= site_url('panel/anjab/buat') ?>" class="flex wrap gap-2" style="align-items: end; margin-bottom: 1.25rem;">
        <?= csrf_field() ?>
        <div style="flex: 1 1 320px;">
            <label class="form-label" for="position_id" style="display: block; margin-bottom: 0.3rem;">Buat draft anjab untuk jabatan</label>
            <select class="form-control" id="position_id" name="position_id" required>
                <option value="">-- Pilih Jabatan --</option>
                <?php foreach ($availablePositions as $pos): ?>
                    <option value="<?= (int) $pos['id'] ?>">
                        <?= esc((string) $pos['name']) ?> (<?= esc((string) ($pos['work_unit_name'] ?? '-')) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <button class="btn btn-primary" type="submit" <?= $availablePositions === [] ? 'disabled' : '' ?>>+ Buat Draft Anjab</button>
    </form>

    <details style="margin-bottom: 1.25rem;">
        <summary style="cursor: pointer; font-weight: 600; font-size: 0.92rem;">Impor Anjab dari satker lain (Excel / paket JSON)</summary>
        <div class="flex wrap gap-2" style="margin-top: .75rem; align-items: end;">
            <form method="post" action="<?= site_url('panel/anjab/impor/excel') ?>" enctype="multipart/form-data" class="flex wrap gap-2" style="align-items: end; flex: 1 1 380px;">
                <?= csrf_field() ?>
                <div style="flex: 1 1 240px;">
                    <label class="form-label" for="excel_file" style="display: block; margin-bottom: 0.3rem;">File Excel (.xlsx) — bisa diedit dulu</label>
                    <input class="form-control" id="excel_file" name="excel_file" type="file" accept=".xlsx" required>
                </div>
                <button class="btn btn-primary" type="submit">Impor Excel</button>
            </form>
            <form method="post" action="<?= site_url('panel/anjab/impor/paket') ?>" enctype="multipart/form-data" class="flex wrap gap-2" style="align-items: end; flex: 1 1 380px;">
                <?= csrf_field() ?>
                <div style="flex: 1 1 240px;">
                    <label class="form-label" for="paket_file" style="display: block; margin-bottom: 0.3rem;">Paket JSON (clone lossless)</label>
                    <input class="form-control" id="paket_file" name="paket_file" type="file" accept=".json" required>
                </div>
                <button class="btn btn-outline" type="submit">Impor Paket</button>
            </form>
        </div>
        <p style="margin: .5rem 0 0; font-size: 0.82rem; color: var(--text-muted);">
            Jabatan tujuan dicocokkan berdasarkan <strong>kode posisi</strong>. Hasil impor selalu berstatus
            <strong>Draft</strong> — periksa isinya lalu ajukan untuk diverifikasi.
        </p>
    </details>

    <form method="get" action="<?= site_url('panel/anjab') ?>" class="flex wrap gap-2" style="align-items: end;">
        <div style="flex: 1 1 240px;">
            <label class="form-label" for="q" style="display: block; margin-bottom: 0.3rem;">Cari Jabatan / Kode / Unit Kerja</label>
            <input class="form-control" id="q" name="q" type="text" value="<?= esc($filters['q'] ?? '', 'attr') ?>" placeholder="Ketik kata kunci...">
        </div>

        <div style="flex: 0 1 200px;">
            <label class="form-label" for="status" style="display: block; margin-bottom: 0.3rem;">Status</label>
            <select class="form-control" id="status" name="status">
                <option value="">Semua Status</option>
                <?php foreach (S::STATUS_LABELS as $key => $label): ?>
                    <option value="<?= esc($key, 'attr') ?>" <?= ($filters['status'] ?? '') === $key ? 'selected' : '' ?>><?= esc($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="flex gap-1">
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-outline" href="<?= site_url('panel/anjab') ?>">Reset</a>
        </div>
    </form>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Jabatan &amp; Unit Kerja</th>
                <th>Versi</th>
                <th>Tahun</th>
                <th>Status</th>
                <th>Berlaku Sejak</th>
                <th style="text-align: right;">Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($analyses === []): ?>
                <tr>
                    <td colspan="6" style="text-align: center; padding: 1.75rem; color: var(--text-muted);">
                        Belum ada data anjab yang sesuai filter.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($analyses as $row): ?>
                    <?php $st = (string) $row['status']; ?>
                    <tr>
                        <td>
                            <div style="font-weight: 700;"><?= esc((string) $row['position_name']) ?></div>
                            <div style="font-size: 0.82rem; color: var(--text-muted);">
                                <?= esc((string) ($row['work_unit_name'] ?? '-')) ?>
                                <?php if (! empty($row['echelon_level'])): ?> &bull; <?= esc((string) $row['echelon_level']) ?><?php endif; ?>
                            </div>
                        </td>
                        <td>v<?= (int) $row['version'] ?></td>
                        <td><?= (int) $row['year'] ?></td>
                        <td><span class="<?= esc(S::STATUS_BADGES[$st] ?? 'badge', 'attr') ?>"><?= esc(S::STATUS_LABELS[$st] ?? $st) ?></span></td>
                        <td><?= esc((string) ($row['effective_date'] ?: '-')) ?></td>
                        <td style="text-align: right; white-space: nowrap;">
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/anjab/' . (int) $row['id']) ?>">Lihat</a>
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/anjab/' . (int) $row['id'] . '/ekspor/excel') ?>" title="Ekspor ke Excel (.xlsx)">Excel</a>
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/anjab/' . (int) $row['id'] . '/ekspor/paket') ?>" title="Ekspor paket JSON (clone lossless)">JSON</a>
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/anjab/' . (int) $row['id'] . '/word') ?>" title="Cetak printout Word (.docx) formulir anjab ini">Cetak Word</a>
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/anjab/' . (int) $row['id'] . '/pdf') ?>" title="Cetak printout PDF formulir anjab ini">Cetak PDF</a>
                            <?php if ($st === 'draft'): ?>
                                <a class="btn btn-outline btn-sm" href="<?= site_url('panel/anjab/' . (int) $row['id'] . '/edit') ?>">Isi / Edit</a>
                                <form action="<?= site_url('panel/anjab/' . (int) $row['id'] . '/hapus') ?>" method="post" style="display: inline;" onsubmit="return confirm('Hapus draft anjab ini beserta seluruh isinya?');">
                                    <?= csrf_field() ?>
                                    <button class="btn btn-outline btn-sm" type="submit" style="color: var(--danger); border-color: #fecaca;">Hapus</button>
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
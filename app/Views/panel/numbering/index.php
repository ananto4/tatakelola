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
            <h2 style="margin: 0; font-size: 1.15rem;">Pola Penomoran Dokumen</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Fondasi nomor surat keluar, SK, BAST, dan dokumen lain. Urutan reset per tahun dari tanggal dokumen; nomor yang sudah terbit tidak dipakai ulang.
            </p>
        </div>
        <div class="flex gap-1">
            <a class="btn btn-primary btn-sm" href="<?= site_url('panel/penomoran/tambah') ?>">+ Tambah Pola</a>
        </div>
    </div>

    <form method="get" action="<?= site_url('panel/penomoran') ?>" class="flex wrap gap-2" style="align-items: end;">
        <div style="flex: 1 1 240px;">
            <label class="form-label" for="q">Cari Kode / Nama / Template</label>
            <input class="form-control" id="q" name="q" type="text" value="<?= esc($filters['q'] ?? '', 'attr') ?>" placeholder="Contoh: surat_keluar, {seq}, SAKIP">
        </div>
        <div class="flex gap-1">
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-outline" href="<?= site_url('panel/penomoran') ?>">Reset</a>
        </div>
    </form>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Pola</th>
                <th>Template</th>
                <th>Segmen &amp; Terbit</th>
                <th>Status</th>
                <th style="text-align: right;">Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($patterns === []): ?>
                <tr>
                    <td colspan="5" style="text-align: center; padding: 1.75rem; color: var(--text-muted);">
                        Belum ada pola penomoran.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($patterns as $p): ?>
                    <tr>
                        <td>
                            <div><code><?= esc((string) $p['code']) ?></code> <strong><?= esc((string) $p['name']) ?></strong></div>
                            <?php if (! empty($p['document_type'])): ?>
                                <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 0.2rem;"><?= esc((string) $p['document_type']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td><code style="word-break: break-all;"><?= esc((string) $p['template']) ?></code></td>
                        <td>
                            <div><?= (int) ($p['segment_count'] ?? 0) ?> nilai segmen</div>
                            <div style="font-size: 0.82rem; color: var(--text-muted);"><?= (int) ($p['issue_count'] ?? 0) ?> nomor terbit</div>
                        </td>
                        <td>
                            <?php if (! empty($p['is_active'])): ?>
                                <span class="badge badge-success">Aktif</span>
                            <?php else: ?>
                                <span class="badge badge-warning">Nonaktif</span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align: right; white-space: nowrap;">
                            <a class="btn btn-primary btn-sm" href="<?= site_url('panel/penomoran/' . (int) $p['id']) ?>">Detail</a>
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/penomoran/' . (int) $p['id'] . '/edit') ?>">Edit</a>
                            <form action="<?= site_url('panel/penomoran/' . (int) $p['id'] . '/hapus') ?>" method="post" style="display: inline;" onsubmit="return confirm('Hapus pola ini? Pola yang sudah memiliki nomor terbit tidak dapat dihapus.');">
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

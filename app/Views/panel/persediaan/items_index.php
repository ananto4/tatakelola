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
            <h2 style="margin: 0; font-size: 1.15rem;">Jenis Barang Persediaan</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">Master barang habis pakai beserta satuan dan stok minimum.</p>
        </div>
        <div class="flex gap-1">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/persediaan/penerimaan/tambah') ?>">Terima Barang</a>
            <a class="btn btn-primary btn-sm" href="<?= site_url('panel/persediaan/barang/tambah') ?>">+ Tambah Barang</a>
        </div>
    </div>
    <form method="get" action="<?= site_url('panel/persediaan/barang') ?>" class="flex wrap gap-2" style="align-items: end; margin-top: 1rem;">
        <div style="flex: 1 1 240px;">
            <label class="form-label" for="q">Cari Kode / Nama / Kategori</label>
            <input class="form-control" id="q" name="q" type="text" value="<?= esc($filters['q'] ?? '', 'attr') ?>" placeholder="Contoh: ATK-001, Kertas A4">
        </div>
        <div class="flex gap-1">
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-outline" href="<?= site_url('panel/persediaan/barang') ?>">Reset</a>
        </div>
    </form>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead><tr><th>Kode</th><th>Nama Barang</th><th>Kategori</th><th>Satuan</th><th>Stok Tersedia</th><th>Stok Min.</th><th>Status</th><th style="text-align: right;">Aksi</th></tr></thead>
        <tbody>
            <?php if (($items ?? []) === []): ?>
                <tr><td colspan="8" style="text-align: center; padding: 1.5rem; color: var(--text-muted);">Belum ada jenis barang.</td></tr>
            <?php else: ?>
                <?php foreach ($items as $it): ?>
                    <tr>
                        <td><code><?= esc((string) $it['code']) ?></code></td>
                        <td><strong><?= esc((string) $it['name']) ?></strong><br><span style="color: var(--text-muted); font-size: 0.85rem;"><?= esc((string) ($it['location_name'] ?? '')) ?></span></td>
                        <td><?= esc((string) ($it['category'] ?? '-')) ?></td>
                        <td><?= esc((string) $it['unit']) ?></td>
                        <td><?= esc(\App\Libraries\StockService::qty((float) $it['on_hand'] - (float) $it['reserved'])) ?></td>
                        <td><?= esc(\App\Libraries\StockService::qty($it['min_stock'])) ?></td>
                        <td><?= ! empty($it['is_active']) ? '<span class="badge badge-success">Aktif</span>' : '<span class="badge badge-warning">Nonaktif</span>' ?></td>
                        <td style="text-align: right;">
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/persediaan/barang/' . (int) $it['id'] . '/kartu-stok') ?>">Kartu Stok</a>
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/persediaan/barang/' . (int) $it['id'] . '/edit') ?>">Edit</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<?= $this->endSection() ?>

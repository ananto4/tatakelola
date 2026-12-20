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
            <h2 style="margin: 0; font-size: 1.15rem;">Master BMN</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Aset Barang Milik Negara: laptop, kendaraan, dan lainnya. Tanpa approval — petugas langsung mencatat dan mencetak.
            </p>
        </div>
        <div class="flex gap-1">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/bmn/templates') ?>">Template Cetak</a>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/bmn/ruangan') ?>">Ruangan</a>
            <a class="btn btn-primary btn-sm" href="<?= site_url('panel/bmn/tambah') ?>">+ Tambah BMN</a>
        </div>
    </div>

    <form method="get" action="<?= site_url('panel/bmn') ?>" class="flex wrap gap-2" style="align-items: end;">
        <div style="flex: 1 1 240px;">
            <label class="form-label" for="q">Cari Kode / Nama / Serial / Nopol</label>
            <input class="form-control" id="q" name="q" type="text" value="<?= esc($filters['q'] ?? '', 'attr') ?>" placeholder="Contoh: LAP-001, ThinkPad, B 1234">
        </div>
        <div style="flex: 0 1 150px;">
            <label class="form-label" for="kategori">Kategori</label>
            <select class="form-control" id="kategori" name="kategori">
                <option value="">Semua</option>
                <option value="laptop" <?= ($filters['kategori'] ?? '') === 'laptop' ? 'selected' : '' ?>>Laptop</option>
                <option value="vehicle" <?= ($filters['kategori'] ?? '') === 'vehicle' ? 'selected' : '' ?>>Kendaraan</option>
                <option value="other" <?= ($filters['kategori'] ?? '') === 'other' ? 'selected' : '' ?>>Lainnya</option>
            </select>
        </div>
        <div style="flex: 0 1 180px;">
            <label class="form-label" for="ruangan">Ruangan</label>
            <select class="form-control" id="ruangan" name="ruangan">
                <option value="">Semua Ruangan</option>
                <?php foreach ($rooms ?? [] as $room): ?>
                    <option value="<?= (int) $room['id'] ?>" <?= (string) ($filters['ruangan'] ?? '') === (string) $room['id'] ? 'selected' : '' ?>><?= esc((string) $room['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div style="flex: 0 1 150px;">
            <label class="form-label" for="kondisi">Kondisi</label>
            <select class="form-control" id="kondisi" name="kondisi">
                <option value="">Semua</option>
                <option value="good" <?= ($filters['kondisi'] ?? '') === 'good' ? 'selected' : '' ?>>Baik</option>
                <option value="minor_damage" <?= ($filters['kondisi'] ?? '') === 'minor_damage' ? 'selected' : '' ?>>Rusak Ringan</option>
                <option value="major_damage" <?= ($filters['kondisi'] ?? '') === 'major_damage' ? 'selected' : '' ?>>Rusak Berat</option>
            </select>
        </div>
        <div class="flex gap-1">
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-outline" href="<?= site_url('panel/bmn') ?>">Reset</a>
        </div>
    </form>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>BMN</th>
                <th>Kategori &amp; Detail</th>
                <th>Lokasi</th>
                <th>Kondisi</th>
                <th style="text-align: right;">Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($assets === []): ?>
                <tr>
                    <td colspan="5" style="text-align: center; padding: 1.75rem; color: var(--text-muted);">
                        Belum ada data BMN.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($assets as $asset): ?>
                    <tr>
                        <td>
                            <div><code><?= esc((string) $asset['asset_code']) ?></code> <strong><?= esc((string) $asset['name']) ?></strong></div>
                            <?php if (! empty($asset['photo_path'])): ?>
                                <div style="margin-top: 0.35rem;">
                                    <img src="<?= site_url('panel/bmn/' . (int) $asset['id'] . '/foto') ?>" alt="Foto BMN" style="width: 72px; height: 54px; object-fit: cover; border-radius: 6px; border: 1px solid #e5e7eb;">
                                </div>
                            <?php endif; ?>
                            <?php if (! empty($asset['detail_line'])): ?>
                                <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 0.2rem;"><?= esc((string) $asset['detail_line']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div><?= esc((string) ($asset['category_label'] ?? '')) ?></div>
                            <?php if (! empty($asset['brand']) || ! empty($asset['model_type'])): ?>
                                <div style="font-size: 0.82rem; color: var(--text-muted);"><?= esc(trim((string) ($asset['brand'] ?? '') . ' ' . (string) ($asset['model_type'] ?? ''))) ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div><?= esc((string) ($asset['room_name'] ?? '-')) ?></div>
                            <?php if (! empty($asset['pic_display_name'])): ?>
                                <div style="font-size: 0.82rem; color: var(--text-muted);">PIC: <?= esc((string) $asset['pic_display_name']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (($asset['condition'] ?? '') === 'good'): ?>
                                <span class="badge badge-success">Baik</span>
                            <?php elseif (($asset['condition'] ?? '') === 'minor_damage'): ?>
                                <span class="badge badge-warning">Rusak Ringan</span>
                            <?php else: ?>
                                <span class="badge badge-danger">Rusak Berat</span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align: right; white-space: nowrap;">
                            <a class="btn btn-primary btn-sm" href="<?= site_url('panel/bmn/' . (int) $asset['id']) ?>">Detail</a>
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/bmn/' . (int) $asset['id'] . '/kartu') ?>">Kartu</a>
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/bmn/' . (int) $asset['id'] . '/edit') ?>">Edit</a>
                            <form action="<?= site_url('panel/bmn/' . (int) $asset['id'] . '/hapus') ?>" method="post" style="display: inline;" onsubmit="return confirm('Hapus BMN ini beserta riwayat perawatan dan penugasannya?');">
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

<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php $isEdit = ($mode ?? 'create') === 'edit'; $item = $item ?? null; ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('errors')): ?>
    <div class="alert alert-danger" role="alert"><ul style="margin: 0; padding-left: 1.1rem;"><?php foreach ((array) session()->getFlashdata('errors') as $e): ?><li><?= esc((string) $e) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<section class="card">
    <h2 style="margin-top: 0;"><?= $isEdit ? 'Ubah Jenis Barang' : 'Tambah Jenis Barang' ?></h2>
    <form method="post" action="<?= site_url($isEdit ? 'panel/persediaan/barang/' . (int) $item['id'] . '/update' : 'panel/persediaan/barang/simpan') ?>">
        <?= csrf_field() ?>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 1rem;">
            <div>
                <label class="form-label" for="code">Kode Barang *</label>
                <input class="form-control" id="code" name="code" type="text" required value="<?= esc((string) (old('code', $item['code'] ?? '')), 'attr') ?>" placeholder="Contoh: ATK-001">
            </div>
            <div>
                <label class="form-label" for="name">Nama Barang *</label>
                <input class="form-control" id="name" name="name" type="text" required value="<?= esc((string) (old('name', $item['name'] ?? '')), 'attr') ?>">
            </div>
            <div>
                <label class="form-label" for="category">Kategori</label>
                <input class="form-control" id="category" name="category" type="text" list="cat-list" value="<?= esc((string) (old('category', $item['category'] ?? '')), 'attr') ?>" placeholder="ATK / Kebersihan / Konsumsi">
                <datalist id="cat-list"><option value="ATK"></option><option value="Kebersihan"></option><option value="Konsumsi"></option><option value="Suku Cadang"></option></datalist>
            </div>
            <div>
                <label class="form-label" for="unit">Satuan *</label>
                <input class="form-control" id="unit" name="unit" type="text" required list="unit-list" value="<?= esc((string) (old('unit', $item['unit'] ?? 'pcs')), 'attr') ?>">
                <datalist id="unit-list"><option value="pcs"></option><option value="box"></option><option value="rim"></option><option value="pack"></option><option value="liter"></option><option value="kg"></option><option value="botol"></option></datalist>
            </div>
            <div>
                <label class="form-label" for="default_location_id">Gudang Default</label>
                <select class="form-control" id="default_location_id" name="default_location_id">
                    <option value="">— Semua gudang —</option>
                    <?php foreach ($locations ?? [] as $loc): ?>
                        <option value="<?= (int) $loc['id'] ?>" <?= (string) old('default_location_id', $item['default_location_id'] ?? '') === (string) $loc['id'] ? 'selected' : '' ?>><?= esc((string) $loc['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="form-label" for="min_stock">Stok Minimum</label>
                <input class="form-control" id="min_stock" name="min_stock" type="number" step="0.001" min="0" value="<?= esc((string) (old('min_stock', $item['min_stock'] ?? '0')), 'attr') ?>">
                <div style="font-size: 0.8rem; color: var(--text-muted); margin-top: 0.25rem;">Peringatan di Dashboard bila stok tersedia di bawah nilai ini.</div>
            </div>
            <div style="grid-column: 1 / -1;">
                <label class="form-label" for="notes">Keterangan</label>
                <input class="form-control" id="notes" name="notes" type="text" value="<?= esc((string) (old('notes', $item['notes'] ?? '')), 'attr') ?>">
            </div>
            <label style="display: flex; gap: 0.5rem; align-items: center;">
                <input type="checkbox" name="is_active" value="1" <?= old('is_active', $item['is_active'] ?? 1) ? 'checked' : '' ?>>
                <span>Barang aktif (dapat dipilih pada penerimaan &amp; permintaan)</span>
            </label>
        </div>
        <div class="flex gap-1" style="margin-top: 1.25rem;">
            <button class="btn btn-primary" type="submit"><?= $isEdit ? 'Simpan Perubahan' : 'Tambah Barang' ?></button>
            <a class="btn btn-outline" href="<?= site_url('panel/persediaan/barang') ?>">Batal</a>
        </div>
    </form>
</section>

<?= $this->endSection() ?>

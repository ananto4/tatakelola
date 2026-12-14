<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php $isEdit = ($mode ?? 'create') === 'edit'; $loc = $location ?? null; ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('errors')): ?>
    <div class="alert alert-danger" role="alert"><ul style="margin: 0; padding-left: 1.1rem;"><?php foreach ((array) session()->getFlashdata('errors') as $e): ?><li><?= esc((string) $e) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<section class="card">
    <h2 style="margin-top: 0;"><?= $isEdit ? 'Ubah Gudang' : 'Tambah Gudang' ?></h2>
    <form method="post" action="<?= site_url($isEdit ? 'panel/persediaan/gudang/' . (int) $loc['id'] . '/update' : 'panel/persediaan/gudang/simpan') ?>">
        <?= csrf_field() ?>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 1rem;">
            <div>
                <label class="form-label" for="code">Kode Gudang *</label>
                <input class="form-control" id="code" name="code" type="text" required value="<?= esc((string) (old('code', $loc['code'] ?? '')), 'attr') ?>" placeholder="Contoh: GUD-UTAMA">
            </div>
            <div>
                <label class="form-label" for="name">Nama Gudang *</label>
                <input class="form-control" id="name" name="name" type="text" required value="<?= esc((string) (old('name', $loc['name'] ?? '')), 'attr') ?>">
            </div>
            <div>
                <label class="form-label" for="work_unit_id">Unit Kerja</label>
                <select class="form-control" id="work_unit_id" name="work_unit_id">
                    <option value="">— Tanpa unit —</option>
                    <?php foreach ($units ?? [] as $u): ?>
                        <option value="<?= (int) $u['id'] ?>" <?= (string) old('work_unit_id', $loc['work_unit_id'] ?? '') === (string) $u['id'] ? 'selected' : '' ?>><?= esc((string) $u['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="form-label" for="pic_employee_id">PIC Gudang</label>
                <select class="form-control" id="pic_employee_id" name="pic_employee_id">
                    <option value="">— Tanpa PIC —</option>
                    <?php foreach ($employees ?? [] as $emp): ?>
                        <option value="<?= (int) $emp['id'] ?>" <?= (string) old('pic_employee_id', $loc['pic_employee_id'] ?? '') === (string) $emp['id'] ? 'selected' : '' ?>><?= esc((string) ($emp['display_name'] ?? $emp['full_name'])) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="grid-column: 1 / -1;">
                <label class="form-label" for="address">Alamat / Keterangan Lokasi</label>
                <input class="form-control" id="address" name="address" type="text" value="<?= esc((string) (old('address', $loc['address'] ?? '')), 'attr') ?>">
            </div>
            <label style="display: flex; gap: 0.5rem; align-items: center;">
                <input type="checkbox" name="is_active" value="1" <?= old('is_active', $loc['is_active'] ?? 1) ? 'checked' : '' ?>>
                <span>Gudang aktif (dapat dipilih pada penerimaan &amp; permintaan)</span>
            </label>
        </div>
        <div class="flex gap-1" style="margin-top: 1.25rem;">
            <button class="btn btn-primary" type="submit"><?= $isEdit ? 'Simpan Perubahan' : 'Tambah Gudang' ?></button>
            <a class="btn btn-outline" href="<?= site_url('panel/persediaan/gudang') ?>">Batal</a>
        </div>
    </form>
</section>

<?= $this->endSection() ?>

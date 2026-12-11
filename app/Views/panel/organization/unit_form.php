<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php
helper('form');
$isEdit = ($mode ?? 'create') === 'edit';
$u      = $unit ?? [];
$errors = session()->getFlashdata('errors') ?? [];
$action = $isEdit
    ? site_url('panel/organisasi/unit/' . (int) $u['id'] . '/update')
    : site_url('panel/organisasi/unit/simpan');

$val = static fn (string $k, mixed $d = ''): string => esc((string) (old($k) ?? $d), 'attr');
$selParent = (string) (old('parent_work_unit_id') ?? ($u['parent_work_unit_id'] ?? ''));
$active    = old('is_active') !== null ? (bool) old('is_active') : ((int) ($u['is_active'] ?? 1) === 1);
?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>
<?php if ($errors !== []): ?>
    <div class="alert alert-danger" role="alert">
        <ul style="margin: 0; padding-left: 1.2rem;"><?php foreach ($errors as $err): ?><li><?= esc((string) $err) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>

<form method="post" action="<?= esc($action, 'attr') ?>">
    <?= csrf_field() ?>
    <section class="card" style="margin-bottom: 1.25rem;">
        <div class="flex-between wrap gap-2" style="margin-bottom: 1.25rem;">
            <h2 style="margin: 0; font-size: 1.1rem;"><?= $isEdit ? 'Edit Unit Kerja' : 'Unit Kerja Baru' ?></h2>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/organisasi') ?>">&larr; Kembali</a>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label" for="code">Kode *</label>
                <input class="form-control" id="code" name="code" type="text" value="<?= $val('code', $u['code'] ?? '') ?>" required maxlength="50" placeholder="mis. SEKRETARIAT">
            </div>
            <div class="form-group" style="grid-column: span 2;">
                <label class="form-label" for="name">Nama Unit *</label>
                <input class="form-control" id="name" name="name" type="text" value="<?= $val('name', $u['name'] ?? '') ?>" required maxlength="255">
            </div>
            <div class="form-group">
                <label class="form-label" for="parent_work_unit_id">Unit Induk</label>
                <select class="form-control" id="parent_work_unit_id" name="parent_work_unit_id">
                    <option value="">— Tanpa induk (unit tertinggi) —</option>
                    <?php foreach ($parentOptions as $o): ?>
                        <option value="<?= (int) $o['id'] ?>" <?= $selParent === (string) $o['id'] ? 'selected' : '' ?>>
                            <?= str_repeat('— ', (int) $o['depth']) . esc((string) $o['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="justify-content: center;">
                <label style="display: inline-flex; align-items: center; gap: 0.5rem; cursor: pointer;">
                    <input type="checkbox" name="is_active" value="1" <?= $active ? 'checked' : '' ?>>
                    <span>Aktif</span>
                </label>
            </div>
        </div>
    </section>

    <div class="flex gap-1">
        <button class="btn btn-primary" type="submit">Simpan</button>
        <a class="btn btn-outline" href="<?= site_url('panel/organisasi') ?>">Batal</a>
    </div>
</form>

<?= $this->endSection() ?>
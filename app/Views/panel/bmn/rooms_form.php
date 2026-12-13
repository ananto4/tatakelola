<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php
$isEdit = ($mode ?? 'create') === 'edit';
$room   = $room ?? [];
$errors = session()->getFlashdata('errors') ?? [];
$action = $isEdit
    ? site_url('panel/bmn/ruangan/' . (int) $room['id'] . '/update')
    : site_url('panel/bmn/ruangan/simpan');

$val = static function (string $key, string $default = '') use ($room): string {
    $oldVal = old($key);
    if ($oldVal !== null) {
        return esc((string) $oldVal, 'attr');
    }
    return esc((string) ($room[$key] ?? $default), 'attr');
};
$selId = static function (string $key, int|string $id) use ($room): string {
    $current = old($key);
    if ($current === null) {
        $current = isset($room[$key]) && $room[$key] !== null ? (string) $room[$key] : '';
    }
    return (string) $current === (string) $id ? 'selected' : '';
};
$chkActive = static function () use ($room): string {
    $oldVal = old('is_active');
    if ($oldVal !== null) {
        return $oldVal ? 'checked' : '';
    }
    if ($room !== [] && array_key_exists('is_active', $room)) {
        return ! empty($room['is_active']) ? 'checked' : '';
    }
    return 'checked';
};
?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<?php if ($errors !== []): ?>
    <div class="alert alert-danger" role="alert">
        <ul style="margin: 0; padding-left: 1.2rem;">
            <?php foreach ($errors as $err): ?>
                <li><?= esc((string) $err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form method="post" action="<?= esc($action, 'attr') ?>">
    <?= csrf_field() ?>

    <section class="card" style="margin-bottom: 1.25rem;">
        <div class="flex-between wrap gap-2" style="margin-bottom: 1.25rem;">
            <h2 style="margin: 0; font-size: 1.1rem;"><?= $isEdit ? 'Ubah Ruangan' : 'Tambah Ruangan' ?></h2>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/bmn/ruangan') ?>">&larr; Kembali</a>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label" for="name">Nama Ruangan *</label>
                <input class="form-control" id="name" name="name" type="text" value="<?= $val('name') ?>" required maxlength="150" placeholder="Misal: Ruang PTIP, Gudang, Ruang Sidang">
            </div>

            <div class="form-group">
                <label class="form-label" for="work_unit_id">Unit Kerja</label>
                <select class="form-control" id="work_unit_id" name="work_unit_id">
                    <option value="">— Tidak ditentukan —</option>
                    <?php foreach ($workUnits ?? [] as $wu): ?>
                        <option value="<?= (int) $wu['id'] ?>" <?= $selId('work_unit_id', (int) $wu['id']) ?>><?= esc((string) $wu['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label" for="pic_employee_id">Penanggung Jawab (PIC)</label>
                <select class="form-control" id="pic_employee_id" name="pic_employee_id">
                    <option value="">— Belum ditentukan —</option>
                    <?php foreach ($employees ?? [] as $emp): ?>
                        <option value="<?= (int) $emp['id'] ?>" <?= $selId('pic_employee_id', (int) $emp['id']) ?>>
                            <?= esc(trim((string) ($emp['front_title'] ?? '') . ' ' . (string) ($emp['full_name'] ?? ''))) ?><?= ! empty($emp['back_title']) ? ', ' . esc((string) $emp['back_title']) : '' ?><?= ! empty($emp['nip']) ? ' (' . esc((string) $emp['nip']) . ')' : '' ?><?= ! empty($emp['position_name']) ? ' — ' . esc((string) $emp['position_name']) : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <label style="display: inline-flex; align-items: center; gap: 0.45rem; font-weight: 600; cursor: pointer; margin-top: 0.5rem;">
            <input type="checkbox" name="is_active" value="1" <?= $chkActive() ?>>
            <span>Aktif</span>
        </label>
    </section>

    <div class="flex gap-2">
        <button class="btn btn-primary" type="submit"><?= $isEdit ? 'Simpan Perubahan' : 'Simpan Ruangan' ?></button>
        <a class="btn btn-outline" href="<?= site_url('panel/bmn/ruangan') ?>">Batal</a>
    </div>
</form>

<?= $this->endSection() ?>

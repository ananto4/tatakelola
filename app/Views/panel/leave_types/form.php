<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php
$isEdit = ($mode ?? 'create') === 'edit';
$lt     = $leaveType ?? [];
$errors = session()->getFlashdata('errors') ?? [];
$action = $isEdit
    ? site_url('panel/jenis-cuti/' . (int) $lt['id'] . '/update')
    : site_url('panel/jenis-cuti/simpan');

$val = static function (string $key, mixed $default = '') use ($lt): string {
    $oldVal = old($key);
    if ($oldVal !== null) {
        return esc((string) $oldVal, 'attr');
    }
    return esc((string) ($lt[$key] ?? $default), 'attr');
};

$chk = static function (string $key, bool $default = false) use ($lt): string {
    if (old($key) !== null) {
        return old($key) ? 'checked' : '';
    }
    if ($lt !== [] && array_key_exists($key, $lt)) {
        return ! empty($lt[$key]) ? 'checked' : '';
    }
    return $default ? 'checked' : '';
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
            <h2 style="margin: 0; font-size: 1.1rem;"><?= $isEdit ? 'Ubah Jenis Cuti' : 'Tambah Jenis Cuti' ?></h2>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/jenis-cuti') ?>">&larr; Kembali</a>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label" for="code">Kode Jenis Cuti *</label>
                <input class="form-control" id="code" name="code" type="text" value="<?= $val('code') ?>" required placeholder="Misal: CT, CS, CM, CAP">
            </div>

            <div class="form-group">
                <label class="form-label" for="name">Nama Jenis Cuti *</label>
                <input class="form-control" id="name" name="name" type="text" value="<?= $val('name') ?>" required placeholder="Misal: Cuti Tahunan">
            </div>

            <div class="form-group">
                <label class="form-label" for="max_days_per_request">Batas Maksimal Hari / Pengajuan</label>
                <input class="form-control" id="max_days_per_request" name="max_days_per_request" type="number" min="1" max="366" value="<?= $val('max_days_per_request') ?>" placeholder="Kosongkan jika tanpa batas tetap">
            </div>
        </div>

        <div class="form-group">
            <label class="form-label" for="description">Keterangan / Dasar Aturan</label>
            <textarea class="form-control" id="description" name="description" rows="2"><?= esc((string) (old('description') ?? ($lt['description'] ?? ''))) ?></textarea>
        </div>

        <div class="flex wrap gap-3" style="margin-top: 0.5rem;">
            <label style="display: inline-flex; align-items: center; gap: 0.45rem; font-weight: 600; cursor: pointer;">
                <input type="checkbox" name="deducts_annual_balance" value="1" <?= $chk('deducts_annual_balance', false) ?>>
                <span>Potong Saldo Cuti Tahunan (FIFO)</span>
            </label>

            <label style="display: inline-flex; align-items: center; gap: 0.45rem; font-weight: 600; cursor: pointer;">
                <input type="checkbox" name="counts_working_days" value="1" <?= $chk('counts_working_days', true) ?>>
                <span>Hitung Hari Kerja (Kecualikan Libur)</span>
            </label>

            <label style="display: inline-flex; align-items: center; gap: 0.45rem; font-weight: 600; cursor: pointer;">
                <input type="checkbox" name="requires_attachment" value="1" <?= $chk('requires_attachment', false) ?>>
                <span>Wajib Lampiran Dokumen</span>
            </label>

            <label style="display: inline-flex; align-items: center; gap: 0.45rem; font-weight: 600; cursor: pointer;">
                <input type="checkbox" name="is_active" value="1" <?= $chk('is_active', true) ?>>
                <span>Aktif</span>
            </label>
        </div>
    </section>

    <div class="flex gap-2">
        <button class="btn btn-primary" type="submit"><?= $isEdit ? 'Simpan Perubahan' : 'Simpan Jenis Cuti' ?></button>
        <a class="btn btn-outline" href="<?= site_url('panel/jenis-cuti') ?>">Batal</a>
    </div>
</form>

<?= $this->endSection() ?>
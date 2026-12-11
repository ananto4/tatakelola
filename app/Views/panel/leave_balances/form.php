<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php
$isEdit = ($mode ?? 'create') === 'edit';
$bal    = $balance ?? [];
$errors = session()->getFlashdata('errors') ?? [];
$action = $isEdit
    ? site_url('panel/saldo-cuti/' . (int) $bal['id'] . '/update')
    : site_url('panel/saldo-cuti/simpan');

$val = static function (string $key, mixed $default = 0) use ($bal): string {
    $oldVal = old($key);
    if ($oldVal !== null) {
        return esc((string) $oldVal, 'attr');
    }
    return esc((string) ($bal[$key] ?? $default), 'attr');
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
            <h2 style="margin: 0; font-size: 1.1rem;"><?= $isEdit ? 'Ubah Saldo Cuti Tahunan' : 'Tambah Saldo Cuti Tahunan' ?></h2>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/saldo-cuti?year=' . (int) ($year ?? date('Y'))) ?>">&larr; Kembali</a>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label" for="employee_id">Pegawai *</label>
                <?php if ($isEdit): ?>
                    <input type="hidden" name="employee_id" value="<?= (int) $bal['employee_id'] ?>">
                    <input class="form-control" type="text" value="ID Pegawai #<?= (int) $bal['employee_id'] ?>" disabled>
                <?php else: ?>
                    <?php $selEmp = (string) (old('employee_id') ?? ''); ?>
                    <select class="form-control" id="employee_id" name="employee_id" required>
                        <option value="">-- Pilih Pegawai --</option>
                        <?php foreach ($employees as $emp): ?>
                            <option value="<?= (int) $emp['id'] ?>" <?= $selEmp === (string) $emp['id'] ? 'selected' : '' ?>>
                                <?= esc((string) $emp['display_name']) ?> (NIP: <?= esc((string) $emp['nip']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label class="form-label" for="leave_year">Tahun Cuti *</label>
                <input class="form-control" id="leave_year" name="leave_year" type="number" min="2020" max="2099" value="<?= $val('leave_year', $year ?? date('Y')) ?>" required>
            </div>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label" for="two_years_ago_remaining">Hak / Sisa N-2 *</label>
                <input class="form-control" id="two_years_ago_remaining" name="two_years_ago_remaining" type="number" min="0" max="60" value="<?= $val('two_years_ago_remaining', 0) ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="used_two_years_ago">Terpakai N-2 *</label>
                <input class="form-control" id="used_two_years_ago" name="used_two_years_ago" type="number" min="0" max="60" value="<?= $val('used_two_years_ago', 0) ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="previous_year_remaining">Hak / Sisa N-1 *</label>
                <input class="form-control" id="previous_year_remaining" name="previous_year_remaining" type="number" min="0" max="60" value="<?= $val('previous_year_remaining', 0) ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="used_previous_year">Terpakai N-1 *</label>
                <input class="form-control" id="used_previous_year" name="used_previous_year" type="number" min="0" max="60" value="<?= $val('used_previous_year', 0) ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="current_year_quota">Kuota Tahun Berjalan (N) *</label>
                <input class="form-control" id="current_year_quota" name="current_year_quota" type="number" min="0" max="60" value="<?= $val('current_year_quota', 12) ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="used_current_year">Terpakai Tahun Berjalan (N) *</label>
                <input class="form-control" id="used_current_year" name="used_current_year" type="number" min="0" max="60" value="<?= $val('used_current_year', 0) ?>" required>
            </div>
        </div>
    </section>

    <div class="flex gap-2">
        <button class="btn btn-primary" type="submit"><?= $isEdit ? 'Simpan Perubahan' : 'Simpan Saldo' ?></button>
        <a class="btn btn-outline" href="<?= site_url('panel/saldo-cuti?year=' . (int) ($year ?? date('Y'))) ?>">Batal</a>
    </div>
</form>

<?= $this->endSection() ?>
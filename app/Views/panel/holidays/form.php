<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php
$isEdit  = ($mode ?? 'create') === 'edit';
$holiday = $holiday ?? [];
$errors  = session()->getFlashdata('errors') ?? [];
$action  = $isEdit
    ? site_url('panel/hari-libur/' . (int) $holiday['id'] . '/update')
    : site_url('panel/hari-libur/simpan');

$val = static function (string $key, mixed $default = '') use ($holiday): string {
    $oldVal = old($key);
    if ($oldVal !== null) {
        return esc((string) $oldVal, 'attr');
    }
    return esc((string) ($holiday[$key] ?? $default), 'attr');
};

$chk = static function (string $key, bool $default = false) use ($holiday): string {
    if (old($key) !== null) {
        return old($key) ? 'checked' : '';
    }
    if ($holiday !== [] && array_key_exists($key, $holiday)) {
        return ! empty($holiday[$key]) ? 'checked' : '';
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
            <h2 style="margin: 0; font-size: 1.1rem;"><?= $isEdit ? 'Ubah Hari Libur' : 'Tambah Hari Libur' ?></h2>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/hari-libur') ?>">&larr; Kembali</a>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label" for="holiday_date">Tanggal Libur *</label>
                <input class="form-control" id="holiday_date" name="holiday_date" type="date" value="<?= $val('holiday_date') ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="description">Keterangan *</label>
                <input class="form-control" id="description" name="description" type="text" value="<?= $val('description') ?>" required maxlength="255" placeholder="Misal: Tahun Baru Masehi, Idul Fitri, Cuti Bersama Idul Fitri">
            </div>
        </div>

        <div class="flex wrap gap-3" style="margin-top: 0.25rem;">
            <label style="display: inline-flex; align-items: center; gap: 0.45rem; font-weight: 600; cursor: pointer;">
                <input type="checkbox" id="is_joint_leave" name="is_joint_leave" value="1" <?= $chk('is_joint_leave', false) ?>>
                <span>Cuti Bersama</span>
            </label>

            <label style="display: inline-flex; align-items: center; gap: 0.45rem; font-weight: 600; cursor: pointer;">
                <input type="checkbox" id="deducts_annual_leave" name="deducts_annual_leave" value="1" <?= $chk('deducts_annual_leave', false) ?>>
                <span>Potong Saldo Cuti Tahunan</span>
            </label>
        </div>

        <p style="margin: 0.75rem 0 0; font-size: 0.85rem; color: var(--text-muted);">
            Opsi “Potong Saldo Cuti Tahunan” hanya berlaku untuk Cuti Bersama. Tanggal yang ditambahkan di sini dikecualikan dari hitungan hari kerja cuti.
        </p>
    </section>

    <div class="flex gap-2">
        <button class="btn btn-primary" type="submit"><?= $isEdit ? 'Simpan Perubahan' : 'Simpan Hari Libur' ?></button>
        <a class="btn btn-outline" href="<?= site_url('panel/hari-libur') ?>">Batal</a>
    </div>
</form>

<script>
(function () {
    var joint = document.getElementById('is_joint_leave');
    var deducts = document.getElementById('deducts_annual_leave');
    if (!joint || !deducts) return;

    function sync() {
        deducts.disabled = !joint.checked;
        if (!joint.checked) {
            deducts.checked = false;
        }
    }

    joint.addEventListener('change', sync);
    sync();
})();
</script>

<?= $this->endSection() ?>

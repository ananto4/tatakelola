<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php
$isEdit = ($mode ?? 'create') === 'edit';
$a      = $asset ?? [];
$errors = session()->getFlashdata('errors') ?? [];
$action = $isEdit
    ? site_url('panel/bmn/' . (int) $a['id'] . '/update')
    : site_url('panel/bmn/simpan');

$val = static function (string $key, string $default = '') use ($a): string {
    $oldVal = old($key);
    if ($oldVal !== null) {
        return esc((string) $oldVal, 'attr');
    }
    return esc((string) ($a[$key] ?? $default), 'attr');
};

$sel = static function (string $key, string $value) use ($a): string {
    $current = old($key);
    if ($current === null) {
        $current = (string) ($a[$key] ?? '');
    }
    return (string) $current === $value ? 'selected' : '';
};

$roomSelected = static function (int $id) use ($a): string {
    $current = old('room_id');
    if ($current === null) {
        $current = isset($a['room_id']) && $a['room_id'] !== null ? (string) $a['room_id'] : '';
    }
    return (string) $current === (string) $id ? 'selected' : '';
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

<form method="post" action="<?= esc($action, 'attr') ?>" enctype="multipart/form-data">
    <?= csrf_field() ?>

    <section class="card" style="margin-bottom: 1.25rem;">
        <div class="flex-between wrap gap-2" style="margin-bottom: 1.25rem;">
            <h2 style="margin: 0; font-size: 1.1rem;"><?= $isEdit ? 'Ubah BMN' : 'Tambah BMN' ?></h2>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/bmn') ?>">&larr; Kembali</a>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label" for="asset_code">Kode BMN / NUP *</label>
                <input class="form-control" id="asset_code" name="asset_code" type="text" value="<?= $val('asset_code') ?>" required maxlength="100" placeholder="Sesuai SIMAN/KIB, mis. 3100101001001">
            </div>

            <div class="form-group">
                <label class="form-label" for="name">Nama Barang *</label>
                <input class="form-control" id="name" name="name" type="text" value="<?= $val('name') ?>" required maxlength="255" placeholder="Misal: Laptop Lenovo ThinkPad">
            </div>

            <div class="form-group">
                <label class="form-label" for="category">Kategori *</label>
                <select class="form-control" id="category" name="category" required>
                    <option value="laptop" <?= $sel('category', 'laptop') ?>>Laptop</option>
                    <option value="vehicle" <?= $sel('category', 'vehicle') ?>>Kendaraan</option>
                    <option value="other" <?= $sel('category', 'other') ?>>Lainnya</option>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label" for="brand">Merek</label>
                <input class="form-control" id="brand" name="brand" type="text" value="<?= $val('brand') ?>" maxlength="100">
            </div>

            <div class="form-group">
                <label class="form-label" for="model_type">Tipe / Model</label>
                <input class="form-control" id="model_type" name="model_type" type="text" value="<?= $val('model_type') ?>" maxlength="150">
            </div>

            <div class="form-group">
                <label class="form-label" for="serial_number">Nomor Seri</label>
                <input class="form-control" id="serial_number" name="serial_number" type="text" value="<?= $val('serial_number') ?>" maxlength="100">
            </div>

            <div class="form-group" data-vehicle-only>
                <label class="form-label" for="vehicle_plate">Nomor Polisi</label>
                <input class="form-control" id="vehicle_plate" name="vehicle_plate" type="text" value="<?= $val('vehicle_plate') ?>" maxlength="20" placeholder="Khusus kendaraan">
            </div>

            <div class="form-group" data-vehicle-only>
                <label class="form-label" for="vehicle_year">Tahun Kendaraan</label>
                <input class="form-control" id="vehicle_year" name="vehicle_year" type="number" min="1900" max="2100" value="<?= $val('vehicle_year') ?>">
            </div>

            <div class="form-group" data-vehicle-only>
                <label class="form-label" for="engine_number">Nomor Mesin</label>
                <input class="form-control" id="engine_number" name="engine_number" type="text" value="<?= $val('engine_number') ?>" maxlength="100">
            </div>

            <div class="form-group" data-vehicle-only>
                <label class="form-label" for="chassis_number">Nomor Rangka</label>
                <input class="form-control" id="chassis_number" name="chassis_number" type="text" value="<?= $val('chassis_number') ?>" maxlength="100">
            </div>

            <div class="form-group">
                <label class="form-label" for="year_acquired">Tahun Perolehan</label>
                <input class="form-control" id="year_acquired" name="year_acquired" type="number" min="1900" max="2100" value="<?= $val('year_acquired') ?>">
            </div>

            <div class="form-group">
                <label class="form-label" for="condition">Kondisi</label>
                <select class="form-control" id="condition" name="condition">
                    <option value="good" <?= $sel('condition', 'good') ?>>Baik</option>
                    <option value="minor_damage" <?= $sel('condition', 'minor_damage') ?>>Rusak Ringan</option>
                    <option value="major_damage" <?= $sel('condition', 'major_damage') ?>>Rusak Berat</option>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label" for="value">Nilai Perolehan (Rp)</label>
                <input class="form-control" id="value" name="value" type="number" min="1" step="1" value="<?= $val('value') ?>" placeholder="Opsional, tidak tampil di kartu publik">
            </div>

            <div class="form-group">
                <label class="form-label" for="room_id">Ruangan</label>
                <select class="form-control" id="room_id" name="room_id">
                    <option value="">— Belum ditentukan —</option>
                    <?php foreach ($rooms ?? [] as $room): ?>
                        <option value="<?= (int) $room['id'] ?>" <?= $roomSelected((int) $room['id']) ?>>
                            <?= esc((string) $room['name']) ?><?php if (! empty($room['pic_full_name'])): ?> (PIC: <?= esc((string) $room['pic_full_name']) ?>)<?php endif; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p style="margin: 0.35rem 0 0; font-size: 0.82rem; color: var(--text-muted);">PIC ruangan tampil otomatis di kartu dari data Ruangan.</p>
            </div>

            <div class="form-group">
                <label class="form-label" for="photo">Foto BMN</label>
                <input class="form-control" id="photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp">
                <p style="margin: 0.35rem 0 0; font-size: 0.82rem; color: var(--text-muted);">
                    JPG/PNG/WebP maks 2 MB. Foto disimpan privat dan tampil di kartu perawatan.
                    <?php if ($isEdit && ! empty($a['photo_path'])): ?> Kosongkan untuk mempertahankan foto saat ini.<?php endif; ?>
                </p>
                <?php if ($isEdit && ! empty($a['photo_path'])): ?>
                    <div style="margin-top: 0.5rem;">
                        <img src="<?= site_url('panel/bmn/' . (int) $a['id'] . '/foto') ?>" alt="Foto BMN saat ini" style="width: 140px; height: 105px; object-fit: cover; border-radius: 8px; border: 1px solid #e5e7eb;">
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="form-group" style="margin-top: 0.5rem;">
            <label class="form-label" for="notes">Keterangan</label>
            <textarea class="form-control" id="notes" name="notes" rows="3"><?= esc((string) (old('notes') ?? ($a['notes'] ?? ''))) ?></textarea>
        </div>
    </section>

    <div class="flex gap-2">
        <button class="btn btn-primary" type="submit"><?= $isEdit ? 'Simpan Perubahan' : 'Simpan BMN' ?></button>
        <a class="btn btn-outline" href="<?= site_url('panel/bmn') ?>">Batal</a>
    </div>
</form>

<script>
(function () {
    var category = document.getElementById('category');
    if (!category) return;
    function sync() {
        var isVehicle = category.value === 'vehicle';
        document.querySelectorAll('[data-vehicle-only]').forEach(function (el) {
            el.style.display = isVehicle ? '' : 'none';
        });
    }
    category.addEventListener('change', sync);
    sync();
})();
</script>

<?= $this->endSection() ?>

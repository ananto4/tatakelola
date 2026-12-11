<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php
$sch    = $setting ?? [];
$errors = session()->getFlashdata('errors') ?? [];

$val = static function (string $key, string $default = '') use ($sch): string {
    $oldVal = old($key);
    if ($oldVal !== null) {
        return esc((string) $oldVal, 'attr');
    }
    return esc((string) ($sch[$key] ?? $default), 'attr');
};
$selPpk = (string) (old('ppk_employee_id') ?? ($sch['ppk_employee_id'] ?? ''));
?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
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

<form method="post" action="<?= site_url('panel/pengaturan/simpan') ?>" enctype="multipart/form-data">
    <?= csrf_field() ?>

    <section class="card" style="margin-bottom: 1.25rem;">
        <h2 style="margin: 0 0 1rem; font-size: 1.1rem;">Identitas Aplikasi &amp; Satuan Kerja</h2>
        <p style="margin: 0 0 1rem; font-size: .86rem; color: var(--text-muted);">
            Hanya administrator yang dapat mengubah halaman ini. Perubahan nama aplikasi dan logo langsung tampil di sidebar, halaman login, dan beranda.
        </p>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label" for="institution_name">Nama Resmi Satuan Kerja *</label>
                <input class="form-control" id="institution_name" name="institution_name" type="text" value="<?= $val('institution_name') ?>" placeholder="Contoh: Pengadilan Agama Sengkang" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="app_name">Nama Aplikasi *</label>
                <input class="form-control" id="app_name" name="app_name" type="text" value="<?= $val('app_name', 'Tata Kelola') ?>" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="app_short_name">Singkatan (monogram)</label>
                <input class="form-control" id="app_short_name" name="app_short_name" type="text" maxlength="10" value="<?= $val('app_short_name', 'TK') ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="app_tagline">Subjudul Aplikasi</label>
                <input class="form-control" id="app_tagline" name="app_tagline" type="text" value="<?= $val('app_tagline', 'Sistem Manajemen Kepegawaian') ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="city">Kota (kop Formulir Cuti)</label>
                <input class="form-control" id="city" name="city" type="text" value="<?= $val('city') ?>" placeholder="Contoh: Sengkang">
            </div>
            <div class="form-group">
                <label class="form-label" for="phone">Telepon Satker</label>
                <input class="form-control" id="phone" name="phone" type="text" value="<?= $val('phone') ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="email">Email Satker</label>
                <input class="form-control" id="email" name="email" type="email" value="<?= $val('email') ?>">
            </div>
        </div>

        <div class="form-group">
            <label class="form-label" for="address">Alamat Satuan Kerja</label>
            <textarea class="form-control" id="address" name="address" rows="3"><?= esc((string) (old('address') ?? ($sch['address'] ?? '')), 'attr') ?></textarea>
        </div>
    </section>

    <section class="card" style="margin-bottom: 1.25rem;">
        <h3 style="margin: 0 0 1rem; font-size: 1rem;">Logo Satuan Kerja</h3>

        <div class="flex gap-2 wrap" style="align-items: flex-start;">
            <div style="min-width: 110px; min-height: 110px; border: 1px dashed var(--border-strong); border-radius: 12px; display:flex; align-items:center; justify-content:center; background: var(--bg-subtle); padding: .75rem;">
                <?php if (! empty($logoUrl)): ?>
                    <img src="<?= esc($logoUrl) ?>" alt="Logo satuan kerja" style="max-width: 120px; max-height: 120px; object-fit: contain;">
                <?php else: ?>
                    <span style="color: var(--text-muted); font-size: .84rem; text-align:center;">Belum ada logo<br>(monogram teks dipakai)</span>
                <?php endif; ?>
            </div>
            <div style="flex: 1 1 280px;">
                <div class="form-group">
                    <label class="form-label" for="logo">Unggah Logo Baru</label>
                    <input class="form-control" id="logo" name="logo" type="file" accept="image/png,image/jpeg,image/webp,image/svg+xml">
                    <small style="color: var(--text-muted);">PNG, JPG, WebP, atau SVG. Maksimal 2 MB. Logo disimpan privat dan tidak dapat dieksekusi sebagai kode.</small>
                </div>
                <?php if (! empty($sch['logo_path'])): ?>
                    <label style="display:flex; gap:.5rem; align-items:center; font-size:.9rem;">
                        <input type="checkbox" name="logo_remove" value="1"> Hapus logo saat ini
                    </label>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <section class="card" style="margin-bottom: 1.25rem;">
        <h3 style="margin: 0 0 1rem; font-size: 1rem;">Pejabat Pembina Kepegawaian (PPK)</h3>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label" for="ppk_employee_id">PPK Aktif</label>
                <select class="form-control" id="ppk_employee_id" name="ppk_employee_id">
                    <option value="">-- Belum ditentukan --</option>
                    <?php foreach ($employees as $emp): ?>
                        <option value="<?= (int) $emp['id'] ?>" <?= $selPpk === (string) $emp['id'] ? 'selected' : '' ?>>
                            <?= esc((string) $emp['display_name']) ?> (<?= esc((string) $emp['nip']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="decree_number">Nomor SK PPK</label>
                <input class="form-control" id="decree_number" name="decree_number" type="text" value="<?= $val('decree_number') ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="effective_from">Berlaku Dari *</label>
                <input class="form-control" id="effective_from" name="effective_from" type="date" value="<?= $val('effective_from', date('Y-m-d')) ?>" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="effective_to">Berlaku Sampai</label>
                <input class="form-control" id="effective_to" name="effective_to" type="date" value="<?= $val('effective_to') ?>">
                <small style="color: var(--text-muted);">Kosongkan bila masih berlaku.</small>
            </div>
        </div>
    </section>

    <div class="flex gap-2">
        <button class="btn btn-primary" type="submit">Simpan Pengaturan</button>
        <a class="btn btn-outline" href="<?= site_url('panel') ?>">Kembali ke Dashboard</a>
    </div>
</form>

<?= $this->endSection() ?>

<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php
$isEdit   = ($mode ?? 'create') === 'edit';
$emp      = $employee ?? [];
$errors   = session()->getFlashdata('errors') ?? [];
$action   = $isEdit
    ? site_url('panel/pegawai/' . (int) $emp['id'] . '/update')
    : site_url('panel/pegawai/simpan');

$val = static function (string $key, mixed $default = '') use ($emp): string {
    $oldVal = old($key);
    if ($oldVal !== null) {
        return esc((string) $oldVal, 'attr');
    }
    return esc((string) ($emp[$key] ?? $default), 'attr');
};
?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert">
        <?= esc((string) session()->getFlashdata('error')) ?>
    </div>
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
            <h2 style="margin: 0; font-size: 1.1rem;">Identitas Kepegawaian</h2>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/pegawai') ?>">&larr; Kembali</a>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label" for="nip">NIP *</label>
                <input class="form-control" id="nip" name="nip" type="text" value="<?= $val('nip') ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="employment_type">Status Kepegawaian *</label>
                <?php $selType = (string) (old('employment_type') ?? ($emp['employment_type'] ?? 'PNS')); ?>
                <select class="form-control" id="employment_type" name="employment_type" required>
                    <option value="PNS" <?= $selType === 'PNS' ? 'selected' : '' ?>>PNS</option>
                    <option value="PPPK" <?= $selType === 'PPPK' ? 'selected' : '' ?>>PPPK</option>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label" for="rank_grade">Pangkat / Golongan Ruang</label>
                <input class="form-control" id="rank_grade" name="rank_grade" type="text" value="<?= $val('rank_grade') ?>" placeholder="Contoh: Penata / III/c">
            </div>

            <div class="form-group">
                <label class="form-label" for="whatsapp_number">Nomor WhatsApp (terdaftar bot)</label>
                <input class="form-control" id="whatsapp_number" name="whatsapp_number" type="text" value="<?= $val('whatsapp_number') ?>" placeholder="Contoh: 081234567890" inputmode="numeric" autocomplete="tel">
                <small style="color:var(--text-muted);font-size:0.75rem;">Dinormalisasi otomatis ke 628xxxx. Kosong = belum terdaftar di bot WhatsApp.</small>
            </div>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label" for="front_title">Gelar Depan</label>
                <input class="form-control" id="front_title" name="front_title" type="text" value="<?= $val('front_title') ?>" placeholder="Contoh: Dr., H.">
            </div>

            <div class="form-group">
                <label class="form-label" for="full_name">Nama Lengkap (tanpa gelar) *</label>
                <input class="form-control" id="full_name" name="full_name" type="text" value="<?= $val('full_name') ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="back_title">Gelar Belakang</label>
                <input class="form-control" id="back_title" name="back_title" type="text" value="<?= $val('back_title') ?>" placeholder="Contoh: S.H., M.H.">
            </div>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label" for="position_id">Jabatan Saat Ini</label>
                <?php $selPos = (string) (old('position_id') ?? ($emp['position_id'] ?? '')); ?>
                <select class="form-control" id="position_id" name="position_id">
                    <option value="">-- Pilih Jabatan --</option>
                    <?php foreach ($positions as $pos): ?>
                        <option value="<?= (int) $pos['id'] ?>" <?= $selPos === (string) $pos['id'] ? 'selected' : '' ?>>
                            <?= esc((string) $pos['name']) ?> (<?= esc((string) ($pos['work_unit_name'] ?? '-')) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label" for="appointment_date">TMT CPNS / PPPK *</label>
                <input class="form-control" id="appointment_date" name="appointment_date" type="date" value="<?= $val('appointment_date', date('Y-m-d')) ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="contract_end_date">Akhir Kontrak (Khusus PPPK)</label>
                <input class="form-control" id="contract_end_date" name="contract_end_date" type="date" value="<?= $val('contract_end_date') ?>">
            </div>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label" for="system_role">Peran Sistem *</label>
                <?php $selRole = (string) (old('system_role') ?? ($emp['system_role'] ?? 'employee')); ?>
                <select class="form-control" id="system_role" name="system_role" required>
                    <option value="employee" <?= $selRole === 'employee' ? 'selected' : '' ?> <?= ($selRole === 'employee' || \App\Libraries\AccessGuard::canGrantRole('employee')) ? '' : 'disabled' ?>>Pegawai (Employee)</option>
                    <option value="hr_verifier" <?= $selRole === 'hr_verifier' ? 'selected' : '' ?> <?= ($selRole === 'hr_verifier' || \App\Libraries\AccessGuard::canGrantRole('hr_verifier')) ? '' : 'disabled' ?>>Verifikator Kepegawaian (HR Verifier)</option>
                    <option value="approver" <?= $selRole === 'approver' ? 'selected' : '' ?> <?= ($selRole === 'approver' || \App\Libraries\AccessGuard::canGrantRole('approver')) ? '' : 'disabled' ?>>Pejabat Berwenang / Atasan (Approver)</option>
                    <option value="admin" <?= $selRole === 'admin' ? 'selected' : '' ?> <?= ($selRole === 'admin' || \App\Libraries\AccessGuard::canGrantRole('admin')) ? '' : 'disabled' ?>>Administrator Sistem (Admin)</option>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label" for="photo">Foto Profil (JPG/PNG/WebP, maks 2 MB)</label>
                <input class="form-control" id="photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp">
            </div>

            <div class="form-group" style="justify-content: center;">
                <?php $checkedActive = old('is_active') !== null ? (bool) old('is_active') : ((int) ($emp['is_active'] ?? 1) === 1); ?>
                <label style="display: inline-flex; align-items: center; gap: 0.5rem; font-weight: 600; cursor: pointer; margin-top: 1.4rem;">
                    <input type="checkbox" name="is_active" value="1" <?= $checkedActive ? 'checked' : '' ?>>
                    <span>Pegawai Aktif</span>
                </label>
            </div>
        </div>
    </section>

    <section class="card" style="margin-bottom: 1.25rem;">
        <h2 style="margin: 0 0 0.5rem; font-size: 1.1rem;">Akun Login Sistem</h2>
        <?php $hasUser = ! empty($emp['user_id']); ?>
        <?php if (! $hasUser): ?>
            <label style="display: inline-flex; align-items: center; gap: 0.5rem; font-weight: 600; margin-bottom: 1rem; cursor: pointer;">
                <input type="checkbox" name="create_user_account" value="1" <?= old('create_user_account') ? 'checked' : '' ?>>
                <span>Sekaligus buatkan akun login untuk pegawai ini</span>
            </label>
        <?php else: ?>
            <p style="margin: 0 0 1rem; font-size: 0.86rem; color: var(--text-muted);">
                Pegawai ini sudah terhubung dengan akun login. Kosongkan kata sandi jika tidak ingin mengubahnya.
            </p>
        <?php endif; ?>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label" for="username">Username Login</label>
                <input class="form-control" id="username" name="username" type="text" value="<?= $val('username', $emp['nip'] ?? '') ?>" placeholder="Bisa diisi NIP atau username">
            </div>

            <div class="form-group">
                <label class="form-label" for="email">Email Dinas / Pribadi</label>
                <input class="form-control" id="email" name="email" type="email" value="<?= $val('email', $emp['user_email'] ?? '') ?>">
            </div>

            <div class="form-group">
                <label class="form-label" for="password"><?= $hasUser ? 'Kata Sandi Baru (Opsional)' : 'Kata Sandi Awal' ?></label>
                <input class="form-control" id="password" name="password" type="password" autocomplete="new-password" placeholder="Minimal 8 karakter">
            </div>
        </div>
    </section>

    <div class="flex gap-2">
        <button class="btn btn-primary" type="submit"><?= $isEdit ? 'Simpan Perubahan' : 'Simpan Pegawai' ?></button>
        <a class="btn btn-outline" href="<?= site_url('panel/pegawai') ?>">Batal</a>
    </div>
</form>

<?= $this->endSection() ?>
<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php
$isEdit = ($mode ?? 'create') === 'edit';
$u      = $user ?? [];
$errors = session()->getFlashdata('errors') ?? [];
$action = $isEdit
    ? site_url('panel/users/' . (int) $u['id'] . '/update')
    : site_url('panel/users/simpan');

$val = static function (string $key, mixed $default = '') use ($u): string {
    $oldVal = old($key);
    if ($oldVal !== null) {
        return esc((string) $oldVal, 'attr');
    }
    return esc((string) ($u[$key] ?? $default), 'attr');
};

$isLocked = $isEdit && ! empty($u['locked_until']) && strtotime((string) $u['locked_until']) > time();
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

<form method="post" action="<?= esc($action, 'attr') ?>">
    <?= csrf_field() ?>

    <section class="card" style="margin-bottom: 1.25rem;">
        <div class="flex-between wrap gap-2" style="margin-bottom: 1.25rem;">
            <h2 style="margin: 0; font-size: 1.1rem;">Informasi Akun &amp; Hak Akses</h2>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/users') ?>">&larr; Kembali</a>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label" for="username">Username Login *</label>
                <input class="form-control" id="username" name="username" type="text" value="<?= $val('username') ?>" required autocomplete="off">
            </div>

            <div class="form-group">
                <label class="form-label" for="email">Email</label>
                <input class="form-control" id="email" name="email" type="email" value="<?= $val('email') ?>" autocomplete="off">
            </div>

            <div class="form-group">
                <label class="form-label">Role Akses * <span style="font-weight: 400; color: var(--text-muted);">(boleh lebih dari satu)</span></label>
                <?php
                $oldRoles = old('roles');
                $selRoles = is_array($oldRoles) ? $oldRoles : (! empty($userRoles) ? $userRoles : ['employee']);
                $roleOptions = [
                    'employee'    => 'Employee (Pegawai)',
                    'hr_verifier' => 'HR Verifier (Verifikator SDM)',
                    'approver'    => 'Approver (Pejabat Berwenang)',
                    'admin'       => 'Admin (Administrator)',
                ];
                ?>
                <div style="display: grid; gap: 0.4rem; margin-top: 0.3rem;">
                    <?php foreach ($roleOptions as $rKey => $rLabel): ?>
                        <label style="display: inline-flex; align-items: center; gap: 0.5rem; cursor: pointer;">
                            <input type="checkbox" name="roles[]" value="<?= esc($rKey, 'attr') ?>" <?= in_array($rKey, $selRoles, true) ? 'checked' : '' ?>>
                            <span><?= esc($rLabel) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label" for="employee_id">Hubungkan ke Pegawai (Opsional)</label>
                <?php $selEmp = (string) (old('employee_id') ?? ($u['employee_id'] ?? '')); ?>
                <select class="form-control" id="employee_id" name="employee_id">
                    <option value="">-- Tanpa Tautan Pegawai --</option>
                    <?php foreach ($employees as $emp): ?>
                        <option value="<?= (int) $emp['id'] ?>" <?= $selEmp === (string) $emp['id'] ? 'selected' : '' ?>>
                            <?= esc((string) $emp['display_name']) ?> (NIP: <?= esc((string) $emp['nip']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label" for="password"><?= $isEdit ? 'Kata Sandi Baru (Kosongkan jika tidak diubah)' : 'Kata Sandi *' ?></label>
                <input class="form-control" id="password" name="password" type="password" <?= $isEdit ? '' : 'required' ?> autocomplete="new-password" placeholder="Minimal 8 karakter">
            </div>

            <div class="form-group">
                <label class="form-label" for="password_confirm"><?= $isEdit ? 'Ulangi Kata Sandi Baru' : 'Ulangi Kata Sandi *' ?></label>
                <input class="form-control" id="password_confirm" name="password_confirm" type="password" <?= $isEdit ? '' : 'required' ?> autocomplete="new-password" placeholder="Ketik ulang kata sandi">
            </div>
        </div>

        <div class="flex wrap gap-3" style="margin-top: 0.5rem;">
            <?php $checkedActive = old('is_active') !== null ? (bool) old('is_active') : ((int) ($u['is_active'] ?? 1) === 1); ?>
            <label style="display: inline-flex; align-items: center; gap: 0.5rem; font-weight: 600; cursor: pointer;">
                <input type="checkbox" name="is_active" value="1" <?= $checkedActive ? 'checked' : '' ?>>
                <span>Akun Aktif</span>
            </label>

            <?php $checkedForcePw = old('must_change_password') !== null ? (bool) old('must_change_password') : ((int) ($u['must_change_password'] ?? 0) === 1); ?>
            <label style="display: inline-flex; align-items: center; gap: 0.5rem; font-weight: 600; cursor: pointer;">
                <input type="checkbox" name="must_change_password" value="1" <?= $checkedForcePw ? 'checked' : '' ?>>
                <span>Wajib Ganti Kata Sandi</span>
            </label>

            <?php if ($isLocked): ?>
                <label style="display: inline-flex; align-items: center; gap: 0.5rem; font-weight: 600; color: var(--danger); cursor: pointer;">
                    <input type="checkbox" name="unlock_account" value="1">
                    <span>Buka Kunci Akun (Reset Gagal Login)</span>
                </label>
            <?php endif; ?>
        </div>
    </section>

    <div class="flex gap-2">
        <button class="btn btn-primary" type="submit"><?= $isEdit ? 'Simpan Perubahan' : 'Simpan Akun' ?></button>
        <a class="btn btn-outline" href="<?= site_url('panel/users') ?>">Batal</a>
    </div>
</form>

<?= $this->endSection() ?>
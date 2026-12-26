<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php
$isEdit = ! empty($permit);
$formAction = $isEdit ? site_url('panel/izin-keluar/' . (int) $permit['id'] . '/update') : site_url('panel/izin-keluar/simpan');
$val = static function (string $key, string $default = '') use ($permit) {
    return (string) old($key, (string) ($permit[$key] ?? $default));
};
$safeTime = static function (string $v): string {
    return substr($v, 0, 5);
};
?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<form method="post" action="<?= $formAction ?>">
    <?= csrf_field() ?>

    <section class="card" style="margin-bottom: 1.25rem;">
        <div class="flex-between wrap gap-2" style="margin-bottom: 1.25rem;">
            <div>
                <h2 style="margin: 0; font-size: 1.1rem;"><?= $isEdit ? 'Ubah Izin Keluar' : 'Ajukan Izin Keluar Kantor' ?></h2>
                <p style="margin: 0.2rem 0 0; font-size: 0.85rem; color: var(--text-muted);">
                    Izin keluar sementara di hari kerja. Tidak memotong saldo cuti. Cukup disetujui atasan langsung.
                </p>
            </div>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/izin-keluar') ?>">&larr; Kembali</a>
        </div>

        <?php if (! empty($canManageOthers)): ?>
            <div class="form-group">
                <label class="form-label" for="employee_id">Pegawai (kosongkan = diri sendiri)</label>
                <select class="form-control" id="employee_id" name="employee_id">
                    <option value="">-- Diri Sendiri --</option>
                    <?php foreach ($pejabatList as $pj): ?>
                        <option value="<?= (int) $pj['id'] ?>" <?= $val('employee_id') === (string) $pj['id'] ? 'selected' : '' ?>>
                            <?= esc((string) $pj['display_name']) ?> — <?= esc((string) ($pj['position_name'] ?? '-')) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label" for="type">Jenis Izin *</label>
                <select class="form-control" id="type" name="type" required onchange="document.getElementById('return_wrap').style.display = this.value === 'sementara' ? 'block' : 'none'; document.getElementById('expected_return_time').required = this.value === 'sementara';">
                    <?php foreach (['sementara' => 'Keluar Sementara (kembali hari ini)', 'pulang_awal' => 'Pulang Lebih Awal'] as $k => $label): ?>
                        <option value="<?= esc($k, 'attr') ?>" <?= $val('type', 'sementara') === $k ? 'selected' : '' ?>><?= esc($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label" for="category">Keperluan *</label>
                <select class="form-control" id="category" name="category" required>
                    <?php foreach (['pribadi' => 'Pribadi', 'dinas_lokal' => 'Dinas Lokal', 'lainnya' => 'Lainnya'] as $k => $label): ?>
                        <option value="<?= esc($k, 'attr') ?>" <?= $val('category', 'pribadi') === $k ? 'selected' : '' ?>><?= esc($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label" for="exit_date">Tanggal Izin *</label>
                <input class="form-control" id="exit_date" name="exit_date" type="date" value="<?= esc($val('exit_date', date('Y-m-d')), 'attr') ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="exit_time">Jam Keluar *</label>
                <input class="form-control" id="exit_time" name="exit_time" type="time" value="<?= esc($safeTime($val('exit_time', '10:00:00')), 'attr') ?>" required>
            </div>

            <div class="form-group" id="return_wrap" <?= $val('type', 'sementara') === 'pulang_awal' ? 'style="display:none;"' : '' ?>>
                <label class="form-label" for="expected_return_time">Jam Kembali Rencana *</label>
                <input class="form-control" id="expected_return_time" name="expected_return_time" type="time" value="<?= esc($safeTime($val('expected_return_time')), 'attr') ?>" <?= $val('type', 'sementara') === 'pulang_awal' ? '' : 'required' ?>>
            </div>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label" for="destination">Tujuan (opsional)</label>
                <input class="form-control" id="destination" name="destination" type="text" maxlength="255" value="<?= esc($val('destination'), 'attr') ?>" placeholder="mis. Rumah / Dinas / Bank">
            </div>

            <div class="form-group">
                <label class="form-label" for="supervisor_emp_id">Atasan Langsung</label>
                <select class="form-control" id="supervisor_emp_id" name="supervisor_emp_id">
                    <option value=""><?= ! empty($autoSupervisorName) ? esc((string) $autoSupervisorName) . ' (otomatis)' : '-- Otomatis --' ?></option>
                    <?php foreach ($pejabatList as $pj): ?>
                        <option value="<?= (int) $pj['id'] ?>" <?= $val('supervisor_emp_id', '') === (string) $pj['id'] || ((string) old('supervisor_emp_id') === '' && (string) ($permit['snapshot_supervisor_employee_id'] ?? '') === (string) $pj['id']) ? 'selected' : '' ?>>
                            <?= esc((string) $pj['display_name']) ?> — <?= esc((string) ($pj['position_name'] ?? '-')) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="form-group">
            <label class="form-label" for="reason">Alasan *</label>
            <textarea class="form-control" id="reason" name="reason" rows="3" required minlength="5" maxlength="1000"><?= esc($val('reason')) ?></textarea>
        </div>
    </section>

    <div class="flex gap-2">
        <button class="btn btn-primary" type="submit"><?= $isEdit ? 'Simpan Perubahan' : 'Ajukan Izin Keluar' ?></button>
        <a class="btn btn-outline" href="<?= site_url('panel/izin-keluar') ?>">Batal</a>
    </div>
</form>

<?= $this->endSection() ?>

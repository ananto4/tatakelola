<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php
helper('form');
$isEdit = ($mode ?? 'create') === 'edit';
$r      = $row ?? [];
$errors = session()->getFlashdata('errors') ?? [];
$action = $isEdit
    ? site_url('panel/delegasi/' . (int) $r['id'] . '/update')
    : site_url('panel/delegasi/simpan');

$val       = static fn (string $k, mixed $d = ''): string => esc((string) (old($k) ?? $d), 'attr');
$selType   = (string) (old('acting_type') ?? ($r['acting_type'] ?? 'PLH'));
$selPos    = (string) (old('original_position_id') ?? ($r['original_position_id'] ?? ''));
$selEmp    = (string) (old('acting_employee_id') ?? ($r['acting_employee_id'] ?? ''));
$active    = old('is_active') !== null ? (bool) old('is_active') : ((int) ($r['is_active'] ?? 1) === 1);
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
            <h2 style="margin: 0; font-size: 1.1rem;"><?= $isEdit ? 'Edit Penunjukan' : 'Penunjukan Baru' ?></h2>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/delegasi') ?>">&larr; Kembali</a>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 1rem;">
            <div class="form-group" style="grid-column: 1 / -1;">
                <label class="form-label" for="acting_type">Jenis Penunjukan *</label>
                <select class="form-control" id="acting_type" name="acting_type" required>
                    <?php foreach ($types as $code => $label): ?>
                        <option value="<?= esc($code, 'attr') ?>" <?= $selType === $code ? 'selected' : '' ?>><?= esc($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <div style="font-size: 0.78rem; color: var(--text-muted); margin-top: 0.3rem; line-height: 1.5;">
                    <strong>Plt</strong>: jabatan kosong atau pejabat definitif berhalangan tetap.
                    <strong>Plh</strong>: pejabat definitif berhalangan sementara (cuti, dinas luar).
                    <strong>Delegasi</strong>: pelimpahan sebagian wewenang Pejabat Pembina Kepegawaian / Pejabat yang Berwenang memberikan cuti.
                </div>
            </div>

            <div class="form-group" style="grid-column: span 2;">
                <label class="form-label" for="original_position_id">Jabatan yang Digantikan *</label>
                <select class="form-control" id="original_position_id" name="original_position_id" required>
                    <option value="">-- Pilih jabatan --</option>
                    <?php foreach ($positions as $p): ?>
                        <option value="<?= (int) $p['id'] ?>" <?= $selPos === (string) $p['id'] ? 'selected' : '' ?>>
                            <?= esc((string) $p['name']) ?> — <?= esc((string) ($p['unit_name'] ?? '-')) ?>
                            (<?= esc((string) ($p['holder_name'] ?: 'kosong')) ?>)<?= (int) $p['is_active'] === 1 ? '' : ' [nonaktif]' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group" style="grid-column: span 2;">
                <label class="form-label" for="acting_employee_id">Pelaksana / Penerima Delegasi *</label>
                <select class="form-control" id="acting_employee_id" name="acting_employee_id" required>
                    <option value="">-- Pilih pegawai --</option>
                    <?php foreach ($employees as $e): ?>
                        <?php if ((int) $e['is_active'] !== 1 && $selEmp !== (string) $e['id']) { continue; } ?>
                        <option value="<?= (int) $e['id'] ?>" <?= $selEmp === (string) $e['id'] ? 'selected' : '' ?>>
                            <?= esc((string) $e['display_name']) ?> — <?= esc((string) ($e['position_name'] ?? '-')) ?> (NIP <?= esc((string) $e['nip']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label" for="start_date">Mulai *</label>
                <input class="form-control" id="start_date" name="start_date" type="date" value="<?= $val('start_date', $r['start_date'] ?? date('Y-m-d')) ?>" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="end_date">Berakhir *</label>
                <input class="form-control" id="end_date" name="end_date" type="date" value="<?= $val('end_date', $r['end_date'] ?? '') ?>" required>
            </div>

            <div class="form-group" style="grid-column: span 2;">
                <label class="form-label" for="decree_number">Nomor Surat Perintah / SK</label>
                <input class="form-control" id="decree_number" name="decree_number" type="text" maxlength="150" value="<?= $val('decree_number', $r['decree_number'] ?? '') ?>">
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
        <a class="btn btn-outline" href="<?= site_url('panel/delegasi') ?>">Batal</a>
    </div>
</form>

<?= $this->endSection() ?>
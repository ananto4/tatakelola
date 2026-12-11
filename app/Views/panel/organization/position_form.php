<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php
helper('form');
$isEdit = ($mode ?? 'create') === 'edit';
$p      = $position ?? [];
$errors = session()->getFlashdata('errors') ?? [];
$action = $isEdit
    ? site_url('panel/organisasi/jabatan/' . (int) $p['id'] . '/update')
    : site_url('panel/organisasi/jabatan/simpan');

$val    = static fn (string $k, mixed $d = ''): string => esc((string) (old($k) ?? $d), 'attr');
$flag   = static fn (string $k, mixed $d): bool => old($k) !== null ? (bool) old($k) : (int) $d === 1;
$selUnit   = (string) (old('work_unit_id') ?? ($p['work_unit_id'] ?? ''));
$selParent = (string) (old('parent_position_id') ?? ($p['parent_position_id'] ?? ''));
$echelons  = ['Eselon I.a', 'Eselon I.b', 'Eselon II.a', 'Eselon II.b', 'Eselon III.a', 'Eselon III.b', 'Eselon IV.a', 'Eselon IV.b',
              'JF Ahli Utama', 'JF Ahli Madya', 'JF Ahli Muda', 'JF Ahli Pertama', 'JF Terampil', 'JF Mahir', 'JF Penyelia', 'Pelaksana'];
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
            <h2 style="margin: 0; font-size: 1.1rem;"><?= $isEdit ? 'Edit Jabatan' : 'Jabatan Baru' ?></h2>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/organisasi/jabatan') ?>">&larr; Kembali</a>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label" for="code">Kode *</label>
                <input class="form-control" id="code" name="code" type="text" value="<?= $val('code', $p['code'] ?? '') ?>" required maxlength="50" placeholder="mis. KASUBAG_UMUM">
            </div>
            <div class="form-group" style="grid-column: span 2;">
                <label class="form-label" for="name">Nama Jabatan *</label>
                <input class="form-control" id="name" name="name" type="text" value="<?= $val('name', $p['name'] ?? '') ?>" required maxlength="255">
            </div>

            <div class="form-group">
                <label class="form-label" for="work_unit_id">Unit Kerja *</label>
                <select class="form-control" id="work_unit_id" name="work_unit_id" required>
                    <option value="">-- Pilih unit --</option>
                    <?php foreach ($units as $un): ?>
                        <option value="<?= (int) $un['id'] ?>" <?= $selUnit === (string) $un['id'] ? 'selected' : '' ?>>
                            <?= esc((string) $un['name']) ?><?= (int) $un['is_active'] === 1 ? '' : ' (nonaktif)' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group" style="grid-column: span 2;">
                <label class="form-label" for="parent_position_id">Jabatan Atasan (Induk)</label>
                <select class="form-control" id="parent_position_id" name="parent_position_id">
                    <option value="">— Tanpa atasan (puncak struktur) —</option>
                    <?php foreach ($parents as $pp): ?>
                        <option value="<?= (int) $pp['id'] ?>" <?= $selParent === (string) $pp['id'] ? 'selected' : '' ?>>
                            <?= esc((string) $pp['name']) ?> — <?= esc((string) ($pp['work_unit_name'] ?? '-')) ?><?= (int) $pp['is_active'] === 1 ? '' : ' (nonaktif)' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div style="font-size: 0.78rem; color: var(--text-muted); margin-top: 0.25rem;">
                    Pegawai pada jabatan atasan menjadi atasan langsung dalam persetujuan cuti. Hanya memengaruhi pengajuan baru.
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="echelon_level">Eselon / Jenjang</label>
                <input class="form-control" id="echelon_level" name="echelon_level" type="text" list="echelon-list" value="<?= $val('echelon_level', $p['echelon_level'] ?? '') ?>" maxlength="50">
                <datalist id="echelon-list">
                    <?php foreach ($echelons as $e): ?><option value="<?= esc($e, 'attr') ?>"><?php endforeach; ?>
                </datalist>
            </div>

            <div class="form-group">
                <label class="form-label" for="display_order">Urutan Tampil</label>
                <input class="form-control" id="display_order" name="display_order" type="number" min="0" max="99999" value="<?= $val('display_order', $p['display_order'] ?? 0) ?>">
            </div>

            <div class="form-group" style="justify-content: center; gap: 0.5rem;">
                <label style="display: inline-flex; align-items: center; gap: 0.5rem; cursor: pointer;">
                    <input type="checkbox" name="is_unit_head" value="1" <?= $flag('is_unit_head', $p['is_unit_head'] ?? 0) ? 'checked' : '' ?>>
                    <span>Pimpinan tertinggi unit</span>
                </label>
                <label style="display: inline-flex; align-items: center; gap: 0.5rem; cursor: pointer;">
                    <input type="checkbox" name="is_delegated_leave_approver" value="1" <?= $flag('is_delegated_leave_approver', $p['is_delegated_leave_approver'] ?? 0) ? 'checked' : '' ?>>
                    <span>Menerima delegasi PyB di unitnya</span>
                </label>
                <label style="display: inline-flex; align-items: center; gap: 0.5rem; cursor: pointer;">
                    <input type="checkbox" name="is_active" value="1" <?= $flag('is_active', $p['is_active'] ?? 1) ? 'checked' : '' ?>>
                    <span>Aktif</span>
                </label>
            </div>
        </div>
    </section>

    <section class="card" style="margin-bottom: 1.25rem;">
        <h3 style="margin: 0 0 0.75rem; font-size: 1.05rem;">Bagan Organisasi (opsional)</h3>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label" for="orgchart_template">Template</label>
                <input class="form-control" id="orgchart_template" name="orgchart_template" type="text" value="<?= $val('orgchart_template', $p['orgchart_template'] ?? '') ?>" maxlength="50" placeholder="mis. olivia, ula, ana">
            </div>
            <div class="form-group">
                <label class="form-label" for="orgchart_tags">Tag (pisahkan dengan koma)</label>
                <input class="form-control" id="orgchart_tags" name="orgchart_tags" type="text" value="<?= $val('orgchart_tags', $tagsText ?? '') ?>" maxlength="255" placeholder="mis. assistant, approver">
            </div>
        </div>
    </section>

    <div class="flex gap-1">
        <button class="btn btn-primary" type="submit">Simpan</button>
        <a class="btn btn-outline" href="<?= site_url('panel/organisasi/jabatan') ?>">Batal</a>
    </div>
</form>

<?= $this->endSection() ?>
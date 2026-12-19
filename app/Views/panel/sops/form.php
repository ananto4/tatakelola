<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<section class="card">
    <div class="flex-between wrap gap-2" style="margin-bottom: 1rem;">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;"><?= $mode === 'create' ? 'Tambah SOP' : 'Edit SOP' ?></h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Draft SOP belum bernomor. Nomor rantai diterbitkan saat SOP terbitkan (manual/otomatis) dan terkunci setelahnya.
            </p>
        </div>
        <a class="btn btn-outline btn-sm" href="<?= site_url('panel/sop') ?>">&larr; Kembali</a>
    </div>

    <form action="<?= $mode === 'create' ? site_url('panel/sop/simpan') : site_url('panel/sop/' . (int) $sop['id'] . '/update') ?>" method="post">
        <?= csrf_field() ?>

        <div class="flex wrap gap-2" style="margin-bottom: 0.75rem;">
            <div style="flex: 1 1 320px;">
                <label class="form-label" for="title">Judul SOP <span style="color: var(--danger);">*</span></label>
                <input class="form-control" id="title" name="title" type="text" maxlength="255"
                       value="<?= esc($mode === 'edit' ? (string) ($sop['title'] ?? '') : old('title', ''), 'attr') ?>"
                       placeholder="Contoh: Prosedur Persediaan Barang Habis Pakai" required>
            </div>
            <div style="flex: 1 1 220px;">
                <label class="form-label" for="category_id">Kategori</label>
                <select class="form-control" id="category_id" name="category_id">
                    <option value="">— tanpa kategori —</option>
                    <?php foreach ($categories as $cat): ?>
                        <?php $sel = $mode === 'edit' && (int) ($sop['category_id'] ?? 0) === (int) $cat['id']; ?>
                        <option value="<?= (int) $cat['id'] ?>" <?= $sel ? 'selected' : '' ?>><?= esc((string) $cat['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="flex: 1 1 220px;">
                <label class="form-label" for="work_unit_id">Unit Kerja Pengampu</label>
                <select class="form-control" id="work_unit_id" name="work_unit_id">
                    <option value="">— tanpa unit —</option>
                    <?php foreach ($workUnits as $wu): ?>
                        <?php $sel = $mode === 'edit' && (int) ($sop['work_unit_id'] ?? 0) === (int) $wu['id']; ?>
                        <option value="<?= (int) $wu['id'] ?>" <?= $sel ? 'selected' : '' ?>><?= esc((string) $wu['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div style="margin-bottom: 0.75rem;">
            <label class="form-label" for="purpose">Maksud &amp; Scope (opsional)</label>
            <textarea class="form-control" id="purpose" name="purpose" rows="4" maxlength="5000"
                      placeholder="Uraian singkat maksud prosedur dan lingkup penerapannya..."><?= esc($mode === 'edit' ? (string) ($sop['purpose'] ?? '') : old('purpose', '')) ?></textarea>
        </div>

        <div class="flex wrap gap-2" style="margin-bottom: 0.75rem;">
            <div style="flex: 1 1 200px;">
                <label class="form-label" for="effective_date">Tanggal Berlaku</label>
                <input class="form-control" id="effective_date" name="effective_date" type="date"
                       value="<?= esc($mode === 'edit' ? (string) ($sop['effective_date'] ?? '') : old('effective_date', ''), 'attr') ?>">
            </div>
            <div style="flex: 1 1 200px;">
                <label class="form-label" for="review_date">Tanggal Tinjau Ulang</label>
                <input class="form-control" id="review_date" name="review_date" type="date"
                       value="<?= esc($mode === 'edit' ? (string) ($sop['review_date'] ?? '') : old('review_date', ''), 'attr') ?>">
                <small style="font-size: 0.78rem; color: var(--text-muted);">Dasar pengingat tinjau berkala (integrasi lanjutan).</small>
            </div>
        </div>

        <fieldset style="border: 1px solid var(--border, #e5e7eb); border-radius: 8px; padding: 0.75rem; margin-bottom: 1rem;">
            <legend style="font-size: 0.9rem; font-weight: 600; padding: 0 0.4rem;">Penandatangan (manual)</legend>
            <div class="flex wrap gap-2">
                <div style="flex: 1 1 220px;">
                    <label class="form-label" for="signatory_position">Jabatan</label>
                    <input class="form-control" id="signatory_position" name="signatory_position" type="text" maxlength="150"
                           value="<?= esc($mode === 'edit' ? (string) ($sop['signatory_position'] ?? '') : old('signatory_position', ''), 'attr') ?>"
                           placeholder="Contoh: Kepala Pengadilan Agama ...">
                </div>
                <div style="flex: 1 1 220px;">
                    <label class="form-label" for="signatory_name">Nama</label>
                    <input class="form-control" id="signatory_name" name="signatory_name" type="text" maxlength="150"
                           value="<?= esc($mode === 'edit' ? (string) ($sop['signatory_name'] ?? '') : old('signatory_name', ''), 'attr') ?>">
                </div>
                <div style="flex: 1 1 180px;">
                    <label class="form-label" for="signatory_nip">NIP</label>
                    <input class="form-control" id="signatory_nip" name="signatory_nip" type="text" maxlength="30"
                           value="<?= esc($mode === 'edit' ? (string) ($sop['signatory_nip'] ?? '') : old('signatory_nip', ''), 'attr') ?>">
                </div>
            </div>
        </fieldset>

        <div class="flex gap-1">
            <button class="btn btn-primary" type="submit"><?= $mode === 'create' ? 'Simpan Draft' : 'Simpan Perubahan' ?></button>
            <a class="btn btn-outline" href="<?= site_url('panel/sop') ?>">Batal</a>
        </div>
    </form>
</section>

<?= $this->endSection() ?>
<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php
$isEdit = ($mode ?? 'create') === 'edit';
$p = $pattern ?? [];
$errors = session()->getFlashdata('errors') ?? [];
$val = static function (string $key, string $default = '') use ($p): string {
    $v = old($key);
    if ($v === null) {
        $v = $p[$key] ?? $default;
    }
    return esc((string) ($v ?? ''), 'attr');
};
$activeChecked = old('is_active');
if ($activeChecked === null) {
    $activeChecked = $isEdit ? (! empty($p['is_active']) ? '1' : '') : '1';
}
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
            <?php foreach ((array) $errors as $err): ?>
                <li><?= esc((string) $err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form method="post" action="<?= site_url($isEdit ? 'panel/penomoran/' . (int) $p['id'] . '/update' : 'panel/penomoran/simpan') ?>">
    <?= csrf_field() ?>

    <section class="card" style="margin-bottom: 1.25rem;">
        <div class="flex-between wrap gap-2" style="margin-bottom: 1.25rem;">
            <h2 style="margin: 0; font-size: 1.1rem;"><?= $isEdit ? 'Ubah Pola Penomoran' : 'Tambah Pola Penomoran' ?></h2>
            <a class="btn btn-outline btn-sm" href="<?= $isEdit ? site_url('panel/penomoran/' . (int) $p['id']) : site_url('panel/penomoran') ?>">&larr; Kembali</a>
        </div>

        <?php if ($isEdit && ! empty($usedCount)): ?>
            <div class="alert alert-warning" role="alert">
                Pola ini sudah dipakai untuk <strong><?= (int) $usedCount ?></strong> nomor terbit. Mengubah template hanya berlaku untuk nomor berikutnya; nomor lama tersimpan sebagai snapshot dan tidak berubah.
            </div>
        <?php endif; ?>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label" for="code">Kode Pola *</label>
                <input class="form-control" id="code" name="code" type="text" value="<?= $val('code') ?>" required maxlength="100" placeholder="Misal: surat_keluar_utama">
            </div>
            <div class="form-group">
                <label class="form-label" for="name">Nama Pola *</label>
                <input class="form-control" id="name" name="name" type="text" value="<?= $val('name') ?>" required maxlength="255" placeholder="Misal: Surat Keluar Utama">
            </div>
            <div class="form-group">
                <label class="form-label" for="document_type">Jenis Dokumen</label>
                <input class="form-control" id="document_type" name="document_type" type="text" value="<?= $val('document_type') ?>" maxlength="100" placeholder="Opsional, mis. surat_keluar">
            </div>
        </div>

        <div class="form-group">
            <label class="form-label" for="template">Template Nomor *</label>
            <input class="form-control" id="template" name="template" type="text" value="<?= $val('template') ?>" required maxlength="500" placeholder="{seq}/{satker}/{klasifikasi}/{bulan_romawi}/{tahun}">
            <div style="font-size: 0.84rem; color: var(--text-muted); margin-top: 0.35rem;">
                Token bawaan: <code>{seq}</code> urutan, <code>{seq:03}</code> urutan nol di depan, <code>{bulan}</code> bulan angka,
                <code>{bulan_romawi}</code>, <code>{tahun}</code>. Token lain adalah nama segmen yang nilainya diisi pada halaman detail,
                misalnya <code>{satker}</code>. Setiap token hanya boleh satu kali; <code>{seq}</code> dan <code>{tahun}</code> wajib ada.
            </div>
        </div>

        <div class="form-group">
            <label class="form-label" for="notes">Keterangan</label>
            <textarea class="form-control" id="notes" name="notes" rows="3" maxlength="5000"><?= esc((string) (old('notes') ?? ($p['notes'] ?? ''))) ?></textarea>
        </div>

        <label style="display: inline-flex; align-items: center; gap: 0.45rem; font-weight: 600; cursor: pointer;">
            <input type="checkbox" name="is_active" value="1" <?= $activeChecked ? 'checked' : '' ?>>
            <span>Aktif (boleh menerbitkan nomor baru)</span>
        </label>
    </section>

    <div class="flex gap-2">
        <button class="btn btn-primary" type="submit"><?= $isEdit ? 'Simpan Perubahan' : 'Simpan Pola' ?></button>
        <a class="btn btn-outline" href="<?= $isEdit ? site_url('panel/penomoran/' . (int) $p['id']) : site_url('panel/penomoran') ?>">Batal</a>
    </div>
</form>

<?= $this->endSection() ?>

<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php
$errors = session()->getFlashdata('errors') ?? [];
$isEdit = ($mode ?? 'create') === 'edit';
$l = $letter ?? null;
$val = static function (string $field, string $fallback = '') use ($l): string {
    $v = old($field);
    if ($v === null) {
        $v = $l[$field] ?? $fallback;
    }
    return esc((string) ($v ?? ''), 'attr');
};
?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>
<?php if ($errors !== []): ?>
    <div class="alert alert-danger" role="alert">
        <ul style="margin: 0; padding-left: 1.1rem;">
            <?php foreach ((array) $errors as $msg): ?>
                <li><?= esc((string) $msg) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<section class="card">
    <form method="post" action="<?= site_url($isEdit ? 'panel/surat-keluar/' . (int) $l['id'] . '/update' : 'panel/surat-keluar/simpan') ?>">
        <?= csrf_field() ?>

        <div class="flex-between wrap gap-2" style="margin-bottom: 1.25rem;">
            <div>
                <h2 style="margin: 0; font-size: 1.1rem;"><?= $isEdit ? 'Edit Surat Keluar' : 'Tambah Surat Keluar' ?></h2>
                <p style="margin: 0.25rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                    Simpan sebagai draft dulu. Nomor diterbitkan dari halaman detail setelah isi surat final.
                </p>
            </div>
            <a class="btn btn-outline btn-sm" href="<?= $isEdit ? site_url('panel/surat-keluar/' . (int) $l['id']) : site_url('panel/surat-keluar') ?>">Batal</a>
        </div>

        <div class="form-grid">
            <div>
                <label class="form-label" for="letter_date">Tanggal Surat *</label>
                <input class="form-control" id="letter_date" name="letter_date" type="date" value="<?= $val('letter_date', date('Y-m-d')) ?>" required>
                <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 0.25rem;">Tahun tanggal ini menentukan tahun counter nomor saat diterbitkan.</div>
            </div>
            <div>
                <label class="form-label" for="destination_text">Tujuan Surat *</label>
                <input class="form-control" id="destination_text" name="destination_text" type="text" value="<?= $val('destination_text') ?>" required maxlength="255" placeholder="Instansi / orang tujuan">
            </div>
            <div>
                <label class="form-label" for="signature_employee_id">Penandatangan</label>
                <select class="form-control" id="signature_employee_id" name="signature_employee_id">
                    <option value="">— Pilih penandatangan —</option>
                    <?php foreach ($employees ?? [] as $emp): ?>
                        <option value="<?= (int) $emp['id'] ?>" <?= (string) ($l['signature_employee_id'] ?? '') === (string) $emp['id'] ? 'selected' : '' ?>>
                            <?= esc(trim((string) ($emp['full_name'] ?? ''))) ?><?php if (! empty($emp['position_name'])): ?> — <?= esc((string) $emp['position_name']) ?><?php endif; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 0.25rem;">Dipilih manual per surat. Kosongkan bila belum ditentukan.</div>
            </div>
            <div>
                <label class="form-label" for="classification_code">Kode Klasifikasi (cadangan)</label>
                <input class="form-control" id="classification_code" name="classification_code" type="text" value="<?= $val('classification_code') ?>" maxlength="150" placeholder="Dipakai bila pola tidak memakai {klasifikasi}">
            </div>
            <div>
                <label class="form-label" for="attachment_note">Keterangan Lampiran</label>
                <input class="form-control" id="attachment_note" name="attachment_note" type="text" value="<?= $val('attachment_note') ?>" maxlength="255" placeholder="Misal: 1 berkas">
            </div>
        </div>

        <div style="margin-top: 1rem;">
            <label class="form-label" for="subject">Perihal *</label>
            <input class="form-control" id="subject" name="subject" type="text" value="<?= $val('subject') ?>" required maxlength="255">
        </div>

        <div style="margin-top: 1rem;">
            <label class="form-label" for="legal_basis">Dasar</label>
            <textarea class="form-control" id="legal_basis" name="legal_basis" rows="2" maxlength="5000" placeholder="Atas dasar SE / undangan / disposisi pimpinan"><?= esc((string) (old('legal_basis') ?? ($l['legal_basis'] ?? ''))) ?></textarea>
        </div>

        <div style="margin-top: 1rem;">
            <label class="form-label" for="summary">Isi Ringkas Surat</label>
            <textarea class="form-control" id="summary" name="summary" rows="4" maxlength="10000"><?= esc((string) (old('summary') ?? ($l['summary'] ?? ''))) ?></textarea>
        </div>

        <div style="margin-top: 1rem;">
            <label class="form-label" for="notes">Catatan Internal</label>
            <textarea class="form-control" id="notes" name="notes" rows="2" maxlength="5000"><?= esc((string) (old('notes') ?? ($l['notes'] ?? ''))) ?></textarea>
        </div>

        <div class="flex gap-1" style="margin-top: 1.5rem;">
            <button class="btn btn-primary" type="submit">Simpan Draft Surat</button>
            <a class="btn btn-outline" href="<?= $isEdit ? site_url('panel/surat-keluar/' . (int) $l['id']) : site_url('panel/surat-keluar') ?>">Batal</a>
        </div>
    </form>
</section>

<?= $this->endSection() ?>

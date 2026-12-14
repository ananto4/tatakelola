<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php
$errors = session()->getFlashdata('errors') ?? [];
$isEdit = ($mode ?? 'create') === 'edit';
$tpl = $template ?? null;
$val = static function (string $field, string $fallback = '') use ($tpl): string {
    $v = old($field);
    if ($v === null) {
        $v = $tpl[$field] ?? $fallback;
    }
    return esc((string) ($v ?? ''), 'attr');
};
$selectedPattern = (string) (old('number_pattern_id') ?? ($tpl['number_pattern_id'] ?? ''));
$selectedSignatory = (string) (old('default_signatory_employee_id') ?? ($tpl['default_signatory_employee_id'] ?? ''));
$isActive = old('is_active');
if ($isActive === null) {
    $isActive = $tpl['is_active'] ?? 1;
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
        <ul style="margin: 0; padding-left: 1.1rem;">
            <?php foreach ((array) $errors as $msg): ?>
                <li><?= esc((string) $msg) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<section class="card">
    <form method="post" action="<?= site_url($isEdit ? 'panel/dokumen-sk/jenis/' . (int) $tpl['id'] . '/update' : 'panel/dokumen-sk/jenis/simpan') ?>">
        <?= csrf_field() ?>

        <div class="flex-between wrap gap-2" style="margin-bottom: 1.25rem;">
            <div>
                <h2 style="margin: 0; font-size: 1.1rem;"><?= $isEdit ? 'Edit Jenis Dokumen' : 'Tambah Jenis Dokumen' ?></h2>
                <p style="margin: 0.25rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                    Defaults dipakai sebagai awal pengisian dokumen baru dari jenis ini. Nomor tetap dapat dipilih manual atau otomatis per dokumen.
                </p>
            </div>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/dokumen-sk/jenis') ?>">Batal</a>
        </div>

        <div class="form-grid">
            <div>
                <label class="form-label" for="code">Kode Jenis *</label>
                <input class="form-control" id="code" name="code" type="text" value="<?= $val('code') ?>" required maxlength="100" placeholder="sk_tim_sakip">
            </div>
            <div>
                <label class="form-label" for="name">Nama Jenis *</label>
                <input class="form-control" id="name" name="name" type="text" value="<?= $val('name') ?>" required maxlength="255" placeholder="SK Tim SAKIP">
            </div>
            <div>
                <label class="form-label" for="document_kind">Kategori</label>
                <input class="form-control" id="document_kind" name="document_kind" type="text" value="<?= $val('document_kind') ?>" maxlength="100" placeholder="Misal: SK Tim / BAST">
            </div>
            <div>
                <label class="form-label" for="number_pattern_id">Pola Nomor Default</label>
                <select class="form-control" id="number_pattern_id" name="number_pattern_id">
                    <option value="">Tidak ada pola default (manual)</option>
                    <?php foreach ($patterns ?? [] as $p): ?>
                        <option value="<?= (int) $p['id'] ?>" <?= $selectedPattern === (string) $p['id'] ? 'selected' : '' ?>>
                            <?= esc((string) $p['name']) ?> &mdash; <?= esc((string) $p['template']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="form-label" for="default_signatory_employee_id">Penandatangan Default</label>
                <select class="form-control" id="default_signatory_employee_id" name="default_signatory_employee_id">
                    <option value="">— Pilih penandatangan default —</option>
                    <?php foreach ($employees ?? [] as $emp): ?>
                        <option value="<?= (int) $emp['id'] ?>" <?= $selectedSignatory === (string) $emp['id'] ? 'selected' : '' ?>>
                            <?= esc(trim((string) ($emp['full_name'] ?? ''))) ?><?php if (! empty($emp['position_name'])): ?> — <?= esc((string) $emp['position_name']) ?><?php endif; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="form-label" for="default_signatory_position_text">Teks Jabatan Penandatangan Default</label>
                <input class="form-control" id="default_signatory_position_text" name="default_signatory_position_text" type="text" value="<?= $val('default_signatory_position_text') ?>" maxlength="255" placeholder="Misal: Ketua Pengadilan Agama">
            </div>
            <div>
                <label class="form-label" for="default_validity_months">Masa Berlaku Default (bulan)</label>
                <input class="form-control" id="default_validity_months" name="default_validity_months" type="number" min="0" max="9999" value="<?= $val('default_validity_months', '0') ?>">
                <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 0.25rem;">0 = tanpa masa berlaku. Dokumen baru diisi otomatis: berlaku sampai = tanggal dokumen + masa ini.</div>
            </div>
            <div>
                <label class="form-label" for="is_active">Status Jenis</label>
                <select class="form-control" id="is_active" name="is_active">
                    <option value="1" <?= (string) $isActive === '1' ? 'selected' : '' ?>>Aktif</option>
                    <option value="0" <?= (string) $isActive === '0' ? 'selected' : '' ?>>Nonaktif</option>
                </select>
            </div>
        </div>

        <div style="margin-top: 1rem;">
            <label class="form-label" for="structure_text">Struktur Isi</label>
            <textarea class="form-control" id="structure_text" name="structure_text" rows="4" maxlength="10000" placeholder="Misal: Menimbang / Mengingat / Menetapkan / Kesatu.."><?= esc((string) (old('structure_text') ?? ($tpl['structure_text'] ?? ''))) ?></textarea>
        </div>

        <div style="margin-top: 1rem;">
            <label class="form-label" for="notes">Catatan</label>
            <textarea class="form-control" id="notes" name="notes" rows="2" maxlength="5000"><?= esc((string) (old('notes') ?? ($tpl['notes'] ?? ''))) ?></textarea>
        </div>

        <div class="flex gap-1" style="margin-top: 1.5rem;">
            <button class="btn btn-primary" type="submit">Simpan Jenis Dokumen</button>
            <a class="btn btn-outline" href="<?= site_url('panel/dokumen-sk/jenis') ?>">Batal</a>
        </div>
    </form>

    <?php if ($isEdit): ?>
    <div style="margin-top: 2rem; border-top: 1px solid #e5e7eb; padding-top: 1.25rem;">
        <h3 style="margin: 0 0 0.5rem; font-size: 1.02rem;">Template DOCX Custom</h3>
        <p style="margin: 0 0 0.75rem; font-size: 0.86rem; color: var(--text-muted);">
            Unggah berkas <strong>.docx</strong> (maks. 10 MB, tanpa makro) sebagai template cetak jenis ini.
            Variabel <code>{{...}}</code> di dalam template diganti otomatis dari data dokumen saat Word diunduh/dicetak.
            Setiap unggahan menjadi <strong>versi baru</strong> dan langsung aktif untuk dokumen baru;
            dokumen yang sudah terbit tetap memakai versinya sendiri (terkunci).
            Bila tidak ada template custom, dokumen memakai layout standar dari kode.
            <?php if (empty($zipAvailable)): ?>
                <br><strong style="color: var(--danger);">Ekstensi PHP zip tidak tersedia di server ini, sehingga unggahan template DOCX custom nonaktif.</strong>
            <?php endif; ?>
        </p>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 1rem; margin-bottom: 1rem;">
            <div style="border: 1px solid #e5e7eb; border-radius: 8px; padding: 0.85rem;">
                <strong style="font-size: 0.9rem;">Variabel dokumen</strong>
                <ul style="margin: 0.4rem 0 0; padding-left: 1.1rem; font-size: 0.82rem;">
                    <?php foreach (($templateVariables ?? []) as $v): ?>
                        <li><code>{{<?= esc($v) ?>}}</code></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <div style="border: 1px solid #e5e7eb; border-radius: 8px; padding: 0.85rem;">
                <strong style="font-size: 0.9rem;">Variabel anggota (baris tabel)</strong>
                <p style="margin: 0.3rem 0 0.4rem; font-size: 0.82rem; color: var(--text-muted);">
                    Satu baris tabel yang memuat variabel anggota.* digandakan otomatis per anggota.
                </p>
                <ul style="margin: 0; padding-left: 1.1rem; font-size: 0.82rem;">
                    <?php foreach (($memberVariables ?? []) as $v): ?>
                        <li><code>{{<?= esc($v) ?>}}</code></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>

        <?php $activeVersionId = ! empty($tpl['current_template_version_id']) ? (int) $tpl['current_template_version_id'] : null; ?>
        <?php if ($activeVersionId !== null): ?>
            <p style="margin: 0 0 0.85rem; font-size: 0.88rem;">
                Template aktif saat ini: <strong>versi #<?= $activeVersionId ?></strong>
                <span class="badge badge-success">Aktif</span>
            </p>
            <form method="post" action="<?= site_url('panel/dokumen-sk/jenis/' . (int) $tpl['id'] . '/template-docx/nonaktifkan') ?>" style="margin-bottom: 1rem;" onsubmit="return confirm('Nonaktifkan template DOCX custom? Jenis ini kembali ke layout standar. Dokumen terbit tetap memakai versinya.');">
                <?= csrf_field() ?>
                <button class="btn btn-outline btn-sm" type="submit" style="color: var(--danger); border-color: #fecaca;">Nonaktifkan Template DOCX</button>
            </form>
        <?php else: ?>
            <p style="margin: 0 0 0.85rem; font-size: 0.88rem; color: var(--text-muted);">Belum ada template DOCX custom aktif — dokumen jenis ini memakai layout standar.</p>
        <?php endif; ?>

        <form method="post" action="<?= site_url('panel/dokumen-sk/jenis/' . (int) $tpl['id'] . '/template-docx') ?>" enctype="multipart/form-data" style="margin-bottom: 1.25rem;">
            <?= csrf_field() ?>
            <div class="form-group" style="max-width: 560px;">
                <label class="form-label" for="template_docx">Unggah Template DOCX Baru *</label>
                <input class="form-control" id="template_docx" name="template_docx" type="file" accept=".docx" required <?= empty($zipAvailable) ? 'disabled' : '' ?>>
                <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 0.25rem;">
                    File .docx biasa tanpa makro, maks. 10 MB. Variabel tidak dikenal tetap tercetak apa adanya agar mudah diperiksa.
                </div>
            </div>
            <button class="btn btn-primary btn-sm" type="submit" <?= empty($zipAvailable) ? 'disabled' : '' ?>>Unggah &amp; Aktifkan Versi Ini</button>
        </form>

        <?php if (($templateVersions ?? []) !== []): ?>
            <h4 style="margin: 0 0 0.5rem; font-size: 0.95rem;">Riwayat Versi Template</h4>
            <div class="table-wrap" style="box-shadow: none; border: none;">
                <table class="data-table">
                    <thead>
                        <tr><th>Versi</th><th>Berkas</th><th>Diunggah</th><th>Variabel Terdeteksi</th><th style="text-align: right;">Aksi</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($templateVersions as $ver): ?>
                            <?php
                            $detected = json_decode((string) ($ver['detected_variables_json'] ?? ''), true);
                            $detectedList = is_array($detected) ? $detected : [];
                            $isActiveVer = $activeVersionId !== null && (int) $ver['id'] === $activeVersionId;
                            ?>
                            <tr>
                                <td>
                                    <strong>#<?= (int) $ver['id'] ?></strong>
                                    <?php if ($isActiveVer): ?> <span class="badge badge-success">Aktif</span><?php endif; ?>
                                </td>
                                <td>
                                    <?= esc((string) ($ver['file_name_asli'] ?? '-')) ?>
                                    <div style="font-size: 0.8rem; color: var(--text-muted);"><?= number_format((int) ($ver['file_size_bytes'] ?? 0)) ?> byte</div>
                                </td>
                                <td style="font-size: 0.85rem;">
                                    <?= esc((string) ($ver['created_at'] ?? '-')) ?>
                                    <?php if (! empty($ver['uploaded_by_name'])): ?><div style="color: var(--text-muted);">oleh <?= esc((string) $ver['uploaded_by_name']) ?></div><?php endif; ?>
                                </td>
                                <td style="font-size: 0.82rem;">
                                    <?php if ($detectedList === []): ?>
                                        <span style="color: var(--text-muted);">(tidak ada variabel)</span>
                                    <?php else: ?>
                                        <?php foreach ($detectedList as $dv): ?><code>{{<?= esc((string) $dv) ?>}}</code> <?php endforeach; ?>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align: right; white-space: nowrap;">
                                    <a class="btn btn-outline btn-sm" href="<?= site_url('panel/dokumen-sk/jenis/template-versi/' . (int) $ver['id'] . '/unduh') ?>">Unduh</a>
                                    <?php if (! $isActiveVer): ?>
                                        <form action="<?= site_url('panel/dokumen-sk/jenis/template-versi/' . (int) $ver['id'] . '/hapus') ?>" method="post" style="display: inline;" onsubmit="return confirm('Hapus versi template #<?= (int) $ver['id'] ?>? Berkas akan dihapus permanen.');">
                                            <?= csrf_field() ?>
                                            <button class="btn btn-outline btn-sm" type="submit" style="color: var(--danger); border-color: #fecaca;">Hapus</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

</section>

<?= $this->endSection() ?>

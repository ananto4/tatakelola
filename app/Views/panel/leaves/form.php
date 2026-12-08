<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php $errors = session()->getFlashdata('errors') ?? []; ?>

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

<form method="post" action="<?= site_url('panel/cuti/simpan') ?>" enctype="multipart/form-data">
    <?= csrf_field() ?>

    <section class="card" style="margin-bottom: 1.25rem;">
        <div class="flex-between wrap gap-2" style="margin-bottom: 1.25rem;">
            <div>
                <h2 style="margin: 0; font-size: 1.1rem;">Data Pengajuan Cuti</h2>
                <p style="margin: 0.2rem 0 0; font-size: 0.85rem; color: var(--text-muted);">
                    Sisa kuota cuti tahunan tersedia: <strong><?= esc((string) ($balanceSummary['total_rem'] ?? 0)) ?> hari</strong>
                </p>
            </div>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/cuti') ?>">&larr; Kembali</a>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label" for="leave_type_id">Jenis Cuti *</label>
                <select class="form-control" id="leave_type_id" name="leave_type_id" required>
                    <option value="">-- Pilih Jenis Cuti --</option>
                    <?php foreach ($leaveTypes as $lt): ?>
                        <option value="<?= (int) $lt['id'] ?>" <?= (string) old('leave_type_id') === (string) $lt['id'] ? 'selected' : '' ?>>
                            <?= esc((string) $lt['name']) ?> (<?= esc((string) $lt['code']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label" for="start_date">Tanggal Mulai *</label>
                <input class="form-control" id="start_date" name="start_date" type="date" value="<?= esc((string) old('start_date', date('Y-m-d')), 'attr') ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="end_date">Tanggal Selesai *</label>
                <input class="form-control" id="end_date" name="end_date" type="date" value="<?= esc((string) old('end_date', date('Y-m-d')), 'attr') ?>" required>
            </div>
        </div>

        <div class="form-group">
            <label class="form-label" for="reason">Alasan Cuti *</label>
            <textarea class="form-control" id="reason" name="reason" rows="3" required><?= esc((string) old('reason')) ?></textarea>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label" for="leave_address">Alamat Selama Menjalankan Cuti *</label>
                <input class="form-control" id="leave_address" name="leave_address" type="text" value="<?= esc((string) old('leave_address'), 'attr') ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="phone_number">Nomor Telepon / WA Aktif</label>
                <input class="form-control" id="phone_number" name="phone_number" type="text" value="<?= esc((string) old('phone_number'), 'attr') ?>">
            </div>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label" for="supervisor_emp_id">Atasan Langsung / Penilai (Opsional — otomatis dari struktur jika kosong)</label>
                <select class="form-control" id="supervisor_emp_id" name="supervisor_emp_id">
                    <option value="">-- Otomatis Sesuai Jabatan Atasan --</option>
                    <?php foreach ($pejabatList as $pj): ?>
                        <option value="<?= (int) $pj['id'] ?>" <?= (string) old('supervisor_emp_id') === (string) $pj['id'] ? 'selected' : '' ?>>
                            <?= esc((string) $pj['display_name']) ?> — <?= esc((string) ($pj['position_name'] ?? '-')) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label" for="approver_emp_id">Pejabat Berwenang / PyB (Opsional)</label>
                <select class="form-control" id="approver_emp_id" name="approver_emp_id">
                    <option value="">-- Pilih Pejabat Berwenang --</option>
                    <?php foreach ($pejabatList as $pj): ?>
                        <option value="<?= (int) $pj['id'] ?>" <?= (string) old('approver_emp_id') === (string) $pj['id'] ? 'selected' : '' ?>>
                            <?= esc((string) $pj['display_name']) ?> — <?= esc((string) ($pj['position_name'] ?? '-')) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="form-group">
            <label class="form-label" for="attachments">Lampiran Pendukung (Opsional, maks 5 MB per berkas)</label>
            <input class="form-control" id="attachments" name="attachments[]" type="file" multiple>
        </div>
    </section>

    <div class="flex gap-2">
        <button class="btn btn-primary" type="submit" name="submit_action" value="submit">Kirim Pengajuan Cuti</button>
        <button class="btn btn-outline" type="submit" name="submit_action" value="draft">Simpan Draft</button>
        <a class="btn btn-outline" href="<?= site_url('panel/cuti') ?>">Batal</a>
    </div>
</form>

<?= $this->endSection() ?>
<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<section class="card">
    <h2 style="margin: 0 0 1rem; font-size: 1.1rem;">
        <?= $mode === 'edit' ? 'Edit Register Laporan' : 'Tambah Register Laporan' ?>
    </h2>

    <form method="post" action="<?= $mode === 'edit' ? site_url('panel/laporan/' . (int) $register['id'] . '/update') : site_url('panel/laporan/simpan') ?>">
        <?= csrf_field() ?>

        <div class="flex wrap gap-2" style="margin-bottom: 1rem;">
            <div style="flex: 2 1 320px;">
                <label class="form-label" for="title">Judul Laporan <span style="color: var(--danger);">*</span></label>
                <input class="form-control" id="title" name="title" type="text" maxlength="255" required
                       value="<?= esc(old('title', (string) ($register['title'] ?? '')), 'attr') ?>"
                       placeholder="Contoh: Laporan Kinerja Bulanan">
            </div>
            <div style="flex: 1 1 200px;">
                <label class="form-label" for="category">Kategori / Jenis (opsional)</label>
                <input class="form-control" id="category" name="category" type="text" maxlength="100"
                       value="<?= esc(old('category', (string) ($register['category'] ?? '')), 'attr') ?>"
                       placeholder="Contoh: LKjIP">
            </div>
        </div>

        <div class="flex wrap gap-2" style="margin-bottom: 1rem;">
            <div style="flex: 1 1 200px;">
                <label class="form-label" for="periodicity">Periodisitas</label>
                <select class="form-control" id="periodicity" name="periodicity">
                    <?php foreach ($periodicityLabels as $key => $label): ?>
                        <option value="<?= esc($key, 'attr') ?>" <?= old('periodicity', (string) ($register['periodicity'] ?? 'bulanan')) === $key ? 'selected' : '' ?>><?= esc($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="flex: 1 1 200px;">
                <label class="form-label" for="due_date">Tenggat Periode Berikutnya (opsional)</label>
                <input class="form-control" id="due_date" name="due_date" type="date"
                       value="<?= esc(old('due_date', (string) ($register['due_date'] ?? '')), 'attr') ?>">
                <div style="font-size: 0.78rem; color: var(--text-muted); margin-top: 0.25rem;">
                    Kosongkan bila tanpa tenggat tetap. Dipakai feed "Perlu Tindakan Saya".
                </div>
            </div>
            <div style="flex: 1 1 220px;">
                <label class="form-label" for="assigned_employee_id">Penanggung Jawab (opsional)</label>
                <select class="form-control" id="assigned_employee_id" name="assigned_employee_id">
                    <option value="">— Tidak ditugaskan —</option>
                    <?php $selAssigned = (int) old('assigned_employee_id', (int) ($register['assigned_employee_id'] ?? 0)); ?>
                    <?php foreach ($employees as $emp): ?>
                        <option value="<?= (int) $emp['id'] ?>" <?= $selAssigned === (int) $emp['id'] ? 'selected' : '' ?>><?= esc((string) $emp['full_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div style="margin-bottom: 1rem;">
            <label class="form-label" for="notes">Catatan (opsional)</label>
            <textarea class="form-control" id="notes" name="notes" rows="4"
                      placeholder="Instruksi penyusunan, sumber data, alamat laporan, dll."><?= esc(old('notes', (string) ($register['notes'] ?? ''))) ?></textarea>
        </div>

        <div class="flex gap-1">
            <button class="btn btn-primary" type="submit"><?= $mode === 'edit' ? 'Simpan Perubahan' : 'Simpan Register' ?></button>
            <a class="btn btn-outline" href="<?= site_url('panel/laporan') ?>">Batal</a>
        </div>
    </form>
</section>

<?= $this->endSection() ?>

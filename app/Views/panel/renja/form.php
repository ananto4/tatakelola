<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<section class="card">
    <h2 style="margin: 0 0 1rem; font-size: 1.15rem;">
        <?= $mode === 'create' ? 'Tambah Matriks Renja / RKA' : 'Edit Matriks Renja / RKA' ?>
    </h2>

    <?php if (session()->getFlashdata('error')): ?>
        <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
    <?php endif; ?>

    <form method="post" action="<?= $mode === 'create' ? site_url('panel/renja/simpan') : site_url('panel/renja/' . (int) $matrix['id'] . '/update') ?>">
        <?= csrf_field() ?>

        <div class="grid grid-2" style="gap: 1rem;">
            <div>
                <label class="form-label" for="f-tahun">Tahun Anggaran <span style="color: var(--danger);">*</span></label>
                <input class="form-control" id="f-tahun" type="number" name="fiscal_year" required
                       min="<?= (int) $yearMin ?>" max="<?= (int) $yearMax ?>"
                       value="<?= $mode === 'edit' ? (int) $matrix['fiscal_year'] : (int) $currentYear ?>">
                <div style="font-size: 0.8rem; color: var(--text-muted); margin-top: 0.25rem;">Satu matriks per tahun; tahun harus unik.</div>
            </div>
            <div>
                <label class="form-label" for="f-unit">Unit Kerja</label>
                <input class="form-control" id="f-unit" type="text" name="unit_kerja" maxlength="150"
                       value="<?= esc((string) ($matrix['unit_kerja'] ?? ''), 'attr') ?>" placeholder="mis. Bagian Perencanaan">
            </div>
            <div>
                <label class="form-label" for="f-pj">Penanggung Jawab</label>
                <select class="form-control" id="f-pj" name="assigned_employee_id">
                    <option value="">— tidak ditugaskan —</option>
                    <?php foreach ($employees as $emp): ?>
                        <option value="<?= (int) $emp['id'] ?>"
                            <?= (int) ($matrix['assigned_employee_id'] ?? 0) === (int) $emp['id'] ? 'selected' : '' ?>>
                            <?= esc((string) $emp['full_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div style="font-size: 0.8rem; color: var(--text-muted); margin-top: 0.25rem;">Pegawai aktif yang menanggung penyusunan matriks.</div>
            </div>
            <div style="grid-column: 1 / -1;">
                <label class="form-label" for="f-notes">Catatan</label>
                <textarea class="form-control" id="f-notes" name="notes" rows="3" maxlength="20000"><?= esc((string) ($matrix['notes'] ?? '')) ?></textarea>
            </div>
        </div>

        <div class="flex gap-1" style="margin-top: 1.25rem;">
            <button class="btn btn-primary" type="submit"><?= $mode === 'create' ? 'Simpan Matriks' : 'Perbarui Matriks' ?></button>
            <a class="btn btn-outline" href="<?= $mode === 'create' ? site_url('panel/renja') : site_url('panel/renja/' . (int) $matrix['id']) ?>">Batal</a>
        </div>
    </form>
</section>

<?= $this->endSection() ?>

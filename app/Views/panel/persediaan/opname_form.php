<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<section class="card">
    <h2 style="margin-top: 0;">Buat Stock Opname</h2>
    <p style="color: var(--text-muted); font-size: 0.9rem;">Sistem membuat snapshot seluruh batch pada gudang terpilih. Ubah hasil hitungan fisik pada halaman detail, lalu posting.</p>
    <form method="post" action="<?= site_url('panel/persediaan/opname/simpan') ?>">
        <?= csrf_field() ?>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem;">
            <div>
                <label class="form-label" for="location_id">Gudang *</label>
                <select class="form-control" id="location_id" name="location_id" required>
                    <option value="">— Pilih gudang —</option>
                    <?php foreach ($locations ?? [] as $loc): ?>
                        <option value="<?= (int) $loc['id'] ?>" <?= (string) old('location_id') === (string) $loc['id'] ? 'selected' : '' ?>><?= esc((string) $loc['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="form-label" for="opname_date">Tanggal Opname *</label>
                <input class="form-control" id="opname_date" name="opname_date" type="date" required value="<?= esc((string) old('opname_date', $today ?? date('Y-m-d')), 'attr') ?>">
            </div>
            <div style="grid-column: 1 / -1;">
                <label class="form-label" for="notes">Keterangan</label>
                <textarea class="form-control" id="notes" name="notes" rows="2"><?= esc((string) old('notes', '')) ?></textarea>
            </div>
        </div>
        <div class="flex gap-1" style="margin-top: 1.25rem;">
            <button class="btn btn-primary" type="submit">Buat Draft Opname</button>
            <a class="btn btn-outline" href="<?= site_url('panel/persediaan/opname') ?>">Batal</a>
        </div>
    </form>
</section>

<?= $this->endSection() ?>

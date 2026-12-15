<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<section class="card">
    <h2 style="margin: 0 0 0.3rem; font-size: 1.15rem;">Catat Tamu Manual</h2>
    <p style="margin: 0 0 1rem; font-size: 0.86rem; color: var(--text-muted);">
        Catatan petugas saat tamu tidak mengisi form QR. Setelah tersimpan, kunjungan masuk antrean untuk dipilih pegawai yang ditemui.
    </p>

    <form method="post" action="<?= site_url('panel/buku-tamu/simpan') ?>">
        <?= csrf_field() ?>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem;">
            <div>
                <label class="form-label" for="visitor_name">Nama Tamu *</label>
                <input class="form-control" id="visitor_name" name="visitor_name" type="text" required value="<?= esc(old('visitor_name', ''), 'attr') ?>">
            </div>
            <div>
                <label class="form-label" for="visitor_type">Jenis Tamu</label>
                <select class="form-control" id="visitor_type" name="visitor_type">
                    <option value="perorangan" <?= old('visitor_type') === 'perorangan' ? 'selected' : '' ?>>Perorangan</option>
                    <option value="rombongan" <?= old('visitor_type') === 'rombongan' ? 'selected' : '' ?>>Rombongan</option>
                    <option value="instansi" <?= old('visitor_type') === 'instansi' ? 'selected' : '' ?>>Instansi</option>
                </select>
            </div>
            <div>
                <label class="form-label" for="organization">Instansi / Alamat Asal</label>
                <input class="form-control" id="organization" name="organization" type="text" value="<?= esc(old('organization', ''), 'attr') ?>">
            </div>
            <div>
                <label class="form-label" for="phone">Telepon / HP</label>
                <input class="form-control" id="phone" name="phone" type="text" value="<?= esc(old('phone', ''), 'attr') ?>">
            </div>
            <div>
                <label class="form-label" for="email">Email (opsional)</label>
                <input class="form-control" id="email" name="email" type="email" value="<?= esc(old('email', ''), 'attr') ?>">
            </div>
            <div>
                <label class="form-label" for="party_count">Jumlah Tamu</label>
                <input class="form-control" id="party_count" name="party_count" type="number" min="1" max="999" value="<?= esc(old('party_count', '1'), 'attr') ?>">
            </div>
            <div>
                <label class="form-label" for="purpose_id">Tujuan Kunjungan</label>
                <select class="form-control" id="purpose_id" name="purpose_id">
                    <option value="">— Pilih tujuan —</option>
                    <?php foreach ($purposes as $p): ?>
                        <option value="<?= (int) $p['id'] ?>" <?= (string) old('purpose_id', '') === (string) $p['id'] ? 'selected' : '' ?>><?= esc((string) $p['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="form-label" for="vehicle_plate">Plat Kendaraan (opsional)</label>
                <input class="form-control" id="vehicle_plate" name="vehicle_plate" type="text" value="<?= esc(old('vehicle_plate', ''), 'attr') ?>">
            </div>
            <div style="grid-column: 1 / -1;">
                <label class="form-label" for="purpose_text">Keterangan Keperluan</label>
                <textarea class="form-control" id="purpose_text" name="purpose_text" rows="3"><?= esc(old('purpose_text', '')) ?></textarea>
            </div>
        </div>

        <div class="flex gap-1" style="margin-top: 1.25rem;">
            <button class="btn btn-primary" type="submit">Simpan ke Antrean</button>
            <a class="btn btn-outline" href="<?= site_url('panel/buku-tamu') ?>">Batal</a>
        </div>
    </form>
</section>

<?= $this->endSection() ?>

<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<section class="card">
    <h2 style="margin: 0 0 0.3rem; font-size: 1.15rem;">Titik GPS Kantor</h2>
    <p style="margin: 0 0 1rem; font-size: 0.86rem; color: var(--text-muted);">
        Form publik hanya dapat diisi tamu yang berada dalam radius dari titik ini (divalidasi di server).
        Ambil koordinat dari Google Maps: klik kanan lokasi kantor → koordinat teratas.
    </p>

    <form method="post" action="<?= site_url('panel/buku-tamu/pengaturan/simpan') ?>">
        <?= csrf_field() ?>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem; max-width: 880px;">
            <div>
                <label class="form-label" for="latitude">Latitude *</label>
                <input class="form-control" id="latitude" name="latitude" type="text" inputmode="decimal" required value="<?= esc(old('latitude', (string) ($setting['latitude'] ?? '')), 'attr') ?>" placeholder="-4.1234567">
            </div>
            <div>
                <label class="form-label" for="longitude">Longitude *</label>
                <input class="form-control" id="longitude" name="longitude" type="text" inputmode="decimal" required value="<?= esc(old('longitude', (string) ($setting['longitude'] ?? '')), 'attr') ?>" placeholder="120.1234567">
            </div>
            <div>
                <label class="form-label" for="radius_m">Radius (meter)</label>
                <input class="form-control" id="radius_m" name="radius_m" type="number" min="10" max="5000" value="<?= esc(old('radius_m', (string) ($setting['radius_m'] ?? 100)), 'attr') ?>">
            </div>
            <div>
                <label class="form-label" for="location_name">Nama Lokasi (tampil ke tamu)</label>
                <input class="form-control" id="location_name" name="location_name" type="text" value="<?= esc(old('location_name', (string) ($setting['location_name'] ?? '')), 'attr') ?>" placeholder="Kantor Pengadilan ...">
            </div>
        </div>

        <div class="flex gap-1" style="margin-top: 1.25rem;">
            <button class="btn btn-primary" type="submit">Simpan Titik GPS</button>
            <a class="btn btn-outline" href="<?= site_url('panel/buku-tamu') ?>">Kembali ke Antrean</a>
        </div>
    </form>

    <?php if (! empty($setting['latitude'])): ?>
        <p style="margin: 1rem 0 0; font-size: 0.85rem; color: var(--text-muted);">
            Titik tersimpan: <?= esc((string) $setting['latitude']) ?>, <?= esc((string) $setting['longitude']) ?> — radius <?= (int) ($setting['radius_m'] ?? 100) ?> meter.
        </p>
    <?php else: ?>
        <p style="margin: 1rem 0 0; font-size: 0.85rem; color: var(--danger);">Titik GPS belum diatur — form publik akan menolak semua kiriman sampai diatur.</p>
    <?php endif; ?>
</section>

<?= $this->endSection() ?>

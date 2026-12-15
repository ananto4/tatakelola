<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#102b46">
    <title><?= esc($title ?? ('Buku Tamu — ' . app_name())) ?></title>
    <link rel="stylesheet" href="<?= base_url('assets/css/tatakelola.css') ?>">
    <style>
        .guest-shell { max-width: 640px; margin: 0 auto; padding: 1.25rem 1rem 2.5rem; }
        .guest-hero { text-align: center; margin: 1rem 0 1.25rem; }
        .guest-hero h1 { margin: 0; font-size: 1.5rem; }
        .guest-hero p { margin: 0.35rem 0 0; color: var(--text-muted); font-size: 0.9rem; }
        .guest-note { font-size: 0.85rem; color: var(--text-muted); background: var(--surface-soft, #f6f8fb); border: 1px solid var(--border, #dde3ea); border-radius: 10px; padding: 0.75rem 1rem; margin-bottom: 1rem; }
        #geoStatus { font-size: 0.85rem; margin-top: 0.4rem; }
    </style>
</head>
<body>
<main class="guest-shell">
    <div class="guest-hero">
        <h1>Buku Tamu Digital</h1>
        <p>Isi data kunjungan Anda — petugas akan memprosesnya.</p>
    </div>

    <?php if (session()->getFlashdata('success')): ?>
        <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
    <?php endif; ?>
    <?php if (session()->getFlashdata('error')): ?>
        <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
    <?php endif; ?>

    <div class="guest-note">
        Form hanya dapat diisi saat Anda berada di lingkungan kantor (radius <?= (int) ($radius ?? 100) ?> meter<?= $locationName !== '' ? ' dari ' . esc($locationName) : '' ?>).
        Pastikan izin lokasi pada browser diaktifkan.
    </div>

    <form method="post" action="<?= site_url('buku-tamu/form/' . esc($token, 'attr')) ?>" id="guestForm">
        <?= csrf_field() ?>
        <input type="hidden" name="latitude" id="latField" value="">
        <input type="hidden" name="longitude" id="lngField" value="">
        <div id="geoStatus" style="color: var(--text-muted);">Meminta lokasi Anda…</div>

        <section class="card" style="margin-top: 1rem;">
            <div style="display: grid; gap: 1rem;">
                <div>
                    <label class="form-label" for="visitor_name">Nama Lengkap *</label>
                    <input class="form-control" id="visitor_name" name="visitor_name" type="text" required value="<?= esc(old('visitor_name', ''), 'attr') ?>" autocomplete="name">
                </div>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                    <div>
                        <label class="form-label" for="visitor_type">Jenis Tamu</label>
                        <select class="form-control" id="visitor_type" name="visitor_type">
                            <option value="perorangan" <?= old('visitor_type') === 'perorangan' ? 'selected' : '' ?>>Perorangan</option>
                            <option value="rombongan" <?= old('visitor_type') === 'rombongan' ? 'selected' : '' ?>>Rombongan</option>
                            <option value="instansi" <?= old('visitor_type') === 'instansi' ? 'selected' : '' ?>>Instansi</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="party_count">Jumlah Tamu</label>
                        <input class="form-control" id="party_count" name="party_count" type="number" min="1" max="999" value="<?= esc(old('party_count', '1'), 'attr') ?>">
                    </div>
                </div>
                <div>
                    <label class="form-label" for="organization">Instansi / Alamat Asal</label>
                    <input class="form-control" id="organization" name="organization" type="text" value="<?= esc(old('organization', ''), 'attr') ?>">
                </div>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                    <div>
                        <label class="form-label" for="phone">Telepon / HP</label>
                        <input class="form-control" id="phone" name="phone" type="tel" value="<?= esc(old('phone', ''), 'attr') ?>" autocomplete="tel">
                    </div>
                    <div>
                        <label class="form-label" for="vehicle_plate">Plat Kendaraan (opsional)</label>
                        <input class="form-control" id="vehicle_plate" name="vehicle_plate" type="text" value="<?= esc(old('vehicle_plate', ''), 'attr') ?>">
                    </div>
                </div>
                <div>
                    <label class="form-label" for="email">Email (opsional)</label>
                    <input class="form-control" id="email" name="email" type="email" value="<?= esc(old('email', ''), 'attr') ?>" autocomplete="email">
                </div>
                <div>
                    <label class="form-label" for="purpose_id">Keperluan / Tujuan</label>
                    <select class="form-control" id="purpose_id" name="purpose_id">
                        <option value="">— Pilih keperluan —</option>
                        <?php foreach ($purposes as $p): ?>
                            <option value="<?= (int) $p['id'] ?>" <?= (string) old('purpose_id', '') === (string) $p['id'] ? 'selected' : '' ?>><?= esc((string) $p['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="form-label" for="purpose_text">Keterangan Keperluan</label>
                    <textarea class="form-control" id="purpose_text" name="purpose_text" rows="3" placeholder="Contoh: mengantar berkas perkara nomor ..."><?= esc(old('purpose_text', '')) ?></textarea>
                </div>
            </div>

            <p style="font-size: 0.82rem; color: var(--text-muted); margin: 1rem 0 0;">
                Data Anda hanya dipakai untuk buku tamu kantor. Pegawai yang ditemui akan dipilih oleh petugas.
            </p>

            <div style="margin-top: 1rem;">
                <button class="btn btn-primary" type="submit" id="submitBtn" style="width: 100%;">Kirim ke Petugas</button>
            </div>
        </section>
    </form>
</main>

<script>
(function () {
    var statusEl = document.getElementById('geoStatus');
    var latField = document.getElementById('latField');
    var lngField = document.getElementById('lngField');
    var submitBtn = document.getElementById('submitBtn');

    function setStatus(text, ok) {
        statusEl.textContent = text;
        statusEl.style.color = ok ? 'var(--success, #137333)' : 'var(--danger, #b3261e)';
    }

    if (!('geolocation' in navigator)) {
        setStatus('Browser tidak mendukung lokasi. Form tetap bisa dikirim bila petugas mengizinkan — izinkan lokasi untuk hasil terbaik.', false);
        return;
    }

    navigator.geolocation.getCurrentPosition(function (pos) {
        latField.value = pos.coords.latitude.toFixed(7);
        lngField.value = pos.coords.longitude.toFixed(7);
        setStatus('Lokasi terdeteksi (±' + Math.round(pos.coords.accuracy || 0) + ' m). Silakan lengkapi data lalu kirim.', true);
    }, function () {
        setStatus('Lokasi belum diizinkan. Aktifkan izin lokasi browser — pengiriman dari luar radius kantor akan ditolak.', false);
    }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 });

    document.getElementById('guestForm').addEventListener('submit', function () {
        submitBtn.disabled = true;
        submitBtn.textContent = 'Mengirim…';
    });
})();
</script>
</body>
</html>

<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php
$method  = (string) ($session['method'] ?? 'geo');
$needsQr = in_array($method, ['qr', 'both'], true);
$needsGeo = in_array($method, ['geo', 'both'], true);
$kind = (string) ($session['kind'] ?? '');
$isWorkday = $kind === 'masuk_keluar';
?>

<section class="card" style="max-width: 560px; margin: 0 auto; border-radius: 16px;">
    <h2 style="margin: 0 0 .5rem; font-size: 1.2rem;"><?= esc((string) ($session['schedule_name'] ?? 'Absensi')) ?></h2>
    <p style="margin: .2rem 0; font-size: .88rem; color: var(--text-muted);">
        <?= esc((string) ($session['location_name'] ?? '')) ?>
        &bull; radius <?= esc((string) ((int) ($session['radius_m'] ?: 100))) ?> m
        &bull; <?= esc(date('d M Y', strtotime((string) $session['session_date']))) ?>
    </p>
    <p style="margin: .2rem 0 1rem; font-size: .88rem; color: var(--text-muted);">
        Jendela: <?= esc(substr((string) $session['open_at'], 11, 5)) ?> &ndash; <?= esc(substr((string) $session['close_at'], 11, 5)) ?> WIB
        &bull; Status sesi: <strong><?= esc((string) ($session['status'] ?? '')) ?></strong>
    </p>

    <div id="scan-msg" style="min-height: 1.4em; margin-bottom: 1rem; font-size: .95rem;"></div>

    <?php if (! $qrOk): ?>
        <div class="alert alert-danger" role="alert">
            Kode QR tidak valid atau sudah kedaluwarsa. Minta kode QR terbaru kepada Penanggung Jawab.
        </div>
    <?php elseif (($session['status'] ?? '') !== 'open'): ?>
        <div class="alert alert-danger" role="alert">Sesi absensi belum dibuka atau sudah ditutup.</div>
    <?php else: ?>
        <div style="display: grid; gap: .75rem;">
            <button type="button" id="btn-checkin" class="btn btn-primary" style="min-height: 56px; font-size: 1.05rem; font-weight: 700; border-radius: 14px;">Absen Masuk</button>
            <?php if ($isWorkday): ?>
                <button type="button" id="btn-checkout" class="btn btn-outline" style="min-height: 56px; font-size: 1.05rem; font-weight: 700; border-radius: 14px;">Absen Keluar</button>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <p style="margin-top: 1rem; font-size: .82rem; color: var(--text-muted);">
        <a href="<?= site_url('panel/absensi') ?>">&larr; Kembali ke Absensi Saya</a>
    </p>
</section>

<input type="hidden" id="csrf-name" value="<?= esc(csrf_token(), 'attr') ?>">
<input type="hidden" id="csrf-token" value="<?= esc(csrf_hash(), 'attr') ?>">
<input type="hidden" id="qr-token" value="<?= esc((string) ($qrToken ?? ''), 'attr') ?>">

<script>
(function () {
    var csrfName = document.getElementById('csrf-name').value;
    var csrfInput = document.getElementById('csrf-token');
    var qrToken = document.getElementById('qr-token').value;
    var msg = document.getElementById('scan-msg');
    var needsGeo = <?= $needsGeo ? 'true' : 'false' ?>;

    function getGeo(cb) {
        if (!navigator.geolocation) { cb(new Error(' unsupported')); return; }
        navigator.geolocation.getCurrentPosition(function (p) {
            cb(null, { lat: p.coords.latitude, lng: p.coords.longitude, accuracy: Math.round(p.coords.accuracy || 0) });
        }, function (e) { cb(e); }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 });
    }

    function send(action, geo) {
        var url = action === 'out'
            ? '<?= site_url('panel/absensi/keluar/') ?>' + <?= (int) $session['id'] ?>
            : '<?= site_url('panel/absensi/masuk/') ?>' + <?= (int) $session['id'] ?>;

        var body = new URLSearchParams();
        body.set(csrfName, csrfInput.value);
        body.set('qr_token', qrToken);
        if (geo) { body.set('lat', geo.lat); body.set('lng', geo.lng); body.set('accuracy', geo.accuracy); }

        if (msg) { msg.textContent = 'Memproses...'; msg.style.color = ''; }

        fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
            body: body.toString(),
            credentials: 'same-origin'
        }).then(function (r) { return r.json(); }).then(function (j) {
            if (msg) {
                msg.textContent = j.message || 'Selesai.';
                msg.style.color = j.ok ? '#15803d' : '#b91c1c';
            }
            if (j.ok) { setTimeout(function () { window.location.href = '<?= site_url('panel/absensi') ?>'; }, 1000); }
        }).catch(function () {
            if (msg) { msg.textContent = 'Gagal menghubungi server.'; msg.style.color = '#b91c1c'; }
        });
    }

    function bind(id, action) {
        var el = document.getElementById(id);
        if (!el) return;
        el.addEventListener('click', function () {
            el.disabled = true;
            if (needsGeo) {
                getGeo(function (err, geo) {
                    if (err) {
                        if (msg) { msg.textContent = 'Lokasi tidak tersedia. Izinkan akses lokasi lalu coba lagi.'; msg.style.color = '#b91c1c'; }
                        el.disabled = false;
                        return;
                    }
                    send(action, geo);
                });
            } else {
                send(action, null);
            }
        });
    }

    bind('btn-checkin', 'in');
    bind('btn-checkout', 'out');
})();
</script>

<?= $this->endSection() ?>

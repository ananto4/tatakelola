<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php
$kind    = (string) ($session['kind'] ?? '');
$isWorkday = $kind === 'masuk_keluar';
$isOpen  = ($session['status'] ?? '') === 'open';
?>

<style>
.scan-wrap { max-width: 560px; margin: 0 auto; }
.scan-video-box { position: relative; width: 100%; aspect-ratio: 1 / 1; max-height: 420px; background: #0f172a; border-radius: 16px; overflow: hidden; }
.scan-video-box video { width: 100%; height: 100%; object-fit: cover; display: block; }
.scan-frame { position: absolute; inset: 12%; border: 3px dashed rgba(255,255,255,.85); border-radius: 12px; pointer-events: none; }
.scan-actions { display: grid; gap: .6rem; margin-top: 1rem; }
.scan-big-btn { width: 100%; min-height: 52px; font-size: 1rem; font-weight: 700; border-radius: 14px; }
</style>

<section class="card scan-wrap" style="border-radius: 16px;">
    <h2 style="margin: 0 0 .4rem; font-size: 1.15rem;">Pindai Kode QR</h2>
    <p style="margin: .2rem 0 .25rem; font-size: .9rem; color: var(--text-muted);">
        <strong style="color: var(--text);"><?= esc((string) ($session['schedule_name'] ?? 'Absensi')) ?></strong>
        &bull; <?= esc(date('d M Y', strtotime((string) $session['session_date']))) ?>
        &bull; <?= esc(substr((string) $session['open_at'], 11, 5)) ?>&ndash;<?= esc(substr((string) $session['close_at'], 11, 5)) ?> WIB
    </p>
    <p style="margin: 0 0 1rem; font-size: .84rem; color: var(--text-muted);">
        Metode QR saja: tidak perlu GPS/lokasi dan tidak ada batas radius. Arahkan kamera ke kode QR Penanggung Jawab.
    </p>

    <?php if (! $isOpen): ?>
        <div class="alert alert-danger" role="alert">Sesi absensi belum dibuka atau sudah ditutup.</div>
    <?php else: ?>
        <div class="scan-video-box">
            <video id="scan-video" playsinline muted></video>
            <div class="scan-frame" aria-hidden="true"></div>
        </div>

        <div id="scan-msg" style="min-height: 1.4em; margin-top: .85rem; font-size: .95rem;">Siap memindai.</div>

        <div class="scan-actions">
            <button type="button" id="btn-start" class="btn btn-primary scan-big-btn">Mulai Pindai</button>
            <button type="button" id="btn-stop" class="btn btn-outline scan-big-btn" hidden>Berhenti</button>
            <?php if ($isWorkday): ?>
                <label style="font-size:.88rem; color:var(--text-muted); display:flex; gap:.5rem; align-items:center;">
                    <input type="checkbox" id="opt-checkout"> Ini absen keluar (bukan masuk)
                </label>
            <?php endif; ?>
        </div>

        <p style="margin-top: 1rem; font-size: .82rem; color: var(--text-muted);">
            Kamera hanya dipakai di browser ini. Jika izin kamera ditolak, gunakan aplikasi kamera HP untuk membuka tautan QR PJ.
        </p>
    <?php endif; ?>

    <p style="margin-top: .75rem;">
        <a href="<?= site_url('panel/absensi') ?>">&larr; Kembali ke Absensi Saya</a>
    </p>
</section>

<input type="hidden" id="csrf-name" value="<?= esc(csrf_token(), 'attr') ?>">
<input type="hidden" id="csrf-token" value="<?= esc(csrf_hash(), 'attr') ?>">

<?php if ($isOpen): ?>
<script src="<?= base_url('assets/js/jsQR.min.js') ?>"></script>
<script>
(function () {
    var sessionId = <?= (int) $session['id'] ?>;
    var isWorkday = <?= $isWorkday ? 'true' : 'false' ?>;
    var video = document.getElementById('scan-video');
    var msg = document.getElementById('scan-msg');
    var btnStart = document.getElementById('btn-start');
    var btnStop = document.getElementById('btn-stop');
    var optCheckout = document.getElementById('opt-checkout');
    var csrfName = document.getElementById('csrf-name').value;
    var csrfInput = document.getElementById('csrf-token');
    var stream = null;
    var rafId = null;
    var detector = ('BarcodeDetector' in window) ? new BarcodeDetector({ formats: ['qr_code'] }) : null;
    var canvas = document.createElement('canvas');
    var ctx = canvas.getContext('2d', { willReadFrequently: true });
    var busy = false;

    function setMsg(text, ok) {
        if (!msg) return;
        msg.textContent = text;
        msg.style.color = ok === true ? '#15803d' : (ok === false ? '#b91c1c' : '');
    }

    function stopCamera() {
        if (rafId) { cancelAnimationFrame(rafId); rafId = null; }
        if (stream) {
            stream.getTracks().forEach(function (t) { t.stop(); });
            stream = null;
        }
        if (video) { video.srcObject = null; }
        if (btnStart) { btnStart.hidden = false; }
        if (btnStop) { btnStop.hidden = true; }
    }

    function extractToken(raw) {
        raw = String(raw || '').trim();
        if (!raw) return null;
        var m = raw.match(/\/scan\/(\d+)\/([^\/\s?#]+)/);
        if (m) {
            return { sessionId: parseInt(m[1], 10), token: decodeURIComponent(m[2]) };
        }
        if (/^[0-9a-f]{32,}$/i.test(raw)) {
            return { sessionId: sessionId, token: raw };
        }
        return null;
    }

    function submit(token) {
        if (busy) return;
        busy = true;
        stopCamera();
        setMsg('Kode terdeteksi. Memverifikasi ke server...');

        var checkout = isWorkday && optCheckout && optCheckout.checked;
        var url = checkout
            ? '<?= site_url('panel/absensi/keluar/') ?>' + sessionId
            : '<?= site_url('panel/absensi/masuk/') ?>' + sessionId;

        var body = new URLSearchParams();
        body.set(csrfName, csrfInput.value);
        body.set('qr_token', token);

        fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
            body: body.toString(),
            credentials: 'same-origin'
        }).then(function (r) { return r.json(); }).then(function (j) {
            setMsg(j.message || 'Selesai.', !!j.ok);
            if (j.ok) {
                setTimeout(function () { window.location.href = '<?= site_url('panel/absensi') ?>'; }, 1000);
            } else {
                busy = false;
            }
        }).catch(function () {
            setMsg('Gagal menghubungi server. Periksa koneksi lalu coba lagi.', false);
            busy = false;
        });
    }

    function tick() {
        if (!stream || busy) return;
        if (video.readyState === video.HAVE_ENOUGH_DATA && video.videoWidth > 0) {
            canvas.width = video.videoWidth;
            canvas.height = video.videoHeight;
            ctx.drawImage(video, 0, 0, canvas.width, canvas.height);

            if (detector) {
                detector.detect(video).then(function (codes) {
                    if (codes && codes.length) {
                        var hit = extractToken(codes[0].rawValue);
                        if (hit) { submit(hit.token); return; }
                    }
                    rafId = requestAnimationFrame(tick);
                }).catch(function () { rafId = requestAnimationFrame(tick); });
                return;
            }

            if (typeof jsQR === 'function') {
                var imageData;
                try { imageData = ctx.getImageData(0, 0, canvas.width, canvas.height); } catch (e) { rafId = requestAnimationFrame(tick); return; }
                var code = jsQR(imageData.data, imageData.width, imageData.height, { inversionAttempts: 'attemptBoth' });
                if (code && code.data) {
                    var hit2 = extractToken(code.data);
                    if (hit2) { submit(hit2.token); return; }
                }
            }
        }
        rafId = requestAnimationFrame(tick);
    }

    function startCamera() {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            setMsg('Browser ini tidak mendukung kamera. Gunakan aplikasi kamera HP untuk membuka tautan QR.', false);
            return;
        }
        setMsg('Meminta izin kamera...');
        navigator.mediaDevices.getUserMedia({
            video: { facingMode: { ideal: 'environment' } },
            audio: false
        }).then(function (s) {
            stream = s;
            video.srcObject = s;
            return video.play();
        }).then(function () {
            btnStart.hidden = true;
            btnStop.hidden = false;
            setMsg('Arahkan kamera ke kode QR Penanggung Jawab.');
            rafId = requestAnimationFrame(tick);
        }).catch(function (err) {
            setMsg('Izin kamera ditolak / kamera tidak tersedia. Izinkan akses kamera lalu coba lagi.', false);
        });
    }

    if (btnStart) { btnStart.addEventListener('click', startCamera); }
    if (btnStop) { btnStop.addEventListener('click', function () { stopCamera(); setMsg('Pemindaian berhenti.'); }); }
    window.addEventListener('beforeunload', stopCamera);
})();
</script>
<?php endif; ?>

<?= $this->endSection() ?>

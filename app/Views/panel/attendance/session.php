<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<?php
$s            = $session;
$isOpen       = ($s['status'] ?? '') === 'open';
$isWorkday    = ($s['kind'] ?? '') === 'masuk_keluar';
$needsQr      = in_array((string) ($s['method'] ?? ''), ['qr', 'both'], true);
$isRotating   = ($s['qr_mode'] ?? 'static') === 'rotating';
?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;"><?= esc((string) ($s['schedule_name'] ?? 'Sesi Absensi')) ?></h2>
            <p style="margin: .25rem 0 0; font-size: .86rem; color: var(--text-muted);">
                <?= esc((string) $s['session_date']) ?> &bull; <?= esc(substr((string) $s['open_at'], 11, 5)) ?>&ndash;<?= esc(substr((string) $s['close_at'], 11, 5)) ?> WIB
                &bull; <?= esc((string) ($s['location_name'] ?? '-')) ?> (radius <?= esc((string) ((int) ($s['radius_m'] ?: 100))) ?> m)
            </p>
        </div>
        <div class="flex gap-1">
            <span class="badge <?= $isOpen ? 'badge-success' : 'badge-warning' ?>"><?= esc((string) ($s['status'] ?? '')) ?></span>
            <span class="badge badge-primary"><?= esc((string) ($present ?? 0)) ?> / <?= esc((string) ($total ?? 0)) ?> hadir</span>
            <?php if ($isWorkday): ?>
                <span class="badge badge-primary"><?= esc((string) ($left ?? 0)) ?> sudah keluar</span>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($canManage ?? false): ?>
        <div class="flex gap-2 wrap" style="margin-top: 1rem;">
            <?php if (! $isOpen): ?>
                <form method="post" action="<?= site_url('panel/absensi/sesi/' . (int) $s['id'] . '/buka') ?>">
                    <?= csrf_field() ?>
                    <button class="btn btn-primary" type="submit">Buka Sesi</button>
                </form>
            <?php else: ?>
                <form method="post" action="<?= site_url('panel/absensi/sesi/' . (int) $s['id'] . '/tutup') ?>" onsubmit="return confirm('Tutup sesi absensi ini? Pegawai tidak dapat lagi melakukan absen.');">
                    <?= csrf_field() ?>
                    <button class="btn btn-outline" type="submit">Tutup Sesi</button>
                </form>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</section>

<?php if ($needsQr && $isOpen): ?>
    <section class="card" style="margin-bottom: 1.25rem; text-align: center;">
        <h3 style="margin: 0 0 .5rem; font-size: 1rem;">Kode QR Absensi</h3>
        <p style="margin: 0 0 1rem; font-size: .84rem; color: var(--text-muted);">
            Pegawai scan kode ini dengan kamera HP setelah membuka aplikasi. Tampilkan layar ini di ruangan/proyektor.
            <?php if ($isRotating): ?> Kode berubah tiap 60 detik.<?php endif; ?>
        </p>
        <div id="qr-box" style="display:flex; justify-content:center; min-height: 260px; align-items:center;"></div>
        <div id="qr-countdown" style="font-size:.84rem; color:var(--text-muted); margin-top:.5rem;"></div>
        <p id="qr-url" style="margin:.5rem 0 0; font-size:.72rem; color:var(--text-muted); word-break: break-all;"></p>
        <?php if ($canManage ?? false): ?>
            <div style="margin-top:.75rem;">
                <button type="button" class="btn btn-outline btn-sm" id="qr-refresh">Ganti Kode QR Sekarang</button>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2" style="margin-bottom: 1rem;">
        <h3 style="margin: 0; font-size: 1rem;">Daftar Peserta</h3>
        <small style="color:var(--text-muted);">Daftar memperbarui otomatis tiap 10 detik.</small>
    </div>

    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr><th>Nama</th><th>NIP</th><th>Masuk</th><th>Keluar</th><th>Status</th><?php if ($canManage ?? false): ?><th style="text-align:right;">Catat Manual</th><?php endif; ?></tr>
            </thead>
            <tbody id="participant-rows">
                <?php foreach ($participants as $p): ?>
                    <tr>
                        <td><?= esc((string) ($p['snapshot_full_name'] ?? '')) ?></td>
                        <td><?= esc((string) ($p['snapshot_nip'] ?? '')) ?></td>
                        <td><?= esc(! empty($p['checkin_at']) ? substr((string) $p['checkin_at'], 11, 5) : '-') ?></td>
                        <td><?= esc(! empty($p['checkout_at']) ? substr((string) $p['checkout_at'], 11, 5) : '-') ?></td>
                        <td>
                            <?php if (! empty($p['checkin_at'])): ?>
                                <?php $st = (string) ($p['status'] ?? 'present'); ?>
                                <span class="badge badge-success"><?= esc((string) ($statusLabels[$st] ?? $st)) ?></span>
                            <?php else: ?>
                                <span class="badge badge-warning">Belum</span>
                            <?php endif; ?>
                            <?php if (! empty($p['manual_note'])): ?><br><small style="color:var(--text-muted);"><?= esc((string) $p['manual_note']) ?></small><?php endif; ?>
                        </td>
                        <?php if ($canManage ?? false): ?>
                            <td style="text-align:right; white-space:nowrap;">
                                <?php if (empty($p['checkin_at'])): ?>
                                    <form method="post" action="<?= site_url('panel/absensi/sesi/' . (int) $s['id'] . '/manual') ?>" style="display:flex; gap:.35rem; justify-content:flex-end;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="employee_id" value="<?= (int) $p['employee_id'] ?>">
                                        <input type="hidden" name="direction" value="in">
                                        <input class="form-control" name="note" type="text" placeholder="Alasan wajib" required style="max-width:140px;">
                                        <button class="btn btn-outline btn-sm" type="submit">Hadirkan</button>
                                    </form>
                                <?php elseif ($isWorkday && empty($p['checkout_at'])): ?>
                                    <form method="post" action="<?= site_url('panel/absensi/sesi/' . (int) $s['id'] . '/manual') ?>" style="display:flex; gap:.35rem; justify-content:flex-end;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="employee_id" value="<?= (int) $p['employee_id'] ?>">
                                        <input type="hidden" name="direction" value="out">
                                        <input class="form-control" name="note" type="text" placeholder="Alasan wajib" required style="max-width:140px;">
                                        <button class="btn btn-outline btn-sm" type="submit">Keluar</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<input type="hidden" id="csrf-name" value="<?= esc(csrf_token(), 'attr') ?>">
<input type="hidden" id="csrf-token" value="<?= esc(csrf_hash(), 'attr') ?>">

<?php if ($needsQr && $isOpen): ?>
    <script src="<?= base_url('assets/js/qrcode.min.js') ?>"></script>
    <script>
    (function () {
        var sessionId = <?= (int) $s['id'] ?>;
        var rotating = <?= $isRotating ? 'true' : 'false' ?>;
        var qrBox = document.getElementById('qr-box');
        var qrUrlEl = document.getElementById('qr-url');
        var qrCount = document.getElementById('qr-countdown');
        var csrfName = document.getElementById('csrf-name').value;
        var csrfInput = document.getElementById('csrf-token');
        var timer = null;

        function draw(url) {
            qrBox.innerHTML = '';
            if (typeof QRCode === 'undefined') {
                qrBox.textContent = 'Library QR tidak termuat.';
                return;
            }
            new QRCode(qrBox, { text: url, width: 260, height: 260, correctLevel: QRCode.CorrectLevel.M });
            if (qrUrlEl) { qrUrlEl.textContent = url; }
        }

        function refresh() {
            var body = new URLSearchParams();
            body.set(csrfName, csrfInput.value);
            fetch('<?= site_url('panel/absensi/sesi/') ?>' + sessionId + '/qr', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
                body: body.toString(),
                credentials: 'same-origin'
            }).then(function (r) { return r.json(); }).then(function (j) {
                if (j && j.ok && j.url) {
                    draw(j.url);
                    if (rotating) { startCountdown(60); }
                } else if (qrBox) {
                    qrBox.textContent = (j && j.message) ? j.message : 'Gagal membuat QR.';
                }
            }).catch(function () {
                if (qrBox) { qrBox.textContent = 'Gagal menghubungi server.'; }
            });
        }

        function startCountdown(sec) {
            if (timer) { clearInterval(timer); }
            var left = sec;
            if (qrCount) { qrCount.textContent = 'Kode berlaku ' + left + ' detik'; }
            timer = setInterval(function () {
                left--;
                if (qrCount) { qrCount.textContent = 'Kode berlaku ' + Math.max(left, 0) + ' detik'; }
                if (left <= 0) { clearInterval(timer); refresh(); }
            }, 1000);
        }

        var btn = document.getElementById('qr-refresh');
        if (btn) { btn.addEventListener('click', refresh); }

        refresh();
    })();
    </script>
<?php endif; ?>

<script>
(function () {
    var sessionId = <?= (int) $s['id'] ?>;
    var tbody = document.getElementById('participant-rows');
    if (!tbody) return;
    var labels = <?= json_encode($statusLabels ?? [], JSON_UNESCAPED_UNICODE) ?>;

    function escHtml(v) {
        var d = document.createElement('div');
        d.textContent = v == null ? '' : String(v);
        return d.innerHTML;
    }
    function time5(v) { return v ? String(v).substring(11, 16) : '-'; }

    function poll() {
        fetch('<?= site_url('panel/absensi/sesi/') ?>' + sessionId + '/peserta', {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        }).then(function (r) { return r.json(); }).then(function (j) {
            if (!j || !j.ok || !Array.isArray(j.participants)) return;
            var html = '';
            j.participants.forEach(function (p) {
                var st = p.checkin_at
                    ? '<span class="badge badge-success">' + escHtml(labels[p.status] || p.status || 'Hadir') + '</span>'
                    : '<span class="badge badge-warning">Belum</span>';
                html += '<tr><td>' + escHtml(p.snapshot_full_name) + '</td><td>' + escHtml(p.snapshot_nip || '') + '</td><td>' + escHtml(time5(p.checkin_at)) + '</td><td>' + escHtml(time5(p.checkout_at)) + '</td><td>' + st + '</td></tr>';
            });
            if (html) { tbody.innerHTML = html; }
        }).catch(function () {});
    }
    setInterval(poll, 10000);
})();
</script>

<?= $this->endSection() ?>

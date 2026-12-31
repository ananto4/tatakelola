<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert">
        <?= esc((string) session()->getFlashdata('error')) ?>
    </div>
<?php endif; ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert">
        <?= esc((string) session()->getFlashdata('success')) ?>
    </div>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2" style="align-items:center;">
        <div>
            <h2 style="margin:0; font-size:1.1rem;">Kotak Masuk Notifikasi</h2>
            <p style="margin:.25rem 0 0; font-size:.88rem; color:var(--text-muted);">
                <?= (int) $unreadCount ?> belum dibaca &bull; Notifikasi dibuat otomatis dari pengajuan cuti, persetujuan, penyesuaian, dan sesi absensi.
            </p>
        </div>
        <?php if ((int) $unreadCount > 0): ?>
            <form method="post" action="<?= site_url('panel/notifikasi/baca-semua') ?>" style="margin:0;">
                <?= csrf_field() ?>
                <button class="btn btn-outline btn-sm" type="submit">Tandai semua dibaca</button>
            </form>
        <?php endif; ?>
    </div>
</section>

<?php if (! empty($fcmEnabled)): ?>
<section class="card" style="margin-bottom: 1.25rem;" aria-label="Notifikasi push FCM perangkat">
    <h3 style="margin:0 0 .4rem; font-size:1rem;">Notifikasi Push Firebase (FCM)</h3>
    <p style="margin:0 0 .75rem; font-size:.88rem; color:var(--text-muted);">
        Metode pengiriman utama sekarang Firebase Cloud Messaging. Notifikasi terkirim ke
        <strong>semua perangkat yang terdaftar di bawah</strong> — daftarkan browser/HP Anda
        satu per satu (maks <?= \App\Controllers\NotificationController::MAX_FCM_DEVICES ?> perangkat per akun).
        <?= ! empty($fcmServerReady) ? '' : 'Catatan: pengiriman dari server (service account) belum dikonfigurasi administrator — token akan tersimpan, push mulai terkirim setelah itu selesai.' ?>
    </p>
    <div class="flex-between wrap gap-2" style="align-items:center;">
        <span id="fcmStatus" style="font-size:.9rem;">
            <?php $devCount = count($devices ?? []); ?>
            <?= $devCount > 0 ? $devCount . ' perangkat terdaftar untuk push.' : 'Belum ada perangkat yang terdaftar untuk push.' ?>
        </span>
        <span class="flex gap-2">
            <button class="btn btn-primary btn-sm" type="button" id="fcmEnable">Aktifkan Push FCM di Perangkat Ini</button>
        </span>
    </div>
    <p id="fcmMsg" style="margin:.6rem 0 0; font-size:.85rem; color:var(--text-muted);"></p>

    <?php if (($devices ?? []) !== []): ?>
        <div class="table-wrap" style="margin-top:.9rem;">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Perangkat</th>
                        <th>Terakhir terlihat</th>
                        <th style="text-align:right;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($devices as $d): ?>
                        <tr>
                            <td>
                                <strong><?= esc((string) ($d['device_label'] ?? 'Perangkat')) ?></strong>
                                <div style="font-size:.8rem; color:var(--text-muted);">Terdaftar <?= esc((string) ($d['created_at'] ?? '-')) ?></div>
                            </td>
                            <td style="white-space:nowrap;"><?= esc((string) ($d['last_seen_at'] ?? '-')) ?></td>
                            <td style="text-align:right; white-space:nowrap;">
                                <form method="post" action="<?= site_url('panel/notifikasi/fcm-perangkat/' . (int) $d['id'] . '/hapus') ?>" style="display:inline;" onsubmit="return confirm('Cabut perangkat push ini? Perangkat tidak akan menerima notifikasi lagi.');">
                                    <?= csrf_field() ?>
                                    <button class="btn btn-outline btn-sm" type="submit">Cabut</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php endif; ?>

<section class="card" aria-label="Daftar notifikasi">
    <?php if (($notifications ?? []) === []): ?>
        <p style="margin:0; color:var(--text-muted);">Belum ada notifikasi.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Judul</th>
                        <th>Isi</th>
                        <th>Waktu</th>
                        <th>Status</th>
                        <th style="text-align:right;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($notifications as $n): ?>
                        <?php $isRead = ! empty($n['is_read']); ?>
                        <tr>
                            <td style="<?= $isRead ? '' : 'font-weight:700;' ?>">
                                <?= esc((string) ($n['title'] ?? '')) ?>
                            </td>
                            <td>
                                <?= esc((string) ($n['body'] ?? '')) ?>
                                <?php if (trim((string) ($n['url'] ?? '')) !== ''): ?>
                                    <div style="margin-top:.35rem;">
                                        <a href="<?= site_url('panel/notifikasi/' . (int) $n['id'] . '/baca') ?>">Buka tujuan &raquo;</a>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td style="white-space:nowrap;">
                                <?= esc((string) ($n['created_at'] ?? '')) ?>
                            </td>
                            <td>
                                <?php if ($isRead): ?>
                                    <span class="badge badge-secondary">Dibaca</span>
                                <?php else: ?>
                                    <span class="badge badge-primary">Baru</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:right; white-space:nowrap;">
                                <?php if (! $isRead): ?>
                                    <form method="post" action="<?= site_url('panel/notifikasi/' . (int) $n['id'] . '/baca') ?>" style="display:inline;">
                                        <?= csrf_field() ?>
                                        <button class="btn btn-outline btn-sm" type="submit">Tandai dibaca</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>


<?php if (! empty($fcmEnabled)): ?>
<script src="https://www.gstatic.com/firebasejs/10.12.2/firebase-app-compat.js"></script>
<script src="https://www.gstatic.com/firebasejs/10.12.2/firebase-messaging-compat.js"></script>
<script>
(function () {
    var fmsg = document.getElementById('fcmMsg');
    var fstatus = document.getElementById('fcmStatus');
    var enableBtn = document.getElementById('fcmEnable');
    function setFcmMsg(text, ok) {
        if (!fmsg) return;
        fmsg.textContent = text;
        fmsg.style.color = ok ? 'var(--success, #137333)' : 'var(--danger, #b3261e)';
    }
    function fcsrf() {
        var el = document.querySelector('input[name="csrf_test_name"]');
        return { inputName: el ? el.name : 'csrf_test_name', token: el ? el.value : '' };
    }
    // Setelah token berotasi, SEMUA input csrf di halaman wajib disegarkan —
    // bukan hanya yang pertama (tombol "Tandai semua dibaca" dan form lain
    // masih memegang token lama -> 403 "The action you requested is not allowed.").
    function syncCsrfToken(t) {
        if (!t) return;
        if (typeof window.appSetCsrfToken === 'function') { window.appSetCsrfToken(t); return; }
        var els = document.querySelectorAll('input[name="csrf_test_name"]');
        for (var i = 0; i < els.length; i++) { els[i].value = t; }
    }
    function refreshFcmCsrf(res) {
        syncCsrfToken(res.headers.get('X-CSRF-TOKEN'));
    }
    // Pemulihan token: server merotasi CSRF tiap POST sukses (Security cookie
    // + regenerate=true). Bila POST kena 403 karena token DOM usang, ambil
    // token aktif dari endpoint JSON lalu ulangi POST sekali.
    var CSRF_TOKEN_URL = '<?= site_url('panel/notifikasi/csrf-token') ?>';
    function freshCsrfToken() {
        return fetch(CSRF_TOKEN_URL, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        }).then(function (r) { return r.json(); }).then(function (j) {
            if (j && j.ok && j.token) {
                syncCsrfToken(j.token);
                return j.token;
            }
            return null;
        }).catch(function () { return null; });
    }
    function postFcm(url, token, retried) {
        var c = fcsrf();
        var body = new URLSearchParams();
        if (c.inputName) body.set(c.inputName, c.token);
        if (token !== undefined) body.set('fcm_token', token);
        return fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            body: body.toString()
        }).then(function (r) {
            refreshFcmCsrf(r);
            if (r.status === 403 && !retried) {
                return freshCsrfToken().then(function () { return postFcm(url, token, true); });
            }
            return r;
        });
    }
    function saveFcmToken(token) {
        return postFcm('<?= site_url('panel/notifikasi/fcm-daftar') ?>', token)
            .then(function (r) { return r.json(); })
            .then(function (j) {
                if (j && j.ok) {
                    if (fstatus) fstatus.textContent = 'Perangkat ini sudah terdaftar untuk push FCM.';
                    return true;
                }
                return false;
            });
    }
    function messaging() {
        var config = {
            apiKey: <?= json_encode((string) env('fcm.api_key')) ?>,
            authDomain: <?= json_encode((string) env('fcm.auth_domain')) ?>,
            projectId: <?= json_encode((string) ($fcmProjectId ?? '')) ?>,
            storageBucket: <?= json_encode((string) env('fcm.storage_bucket')) ?>,
            messagingSenderId: <?= json_encode((string) env('fcm.messaging_sender_id')) ?>,
            appId: <?= json_encode((string) env('fcm.web_app_id')) ?>
        };
        if (!window.firebase) throw new Error('SDK Firebase belum termuat.');
        if (!firebase.apps.length) firebase.initializeApp(config);
        return firebase.messaging();
    }
    if (enableBtn) {
        enableBtn.addEventListener('click', function () {
            var m;
            try { m = messaging(); }
            catch (e) { setFcmMsg('SDK Firebase belum termuat. Periksa koneksi internet.', false); return; }
            Notification.requestPermission()
                .then(function (perm) {
                    if (perm !== 'granted') {
                        setFcmMsg('Izin notifikasi belum diberikan atau ditolak di browser.', false);
                        return null;
                    }
                    return navigator.serviceWorker.register('<?= esc(base_url('firebase-messaging-sw.js')) ?>', { scope: '/' })
                        .then(function (reg) {
                            return m.getToken({
                                vapidKey: <?= json_encode((string) ($fcmVapidKey ?? '')) ?>,
                                serviceWorkerRegistration: reg
                            });
                        });
                })
                .then(function (token) {
                    if (!token) return null;
                    return saveFcmToken(token).then(function (ok) {
                        setFcmMsg(ok ? 'Push FCM aktif — menyegarkan daftar perangkat…' : 'Gagal mendaftarkan perangkat ke server.', ok);
                        if (ok) setTimeout(function () { window.location.reload(); }, 900);
                    });
                })
                .catch(function () {
                    setFcmMsg('Tidak dapat mengaktifkan push FCM. Pastikan situs dibuka lewat HTTPS dan izin browser diizinkan.', false);
                });
        });
    }
    if (typeof Notification !== 'undefined' && Notification.permission === 'granted' && 'serviceWorker' in navigator) {
        navigator.serviceWorker.getRegistration('/')
            .then(function (reg) { return reg ? messaging().getToken({ vapidKey: <?= json_encode((string) ($fcmVapidKey ?? '')) ?>, serviceWorkerRegistration: reg }) : null; })
            .then(function (token) { if (token) return saveFcmToken(token); })
            .catch(function () { });
    }
})();
</script>
<?php endif; ?>

<?= $this->endSection() ?>

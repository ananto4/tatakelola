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

<?php if ($onesignalEnabled): ?>
<section class="card" style="margin-bottom: 1.25rem;" aria-label="Notifikasi push perangkat">
    <h3 style="margin:0 0 .4rem; font-size:1rem;">Notifikasi Push di Perangkat Ini</h3>
    <p style="margin:0 0 .75rem; font-size:.88rem; color:var(--text-muted);">
        Izinkan notifikasi browser agar pemberitahuan penting juga muncul di HP/komputer ini,
        walaupun panel sedang tidak dibuka. Izin dapat dicabut kapan saja dari pengaturan browser.
    </p>
    <div class="flex-between wrap gap-2" style="align-items:center;">
        <span id="onesignalStatus" style="font-size:.9rem;">
            <?= $onesignalSubscribed ? 'Perangkat ini sudah terdaftar untuk push.' : 'Perangkat ini belum terdaftar untuk push.' ?>
        </span>
        <span class="flex gap-2">
            <button class="btn btn-primary btn-sm" type="button" id="onesignalEnable">Aktifkan Notifikasi Push</button>
            <button class="btn btn-outline btn-sm" type="button" id="onesignalDisable">Nonaktifkan di Perangkat Ini</button>
        </span>
    </div>
    <p id="onesignalMsg" style="margin:.6rem 0 0; font-size:.85rem; color:var(--text-muted);"></p>
</section>
<?php else: ?>
<section class="card" style="margin-bottom: 1.25rem;" aria-label="Notifikasi push perangkat">
    <h3 style="margin:0 0 .4rem; font-size:1rem;">Notifikasi Push di Perangkat Ini</h3>
    <p style="margin:0; font-size:.88rem; color:var(--text-muted);">
        Push perangkat (OneSignal) belum dikonfigurasi administrator server
        (<code>onesignal.app_id</code> / <code>onesignal.rest_api_key</code> di <code>.env</code>).
        Kotak masuk di halaman ini tetap berfungsi penuh.
    </p>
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

<?php if ($onesignalEnabled && trim((string) ($onesignalAppId ?? '')) !== ''): ?>
<script src="https://cdn.onesignal.com/sdks/web/v16/OneSignalSDK.page.js" defer></script>
<script>
window.OneSignalDeferred = window.OneSignalDeferred || [];

(function () {
    var msg = document.getElementById('onesignalMsg');
    var statusEl = document.getElementById('onesignalStatus');
    function setMsg(text, ok) {
        if (!msg) return;
        msg.textContent = text;
        msg.style.color = ok ? 'var(--success, #137333)' : 'var(--danger, #b3261e)';
    }
    function csrf() {
        var nameEl = document.querySelector('input[name="csrf_test_name"]');
        var tokenEl = document.querySelector('#csrf-token, input[name="csrf_test_name"]');
        return {
            name: nameEl ? nameEl.value : '',
            inputName: nameEl ? nameEl.name : 'csrf_test_name',
            token: tokenEl ? tokenEl.value : ''
        };
    }
    function postDevice(url, subId) {
        var c = csrf();
        var body = new URLSearchParams();
        if (c.inputName) body.set(c.inputName, c.token);
        if (subId !== undefined) body.set('onesignal_id', subId);
        return fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            body: body.toString()
        });
    }
    function refreshCsrfFromResponse(res) {
        var t = res.headers.get('X-CSRF-TOKEN');
        var input = document.querySelector('input[name="csrf_test_name"]');
        if (t && input) input.value = t;
    }
    var sdkReady = false;
    var sdkPromises = [];
    function whenSdkReady() {
        if (sdkReady) return Promise.resolve(window.OneSignal);
        return new Promise(function (resolve) {
            sdkPromises.push(resolve);
            setTimeout(function () {
                if (!sdkReady) {
                    sdkPromises = sdkPromises.filter(function (r) { return r !== resolve; });
                    resolve(null);
                }
            }, 10000);
        });
    }
    function saveSubscriptionId(id) {
        return postDevice('<?= site_url('panel/notifikasi/perangkat-daftar') ?>', id)
            .then(function (r) {
                refreshCsrfFromResponse(r);
                return r.json();
            })
            .then(function (j) {
                if (j && j.ok) {
                    if (statusEl) statusEl.textContent = 'Perangkat ini sudah terdaftar untuk push.';
                    return true;
                }
                return false;
            });
    }
    OneSignalDeferred.push(async function (OneSignal) {
        await OneSignal.init({
            appId: <?= json_encode((string) $onesignalAppId) ?>,
            safari_web_id: <?= json_encode((string) ($onesignalSafariId ?? '')) ?>,
            serviceWorkerPath: '<?= esc(base_url('OneSignalSDKWorker.js')) ?>',
            allowLocalhostAsSecureOrigin: true,
            notifyButton: { enable: true }
        });
        sdkReady = true;
        sdkPromises.forEach(function (resolve) { resolve(OneSignal); });
        OneSignal.User.PushSubscription.addEventListener('change', function (event) {
            var current = (event && event.current) || {};
            if (current.optedIn && current.id) {
                saveSubscriptionId(current.id).catch(function () { });
            }
        });
    });
    function waitForSubscriptionId(attempt) {
        // SDK v16: optIn() selesai sebelum subscription ID terbit dari server
        // OneSignal (sinkronisasi async) — tunggu id muncul, maks ~10 detik.
        var id = null;
        try { id = OneSignal.User.PushSubscription.id; } catch (e) { }
        if (id) return Promise.resolve(id);
        if (typeof Notification !== 'undefined' && Notification.permission === 'denied') return Promise.resolve(null);
        if (attempt >= 20) return Promise.resolve(null);
        return new Promise(function (resolve) {
            setTimeout(function () { resolve(waitForSubscriptionId(attempt + 1)); }, 500);
        });
    }
    var enableBtn = document.getElementById('onesignalEnable');
    var disableBtn = document.getElementById('onesignalDisable');
    if (enableBtn) {
        enableBtn.addEventListener('click', function () {
            whenSdkReady()
                .then(function (OneSignal) {
                    if (!OneSignal) throw new Error('SDK OneSignal belum termuat.');
                    return OneSignal.User.PushSubscription.optIn();
                })
                .then(function () { return waitForSubscriptionId(0); })
                .then(function (id) {
                    if (!id) {
                        setMsg('Izin notifikasi belum diberikan atau ditolak di browser.', false);
                        return null;
                    }
                    return saveSubscriptionId(id).then(function (ok) {
                        setMsg(ok ? 'Push aktif di perangkat ini.' : 'Gagal mendaftarkan perangkat ke server.', ok);
                    });
                })
                .catch(function () {
                    setMsg('Tidak dapat mengaktifkan push. Pastikan situs dibuka lewat HTTPS dan izin browser diizinkan.', false);
                });
        });
    }
    if (disableBtn) {
        disableBtn.addEventListener('click', function () {
            postDevice('<?= site_url('panel/notifikasi/perangkat-hapus') ?>')
                .then(function (r) {
                    refreshCsrfFromResponse(r);
                    return r.json();
                })
                .then(function (j) {
                    if (j && j.ok) {
                        setMsg('Push dinonaktifkan di server untuk perangkat ini.', true);
                        if (statusEl) statusEl.textContent = 'Perangkat ini belum terdaftar untuk push.';
                    } else {
                        setMsg('Gagal menonaktifkan push di server.', false);
                    }
                })
                .catch(function () { setMsg('Gagal menghubungi server.', false); });
        });
    }
})();
</script>
<?php endif; ?>

<?= $this->endSection() ?>

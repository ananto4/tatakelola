<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<style>
.att-card { border-radius: 16px; }
.att-big-btn { width: 100%; min-height: 56px; font-size: 1.05rem; font-weight: 700; border-radius: 14px; }
.att-badge { display: inline-block; padding: .18rem .6rem; border-radius: 999px; font-size: .72rem; font-weight: 700; }
.att-badge-ok { background: #dcfce7; color: #15803d; }
.att-badge-late { background: #fef3c7; color: #92400e; }
.att-badge-early { background: #fee2e2; color: #991b1b; }
.att-badge-none { background: #e2e8f0; color: #475569; }
.att-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 1rem; }
@media (max-width: 600px) {
    .att-big-btn { min-height: 52px; }
}
</style>

<section class="card att-card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2" style="align-items:center;">
        <div style="display:flex; align-items:center; gap:1rem; flex-wrap:wrap;">
            <div>
                <div style="font-size:.7rem; font-weight:700; letter-spacing:.04em; text-transform:uppercase; color:var(--text-muted);">Jam Sekarang</div>
                <div id="clock-now" style="font-size:1.7rem; font-weight:800; line-height:1.1; font-variant-numeric: tabular-nums;"><?= esc(substr((string) ($serverNow ?? date('Y-m-d H:i:s')), 11, 8)) ?> WITA</div>
                <div style="font-size:.8rem; color:var(--text-muted);"><span id="clock-date"><?= esc(date('d/m/Y', strtotime((string) ($serverNow ?? date('Y-m-d'))))) ?></span> &bull; <?= esc((string) ($serverTimezone ?? 'Asia/Makassar')) ?></div>
            </div>
        </div>
        <div style="text-align:right;">
            <h2 style="margin: 0; font-size: 1.2rem;">Absensi Hari Ini</h2>
            <p style="margin: 0.25rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                <?= esc(date('l, d F Y', strtotime($today ?? date('Y-m-d')))) ?> &bull; pastikan lokasi HP aktif dan izin lokasi diberikan.
            </p>
            <span class="badge badge-primary" style="margin-top:.4rem; display:inline-block;"><?= esc((string) count($schedules ?? [])) ?> sesi hari ini</span>
        </div>
    </div>
</section>

<?php if (! empty($leaveToday) && (! empty($leaveToday['on_leave']) || ! empty($leaveToday['has_pending']))): ?>
<?php
$leaveStatusLabels = [
    'pending_supervisor' => 'Menunggu Atasan',
    'pending_hr'         => 'Persetujuan Atasan',
    'pending_approver'   => 'Persetujuan Pimpinan',
    'approved'           => 'Disetujui',
];
?>
<section class="card att-card" style="margin-bottom: 1.25rem; <?= ! empty($leaveToday['on_leave']) ? 'background:#fffbeb; border:1px solid #f59e0b;' : '' ?>" aria-label="Status Cuti Hari Ini">
    <h2 style="margin: 0; font-size: 1.05rem;">
        <?= ! empty($leaveToday['on_leave']) ? 'Status Hari Ini: Sedang Cuti (Disetujui)' : 'Ada Pengajuan Cuti yang Masih Diproses' ?>
    </h2>
    <?php if (! empty($leaveToday['on_leave'])): ?>
        <p style="margin: 0.35rem 0 0; font-size: 0.9rem; color: var(--text-muted);">
            Anda sedang cuti disetujui hari ini, sehingga tidak terdaftar sebagai peserta sesi absensi.
            Karena itu jadwal absensi hari ini tidak ditampilkan di sini. Jadwal akan kembali muncul setelah masa cuti berakhir.
        </p>
    <?php else: ?>
        <p style="margin: 0.35rem 0 0; font-size: 0.9rem; color: var(--text-muted);">
            Pengajuan cuti Anda untuk hari ini masih menunggu proses persetujuan. Selama belum disetujui, Anda tetap terdaftar sebagai peserta absensi.
        </p>
    <?php endif; ?>
    <ul style="margin: 0.6rem 0 0; padding-left: 1.1rem;">
        <?php foreach (array_merge($leaveToday['approved'] ?? [], $leaveToday['pending'] ?? []) as $lv): ?>
            <li style="margin-bottom: 0.35rem; font-size: 0.9rem;">
                <strong><?= esc((string) ($lv['leave_type_name'] ?? 'Cuti')) ?></strong>
                &mdash; <?= esc((string) ($lv['start_date'] ?? '-')) ?> s/d <?= esc((string) ($lv['end_date'] ?? '-')) ?>
                <?php if (! empty($lv['request_number'])): ?> &bull; <code><?= esc((string) $lv['request_number']) ?></code><?php endif; ?>
                &bull; <span class="att-badge <?= ($lv['status'] ?? '') === 'approved' ? 'att-badge-ok' : 'att-badge-late' ?>"><?= esc($leaveStatusLabels[$lv['status'] ?? ''] ?? (string) ($lv['status'] ?? '')) ?></span>
            </li>
        <?php endforeach; ?>
    </ul>
    <p style="margin: 0.6rem 0 0;"><a href="<?= site_url('panel/cuti') ?>">Lihat Cuti Saya</a></p>
</section>
<?php endif; ?>

<?php if (! empty($exitToday) && (! empty($exitToday['has_approved']) || ! empty($exitToday['has_pending']))): ?>
<?php
$exitTypeLabels = ['sementara' => 'Keluar Sementara', 'pulang_awal' => 'Pulang Lebih Awal'];
$exitWindow = static function (array $r): string {
    $w = substr((string) ($r['exit_time'] ?? ''), 0, 5);
    if (($r['type'] ?? '') === 'sementara') {
        $w .= ' s/d ' . substr((string) ($r['expected_return_time'] ?? ''), 0, 5);
    } else {
        $w .= ' (pulang)';
    }
    return $w;
};
?>
<section class="card att-card" style="margin-bottom: 1.25rem; background:#eff6ff; border:1px solid #3b82f6;" aria-label="Izin Keluar Hari Ini">
    <h2 style="margin: 0; font-size: 1.05rem;">
        <?= ! empty($exitToday['has_approved']) ? 'Izin Keluar Hari Ini (Disetujui)' : 'Izin Keluar Menunggu Persetujuan' ?>
    </h2>
    <?php if (! empty($exitToday['has_approved'])): ?>
        <p style="margin: 0.35rem 0 0; font-size: 0.9rem; color: var(--text-muted);">
            Anda memiliki izin keluar yang disetujui hari ini. Anda tetap terdaftar sebagai peserta absensi.
        </p>
    <?php else: ?>
        <p style="margin: 0.35rem 0 0; font-size: 0.9rem; color: var(--text-muted);">
            Izin keluar Anda hari ini masih menunggu persetujuan atasan langsung.
        </p>
    <?php endif; ?>
    <ul style="margin: 0.6rem 0 0; padding-left: 1.1rem;">
        <?php foreach (array_merge($exitToday['approved'] ?? [], $exitToday['pending'] ?? []) as $ex): ?>
            <li style="margin-bottom: 0.35rem; font-size: 0.9rem;">
                <strong><?= esc($exitTypeLabels[$ex['type'] ?? ''] ?? (string) ($ex['type'] ?? 'Izin Keluar')) ?></strong>
                &mdash; <?= esc($exitWindow($ex)) ?> WITA
                <?php if (! empty($ex['destination'])): ?> &bull; <?= esc((string) $ex['destination']) ?><?php endif; ?>
                <?php if (! empty($ex['permit_number'])): ?> &bull; <code><?= esc((string) $ex['permit_number']) ?></code><?php endif; ?>
                &bull; <span class="att-badge <?= ($ex['status'] ?? '') === 'approved' ? 'att-badge-ok' : 'att-badge-late' ?>"><?= ($ex['status'] ?? '') === 'approved' ? 'Disetujui' : 'Menunggu Atasan' ?></span>
            </li>
        <?php endforeach; ?>
    </ul>
    <p style="margin: 0.6rem 0 0;"><a href="<?= site_url('panel/izin-keluar') ?>">Lihat Izin Keluar Saya</a></p>
</section>
<?php endif; ?>

<?php if (empty($schedules)): ?>
    <section class="card att-card">
        <p style="margin: 0; color: var(--text-muted); text-align: center; padding: 1.5rem 0;">Tidak ada jadwal absensi untuk Anda hari ini.</p>
    </section>
<?php else: ?>
    <div class="att-grid" style="margin-bottom: 1.25rem;">
        <?php foreach ($schedules as $sch): ?>
            <?php
            $method     = (string) ($sch['method'] ?? 'geo');
            $needsQr    = in_array($method, ['qr', 'both'], true);
            $needsGeo   = in_array($method, ['geo', 'both'], true);
            $isWorkday  = ($sch['kind'] ?? '') === 'masuk_keluar';
            $record     = $sch['record'] ?? null;
            $checkedIn  = $record && ! empty($record['checkin_at']);
            $checkedOut = $record && ! empty($record['checkout_at']);
            $sessionOpen = ($sch['session_status'] ?? '') === 'open';
            $statusLabel = $statusLabels[$record['status'] ?? 'present'] ?? ($record['status'] ?? '');
            ?>
            <section class="card att-card" data-att-card data-session="<?= (int) $sch['session_id'] ?>" data-method="<?= esc($method, 'attr') ?>" data-kind="<?= esc((string) $sch['kind'], 'attr') ?>">
                <div class="flex-between wrap gap-2" style="margin-bottom: .5rem;">
                    <h3 style="margin: 0; font-size: 1.05rem;"><?= esc((string) $sch['name']) ?></h3>
                    <span class="att-badge <?= $sessionOpen ? 'att-badge-ok' : 'att-badge-none' ?>"><?= $sessionOpen ? 'Dibuka' : 'Belum dibuka' ?></span>
                </div>

                <p style="margin: .2rem 0; font-size: .86rem; color: var(--text-muted);">
                    <?php if ($method === 'qr'): ?>
                        <?= esc((string) ($sch['location_name'] ?? 'Scan QR')) ?>
                        &bull; Scan QR saja (tanpa GPS / radius)
                    <?php else: ?>
                        <?= esc((string) ($sch['location_name'] ?? 'Lokasi belum ditentukan')) ?>
                        &bull; radius <?= esc((string) ((int) ($sch['radius_m'] ?: 100))) ?> m
                        &bull; <?= $needsGeo ? 'Geolokasi' : 'Scan QR + Lokasi' ?>
                    <?php endif; ?>
                </p>
                <p style="margin: .2rem 0 .85rem; font-size: .86rem; color: var(--text-muted);">
                    Jendela absen: <?= esc(substr((string) ($sch['open_at'] ?? ''), 11, 5)) ?> &ndash; <?= esc(substr((string) ($sch['close_at'] ?? ''), 11, 5)) ?> WIB
                    <?php if ($isWorkday && ! empty($sch['expected_start'])): ?>
                        &bull; jam masuk <?= esc(substr((string) $sch['expected_start'], 0, 5)) ?>
                    <?php endif; ?>
                </p>

                <?php if ($checkedIn): ?>
                    <div style="display: grid; gap: .4rem; margin-bottom: .85rem; font-size: .88rem;">
                        <div>Masuk: <strong><?= esc(substr((string) $record['checkin_at'], 0, 16)) ?></strong>
                            <?php if ($method !== 'qr' && ! empty($record['checkin_distance_m'])): ?> (±<?= esc((string) $record['checkin_distance_m']) ?> m)<?php endif; ?>
                        </div>
                        <?php if ($checkedOut): ?>
                            <div>Keluar: <strong><?= esc(substr((string) $record['checkout_at'], 0, 16)) ?></strong>
                                <?php if ($method !== 'qr' && ! empty($record['checkout_distance_m'])): ?> (±<?= esc((string) $record['checkout_distance_m']) ?> m)<?php endif; ?>
                            </div>
                        <?php endif; ?>
                        <div>
                            <span class="att-badge <?= ($record['status'] ?? '') === 'present' ? 'att-badge-ok' : 'att-badge-late' ?>"><?= esc((string) $statusLabel) ?></span>
                        </div>
                    </div>
                <?php endif; ?>

                <div id="att-msg-<?= (int) $sch['session_id'] ?>" class="att-msg" style="min-height: 1.2em; font-size:.88rem; margin-bottom:.6rem;"></div>

                <?php if ($sessionOpen && ! $checkedIn): ?>
                    <?php if ($method === 'qr'): ?>
                        <p style="margin: 0 0 .6rem; font-size: .86rem; color: var(--text-muted);">Pindai kode QR Penanggung Jawab dengan kamera. Tidak perlu izin lokasi.</p>
                        <a class="btn btn-primary att-big-btn" href="<?= site_url('panel/absensi/pindai/' . (int) $sch['session_id']) ?>">Pindai QR Sekarang</a>
                    <?php else: ?>
                        <button type="button" class="btn btn-primary att-big-btn" data-action="checkin">Absen Sekarang</button>
                    <?php endif; ?>
                <?php elseif ($sessionOpen && $checkedIn && ! $checkedOut && $isWorkday): ?>
                    <?php if ($method === 'qr'): ?>
                        <a class="btn btn-outline att-big-btn" href="<?= site_url('panel/absensi/pindai/' . (int) $sch['session_id']) ?>">Pindai QR Keluar</a>
                    <?php else: ?>
                        <button type="button" class="btn btn-outline att-big-btn" data-action="checkout">Absen Keluar</button>
                    <?php endif; ?>
                <?php elseif (! $sessionOpen): ?>
                    <?php if ($method === 'geo'): ?>
                        <p style="margin: 0; font-size: .86rem; color: var(--text-muted);">Sesi geolokasi terbuka otomatis pukul <?= esc(substr((string) ($sch['open_at'] ?? ''), 11, 5)) ?> WIB.</p>
                    <?php else: ?>
                        <p style="margin: 0; font-size: .86rem; color: var(--text-muted);">Menunggu Penanggung Jawab membuka sesi.</p>
                    <?php endif; ?>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<section class="card att-card">
    <h3 style="margin: 0 0 1rem; font-size: 1rem;">Riwayat 7 Hari Terakhir</h3>
    <?php if (empty($histories)): ?>
        <p style="margin: 0; color: var(--text-muted);">Belum ada riwayat absensi.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr><th>Tanggal</th><th>Jadwal</th><th>Masuk</th><th>Keluar</th><th>Status</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($histories as $h): ?>
                        <tr>
                            <td><?= esc((string) $h['session_date']) ?></td>
                            <td><?= esc((string) $h['schedule_name']) ?></td>
                            <td><?= esc(! empty($h['checkin_at']) ? substr((string) $h['checkin_at'], 11, 5) : '-') ?></td>
                            <td><?= esc(! empty($h['checkout_at']) ? substr((string) $h['checkout_at'], 11, 5) : '-') ?></td>
                            <td>
                                <?php if (! empty($h['checkin_at'])): ?>
                                    <?php $st = (string) ($h['status'] ?? 'present'); ?>
                                    <span class="att-badge <?= $st === 'present' ? 'att-badge-ok' : ($st === 'early_checkout' ? 'att-badge-early' : 'att-badge-late') ?>"><?= esc((string) ($statusLabels[$st] ?? $st)) ?></span>
                                <?php else: ?>
                                    &mdash;
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<input type="hidden" id="csrf-token" value="<?= esc(csrf_hash(), 'attr') ?>">
<input type="hidden" id="csrf-name" value="<?= esc(csrf_token(), 'attr') ?>">

<script>
(function () {
    var csrfName = document.getElementById('csrf-name').value;
    var csrfTokenEl = document.getElementById('csrf-token');

    function getGeo(callback) {
        if (!navigator.geolocation) { callback(new Error('Perangkat tidak mendukung geolokasi.')); return; }
        navigator.geolocation.getCurrentPosition(function (pos) {
            callback(null, {
                lat: pos.coords.latitude,
                lng: pos.coords.longitude,
                accuracy: Math.round(pos.coords.accuracy || 0)
            });
        }, function (err) { callback(err); }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 });
    }

    function post(url, params, done) {
        var body = new URLSearchParams(params);
        body.set(csrfName, csrfTokenEl.value);
        fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
            body: body.toString(),
            credentials: 'same-origin'
        }).then(function (r) { return r.json().then(function (j) { return { status: r.status, data: j }; }); })
          .then(function (res) {
              if (res.data && res.data.csrf) { csrfTokenEl.value = res.data.csrf; }
              done(res.data, res.status);
          })
          .catch(function (e) { done({ ok: false, message: 'Gagal menghubungi server.' }, 0); });
    }

    document.querySelectorAll('[data-att-card]').forEach(function (card) {
        var sessionId = card.getAttribute('data-session');
        var method = card.getAttribute('data-method');
        var needsGeo = (method === 'geo' || method === 'both');
        var msg = card.querySelector('.att-msg');

        card.querySelectorAll('[data-action]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var action = btn.getAttribute('data-action');
                var url = action === 'checkout'
                    ? '<?= site_url('panel/absensi/keluar/') ?>' + sessionId
                    : '<?= site_url('panel/absensi/masuk/') ?>' + sessionId;

                btn.disabled = true;
                if (msg) { msg.textContent = 'Memproses...'; msg.style.color = ''; }

                function send(geo) {
                    var params = {};
                    if (geo) { params.lat = geo.lat; params.lng = geo.lng; params.accuracy = geo.accuracy; }
                    post(url, params, function (data) {
                        if (msg) {
                            msg.textContent = (data && data.message) ? data.message : 'Selesai.';
                            msg.style.color = (data && data.ok) ? '#15803d' : '#b91c1c';
                        }
                        if (data && data.ok) {
                            setTimeout(function () { window.location.reload(); }, 900);
                        } else {
                            btn.disabled = false;
                        }
                    });
                }

                if (needsGeo) {
                    getGeo(function (err, geo) {
                        if (err) {
                            if (msg) { msg.textContent = 'Lokasi tidak tersedia. Izinkan akses lokasi lalu coba lagi.'; msg.style.color = '#b91c1c'; }
                            btn.disabled = false;
                            return;
                        }
                        send(geo);
                    });
                } else {
                    // Metode QR saja: pengguna harus scan QR PJ; tombol ini hanya untuk buka laman scan.
                    window.location.href = '<?= site_url('panel/absensi') ?>';
                }
            });
        });
    });
})();
</script>


<script>
(function () {
    var el = document.getElementById('clock-now');
    var dateEl = document.getElementById('clock-date');
    var baseTs = <?= (int) ($serverTimestamp ?? time()) ?>;
    var basePerf = performance.now();
    var tz = '<?= esc((string) ($serverTimezone ?? 'Asia/Makassar'), 'js') ?>';
    function pad(n) { return String(n).padStart(2, '0'); }
    function tick() {
        var now = new Date((baseTs * 1000) + (performance.now() - basePerf));
        var parts = {};
        try {
            new Intl.DateTimeFormat('id-ID', { timeZone: tz, hour12: false, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', second: '2-digit' })
                .formatToParts(now).forEach(function (p) { parts[p.type] = p.value; });
        } catch (e) { parts = null; }
        if (parts && parts.hour) {
            if (el) { el.textContent = parts.hour + ':' + parts.minute + ':' + parts.second + ' WITA'; }
            if (dateEl) { dateEl.textContent = parts.day + '/' + parts.month + '/' + parts.year; }
        } else {
            if (el) { el.textContent = pad(now.getHours()) + ':' + pad(now.getMinutes()) + ':' + pad(now.getSeconds()) + ' WITA'; }
            if (dateEl) { dateEl.textContent = pad(now.getDate()) + '/' + pad(now.getMonth() + 1) + '/' + now.getFullYear(); }
        }
    }
    tick();
    setInterval(tick, 1000);
})();
</script>

<?= $this->endSection() ?>

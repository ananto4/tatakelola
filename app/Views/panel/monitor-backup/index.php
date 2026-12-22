<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<?php
// ---------------------------------------------------------- helper tampilan
/** Umur relatif ringkas dari detik sejak kejadian terakhir. */
$humanAge = static function (?int $secs): string {
    if ($secs === null) {
        return 'belum pernah';
    }
    if ($secs < 60) {
        return $secs . ' dtk lalu';
    }
    $mins = intdiv($secs, 60);
    if ($mins < 60) {
        return $mins . ' mnt lalu';
    }
    $hours = intdiv($mins, 60);
    if ($hours < 48) {
        return $hours . ' jam lalu';
    }

    return intdiv($hours, 24) . ' hari lalu';
};

/** Badge status satu job: nonaktif / belum lapor / status run terakhir (+STALE). */
$jobBadge = static function (array $job): array {
    if (! $job['is_active']) {
        return ['class' => '', 'label' => 'NONAKTIF'];
    }
    if ($job['last_run_at'] === null) {
        return ['class' => 'badge-warning', 'label' => $job['is_stale'] ? 'STALE — BELUM LAPOR' : 'MENUNGGU LAPOR PERTAMA'];
    }
    $map = [
        'ok'      => ['badge-success', 'OK'],
        'failed'  => ['badge-danger', 'GAGAL'],
        'error'   => ['badge-danger', 'ERROR'],
        'skipped' => ['badge-warning', 'SKIP'],
    ];
    [$cls, $lbl] = $map[(string) $job['last_status']] ?? ['', strtoupper((string) $job['last_status'])];
    if ($job['is_stale']) {
        $lbl .= ' · STALE';
    }

    return ['class' => $cls, 'label' => $lbl];
};

/** Badge status satu run (tabel riwayat). */
$runBadge = static function (string $status): array {
    $map = [
        'ok'      => ['badge-success', 'OK'],
        'failed'  => ['badge-danger', 'GAGAL'],
        'error'   => ['badge-danger', 'ERROR'],
        'skipped' => ['badge-warning', 'SKIP'],
    ];

    return $map[$status] ?? ['', strtoupper($status)];
};

$activeCount = count(array_filter($jobs, static fn (array $j): bool => $j['is_active']));
?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div style="display: flex; justify-content: space-between; align-items: center; gap: 1rem; flex-wrap: wrap;">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">Monitor Backup</h2>
            <p style="color: var(--text-muted); margin: 0.25rem 0 0; font-size: 0.9rem;">
                Hasil cron sinkronisasi data eksternal (mis. <code>sync-sipp.sh</code> di VPS) yang dikirim berkala
                lewat API Bearer-token. «Backup bisu» (cron mati / skrip gagal sebelum lapor) tertangkap watchdog
                yang menumpang cron pengingat — tanpa entri cron tambahan untuk pemantauan.
            </p>
        </div>
        <a class="btn btn-primary" href="<?= site_url('panel/monitor-backup/laporan') ?>">Laporan &amp; Cetak/PDF</a>
    </div>

    <div style="display: flex; gap: 0.5rem; flex-wrap: wrap; margin-top: 1rem;">
        <span class="badge">Job: <?= count($jobs) ?></span>
        <span class="badge badge-success">Aktif: <?= $activeCount ?></span>
        <?php if ((int) $staleCount > 0): ?>
            <span class="badge badge-warning">Stale: <?= (int) $staleCount ?></span>
        <?php endif; ?>
        <?php if ($tokenSet): ?>
            <span class="badge badge-success">Token API: terpasang</span>
        <?php else: ?>
            <span class="badge badge-danger">Token API: BELUM dikonfigurasi (.env <code>backup.api.token</code>)</span>
        <?php endif; ?>
        <span class="badge">Retensi run: <?= (int) $retentionDays ?> hari</span>
    </div>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0; font-size: 1.05rem;">Job Sinkronisasi</h2>
    <p style="color: var(--text-muted); margin: 0.3rem 0 0; font-size: 0.86rem;">
        Job terdaftar otomatis saat report pertama masuk (field <code>job</code>), atau pra-registrasi manual di
        bawah sebelum skrip dipasang — watchdog mulai memantau sejak registrasi meski belum ada report.
    </p>

    <?php if ($jobs === []): ?>
        <p style="color: var(--text-muted); margin-top: 0.9rem; font-size: 0.9rem;">
            Belum ada job. Report pertama dari server pelapor akan mendaftarkannya otomatis.
        </p>
    <?php else: ?>
        <?php foreach ($jobs as $job): $meta = $jobBadge($job); ?>
            <div style="border: 1px solid #dde3ea; border-radius: 8px; padding: 0.9rem 1rem; margin-top: 0.75rem; display: flex; gap: 1rem; flex-wrap: wrap; justify-content: space-between; align-items: flex-start;">
                <div style="flex: 1 1 320px; min-width: 0;">
                    <strong><?= esc((string) $job['label']) ?></strong>
                    <code style="font-size: 0.78rem; color: var(--text-muted);"><?= esc((string) $job['job_key']) ?></code>
                    <div style="margin-top: 0.35rem;">
                        <span class="badge <?= esc($meta['class']) ?>"><?= esc($meta['label']) ?></span>
                    </div>
                    <div style="color: var(--text-muted); font-size: 0.84rem; margin-top: 0.45rem; line-height: 1.5;">
                        Report terakhir: <?= $job['last_run_at'] !== null ? esc((string) $job['last_run_at']) . ' (' . esc($humanAge($job['seconds_since_last'])) . ')' : 'belum pernah' ?><br>
                        Target gagal terakhir: <?= $job['last_fail_count'] !== null ? (int) $job['last_fail_count'] . '/' . (int) $job['last_target_total'] : '—' ?>
                        &nbsp;·&nbsp; Ambang stale: <?= (int) $job['stale_hours'] ?> jam
                    </div>
                </div>

                <?php if ($canManage): ?>
                    <form method="post" action="<?= site_url('panel/monitor-backup/job/simpan') ?>" style="flex: 0 1 360px; display: flex; gap: 0.5rem; flex-wrap: wrap; align-items: end;">
                        <?= csrf_field() ?>
                        <input type="hidden" name="job_id" value="<?= (int) $job['id'] ?>">
                        <div style="flex: 1 1 150px;">
                            <label class="form-label" style="display:block; margin-bottom:.25rem;" for="lbl-<?= (int) $job['id'] ?>">Label</label>
                            <input class="form-control" id="lbl-<?= (int) $job['id'] ?>" type="text" name="label" value="<?= esc((string) $job['label']) ?>" maxlength="150" required>
                        </div>
                        <div style="flex: 0 1 90px;">
                            <label class="form-label" style="display:block; margin-bottom:.25rem;" for="stale-<?= (int) $job['id'] ?>">Stale (jam)</label>
                            <input class="form-control" id="stale-<?= (int) $job['id'] ?>" type="number" name="stale_hours" value="<?= (int) $job['stale_hours'] ?>" min="1" max="8760" required>
                        </div>
                        <label style="display:flex; gap:.35rem; align-items:center; font-size:.85rem; padding-bottom:.45rem;">
                            <input type="checkbox" name="is_active" value="1" <?= $job['is_active'] ? 'checked' : '' ?>>
                            Aktif
                        </label>
                        <button class="btn btn-outline btn-sm" type="submit">Simpan</button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <?php if ($canManage): ?>
        <form method="post" action="<?= site_url('panel/monitor-backup/job/simpan') ?>" style="border-top: 1px dashed #ccd4dd; margin-top: 1.1rem; padding-top: 0.9rem; display: flex; gap: 0.5rem; flex-wrap: wrap; align-items: end;">
            <?= csrf_field() ?>
            <div style="flex: 1 1 160px;">
                <label class="form-label" style="display:block; margin-bottom:.25rem;" for="new-key">Job key (baru)</label>
                <input class="form-control" id="new-key" type="text" name="job_key" placeholder="mis. sync-absensi" pattern="[a-zA-Z0-9][a-zA-Z0-9._-]{0,63}" maxlength="64" required>
            </div>
            <div style="flex: 1 1 150px;">
                <label class="form-label" style="display:block; margin-bottom:.25rem;" for="new-label">Label</label>
                <input class="form-control" id="new-label" type="text" name="label" placeholder="nama tampilan (opsional)" maxlength="150">
            </div>
            <div style="flex: 0 1 90px;">
                <label class="form-label" style="display:block; margin-bottom:.25rem;" for="new-stale">Stale (jam)</label>
                <input class="form-control" id="new-stale" type="number" name="stale_hours" value="26" min="1" max="8760" required>
            </div>
            <label style="display:flex; gap:.35rem; align-items:center; font-size:.85rem; padding-bottom:.45rem;">
                <input type="checkbox" name="is_active" value="1" checked>
                Aktif
            </label>
            <button class="btn btn-primary btn-sm" type="submit">+ Tambah Job</button>
        </form>
        <p style="color: var(--text-muted); font-size: 0.8rem; margin: 0.6rem 0 0;">
            <code>job_key</code> terkunci setelah job dibuat (kode master). Penghapusan job tidak disediakan —
            riwayat run diurus oleh prune retensi otomatis (<?= (int) $retentionDays ?> hari).
        </p>
    <?php endif; ?>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.75rem; font-size: 1.05rem;">Riwayat Run (50 Terbaru)</h2>
    <section class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Waktu Terima</th>
                    <th>Job</th>
                    <th>Status</th>
                    <th style="text-align:right;">Target Gagal</th>
                    <th style="text-align:right;">Exit</th>
                    <th>Host Sumber</th>
                    <th>Catatan</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php if ($history === []): ?>
                <tr><td colspan="8" style="text-align:center; padding:1.25rem; color:var(--text-muted);">Belum ada run — jalankan skrip pelapor atau tunggu jadwal cron berikutnya.</td></tr>
            <?php else: ?>
                <?php foreach ($history as $row): $b = $runBadge((string) $row['status']); ?>
                    <tr>
                        <td style="white-space:nowrap;"><?= esc((string) $row['created_at']) ?></td>
                        <td>
                            <?= esc((string) (($row['job_label'] ?? '') !== '' ? $row['job_label'] : ($row['job_key'] ?? ('#' . (int) $row['job_id'])))) ?>
                            <div style="font-size:.75rem; color:var(--text-muted);"><code><?= esc((string) ($row['job_key'] ?? '')) ?></code></div>
                        </td>
                        <td><span class="badge <?= esc($b[0]) ?>"><?= esc($b[1]) ?></span></td>
                        <td style="text-align:right;"><?= (int) $row['fail_count'] ?>/<?= (int) $row['target_total'] ?></td>
                        <td style="text-align:right;"><?= $row['exit_code'] !== null ? (int) $row['exit_code'] : '—' ?></td>
                        <td style="font-size:.82rem;"><?= esc((string) ($row['source_host'] ?? '—')) ?></td>
                        <td style="font-size:.82rem; max-width:260px;" title="<?= esc((string) ($row['note'] ?? '')) ?>"><?= esc(mb_substr((string) ($row['note'] ?? ''), 0, 60)) ?></td>
                        <td><a class="btn btn-outline btn-sm" href="<?= site_url('panel/monitor-backup/' . (int) $row['id']) ?>">Detail</a></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </section>
    <p style="color: var(--text-muted); font-size: 0.8rem; margin: 0.6rem 0 0;">
        Waktu terima = jam server aplikasi (zona <?= esc((string) date_default_timezone_get()) ?>). Retensi <?= (int) $retentionDays ?> hari — run lama di-prune otomatis saat report baru masuk.
    </p>
</section>

<section class="card">
    <h2 style="margin: 0; font-size: 1.05rem;">Petunjuk Integrasi Server Pelapor</h2>
    <details style="margin-top: 0.6rem;">
        <summary style="cursor: pointer; font-size: 0.9rem; color: var(--text-muted);">Buka/tutup petunjuk lengkap (4 langkah + contoh payload)</summary>
        <ol style="font-size: 0.88rem; line-height: 1.65; padding-left: 1.2rem;">
            <li>Salin skrip template <code>deploy/scripts/sync-sipp.sh</code> (atau snippet generik untuk cron lain) ke server pelapor; isi <code>APP_URL</code> dan <code>TOKEN</code> (nilai <code>backup.api.token</code> dari .env aplikasi — jangan pernah di-commit).</li>
            <li>Pasang cron di server pelapor, misal tiap hari 02:15:
                <pre style="background:#f4f6f8; padding:.5rem .75rem; border-radius:6px; overflow-x:auto;"><code>15 2 * * * /opt/scripts/sync-sipp.sh >> /var/log/sync-sipp.cron.log 2>&1</code></pre>
            </li>
            <li>Setiap eksekusi mengirim report (ok / failed / skipped / error) ke endpoint di bawah. Replay aman — kunci <code>run_key</code> UUID membuat report ulang tidak menduplikasi.</li>
            <li>Notifikasi masalah (GAGAL / ERROR / SKIP berurutan / tidak lapor &gt; ambang) menuju inbox + push FCM pemegang <code>backup.manage</code> dan admin. Watchdog menumpang cron <code>reminder:dispatch</code> yang sudah berjalan.</li>
        </ol>
        <p style="font-size: 0.85rem; margin-top: 0.5rem;">
            Endpoint laporan: <code><?= esc((string) $endpointUrl) ?></code> (POST, header <code>Authorization: Bearer &lt;token&gt;</code>)<br>
            Endpoint status (read-only): <code><?= esc((string) $statusUrl) ?></code> (GET)
        </p>
        <pre style="background:#f4f6f8; padding:.5rem .75rem; border-radius:6px; overflow-x:auto; font-size:.78rem;"><code>{
  "job": "sync-sipp",
  "run_key": "&lt;uuid-per-eksekusi&gt;",
  "status": "ok|failed|skipped|error",
  "source_host": "root@192.168.10.10",
  "started_at": "2026-12-22 02:15:00",
  "finished_at": "2026-12-22 02:18:31",
  "exit_code": 0,
  "note": "=== Selesai sync (gagal: 0) ===",
  "targets": [
    { "source": "/backup/", "dest": "/backup/", "status": "ok" },
    { "source": "/var/www/html/menpan", "dest": "/www/wwwroot/x/", "status": "fail", "exit_code": 12, "message": "rsync: connection unexpectedly closed" }
  ]
}</code></pre>
    </details>
</section>

<?= $this->endSection() ?>
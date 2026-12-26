<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.5rem; font-size: 1.15rem;">Status Konfigurasi FCM</h2>
    <p style="margin: 0 0 0.75rem; font-size: 0.86rem; color: var(--text-muted);">
        Push notification menggunakan Firebase Cloud Messaging (HTTP v1 / Web Push).
    </p>
    <div class="flex wrap gap-2" style="align-items: center;">
        <span>
            Konfigurasi Web (Browser):
            <?php if ($config['web_configured']): ?>
                <span class="badge badge-success">TERSEDIA</span>
            <?php else: ?>
                <span class="badge badge-danger">BELUM</span>
            <?php endif; ?>
        </span>
        <span>
            Kirim Push (Server):
            <?php if ($config['server_configured']): ?>
                <span class="badge badge-success">SIAP</span>
            <?php else: ?>
                <span class="badge badge-danger">TIDAK SIAP</span>
            <?php endif; ?>
        </span>
        <?php if ($config['project_id']): ?>
            <span>Project ID: <code><?= esc($config['project_id']) ?></code></span>
        <?php endif; ?>
    </div>
    <?php if (! $config['server_configured']): ?>
        <div class="alert alert-warning" style="margin-top: 0.75rem; margin-bottom: 0;">
            <strong>FCM belum dikonfigurasi untuk server.</strong> Push notification tidak akan terkirim.
            Isi <code>fcm.project_id</code>, <code>fcm.vapid_public_key</code>, dan <code>fcm.service_account_file</code> di <code>.env</code>.
        </div>
    <?php endif; ?>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.75rem; font-size: 1.05rem;">Statistik Push</h2>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Periode</th>
                    <th style="text-align: right;">Total</th>
                    <th style="text-align: right;">Terkirim</th>
                    <th style="text-align: right;">Gagal</th>
                    <th style="text-align: right;">Pending</th>
                    <th style="text-align: right;">Lainnya</th>
                    <th style="text-align: right;">Success Rate</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $periods = ['today' => 'Hari Ini', 'week' => '7 Hari', 'month' => '30 Hari'];
                foreach ($periods as $key => $label):
                    $s = $stats[$key];
                    $rate = $s['total'] > 0 ? round(($s['sent'] / $s['total']) * 100, 1) : 0;
                ?>
                    <tr>
                        <td><strong><?= $label ?></strong></td>
                        <td style="text-align: right;"><?= (int) $s['total'] ?></td>
                        <td style="text-align: right; color: var(--success, #067647);"><?= (int) $s['sent'] ?></td>
                        <td style="text-align: right; color: var(--danger, #b42318);"><?= (int) $s['failed'] ?></td>
                        <td style="text-align: right;"><?= (int) $s['pending'] ?></td>
                        <td style="text-align: right;"><?= (int) $s['other'] ?></td>
                        <td style="text-align: right;">
                            <span class="badge <?= $rate >= 90 ? 'badge-success' : ($rate >= 50 ? 'badge-warning' : 'badge-danger') ?>">
                                <?= $rate ?>%
                            </span>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.75rem; font-size: 1.05rem;">Perangkat Terdaftar</h2>
    <div class="flex wrap gap-2">
        <span class="badge badge-primary">Total Perangkat: <strong><?= (int) $devices['total'] ?></strong></span>
        <span class="badge badge-primary">User dengan Perangkat: <strong><?= (int) $devices['users'] ?></strong></span>
    </div>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.5rem; font-size: 1.05rem;">Antrean Push Perlu Retry</h2>
    <p style="margin: 0 0 0.75rem; font-size: 0.86rem; color: var(--text-muted);">
        Notifikasi dengan status push <code>pending</code> atau <code>failed</code> yang belum mencapai batas percobaan.
        Total: <strong><?= (int) $retryCount ?></strong> notifikasi.
    </p>

    <?php if ($retryCount > 0): ?>
        <form method="post" action="<?= site_url('panel/system/fcm-monitor/retry') ?>" style="margin-bottom: 0.75rem;">
            <?= csrf_field() ?>
            <input type="hidden" name="limit" value="100">
            <button class="btn btn-primary" type="submit" onclick="return confirm('Jalankan retry untuk maksimal 100 notifikasi?');">
                Jalankan Retry Push
            </button>
        </form>
    <?php endif; ?>

    <?php if (($retryQueue ?? []) === []): ?>
        <p style="font-size: 0.9rem; color: var(--text-muted);">Tidak ada push yang perlu retry.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Tipe</th>
                        <th>Judul</th>
                        <th>Status</th>
                        <th>Percobaan</th>
                        <th>Dibuat</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($retryQueue as $item): ?>
                        <tr>
                            <td><?= (int) $item['id'] ?></td>
                            <td><code><?= esc((string) $item['type']) ?></code></td>
                            <td style="max-width: 250px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;"><?= esc((string) $item['title']) ?></td>
                            <td>
                                <?php if ($item['push_status'] === 'pending'): ?>
                                    <span class="badge badge-warning">pending</span>
                                <?php else: ?>
                                    <span class="badge badge-danger">failed</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align: center;"><?= (int) $item['push_attempts'] ?> / <?= \App\Libraries\Notifier::PUSH_MAX_ATTEMPTS ?></td>
                            <td style="white-space: nowrap; font-size: 0.85rem;"><?= esc((string) $item['created_at']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.5rem; font-size: 1.05rem;">Daftar Pesan FCM</h2>
    <p style="margin: 0 0 0.75rem; font-size: 0.86rem; color: var(--text-muted);">
        Riwayat notifikasi FCM: judul/pesan, penerima, status push, tanggal kirim, jumlah percobaan, dan pesan galat.
        Total data: <strong><?= (int) $messageTotal ?></strong>
        &mdash; Halaman <strong><?= (int) $page ?></strong> dari <strong><?= (int) $totalPages ?></strong>
    </p>

    <form method="get" action="<?= site_url('panel/system/fcm-monitor') ?>" class="flex wrap gap-2" style="align-items: end; margin-bottom: 0.9rem;">
        <div style="flex: 1 1 240px;">
            <label class="form-label" for="q" style="display: block; margin-bottom: 0.3rem;">Cari judul / pesan / tipe / username</label>
            <input class="form-control" id="q" name="q" type="text" value="<?= esc($filters['q'] ?? '', 'attr') ?>" placeholder="Ketik kata kunci...">
        </div>
        <div style="flex: 0 1 200px;">
            <label class="form-label" for="status" style="display: block; margin-bottom: 0.3rem;">Status Push</label>
            <select class="form-control" id="status" name="status">
                <option value="">Semua Status</option>
                <?php foreach (($statusOptions ?? []) as $st): ?>
                    <option value="<?= esc($st, 'attr') ?>" <?= ($filters['status'] ?? '') === $st ? 'selected' : '' ?>>
                        <?= esc($st) ?> (<?= (int) ($statusCounts[$st] ?? 0) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="flex gap-1">
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-outline" href="<?= site_url('panel/system/fcm-monitor') ?>">Reset</a>
        </div>
    </form>

    <?php if (($messages ?? []) === []): ?>
        <p style="font-size: 0.9rem; color: var(--text-muted);">Belum ada pesan FCM sesuai filter.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Waktu Dibuat</th>
                        <th>Penerima</th>
                        <th>Tipe</th>
                        <th>Judul &amp; Pesan</th>
                        <th>Status</th>
                        <th>Tanggal Kirim</th>
                        <th style="text-align: center;">Percobaan</th>
                        <th>Galat</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($messages as $m): ?>
                    <?php
                    $st = (string) ($m['push_status'] ?? '');
                    $badgeClass = match ($st) {
                        'sent'            => 'badge-success',
                        'pending'         => 'badge-warning',
                        'failed',
                        'invalid_token'   => 'badge-danger',
                        'not_configured'  => 'badge-warning',
                        'no_token',
                        'legacy'          => '',
                        default           => '',
                    };
                    ?>
                    <tr>
                        <td style="white-space: nowrap; font-size: 0.85rem;"><?= esc((string) ($m['created_at'] ?? '-')) ?></td>
                        <td>
                            <div style="font-weight: 600;"><code><?= esc((string) ($m['username'] ?? ('user #' . (int) ($m['user_id'] ?? 0)))) ?></code></div>
                            <?php if (! empty($m['email'])): ?>
                                <div style="font-size: 0.78rem; color: var(--text-muted);"><?= esc((string) $m['email']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td><code><?= esc((string) ($m['type'] ?? '-')) ?></code></td>
                        <td style="max-width: 320px;">
                            <div style="font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="<?= esc((string) ($m['title'] ?? ''), 'attr') ?>">
                                <?= esc((string) ($m['title'] ?? '-')) ?>
                            </div>
                            <?php if (! empty($m['body'])): ?>
                                <div style="font-size: 0.8rem; color: var(--text-muted); overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="<?= esc((string) $m['body'], 'attr') ?>">
                                    <?= esc((string) $m['body']) ?>
                                </div>
                            <?php endif; ?>
                            <?php if (! empty($m['url'])): ?>
                                <div style="font-size: 0.75rem; color: var(--text-muted);">Tautan: <code><?= esc((string) $m['url']) ?></code></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge <?= $badgeClass ?>"><?= esc($st !== '' ? $st : '-') ?></span>
                        </td>
                        <td style="white-space: nowrap; font-size: 0.85rem;"><?= esc((string) ($m['push_sent_at'] ?: '-')) ?></td>
                        <td style="text-align: center;"><?= (int) ($m['push_attempts'] ?? 0) ?> / <?= \App\Libraries\Notifier::PUSH_MAX_ATTEMPTS ?></td>
                        <td style="max-width: 220px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 0.8rem;" title="<?= esc((string) ($m['push_last_error'] ?? ''), 'attr') ?>">
                            <?= esc((string) ($m['push_last_error'] ?: '-')) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <div class="flex gap-1" style="margin-top: 0.75rem; align-items: center; flex-wrap: wrap;">
                <?php
                $qsBase = '&q=' . rawurlencode((string) ($filters['q'] ?? '')) . '&status=' . rawurlencode((string) ($filters['status'] ?? ''));
                $prev = max(1, (int) $page - 1);
                $next = min((int) $totalPages, (int) $page + 1);
                ?>
                <?php if ((int) $page > 1): ?>
                    <a class="btn btn-outline btn-sm" href="<?= site_url('panel/system/fcm-monitor') ?>?page=<?= $prev . $qsBase ?>">&laquo; Sebelumnya</a>
                <?php endif; ?>
                <span style="font-size: 0.85rem; color: var(--text-muted);">Halaman <?= (int) $page ?> / <?= (int) $totalPages ?></span>
                <?php if ((int) $page < (int) $totalPages): ?>
                    <a class="btn btn-outline btn-sm" href="<?= site_url('panel/system/fcm-monitor') ?>?page=<?= $next . $qsBase ?>">Selanjutnya &raquo;</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</section>

<?= $this->endSection() ?>

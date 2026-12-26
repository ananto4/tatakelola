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
                            <td style="text-align: center;"><?= (int) $item['push_attempts'] ?> / <?= Notifier::PUSH_MAX_ATTEMPTS ?></td>
                            <td style="white-space: nowrap; font-size: 0.85rem;"><?= esc((string) $item['created_at']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?= $this->endSection() ?>

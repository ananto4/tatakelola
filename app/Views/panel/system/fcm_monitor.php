<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php
$flashSuccess = session()->getFlashdata('success');
$flashError   = session()->getFlashdata('error');

$config          = is_array($config ?? null) ? $config : [];
$webConfigured   = ! empty($config['web_configured']);
$serverConfigured = ! empty($config['server_configured']);
$projectId       = trim((string) ($config['project_id'] ?? ''));

$stats          = is_array($stats ?? null) ? $stats : [];
$devices        = is_array($devices ?? null) ? $devices : [];
$deviceTotal    = (int) ($devices['total'] ?? 0);
$deviceUsers    = (int) ($devices['users'] ?? 0);

$retryQueue     = is_array($retryQueue ?? null) ? $retryQueue : [];
$retryCount     = (int) ($retryCount ?? count($retryQueue));
$maxAttempts    = defined('\App\Libraries\Notifier::PUSH_MAX_ATTEMPTS') ? (int) \App\Libraries\Notifier::PUSH_MAX_ATTEMPTS : 3;

$messages       = is_array($messages ?? null) ? $messages : [];
$messageTotal   = (int) ($messageTotal ?? count($messages));
$page           = max(1, (int) ($page ?? 1));
$totalPages     = max(1, (int) ($totalPages ?? 1));
$filters        = is_array($filters ?? null) ? $filters : [];
$filterQ        = (string) ($filters['q'] ?? '');
$filterStatus   = (string) ($filters['status'] ?? '');
$statusOptions  = is_array($statusOptions ?? null) ? $statusOptions : [];
$statusCounts   = is_array($statusCounts ?? null) ? $statusCounts : [];

$sanitizeUrl = static function (?string $url): ?string {
    $url = trim((string) $url);
    if ($url === '') {
        return null;
    }
    if (str_starts_with($url, '/')) {
        return $url;
    }
    $parts = parse_url($url);
    $scheme = strtolower((string) ($parts['scheme'] ?? ''));
    if (in_array($scheme, ['http', 'https'], true)) {
        return $url;
    }
    return null;
};

$badgeForPushStatus = static function (string $status): string {
    return match ($status) {
        'sent'           => 'badge-success',
        'pending',
        'queued',
        'not_configured' => 'badge-warning',
        'failed',
        'invalid_token'  => 'badge-danger',
        default          => '',
    };
};
?>

<?php if ($flashSuccess !== null && $flashSuccess !== ''): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) $flashSuccess) ?></div>
<?php endif; ?>
<?php if ($flashError !== null && $flashError !== ''): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) $flashError) ?></div>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.5rem; font-size: 1.15rem;">Status Konfigurasi FCM</h2>
    <p style="margin: 0 0 0.75rem; font-size: 0.86rem; color: var(--text-muted);">
        Push notification menggunakan Firebase Cloud Messaging (HTTP v1 / Web Push).
    </p>
    <div class="flex wrap gap-2" style="align-items: center;">
        <span>
            Konfigurasi Web (Browser):
            <?php if ($webConfigured): ?>
                <span class="badge badge-success">TERSEDIA</span>
            <?php else: ?>
                <span class="badge badge-danger">BELUM</span>
            <?php endif; ?>
        </span>
        <span>
            Kirim Push (Server):
            <?php if ($serverConfigured): ?>
                <span class="badge badge-success">SIAP</span>
            <?php else: ?>
                <span class="badge badge-danger">TIDAK SIAP</span>
            <?php endif; ?>
        </span>
        <?php if ($projectId !== ''): ?>
            <span>Project ID: <code><?= esc($projectId) ?></code></span>
        <?php endif; ?>
    </div>
    <?php if (! $serverConfigured): ?>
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
                $periods = [
                    'today' => 'Hari Ini',
                    'week'  => '7 Hari',
                    'month' => '30 Hari',
                ];
                foreach ($periods as $key => $label):
                    $s       = is_array($stats[$key] ?? null) ? $stats[$key] : [];
                    $total   = (int) ($s['total'] ?? 0);
                    $sent    = (int) ($s['sent'] ?? 0);
                    $failed  = (int) ($s['failed'] ?? 0);
                    $pending = (int) ($s['pending'] ?? 0);
                    $other   = (int) ($s['other'] ?? 0);
                    $rate    = $total > 0 ? round(($sent / $total) * 100, 1) : 0.0;
                    $rateBadge = $rate >= 90 ? 'badge-success' : ($rate >= 50 ? 'badge-warning' : 'badge-danger');
                ?>
                    <tr>
                        <td><strong><?= esc($label) ?></strong></td>
                        <td style="text-align: right;"><?= $total ?></td>
                        <td style="text-align: right; color: var(--success, #067647);"><?= $sent ?></td>
                        <td style="text-align: right; color: var(--danger, #b42318);"><?= $failed ?></td>
                        <td style="text-align: right;"><?= $pending ?></td>
                        <td style="text-align: right;"><?= $other ?></td>
                        <td style="text-align: right;">
                            <span class="badge <?= $rateBadge ?>">
                                <?= esc(number_format($rate, 1)) ?>%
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
        <span class="badge badge-primary">Total Perangkat: <strong><?= $deviceTotal ?></strong></span>
        <span class="badge badge-primary">User dengan Perangkat: <strong><?= $deviceUsers ?></strong></span>
    </div>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.5rem; font-size: 1.05rem;">Antrean Push Perlu Retry</h2>
    <p style="margin: 0 0 0.75rem; font-size: 0.86rem; color: var(--text-muted);">
        Notifikasi dengan status push <code>pending</code> atau <code>failed</code> yang belum mencapai batas percobaan.
        Total: <strong><?= $retryCount ?></strong> notifikasi.
    </p>

    <?php if ($retryCount > 0): ?>
        <form id="fcm-retry-form" method="post" action="<?= site_url('panel/system/fcm-monitor/retry') ?>" style="margin-bottom: 0.75rem;">
            <?= csrf_field() ?>
            <input type="hidden" name="limit" value="100">
            <button id="fcm-retry-btn" class="btn btn-primary" type="submit">
                Jalankan Retry Push
            </button>
        </form>
    <?php endif; ?>

    <?php if ($retryQueue === []): ?>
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
                        <th style="text-align: center;">Percobaan</th>
                        <th>Dibuat</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($retryQueue as $item): ?>
                        <?php
                        $itemStatus   = (string) ($item['push_status'] ?? '');
                        $itemAttempts = (int) ($item['push_attempts'] ?? 0);
                        $itemBadge    = $badgeForPushStatus($itemStatus);
                        ?>
                        <tr>
                            <td><?= (int) ($item['id'] ?? 0) ?></td>
                            <td><code><?= esc((string) ($item['type'] ?? '-')) ?></code></td>
                            <td style="max-width: 280px; word-break: break-word;">
                                <?= esc((string) ($item['title'] ?? '-')) ?>
                            </td>
                            <td>
                                <span class="badge <?= $itemBadge ?>"><?= esc($itemStatus !== '' ? $itemStatus : '-') ?></span>
                            </td>
                            <td style="text-align: center;"><?= $itemAttempts ?> / <?= $maxAttempts ?></td>
                            <td style="white-space: nowrap; font-size: 0.85rem;"><?= esc((string) ($item['created_at'] ?? '-')) ?></td>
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
        Total data: <strong><?= $messageTotal ?></strong>
        &mdash; Halaman <strong><?= $page ?></strong> dari <strong><?= $totalPages ?></strong>
    </p>

    <form method="get" action="<?= site_url('panel/system/fcm-monitor') ?>" class="flex wrap gap-2" style="align-items: end; margin-bottom: 0.9rem;">
        <div style="flex: 1 1 240px;">
            <label class="form-label" for="q" style="display: block; margin-bottom: 0.3rem;">Cari judul / pesan / tipe / username</label>
            <input class="form-control" id="q" name="q" type="text" value="<?= esc($filterQ, 'attr') ?>" placeholder="Ketik kata kunci...">
        </div>
        <div style="flex: 0 1 220px;">
            <label class="form-label" for="status" style="display: block; margin-bottom: 0.3rem;">Status Push</label>
            <select class="form-control" id="status" name="status">
                <option value="">Semua Status</option>
                <?php foreach ($statusOptions as $st): ?>
                    <?php $stStr = (string) $st; ?>
                    <option value="<?= esc($stStr, 'attr') ?>" <?= $filterStatus === $stStr ? 'selected' : '' ?>>
                        <?= esc($stStr) ?> (<?= (int) ($statusCounts[$stStr] ?? 0) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="flex gap-1">
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-outline" href="<?= site_url('panel/system/fcm-monitor') ?>">Reset</a>
        </div>
    </form>

    <?php if ($messages === []): ?>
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
                    $st         = (string) ($m['push_status'] ?? '');
                    $badgeClass = $badgeForPushStatus($st);
                    $title      = (string) ($m['title'] ?? '-');
                    $body       = (string) ($m['body'] ?? '');
                    $rawUrl     = (string) ($m['url'] ?? '');
                    $safeUrl    = $sanitizeUrl($rawUrl);
                    $sentAt     = trim((string) ($m['push_sent_at'] ?? ''));
                    $attempts   = (int) ($m['push_attempts'] ?? 0);
                    $lastError  = trim((string) ($m['push_last_error'] ?? ''));
                    $username   = (string) ($m['username'] ?? ('user #' . (int) ($m['user_id'] ?? 0)));
                    $email      = (string) ($m['email'] ?? '');
                    ?>
                    <tr>
                        <td style="white-space: nowrap; font-size: 0.85rem;"><?= esc((string) ($m['created_at'] ?? '-')) ?></td>
                        <td>
                            <div style="font-weight: 600;"><code><?= esc($username) ?></code></div>
                            <?php if ($email !== ''): ?>
                                <div style="font-size: 0.78rem; color: var(--text-muted);"><?= esc($email) ?></div>
                            <?php endif; ?>
                        </td>
                        <td><code><?= esc((string) ($m['type'] ?? '-')) ?></code></td>
                        <td style="max-width: 340px; word-break: break-word;">
                            <div style="font-weight: 600;"><?= esc($title) ?></div>
                            <?php if ($body !== ''): ?>
                                <div style="font-size: 0.8rem; color: var(--text-muted); margin-top: 0.15rem;"><?= esc($body) ?></div>
                            <?php endif; ?>
                            <?php if ($rawUrl !== ''): ?>
                                <div style="font-size: 0.75rem; color: var(--text-muted); margin-top: 0.2rem;">
                                    Tautan:
                                    <?php if ($safeUrl !== null): ?>
                                        <a href="<?= esc($safeUrl, 'attr') ?>" target="_blank" rel="noopener noreferrer">
                                            <code><?= esc($safeUrl) ?></code>
                                        </a>
                                    <?php else: ?>
                                        <code title="URL diblokir karena skema tidak aman"><?= esc($rawUrl) ?></code>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge <?= $badgeClass ?>"><?= esc($st !== '' ? $st : '-') ?></span>
                        </td>
                        <td style="white-space: nowrap; font-size: 0.85rem;"><?= esc($sentAt !== '' ? $sentAt : '-') ?></td>
                        <td style="text-align: center;"><?= $attempts ?> / <?= $maxAttempts ?></td>
                        <td style="max-width: 260px; font-size: 0.8rem;">
                            <?php if ($lastError === ''): ?>
                                -
                            <?php else: ?>
                                <details>
                                    <summary style="cursor: pointer; color: var(--danger, #b42318); word-break: break-word;">
                                        <?= esc(mb_strimwidth($lastError, 0, 80, '...')) ?>
                                    </summary>
                                    <pre style="white-space: pre-wrap; word-break: break-word; margin: 0.35rem 0 0; font-size: 0.75rem;"><?= esc($lastError) ?></pre>
                                </details>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <?php
            $baseQuery = array_filter([
                'q'      => $filterQ !== '' ? $filterQ : null,
                'status' => $filterStatus !== '' ? $filterStatus : null,
            ], static fn($v) => $v !== null);

            $buildPageUrl = static function (int $targetPage) use ($baseQuery): string {
                $params = array_merge($baseQuery, ['page' => $targetPage]);
                $baseUrl = site_url('panel/system/fcm-monitor');
                $sep = str_contains($baseUrl, '?') ? '&' : '?';
                return $baseUrl . $sep . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
            };

            $prev = max(1, $page - 1);
            $next = min($totalPages, $page + 1);
            ?>
            <div class="flex gap-1" style="margin-top: 0.75rem; align-items: center; flex-wrap: wrap;">
                <?php if ($page > 1): ?>
                    <a class="btn btn-outline btn-sm" href="<?= esc($buildPageUrl($prev), 'attr') ?>">&laquo; Sebelumnya</a>
                <?php endif; ?>
                <span style="font-size: 0.85rem; color: var(--text-muted);">Halaman <?= $page ?> / <?= $totalPages ?></span>
                <?php if ($page < $totalPages): ?>
                    <a class="btn btn-outline btn-sm" href="<?= esc($buildPageUrl($next), 'attr') ?>">Selanjutnya &raquo;</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</section>

<script>
(function () {
    const retryForm = document.getElementById('fcm-retry-form');
    const retryBtn  = document.getElementById('fcm-retry-btn');
    if (!retryForm || !retryBtn) return;

    retryForm.addEventListener('submit', function (event) {
        if (retryForm.dataset.submitting === '1') {
            event.preventDefault();
            return;
        }
        const ok = window.confirm('Jalankan retry untuk maksimal 100 notifikasi?');
        if (!ok) {
            event.preventDefault();
            return;
        }
        retryForm.dataset.submitting = '1';
        retryBtn.disabled = true;
        retryBtn.textContent = 'Memproses Retry...';
    });
})();
</script>

<?= $this->endSection() ?>
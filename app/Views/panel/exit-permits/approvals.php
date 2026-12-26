<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<?php
$typeLabels = ['sementara' => 'Keluar Sementara', 'pulang_awal' => 'Pulang Lebih Awal'];
$catLabels  = ['pribadi' => 'Pribadi', 'dinas_lokal' => 'Dinas Lokal', 'lainnya' => 'Lainnya'];
$statusLabels = [
    'approved'  => 'Disetujui',
    'rejected'  => 'Ditolak',
    'cancelled' => 'Dibatalkan',
];
$statusBadges = [
    'approved'  => 'badge-success',
    'rejected'  => 'badge-danger',
    'cancelled' => 'badge-secondary',
];
$today      = date('Y-m-d');
$tab        = $tab ?? 'pending';
$history    = $history ?? [];
$historyTotal = (int) ($historyTotal ?? 0);
$page       = (int) ($page ?? 1);
$historyPages = (int) ($historyPages ?? 1);
$perPage    = (int) ($perPage ?? 10);
$baseUrl    = site_url('panel/izin-keluar/persetujuan');
?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">Persetujuan Izin Keluar Kantor</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                <?= (int) ($pendingCount ?? 0) ?> izin menunggu keputusan Anda &bull; urut jadwal keluar terdekat di atas.
                Klik <strong>Periksa &amp; Putuskan</strong> untuk membuka detail izin.
            </p>
        </div>
        <div class="flex gap-1">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/izin-keluar') ?>">Izin Keluar Saya</a>
        </div>
    </div>

    <div class="flex gap-1 wrap" style="margin-top: 0.9rem;">
        <a class="btn btn-sm <?= $tab === 'pending' ? 'btn-primary' : 'btn-outline' ?>"
           href="<?= $baseUrl ?>?tab=pending">
            Menunggu Keputusan (<?= (int) ($pendingCount ?? 0) ?>)
        </a>
        <a class="btn btn-sm <?= $tab === 'riwayat' ? 'btn-primary' : 'btn-outline' ?>"
           href="<?= $baseUrl ?>?tab=riwayat">
            Riwayat Persetujuan (<?= $historyTotal ?>)
        </a>
    </div>
</section>

<?php if ($tab === 'pending'): ?>

<section class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Pegawai</th>
                <th>Tanggal &amp; Jam</th>
                <th>Jenis / Keperluan</th>
                <th>Tujuan</th>
                <th style="text-align: right;">Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php if (($permits ?? []) === []): ?>
                <tr>
                    <td colspan="5" style="text-align: center; padding: 1.75rem; color: var(--text-muted);">
                        Tidak ada izin keluar yang menunggu keputusan Anda.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($permits as $r): ?>
                    <?php $isToday = (($r['exit_date'] ?? '') === $today); ?>
                    <tr>
                        <td>
                            <?= esc((string) ($r['snapshot_employee_name'] ?? '-')) ?>
                            <?php if (! empty($r['snapshot_employee_nip'])): ?>
                                <div style="font-size: 0.8rem; color: var(--text-muted);">NIP. <?= esc((string) $r['snapshot_employee_nip']) ?></div>
                            <?php endif; ?>
                            <?php if (! empty($r['snapshot_position_name'])): ?>
                                <div style="font-size: 0.8rem; color: var(--text-muted);"><?= esc((string) $r['snapshot_position_name']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div>
                                <?= esc((string) $r['exit_date']) ?>
                                <?php if ($isToday): ?> <span class="badge badge-warning">Hari ini</span><?php endif; ?>
                            </div>
                            <div style="font-size: 0.8rem; color: var(--text-muted);">
                                <?= esc(substr((string) $r['exit_time'], 0, 5)) ?>
                                <?php if (($r['type'] ?? '') === 'sementara'): ?> s/d <?= esc(substr((string) ($r['expected_return_time'] ?? ''), 0, 5)) ?><?php else: ?> (pulang)<?php endif; ?>
                            </div>
                        </td>
                        <td>
                            <?= esc($typeLabels[$r['type'] ?? ''] ?? (string) ($r['type'] ?? '-')) ?>
                            <div style="font-size: 0.8rem; color: var(--text-muted);"><?= esc($catLabels[$r['category'] ?? ''] ?? (string) ($r['category'] ?? '-')) ?></div>
                        </td>
                        <td>
                            <?= esc((string) ($r['destination'] ?: '-')) ?>
                            <div style="font-size: 0.8rem; color: var(--text-muted); max-width: 320px;"><?= esc(mb_strimwidth((string) ($r['reason'] ?? ''), 0, 90, '…')) ?></div>
                        </td>
                        <td style="text-align: right; white-space: nowrap;">
                            <span class="badge badge-primary">Menunggu Atasan</span>
                            <a class="btn btn-primary btn-sm" href="<?= site_url('panel/izin-keluar/' . (int) $r['id'] . '?from=approvals') ?>">Periksa &amp; Putuskan</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<?php else: ?>

<section class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Pegawai</th>
                <th>Tanggal &amp; Jam Keluar</th>
                <th>Jenis / Keperluan</th>
                <th>Tujuan</th>
                <th>Keputusan</th>
                <th>Diputus</th>
                <th style="text-align: right;">Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($history === []): ?>
                <tr>
                    <td colspan="7" style="text-align: center; padding: 1.75rem; color: var(--text-muted);">
                        Belum ada riwayat persetujuan izin keluar.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($history as $r): ?>
                    <?php
                    $st = (string) ($r['status'] ?? '');
                    ?>
                    <tr>
                        <td>
                            <?= esc((string) ($r['snapshot_employee_name'] ?? '-')) ?>
                            <?php if (! empty($r['snapshot_employee_nip'])): ?>
                                <div style="font-size: 0.8rem; color: var(--text-muted);">NIP. <?= esc((string) $r['snapshot_employee_nip']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div><?= esc((string) ($r['exit_date'] ?? '-')) ?></div>
                            <div style="font-size: 0.8rem; color: var(--text-muted);">
                                <?= esc(substr((string) ($r['exit_time'] ?? ''), 0, 5)) ?>
                                <?php if (($r['type'] ?? '') === 'sementara'): ?> s/d <?= esc(substr((string) ($r['expected_return_time'] ?? ''), 0, 5)) ?><?php else: ?> (pulang)<?php endif; ?>
                            </div>
                        </td>
                        <td>
                            <?= esc($typeLabels[$r['type'] ?? ''] ?? (string) ($r['type'] ?? '-')) ?>
                            <div style="font-size: 0.8rem; color: var(--text-muted);"><?= esc($catLabels[$r['category'] ?? ''] ?? (string) ($r['category'] ?? '-')) ?></div>
                        </td>
                        <td>
                            <?= esc((string) (($r['destination'] ?? '') ?: '-')) ?>
                            <div style="font-size: 0.8rem; color: var(--text-muted); max-width: 280px;"><?= esc(mb_strimwidth((string) ($r['reason'] ?? ''), 0, 90, '…')) ?></div>
                        </td>
                        <td>
                            <span class="badge <?= $statusBadges[$st] ?? 'badge-secondary' ?>">
                                <?= esc($statusLabels[$st] ?? $st) ?>
                            </span>
                            <?php if (! empty($r['decision_note'])): ?>
                                <div style="font-size: 0.8rem; color: var(--text-muted); max-width: 240px;">
                                    <?= esc(mb_strimwidth((string) $r['decision_note'], 0, 90, '…')) ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td style="white-space: nowrap;">
                            <?= esc((string) ($r['decided_at'] ?? '-')) ?>
                        </td>
                        <td style="text-align: right; white-space: nowrap;">
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/izin-keluar/' . (int) $r['id']) ?>">Lihat Detail</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<?php if ($historyTotal > 0): ?>
<section class="card" style="margin-top: 1rem;">
    <div class="flex-between wrap gap-2">
        <div style="font-size: 0.86rem; color: var(--text-muted);">
            Menampilkan
            <?= (($page - 1) * $perPage) + 1 ?>–<?= min($page * $perPage, $historyTotal) ?>
            dari <?= $historyTotal ?> riwayat &bull; <?= $perPage ?> per halaman
        </div>
        <div class="flex gap-1 wrap">
            <?php
            $link = static function (int $p, string $label, bool $disabled = false, bool $active = false) use ($baseUrl): string {
                if ($disabled) {
                    return '<span class="btn btn-outline btn-sm" style="opacity: 0.45; pointer-events: none;">' . $label . '</span>';
                }
                $cls = $active ? 'btn-primary' : 'btn-outline';
                return '<a class="btn ' . $cls . ' btn-sm" href="' . esc($baseUrl . '?tab=riwayat&page=' . $p) . '">' . $label . '</a>';
            };
            echo $link($page - 1, '&lsaquo; Sebelumnya', $page <= 1);
            echo $link(1, 'Awal', $page <= 1);

            $start = max(1, $page - 2);
            $end   = min($historyPages, $page + 2);
            for ($p = $start; $p <= $end; $p++) {
                echo $link($p, (string) $p, false, $p === $page);
            }

            echo $link($historyPages, 'Akhir', $page >= $historyPages);
            echo $link($page + 1, 'Berikutnya &rsaquo;', $page >= $historyPages);
            ?>
        </div>
    </div>
</section>
<?php endif; ?>

<?php endif; ?>

<?= $this->endSection() ?>

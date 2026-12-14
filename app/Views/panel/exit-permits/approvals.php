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
$today      = date('Y-m-d');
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
</section>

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

<?= $this->endSection() ?>

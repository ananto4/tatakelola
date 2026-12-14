<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<?php
$statusMap = [
    'draft'              => ['badge-warning', 'Draft'],
    'pending_supervisor' => ['badge-primary', 'Menunggu Atasan'],
    'approved'           => ['badge-success', 'Disetujui'],
    'rejected'           => ['badge-danger', 'Ditolak'],
    'cancelled'          => ['badge-danger', 'Dibatalkan'],
];
$typeLabels = ['sementara' => 'Keluar Sementara', 'pulang_awal' => 'Pulang Lebih Awal'];
$catLabels  = ['pribadi' => 'Pribadi', 'dinas_lokal' => 'Dinas Lokal', 'lainnya' => 'Lainnya'];
?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">Riwayat Izin Keluar Kantor</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Izin keluar sementara di hari kerja, tanpa memotong saldo cuti.
                <?php if (! empty($canReport)): ?> &bull; <a href="<?= site_url('panel/izin-keluar/rekap.csv?month=' . esc((string) ($monthFilter ?: date('Y-m')), 'attr')) ?>">Unduh Rekap Bulan Ini (CSV)</a><?php endif; ?>
            </p>
        </div>
        <div class="flex gap-1">
            <?php if (! empty($canReport)): ?>
                <a class="btn btn-outline btn-sm" href="<?= site_url('panel/izin-keluar/pantau') ?>">Pantau Hari Ini</a>
            <?php endif; ?>
            <a class="btn btn-primary btn-sm" href="<?= site_url('panel/izin-keluar/tambah') ?>">+ Ajukan Izin Keluar</a>
        </div>
    </div>

    <form method="get" action="<?= site_url('panel/izin-keluar') ?>" class="flex wrap gap-2" style="margin-top: 1rem; align-items: end;">
        <div style="flex: 0 1 220px;">
            <label class="form-label" for="status" style="display: block; margin-bottom: 0.3rem;">Filter Status</label>
            <select class="form-control" id="status" name="status">
                <option value="">Semua Status</option>
                <?php foreach ($statusMap as $k => [$cls, $label]): ?>
                    <option value="<?= esc($k, 'attr') ?>" <?= ($statusFilter ?? '') === $k ? 'selected' : '' ?>><?= esc($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div style="flex: 0 1 180px;">
            <label class="form-label" for="month" style="display: block; margin-bottom: 0.3rem;">Bulan</label>
            <input class="form-control" id="month" name="month" type="month" value="<?= esc((string) ($monthFilter ?? ''), 'attr') ?>">
        </div>
        <div class="flex gap-1">
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-outline" href="<?= site_url('panel/izin-keluar') ?>">Reset</a>
        </div>
    </form>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Nomor</th>
                <th>Pegawai</th>
                <th>Tanggal &amp; Jam</th>
                <th>Jenis / Keperluan</th>
                <th>Status</th>
                <th style="text-align: right;">Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php if (($permits ?? []) === []): ?>
                <tr>
                    <td colspan="6" style="text-align: center; padding: 1.75rem; color: var(--text-muted);">
                        Belum ada data izin keluar.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($permits as $r): ?>
                    <?php [$badgeClass, $statusLabel] = $statusMap[$r['status'] ?? ''] ?? ['badge-primary', (string) ($r['status'] ?? '')]; ?>
                    <tr>
                        <td><code><?= esc((string) ($r['permit_number'] ?: '—')) ?></code></td>
                        <td>
                            <?= esc((string) ($r['snapshot_employee_name'] ?? '-')) ?>
                            <?php if (! empty($r['snapshot_employee_nip'])): ?>
                                <div style="font-size: 0.8rem; color: var(--text-muted);">NIP. <?= esc((string) $r['snapshot_employee_nip']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div><?= esc((string) $r['exit_date']) ?></div>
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
                            <span class="badge <?= esc($badgeClass, 'attr') ?>"><?= esc($statusLabel) ?></span>
                            <?php if (($r['status'] ?? '') === 'pending_supervisor' && ! empty($r['snapshot_supervisor_name'])): ?>
                                <div style="margin-top: 0.35rem; font-size: 0.8rem; color: var(--text-muted);"><?= esc((string) $r['snapshot_supervisor_name']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td style="text-align: right;">
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/izin-keluar/' . (int) $r['id']) ?>">Detail</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<?= $this->endSection() ?>

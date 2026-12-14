<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<?php
$typeLabels = ['sementara' => 'Keluar Sementara', 'pulang_awal' => 'Pulang Lebih Awal'];
$catLabels  = ['pribadi' => 'Pribadi', 'dinas_lokal' => 'Dinas Lokal', 'lainnya' => 'Lainnya'];
$nowTime = (string) ($nowTime ?? date('H:i:s'));
$rowWindow = static function (array $r) {
    $w = substr((string) ($r['exit_time'] ?? ''), 0, 5);
    if (($r['type'] ?? '') === 'sementara') {
        $w .= ' s/d ' . substr((string) ($r['expected_return_time'] ?? ''), 0, 5);
    } else {
        $w .= ' (pulang)';
    }
    return $w;
};
$isInWindow = static function (array $r) use ($nowTime) {
    if (($r['type'] ?? '') === 'pulang_awal') {
        return substr((string) ($r['exit_time'] ?? ''), 0, 8) <= $nowTime;
    }
    $end = (string) ($r['expected_return_time'] ?? '23:59:59');
    return substr((string) ($r['exit_time'] ?? ''), 0, 8) <= $nowTime && $nowTime <= $end;
};
?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">Pantau Izin Keluar</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Izin yang disetujui berlaku pada jendela jam rencana. Pantau hanya untuk pengelola/petugas.
            </p>
        </div>
        <a class="btn btn-outline btn-sm" href="<?= site_url('panel/izin-keluar') ?>">&larr; Semua Izin</a>
    </div>

    <form method="get" action="<?= site_url('panel/izin-keluar/pantau') ?>" class="flex wrap gap-2" style="margin-top: 1rem; align-items: end;">
        <div style="flex: 0 1 220px;">
            <label class="form-label" for="date" style="display: block; margin-bottom: 0.3rem;">Tanggal</label>
            <input class="form-control" id="date" name="date" type="date" value="<?= esc((string) ($date ?? date('Y-m-d')), 'attr') ?>">
        </div>
        <div class="flex gap-1">
            <button class="btn btn-primary" type="submit">Tampilkan</button>
            <a class="btn btn-outline" href="<?= site_url('panel/izin-keluar/pantau') ?>">Hari Ini</a>
        </div>
    </form>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <h3 style="margin: 0 0 0.6rem; font-size: 1.02rem;">
        Disetujui pada <?= esc((string) ($date ?? '-')) ?>
        <span class="badge badge-success"><?= esc((string) count($approved ?? [])) ?></span>
    </h3>
    <?php if (($approved ?? []) === []): ?>
        <p style="margin: 0; font-size: 0.88rem; color: var(--text-muted);">Tidak ada izin keluar yang disetujui pada tanggal ini.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr><th>Nomor</th><th>Pegawai</th><th>Jam</th><th>Jenis</th><th>Status Jendela</th><th style="text-align:right;">Aksi</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($approved as $r): ?>
                        <tr>
                            <td><code><?= esc((string) ($r['permit_number'] ?: '—')) ?></code></td>
                            <td>
                                <?= esc((string) ($r['snapshot_employee_name'] ?? '-')) ?>
                                <div style="font-size: 0.8rem; color: var(--text-muted);"><?= esc((string) ($r['snapshot_work_unit_name'] ?? '-')) ?></div>
                            </td>
                            <td><?= esc($rowWindow($r)) ?> WITA</td>
                            <td>
                                <?= esc($typeLabels[$r['type'] ?? ''] ?? (string) ($r['type'] ?? '-')) ?>
                                <div style="font-size: 0.8rem; color: var(--text-muted);"><?= esc($catLabels[$r['category'] ?? ''] ?? (string) ($r['category'] ?? '-')) ?></div>
                            </td>
                            <td>
                                <?php if ($isInWindow($r)): ?>
                                    <span class="badge badge-success">Berlaku</span>
                                <?php else: ?>
                                    <span class="badge badge-warning">Di luar jendela</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:right;">
                                <a class="btn btn-outline btn-sm" href="<?= site_url('panel/izin-keluar/' . (int) $r['id']) ?>">Detail</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="card">
    <h3 style="margin: 0 0 0.6rem; font-size: 1.02rem;">
        Menunggu Persetujuan <span class="badge badge-primary"><?= esc((string) count($pending ?? [])) ?></span>
    </h3>
    <?php if (($pending ?? []) === []): ?>
        <p style="margin: 0; font-size: 0.88rem; color: var(--text-muted);">Tidak ada izin yang menunggu persetujuan pada tanggal ini.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr><th>Nomor</th><th>Pegawai</th><th>Jam</th><th>Atasan</th><th style="text-align:right;">Aksi</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($pending as $r): ?>
                        <tr>
                            <td><code><?= esc((string) ($r['permit_number'] ?: '—')) ?></code></td>
                            <td><?= esc((string) ($r['snapshot_employee_name'] ?? '-')) ?></td>
                            <td><?= esc($rowWindow($r)) ?> WITA</td>
                            <td><?= esc((string) ($r['snapshot_supervisor_name'] ?? '-')) ?></td>
                            <td style="text-align:right;">
                                <a class="btn btn-outline btn-sm" href="<?= site_url('panel/izin-keluar/' . (int) $r['id']) ?>">Detail</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?= $this->endSection() ?>

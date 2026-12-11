<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">Pembatalan &amp; Pemendekan Cuti</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Verifikasi permohonan pegawai atas cuti yang sudah disetujui. Saldo dikembalikan saat disetujui.
            </p>
        </div>
        <div class="flex gap-1">
            <a class="btn btn-sm <?= $tab === 'queue' ? 'btn-primary' : 'btn-outline' ?>" href="<?= site_url('panel/penyesuaian-cuti?tab=queue') ?>">Antrean</a>
            <a class="btn btn-sm <?= $tab === 'history' ? 'btn-primary' : 'btn-outline' ?>" href="<?= site_url('panel/penyesuaian-cuti?tab=history') ?>">Riwayat</a>
        </div>
    </div>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>No. Pengajuan</th>
                <th>Pegawai</th>
                <th>Jenis Permohonan</th>
                <th>Hari Dikembalikan</th>
                <th>Status</th>
                <th style="text-align: right;">Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($rows === []): ?>
                <tr><td colspan="6" style="text-align: center; padding: 1.75rem; color: var(--text-muted);">Tidak ada data pada tab ini.</td></tr>
            <?php else: ?>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td><code><?= esc((string) $r['request_number']) ?></code></td>
                        <td>
                            <div style="font-weight: 700;"><?= esc((string) $r['employee_display_name']) ?></div>
                            <div style="font-size: 0.8rem; color: var(--text-muted);"><?= esc((string) ($r['leave_type_name'] ?? '-')) ?></div>
                        </td>
                        <td><?= $r['type'] === 'cancel' ? 'Batal seluruhnya' : 'Dipersingkat s/d ' . esc((string) $r['actual_end_date']) ?></td>
                        <td><?= esc((string) $r['refund_days']) ?> dari <?= esc((string) $r['original_days']) ?> hari</td>
                        <td><span class="badge badge-primary"><?= esc((string) $r['status']) ?></span></td>
                        <td style="text-align: right;">
                            <a class="btn btn-primary btn-sm" href="<?= site_url('panel/penyesuaian-cuti/' . (int) $r['id']) ?>">
                                <?= $r['status'] === 'pending' ? 'Proses' : 'Lihat' ?>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<?= $this->endSection() ?>
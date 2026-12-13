<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert">
        <?= esc((string) session()->getFlashdata('success')) ?>
    </div>
<?php endif; ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert">
        <?= esc((string) session()->getFlashdata('error')) ?>
    </div>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">Riwayat Pengajuan Cuti</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Saldo cuti tahunan <?= esc((string) $currentYear) ?> tersedia: <strong><?= esc((string) ($balanceSummary['total_rem'] ?? 0)) ?> hari</strong>
                (N-2: <?= esc((string) ($balanceSummary['rem_n2'] ?? 0)) ?> &bull; N-1: <?= esc((string) ($balanceSummary['rem_n1'] ?? 0)) ?> &bull; N: <?= esc((string) ($balanceSummary['rem_n'] ?? 0)) ?>)
            </p>
        </div>
        <a class="btn btn-primary btn-sm" href="<?= site_url('panel/cuti/ajukan') ?>">+ Ajukan Cuti Baru</a>
    </div>

    <form method="get" action="<?= site_url('panel/cuti') ?>" class="flex wrap gap-2" style="margin-top: 1rem; align-items: end;">
        <div style="flex: 0 1 220px;">
            <label class="form-label" for="status" style="display: block; margin-bottom: 0.3rem;">Filter Status</label>
            <select class="form-control" id="status" name="status">
                <option value="">Semua Status</option>
                <?php
                $statuses = [
                    'draft'              => 'Draft',
                    'pending_supervisor' => 'Menunggu Atasan',
                    'pending_hr'         => 'Persetujuan Atasan',
                    'pending_approver'   => 'Persetujuan Pimpinan',
                    'revision_needed'    => 'Perlu Revisi',
                    'approved'           => 'Disetujui',
                    'rejected'           => 'Ditolak',
                    'cancelled'          => 'Dibatalkan',
                ];
                foreach ($statuses as $k => $label):
                ?>
                    <option value="<?= esc($k, 'attr') ?>" <?= ($statusFilter ?? '') === $k ? 'selected' : '' ?>><?= esc($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="flex gap-1">
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-outline" href="<?= site_url('panel/cuti') ?>">Reset</a>
        </div>
    </form>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>No. Pengajuan</th>
                <th>Pegawai</th>
                <th>Jenis Cuti</th>
                <th>Tanggal &amp; Hari Kerja</th>
                <th>Status</th>
                <th style="text-align: right;">Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($requests === []): ?>
                <tr>
                    <td colspan="6" style="text-align: center; padding: 1.75rem; color: var(--text-muted);">
                        Belum ada data pengajuan cuti.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($requests as $r): ?>
                    <tr>
                        <td><code><?= esc((string) $r['request_number']) ?></code></td>
                        <td><?= esc((string) $r['employee_display_name']) ?></td>
                        <td><?= esc((string) ($r['leave_type_name'] ?? '-')) ?></td>
                        <td>
                            <div><?= esc((string) $r['start_date']) ?> s/d <?= esc((string) $r['end_date']) ?></div>
                            <div style="font-size: 0.8rem; color: var(--text-muted);"><?= esc((string) $r['working_days_count']) ?> hari kerja</div>
                        </td>
                        <td>
                            <span class="badge badge-primary"><?= ($r['status'] ?? '') === 'pending_hr' ? 'Persetujuan Atasan' : (($r['status'] ?? '') === 'pending_approver' ? 'Persetujuan Pimpinan' : esc((string) $r['status'])) ?></span>
                            <?php if (($r['status'] ?? '') === 'pending_hr'): ?>
                                <div style="margin-top: 0.35rem; font-size: 0.8rem; color: var(--text-muted);"><?= esc((string) ($r['snapshot_supervisor_name'] ?? '-')) ?></div>
                            <?php elseif (($r['status'] ?? '') === 'pending_approver'): ?>
                                <div style="margin-top: 0.35rem; font-size: 0.8rem; color: var(--text-muted);"><?= esc((string) ($r['snapshot_approver_name'] ?? '-')) ?></div>
                            <?php endif; ?>
                        </td>
                        <td style="text-align: right;">
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/cuti/' . (int) $r['id']) ?>">Detail</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<?= $this->endSection() ?>
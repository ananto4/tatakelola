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
            <h2 style="margin: 0; font-size: 1.15rem;">Persetujuan Cuti Pegawai</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Verifikasi dan putuskan pengajuan cuti sesuai tahapan wewenang.
            </p>
        </div>

        <div class="flex gap-1">
            <a class="btn btn-sm <?= ($tab ?? 'queue') === 'queue' ? 'btn-primary' : 'btn-outline' ?>" href="<?= site_url('panel/persetujuan?tab=queue') ?>">
                Antrean Aktif
            </a>
            <?php if (! empty($canIssuePermit)): ?>
                <a class="btn btn-sm <?= ($tab ?? 'queue') === 'approved' ? 'btn-primary' : 'btn-outline' ?>" href="<?= site_url('panel/persetujuan?tab=approved') ?>">
                    Disetujui<?php if (! empty($approvedUnissuedCount)): ?> <span class="badge badge-warning" title="<?= (int) $approvedUnissuedCount ?> cuti disetujui belum terbit surat izinnya" aria-label="<?= (int) $approvedUnissuedCount ?> cuti disetujui belum terbit surat izinnya" style="background:#e8590c; color:#fff;"><?= (int) $approvedUnissuedCount ?></span><?php endif; ?>
                </a>
            <?php endif; ?>
            <a class="btn btn-sm <?= ($tab ?? 'queue') === 'history' ? 'btn-primary' : 'btn-outline' ?>" href="<?= site_url('panel/persetujuan?tab=history') ?>">
                Riwayat Selesai
            </a>
        </div>
    </div>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>No. Pengajuan</th>
                <th>Pegawai</th>
                <th>Jenis Cuti</th>
                <th>Periode</th>
                <th>Status</th>
                <th style="text-align: right;">Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($requests === []): ?>
                <tr>
                    <td colspan="6" style="text-align: center; padding: 1.75rem; color: var(--text-muted);">
                        Tidak ada data pengajuan cuti pada tab ini.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($requests as $r): ?>
                    <tr>
                        <td><code><?= esc((string) $r['request_number']) ?></code></td>
                        <td>
                            <div style="font-weight: 700;"><?= esc((string) $r['employee_display_name']) ?></div>
                            <div style="font-size: 0.8rem; color: var(--text-muted);"><?= esc((string) ($r['snapshot_position_name'] ?? '-')) ?></div>
                        </td>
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
                            <?php if (! empty($r['permit_unissued'])): ?>
                                <div style="margin-top: 0.35rem;">
                                    <span class="badge badge-danger">Belum Terbit</span>
                                </div>
                            <?php elseif (! empty($r['permit_revoked'])): ?>
                                <div style="margin-top: 0.35rem;">
                                    <span class="badge badge-danger">Surat Dicabut</span>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td style="text-align: right; white-space: nowrap;">
                            <?php if (! empty($r['can_issue_permit'])): ?>
                                <a class="btn btn-primary btn-sm" href="<?= site_url('panel/cuti/' . (int) $r['id'] . '/surat') ?>">Terbitkan</a>
                            <?php endif; ?>
                            <a class="btn btn-primary btn-sm" href="<?= site_url('panel/persetujuan/' . (int) $r['id']) ?>">
                                <?= ! empty($r['can_act']) ? 'Proses' : 'Lihat' ?>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<?= $this->endSection() ?>
<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert">
        <?= esc((string) session()->getFlashdata('error')) ?>
    </div>
<?php endif; ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert">
        <?= esc((string) session()->getFlashdata('success')) ?>
    </div>
<?php endif; ?>

<section class="kpi-grid" aria-label="Ringkasan Utama">
    <article class="card">
        <div class="stat-label">Sisa Hak Cuti Tahunan (<?= esc((string) $currentYear) ?>)</div>
        <p class="stat-value" style="font-size: 1.65rem;"><?= esc((string) $remainingDays) ?> Hari</p>
        <p style="margin: 0.3rem 0 0; font-size: 0.84rem; color: var(--text-muted);">
            <?php if ($balanceRow): ?>
                N: <?= esc((string) ((int) $balanceRow['current_year_quota'] - (int) $balanceRow['used_current_year'])) ?> hr &bull;
                N-1: <?= esc((string) ((int) $balanceRow['previous_year_remaining'] - (int) $balanceRow['used_previous_year'])) ?> hr &bull;
                N-2: <?= esc((string) ((int) $balanceRow['two_years_ago_remaining'] - (int) $balanceRow['used_two_years_ago'])) ?> hr
            <?php else: ?>
                Saldo tahun berjalan belum diinisialisasi
            <?php endif; ?>
        </p>
    </article>

    <article class="card">
        <div class="stat-label">Antrean Persetujuan</div>
        <p class="stat-value" style="font-size: 1.65rem;"><?= esc((string) $pendingApprovalCount) ?> Pengajuan</p>
        <p style="margin: 0.3rem 0 0; font-size: 0.84rem; color: var(--text-muted);">
            Menunggu verifikasi atau keputusan PyB
        </p>
    </article>

    <article class="card">
        <div class="stat-label">Pegawai Aktif</div>
        <p class="stat-value" style="font-size: 1.65rem;"><?= esc((string) $activeEmployeesCount) ?> Orang</p>
        <p style="margin: 0.3rem 0 0; font-size: 0.84rem; color: var(--text-muted);">
            Unit: <?= esc((string) (session()->get('work_unit_name') ?? '-')) ?>
        </p>
    </article>

    <article class="card">
        <div class="stat-label">Versi Sistem</div>
        <p class="stat-value" style="font-size: 1.65rem;">v<?= esc((string) ($versionInfo['name'] ?? '1.0.0')) ?></p>
        <p style="margin: 0.3rem 0 0; font-size: 0.84rem; color: var(--text-muted);">
            Build #<?= esc((string) ($versionInfo['build'] ?? 1)) ?> &bull; <a href="<?= site_url('updater') ?>">Cek Update</a>
        </p>
    </article>
</section>

<section class="card" aria-label="Pengajuan Cuti Terbaru">
    <div class="flex-between wrap gap-2" style="margin-bottom: 1rem;">
        <div>
            <h2 style="margin: 0; font-size: 1.1rem;">Pengajuan Cuti Terbaru</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Riwayat status pengajuan cuti yang tercatat dalam basis data.
            </p>
        </div>
        <a class="btn btn-primary btn-sm" href="<?= site_url('panel/cuti/ajukan') ?>">+ Ajukan Cuti</a>
    </div>

    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>No. Registrasi</th>
                    <th>Pegawai</th>
                    <th>Jenis Cuti</th>
                    <th>Periode</th>
                    <th>Hari Kerja</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($recentRequests === []): ?>
                    <tr>
                        <td colspan="6" style="text-align: center; color: var(--text-muted); padding: 1.5rem;">
                            Belum ada data pengajuan cuti.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php
                    $statusMap = [
                        'approved'           => ['badge-success', 'Disetujui'],
                        'rejected'           => ['badge-danger', 'Ditolak'],
                        'cancelled'          => ['badge-danger', 'Dibatalkan'],
                        'revision_needed'    => ['badge-warning', 'Perlu Revisi'],
                        'postponed'          => ['badge-warning', 'Ditangguhkan'],
                        'pending_supervisor' => ['badge-primary', 'Menunggu Atasan'],
                        'pending_hr'         => ['badge-primary', 'Verifikasi SDM'],
                        'pending_approver'   => ['badge-primary', 'Menunggu PyB'],
                        'draft'              => ['badge-warning', 'Draft'],
                    ];
                    ?>
                    <?php foreach ($recentRequests as $req): ?>
                        <?php [$badgeClass, $statusLabel] = $statusMap[$req['status']] ?? ['badge-primary', (string) $req['status']]; ?>
                        <tr>
                            <td><code><?= esc((string) $req['request_number']) ?></code></td>
                            <td><?= esc((string) ($req['employee_name'] ?? '-')) ?></td>
                            <td><?= esc((string) ($req['leave_type_name'] ?? '-')) ?></td>
                            <td><?= esc((string) $req['start_date']) ?> s/d <?= esc((string) $req['end_date']) ?></td>
                            <td><?= esc((string) $req['working_days_count']) ?> hari</td>
                            <td><span class="badge <?= esc($badgeClass, 'attr') ?>"><?= esc($statusLabel) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?= $this->endSection() ?>
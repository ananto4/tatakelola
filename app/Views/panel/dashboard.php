<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert">
        <?= esc((string) session()->getFlashdata('error')) ?>
    </div>
<?php endif; ?>

<?php if (! empty($activeYearStale)): ?>
<section class="card" style="margin-bottom: 1.25rem; background:#fffbeb; border:1px solid #d97706;" aria-label="Pengingat Tahun Aktif">
    <div class="flex-between wrap gap-2" style="align-items:flex-start;">
        <div style="flex:1 1 320px;">
            <h2 style="margin: 0; font-size: 1.05rem;">Tahun aktif sudah berganti tahun</h2>
            <p style="margin: 0.35rem 0 0; font-size: 0.9rem; color: var(--text-muted);">
                Tahun aktif satker saat ini <strong><?= esc((string) ($currentYear ?? '')) ?></strong>, padahal tahun kalender sudah <strong><?= esc((string) ($calendarYear ?? '')) ?></strong>.
                Perbarui di <strong>Pengaturan Satker &raquo; Tahun Aktif</strong> agar filter tahun Dashboard, Hari Libur, Saldo Cuti, dan SAKIP membuka tahun yang benar secara bawaan.
            </p>
        </div>
        <a class="btn btn-primary btn-sm" href="<?= site_url('panel/pengaturan') ?>">Perbarui Tahun Aktif</a>
    </div>
</section>
<?php endif; ?>

<?php if (! empty($updateInfo['has_update']) && is_array($updateInfo['remote'] ?? null)): ?>
<?php
$updRemoteName = (string) ($updateInfo['remote']['name'] ?? '');
$updRemoteBuild = (int) ($updateInfo['remote']['build'] ?? 0);
$updCheckedLabelPos = ! empty($updateInfo['checked_at'])
    ? str_replace(['{d}', '{t}'], [date('d/m/Y', (int) $updateInfo['checked_at']), date('H:i', (int) $updateInfo['checked_at'])], '{d} {t}')
    : '';
?>
<section class="card" style="margin-bottom: 1.25rem; background:#ecfdf5; border:1px solid #059669;" aria-label="Pembaruan Tersedia">
    <div class="flex-between wrap gap-2" style="align-items:flex-start;">
        <div style="flex:1 1 320px;">
            <h2 style="margin: 0; font-size: 1.05rem;">
                Pembaruan tersedia: v<?= esc($updRemoteName !== '' ? $updRemoteName : '?') ?> (build <?= esc((string) $updRemoteBuild) ?>)
            </h2>
            <p style="margin: 0.35rem 0 0; font-size: 0.9rem; color: var(--text-muted);">
                Anda memakai v<?= esc((string) ($versionInfo['name'] ?? '')) ?> (build <?= esc((string) ($versionInfo['build'] ?? '')) ?>). Pembaruan mencakup <?= esc((string) count($updateInfo['changelog'] ?? [])) ?> rilis.
                Buka Pembaruan Sistem untuk menerapkan; sistem membuat backup pra-update otomatis sebelum berkas diganti.
                <?php if ($updCheckedLabelPos !== ''): ?> Terakhir dicek <?= esc($updCheckedLabelPos) ?> WITA.<?php endif; ?>
            </p>
            <?php if (! empty($updateInfo['changelog'])): ?>
                <ul style="margin: 0.6rem 0 0; padding-left: 1.1rem;">
                    <?php foreach ($updateInfo['changelog'] as $rel): ?>
                        <li style="margin-bottom: 0.35rem; font-size: 0.9rem;">
                            <strong>v<?= esc((string) ($rel['name'] ?? '')) ?> (build <?= esc((string) ($rel['build'] ?? '')) ?>)</strong>
                            <?php if (! empty($rel['notes'])): ?> &mdash; <?= nl2br(esc((string) $rel['notes'])) ?><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
        <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
            <a class="btn btn-primary btn-sm" href="<?= site_url('updater') ?>">Pembaruan Sistem</a>
        </div>
    </div>
</section>
<?php endif; ?>

<h2 class="dash-zone-head" style="margin-top: 0;">Hari Ini</h2>

<section class="card" style="margin-bottom: 1.25rem; padding: 1rem 1.25rem;" aria-label="Jam Server">
    <div class="flex-between wrap gap-2" style="align-items:center;">
        <div>
            <div style="font-size:.72rem; font-weight:700; letter-spacing:.04em; text-transform:uppercase; color:var(--text-muted);">Jam Sekarang (Server)</div>
            <div id="clock-now" style="font-size:1.6rem; font-weight:800; line-height:1.15; font-variant-numeric: tabular-nums;"><?= esc(substr((string) ($serverNow ?? date('Y-m-d H:i:s')), 11, 8)) ?> WITA</div>
        </div>
        <div style="text-align:right;">
            <div id="clock-date" style="font-weight:700;"><?= esc(date('d/m/Y', strtotime((string) ($serverNow ?? date('Y-m-d'))))) ?></div>
            <div style="font-size:.8rem; color:var(--text-muted);"><?= esc((string) ($serverTimezone ?? 'Asia/Makassar')) ?> &bull; <?= esc(date('l', strtotime((string) ($serverNow ?? date('Y-m-d'))))) ?></div>
        </div>
    </div>
</section>

<?php if (! empty($leaveToday) && (! empty($leaveToday['on_leave']) || ! empty($leaveToday['has_pending']))): ?>
<?php
$leaveStatusLabels = [
    'pending_supervisor' => ['badge-warning', 'Menunggu Atasan'],
    'pending_hr'         => ['badge-warning', 'Persetujuan Atasan'],
    'pending_approver'   => ['badge-warning', 'Persetujuan Pimpinan'],
    'approved'           => ['badge-success', 'Disetujui'],
];
?>
<section class="card" style="margin-bottom: 1.25rem; <?= ! empty($leaveToday['on_leave']) ? 'background:#fffbeb; border:1px solid #f59e0b;' : '' ?>" aria-label="Status Cuti Hari Ini">
    <div class="flex-between wrap gap-2" style="align-items:flex-start;">
        <div style="flex:1 1 320px;">
            <h2 style="margin: 0; font-size: 1.05rem;">
                <?= ! empty($leaveToday['on_leave']) ? 'Status Hari Ini: Sedang Cuti (Disetujui)' : 'Ada Pengajuan Cuti yang Masih Diproses' ?>
            </h2>
            <?php if (! empty($leaveToday['on_leave'])): ?>
                <p style="margin: 0.35rem 0 0; font-size: 0.9rem; color: var(--text-muted);">
                    Anda sedang cuti disetujui hari ini, sehingga tidak terdaftar sebagai peserta sesi absensi hari ini.
                    Jadwal absensi akan kembali muncul setelah masa cuti berakhir.
                </p>
            <?php else: ?>
                <p style="margin: 0.35rem 0 0; font-size: 0.9rem; color: var(--text-muted);">
                    Pengajuan cuti Anda untuk hari ini masih menunggu proses persetujuan.
                </p>
            <?php endif; ?>
            <ul style="margin: 0.6rem 0 0; padding-left: 1.1rem;">
                <?php foreach (array_merge($leaveToday['approved'] ?? [], $leaveToday['pending'] ?? []) as $lv): ?>
                    <?php [$lvBadge, $lvLabel] = $leaveStatusLabels[$lv['status'] ?? ''] ?? ['badge-primary', (string) ($lv['status'] ?? '')]; ?>
                    <li style="margin-bottom: 0.35rem; font-size: 0.9rem;">
                        <strong><?= esc((string) ($lv['leave_type_name'] ?? 'Cuti')) ?></strong>
                        &mdash; <?= esc((string) ($lv['start_date'] ?? '-')) ?> s/d <?= esc((string) ($lv['end_date'] ?? '-')) ?>
                        <?php if (! empty($lv['request_number'])): ?> &bull; <code><?= esc((string) $lv['request_number']) ?></code><?php endif; ?>
                        <span class="badge <?= esc($lvBadge, 'attr') ?>"><?= esc($lvLabel) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/absensi') ?>">Absensi Saya</a>
            <a class="btn btn-primary btn-sm" href="<?= site_url('panel/cuti') ?>">Cuti Saya</a>
        </div>
    </div>
</section>
<?php endif; ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert">
        <?= esc((string) session()->getFlashdata('success')) ?>
    </div>
<?php endif; ?>

<?php if (! empty($exitToday) && (! empty($exitToday['has_approved']) || ! empty($exitToday['has_pending']))): ?>
<?php
$exitTypeLabels = ['sementara' => 'Keluar Sementara', 'pulang_awal' => 'Pulang Lebih Awal'];
$exitWindow = static function (array $r): string {
    $w = substr((string) ($r['exit_time'] ?? ''), 0, 5);
    if (($r['type'] ?? '') === 'sementara') {
        $w .= ' s/d ' . substr((string) ($r['expected_return_time'] ?? ''), 0, 5);
    } else {
        $w .= ' (pulang)';
    }
    return $w;
};
?>
<section class="card" style="margin-bottom: 1.25rem; background:#eff6ff; border:1px solid #3b82f6;" aria-label="Izin Keluar Hari Ini">
    <div class="flex-between wrap gap-2" style="align-items:flex-start;">
        <div style="flex:1 1 320px;">
            <h2 style="margin: 0; font-size: 1.05rem;">
                <?= ! empty($exitToday['has_approved']) ? 'Izin Keluar Hari Ini (Disetujui)' : 'Izin Keluar Menunggu Persetujuan' ?>
            </h2>
            <?php if (! empty($exitToday['has_approved'])): ?>
                <p style="margin: 0.35rem 0 0; font-size: 0.9rem; color: var(--text-muted);">
                    Anda memiliki izin keluar yang disetujui hari ini. Tetap tercatat sebagai peserta absensi; pulang awal yang disetujui tidak ditandai sebagai pulang awal pelanggaran.
                </p>
            <?php else: ?>
                <p style="margin: 0.35rem 0 0; font-size: 0.9rem; color: var(--text-muted);">
                    Izin keluar Anda hari ini masih menunggu persetujuan atasan langsung.
                </p>
            <?php endif; ?>
            <ul style="margin: 0.6rem 0 0; padding-left: 1.1rem;">
                <?php foreach (array_merge($exitToday['approved'] ?? [], $exitToday['pending'] ?? []) as $ex): ?>
                    <li style="margin-bottom: 0.35rem; font-size: 0.9rem;">
                        <strong><?= esc($exitTypeLabels[$ex['type'] ?? ''] ?? (string) ($ex['type'] ?? 'Izin Keluar')) ?></strong>
                        &mdash; <?= esc($exitWindow($ex)) ?> WITA
                        <?php if (! empty($ex['destination'])): ?> &bull; <?= esc((string) $ex['destination']) ?><?php endif; ?>
                        <span class="badge <?= ($ex['status'] ?? '') === 'approved' ? 'badge-success' : 'badge-warning' ?>"><?= ($ex['status'] ?? '') === 'approved' ? 'Disetujui' : 'Menunggu Atasan' ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/absensi') ?>">Absensi Saya</a>
            <a class="btn btn-primary btn-sm" href="<?= site_url('panel/izin-keluar') ?>">Izin Keluar Saya</a>
        </div>
    </div>
</section>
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
            <?php if (! empty($updateInfo['has_update'])): ?>
                &bull; <span style="color:#059669; font-weight:700;">Pembaruan tersedia</span>
            <?php endif; ?>
        </p>
    </article>
</section>

<?php
// Zona "Perlu Tindakan Saya": item yang menunggu aksi user dari berbagai
// modul (persetujuan cuti/izin keluar, tindak lanjut PIC, tamu menunggu
// konfirmasi, tugas dekat tenggat, notifikasi belum dibaca). Scope data
// tetap per-permission mengikuti sumber masing-masing.
$allActionItems = $actionItems ?? [];
?>
<section class="card" style="margin-bottom: 1.25rem;" aria-label="Perlu Tindakan Saya">
    <div class="flex-between wrap gap-2" style="align-items:center;">
        <div>
            <h2 style="margin: 0; font-size: 1.1rem;">Perlu Tindakan Saya</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                <?php if ($allActionItems === []): ?>
                    Semua beres &mdash; tidak ada item yang menunggu tindakan Anda.
                <?php else: ?>
                    Ringkasan hal yang menunggu aksi Anda dari berbagai modul.
                <?php endif; ?>
            </p>
        </div>
        <?php if ($allActionItems !== []): ?>
            <span class="badge badge-warning"><?= count($allActionItems) ?> jenis item</span>
        <?php endif; ?>
    </div>
    <?php if ($allActionItems !== []): ?>
        <ul class="action-list" style="margin-top: 0.9rem;">
            <?php foreach ($allActionItems as $item): ?>
                <li>
                    <a href="<?= esc((string) ($item['url'] ?? '#'), 'attr') ?>">
                        <span class="action-count"><?= (int) ($item['count'] ?? 0) ?></span>
                        <span class="action-label"><?= esc((string) ($item['label'] ?? '')) ?></span>
                        <span class="action-go" aria-hidden="true">&rarr;</span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

<?php if (! empty($bendaharaSummary['has_loans'])): ?>
<?php $fmtB = static fn (?float $v): string => $v === null ? '-' : number_format($v, 0, ',', '.'); ?>
<section class="card" style="margin-bottom: 1.25rem;" aria-label="Cicilan &amp; Potongan Saya">
    <div class="flex-between wrap gap-2">
        <div>
            <h2 style="margin: 0; font-size: 1.1rem;">Cicilan &amp; Potongan Saya</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Pinjaman aktif beserta potongan bulan ini. Detail lengkap di menu <strong>Bendahara → Potongan Saya</strong>.
            </p>
        </div>
        <a class="btn btn-outline btn-sm" href="<?= site_url('panel/bendahara/saya') ?>">Detail</a>
    </div>
    <div class="table-wrap" style="margin-top: 0.9rem;">
        <table class="data-table">
            <thead><tr><th>Pinjaman</th><th>Kreditur</th><th>Progres</th><th style="text-align:right;">Terpotong Bulan Ini</th><th style="text-align:right;">Sisa</th></tr></thead>
            <tbody>
            <?php foreach ($bendaharaSummary['loans'] as $lw): ?>
                <tr>
                    <td><strong><?= esc((string) $lw['loan_number']) ?></strong></td>
                    <td><?= esc((string) $lw['creditor_name']) ?></td>
                    <td><strong><?= esc((string) $lw['paid_count']) ?>/<?= esc((string) $lw['installment_count']) ?></strong> angsuran</td>
                    <td style="text-align:right;">Rp <?= esc($fmtB($lw['deduct_this_month'])) ?></td>
                    <td style="text-align:right;">Rp <?= esc($fmtB($lw['remaining'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<h2 class="dash-zone-head">Kalender &amp; Agenda</h2>

<div class="dash-two-col">
    <div class="dash-col-main">
<section class="card kal-card" style="margin-bottom: 1.25rem;" aria-label="Kalender Kerja"
         data-events-url="<?= esc(site_url('panel/dashboard/kalender/events'), 'attr') ?>"
         data-today="<?= esc(date('Y-m-d'), 'attr') ?>">
    <div class="flex-between wrap gap-2" style="margin-bottom: 1rem;">
        <div>
            <h2 style="margin: 0; font-size: 1.1rem;">Kalender Kerja</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Hari libur, rapat, daftar tugas, dan batas akhir pengisian capaian SAKIP — klik tanggal untuk melihat detail event-nya.
            </p>
        </div>
        <div class="flex gap-1">
            <button class="btn btn-outline btn-sm" type="button" id="kal-prev" aria-label="Bulan sebelumnya">&larr;</button>
            <button class="btn btn-outline btn-sm" type="button" id="kal-today">Bulan Ini</button>
            <button class="btn btn-outline btn-sm" type="button" id="kal-next" aria-label="Bulan berikutnya">&rarr;</button>
        </div>
    </div>
    <div class="kal-layout">
        <div>
            <div class="flex-between wrap gap-2" style="margin-bottom: 0.6rem;">
                <strong id="kal-month-title" aria-live="polite" style="font-size: 1rem;"></strong>
                <span class="kal-legend" aria-hidden="true">
                    <span class="kal-legend-item"><span class="kal-dot kal-dot-holiday"></span>Libur</span>
                    <span class="kal-legend-item"><span class="kal-dot kal-dot-meeting"></span>Rapat</span>
                    <span class="kal-legend-item"><span class="kal-dot kal-dot-todo"></span>Tugas</span>
                    <span class="kal-legend-item"><span class="kal-dot kal-dot-sakip"></span>SAKIP</span>
                </span>
            </div>
            <div class="kal-grid" id="kal-grid" role="grid" aria-label="Kalender bulan">
                <div class="kal-loading" id="kal-loading">Memuat event…</div>
            </div>
        </div>
        <aside class="kal-day-panel" id="kal-day-panel" aria-live="polite">
            <h3 id="kal-day-title" style="margin: 0 0 0.6rem; font-size: 0.98rem;">Pilih tanggal</h3>
            <div id="kal-day-events">
                <p style="margin: 0; font-size: 0.86rem; color: var(--text-muted);">
                    Klik salah satu tanggal pada kalender untuk melihat hari libur, rapat, dan tugas pada hari itu.
                </p>
            </div>
        </aside>
    </div>
    <noscript>
        <p style="margin: 0.75rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
            Kalender interaktif membutuhkan JavaScript — daftar rapat mendatang tetap tersedia di ringkasan Rapat.
        </p>
    </noscript>
</section>
<script src="<?= base_url('assets/js/kalender.js') ?>"></script>
    </div>
    <div class="dash-col-side">
<?php if (! empty($guestbookSummary) && ! empty($guestbookSummary['visible'])): ?>
<section class="card" style="margin-bottom: 1.25rem;" aria-label="Ringkasan Buku Tamu">
    <div class="flex-between wrap gap-2">
        <div>
            <h2 style="margin: 0; font-size: 1.1rem;">Buku Tamu</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                <?= esc((string) ($guestbookSummary['today'] ?? 0)) ?> tamu hari ini &bull;
                <?= esc((string) ($guestbookSummary['inside'] ?? 0)) ?> sedang di dalam
                <?php if (! empty($guestbookSummary['canManage'])): ?>
                    &bull; <strong><?= esc((string) ($guestbookSummary['waiting'] ?? 0)) ?> menunggu diproses</strong>
                <?php endif; ?>
                <?php if (! empty($guestbookSummary['pending'])): ?>
                    &bull; <strong><?= esc((string) $guestbookSummary['pending']) ?> menunggu konfirmasi Anda</strong>
                <?php endif; ?>
            </p>
        </div>
        <div class="flex gap-1">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/buku-tamu') ?>">Antrean</a>
            <?php if (! empty($guestbookSummary['pending'])): ?>
                <a class="btn btn-primary btn-sm" href="<?= site_url('panel/buku-tamu/kunjungan-saya') ?>">Konfirmasi Tamu</a>
            <?php endif; ?>
        </div>
    </div>
</section>
<?php endif; ?>


<?php if (! empty($meetingSummary) && ! empty($meetingSummary['visible'])): ?>
<section class="card" style="margin-bottom: 1.25rem;" aria-label="Ringkasan Rapat">
    <div class="flex-between wrap gap-2" style="margin-bottom: 1rem;">
        <div>
            <h2 style="margin: 0; font-size: 1.1rem;">Rapat</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                <?= esc((string) ($meetingSummary['upcoming'] ?? 0)) ?> rapat mendatang &bull;
                <?= esc((string) ($meetingSummary['openFollowup'] ?? 0)) ?> tindak lanjut terbuka
                <?php if (! empty($meetingSummary['myFollowup'])): ?>
                    &bull; tugas PIC Anda: <?= esc((string) $meetingSummary['myFollowup']) ?>
                    <?php if (! empty($meetingSummary['overdue'])): ?> (<?= esc((string) $meetingSummary['overdue']) ?> lewat tenggat)<?php endif; ?>
                <?php endif; ?>
            </p>
        </div>
        <?php if (! empty($meetingSummary['canManage'])): ?>
            <a class="btn btn-primary btn-sm" href="<?= site_url('panel/rapat/tambah') ?>">+ Rapat Baru</a>
        <?php endif; ?>
    </div>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 320px), 1fr)); gap: 1.25rem;">
        <div>
            <h3 style="margin: 0 0 0.6rem; font-size: 0.98rem;">Rapat Mendatang</h3>
            <?php if (($meetingSummary['upcomingList'] ?? []) === []): ?>
                <p style="margin: 0; font-size: 0.86rem; color: var(--text-muted);">Belum ada rapat mendatang.</p>
            <?php else: ?>
                <ul style="margin: 0; padding-left: 1.1rem;">
                    <?php foreach ($meetingSummary['upcomingList'] as $m): ?>
                        <li style="margin-bottom: 0.45rem;">
                            <a href="<?= site_url('panel/rapat/' . (int) $m['id']) ?>"><strong><?= esc((string) ($m['title'] ?? '-')) ?></strong></a><br>
                            <span style="font-size: 0.84rem; color: var(--text-muted);">
                                <?= esc((string) ($m['meeting_date'] ?? '-')) ?> &bull; <?= esc((string) ($m['start_time'] ?? '-')) ?>
                                <?php if (! empty($m['place_name'])): ?> &bull; <?= esc((string) $m['place_name']) ?><?php endif; ?>
                                &bull; <?= esc((string) ($m['status'] ?? '')) ?>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <p style="margin: 0.6rem 0 0;"><a href="<?= site_url('panel/rapat') ?>">Lihat semua rapat</a></p>
        </div>

        <div>
            <h3 style="margin: 0 0 0.6rem; font-size: 0.98rem;">Tindak Lanjut Mendesak / Lewat Tenggat</h3>
            <?php if (($meetingSummary['followupList'] ?? []) === []): ?>
                <p style="margin: 0; font-size: 0.86rem; color: var(--text-muted);">Tidak ada tindak lanjut mendesak.</p>
            <?php else: ?>
                <ul style="margin: 0; padding-left: 1.1rem;">
                    <?php foreach ($meetingSummary['followupList'] as $f): ?>
                        <li style="margin-bottom: 0.45rem;">
                            <strong><?= esc((string) ($f['meeting_title'] ?? '-')) ?></strong><br>
                            <span style="font-size: 0.84rem; color: var(--text-muted);">
                                <?= esc((string) ($f['follow_up_text'] ?? '-')) ?>
                                <?php if (! empty($f['pic_name'])): ?> &bull; PIC: <?= esc((string) $f['pic_name']) ?><?php endif; ?>
                                &bull; tenggat: <?= esc((string) ($f['due_date'] ?? '-')) ?>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <p style="margin: 0.6rem 0 0;"><a href="<?= site_url('panel/rapat/tindak-lanjut.csv') ?>">Unduh CSV tindak lanjut</a></p>
        </div>
    </div>
</section>
<?php endif; ?>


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
                        'pending_hr'         => ['badge-primary', 'Persetujuan Atasan'],
                        'pending_approver'   => ['badge-primary', 'Persetujuan Pimpinan'],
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
                            <td>
                                <span class="badge <?= esc($badgeClass, 'attr') ?>"><?= esc($statusLabel) ?></span>
                                <?php if (($req['status'] ?? '') === 'pending_hr'): ?>
                                    <div style="margin-top: 0.35rem; font-size: 0.8rem; color: var(--text-muted);"><?= esc((string) ($req['snapshot_supervisor_name'] ?? '-')) ?></div>
                                <?php elseif (($req['status'] ?? '') === 'pending_approver'): ?>
                                    <div style="margin-top: 0.35rem; font-size: 0.8rem; color: var(--text-muted);"><?= esc((string) ($req['snapshot_approver_name'] ?? '-')) ?></div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
    </div>
</div>
<script>
(function () {
    var el = document.getElementById('clock-now');
    var dateEl = document.getElementById('clock-date');
    var baseTs = <?= (int) ($serverTimestamp ?? time()) ?>;
    var basePerf = performance.now();
    var tz = '<?= esc((string) ($serverTimezone ?? 'Asia/Makassar'), 'js') ?>';
    function pad(n) { return String(n).padStart(2, '0'); }
    function tick() {
        var now = new Date((baseTs * 1000) + (performance.now() - basePerf));
        var parts = {};
        try {
            new Intl.DateTimeFormat('id-ID', { timeZone: tz, hour12: false, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', second: '2-digit' })
                .formatToParts(now).forEach(function (p) { parts[p.type] = p.value; });
        } catch (e) { parts = null; }
        if (parts && parts.hour) {
            if (el) { el.textContent = parts.hour + ':' + parts.minute + ':' + parts.second + ' WITA'; }
            if (dateEl) { dateEl.textContent = parts.day + '/' + parts.month + '/' + parts.year; }
        } else {
            if (el) { el.textContent = pad(now.getHours()) + ':' + pad(now.getMinutes()) + ':' + pad(now.getSeconds()) + ' WITA'; }
            if (dateEl) { dateEl.textContent = pad(now.getDate()) + '/' + pad(now.getMonth() + 1) + '/' + now.getFullYear(); }
        }
    }
    tick();
    setInterval(tick, 1000);
})();
</script>

<?= $this->endSection() ?>



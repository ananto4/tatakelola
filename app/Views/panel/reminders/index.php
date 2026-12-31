<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2" style="margin-bottom: 1rem;">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">Jadwal Pengingat Notifikasi</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Pengingat terkirim sebagai notifikasi FCM/in-app sesuai jadwal. Dispatch dijalankan cron:
                <code>php spark reminder:dispatch --cron</code>.
            </p>
        </div>
        <a class="btn btn-primary btn-sm" href="<?= site_url('panel/pengingat/tambah') ?>">+ Tambah Jadwal</a>
    </div>

    <form method="get" action="<?= site_url('panel/pengingat') ?>" class="flex wrap gap-2" style="align-items: end;">
        <div style="flex: 1 1 240px;">
            <label class="form-label" for="q">Cari Nama Jadwal</label>
            <input class="form-control" id="q" name="q" type="text" value="<?= esc($filters['q'] ?? '', 'attr') ?>" placeholder="Contoh: rapat pagi, pengingat absensi...">
        </div>
        <div style="flex: 0 1 160px;">
            <label class="form-label" for="status">Status</label>
            <select class="form-control" id="status" name="status">
                <option value="">Semua</option>
                <option value="1" <?= ($filters['status'] ?? '') === '1' ? 'selected' : '' ?>>Aktif</option>
                <option value="0" <?= ($filters['status'] ?? '') === '0' ? 'selected' : '' ?>>Nonaktif</option>
            </select>
        </div>
        <div class="flex gap-1">
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-outline" href="<?= site_url('panel/pengingat') ?>">Reset</a>
        </div>
    </form>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <h3 style="margin: 0 0 0.75rem; font-size: 1rem;">Deteksi Cron (Heartbeat)</h3>
    <?php foreach ($heartbeats as $hb): ?>
        <div class="flex wrap gap-2" style="align-items: center; padding: 0.45rem 0; border-top: 1px solid var(--border, #e5e7eb);">
            <code style="min-width: 180px;"><?= esc($hb['command']) ?></code>
            <?php if ($hb['stale']): ?>
                <span class="badge badge-danger">Stale / belum pernah</span>
            <?php else: ?>
                <span class="badge badge-success">OK</span>
            <?php endif; ?>
            <span style="font-size: 0.85rem; color: var(--text-muted);">
                Heartbeat terakhir:
                <strong><?= $hb['last_run_at'] ? esc((string) $hb['last_run_at']) : 'belum pernah' ?></strong>
                <?= $hb['age_seconds'] !== null ? '(umur ' . (int) $hb['age_seconds'] . ' dtk)' : '' ?>
                &bull; harapan tiap <?= (int) $hb['expected_interval_seconds'] ?> dtk
            </span>
            <?php if (! empty($hb['note'])): ?>
                <span style="font-size: 0.82rem; color: var(--text-muted);"><?= esc((string) $hb['note']) ?></span>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
    <p style="margin: 0.5rem 0 0; font-size: 0.82rem; color: var(--text-muted);">
        Cron dianggap berjalan bila heartbeat terbaru lebih muda dari interval harapan + toleransi 120 dtk.
    </p>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Nama &amp; Sasaran</th>
                <th>Pola &amp; Jendela</th>
                <th>Pesan</th>
                <th>Status</th>
                <th style="text-align: right;">Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($schedules === []): ?>
                <tr>
                    <td colspan="5" style="text-align: center; padding: 1.75rem; color: var(--text-muted);">
                        Belum ada jadwal pengingat.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($schedules as $s): ?>
                    <?php
                    $repeatLabel = match ((string) $s['repeat_type']) {
                        'daily'     => 'Harian',
                        'weekly'    => 'Mingguan',
                        'monthly'   => 'Bulanan',
                        'custom_dates' => 'Tanggal tertentu',
                        default     => 'Sekali (' . esc((string) ($s['start_date'] ?? '-')) . ')',
                    };
                    $audienceLabel = $s['audience_type'] === 'selected_pegawai'
                        ? 'Pegawai terpilih (' . count(json_decode((string) ($s['audience_ids'] ?? '[]'), true) ?: []) . ' orang)'
                        : 'Semua pegawai';
                    $window = ($s['start_date'] ?: '-') . ' s.d. ' . ($s['end_date'] ?: '-');
                    ?>
                    <tr>
                        <td>
                            <div><strong><?= esc((string) $s['name']) ?></strong></div>
                            <div style="font-size: 0.82rem; color: var(--text-muted);"><?= esc($audienceLabel) ?></div>
                            <?php
                            $skipBadges = [];
                            if (! empty($s['skip_holidays'])) {
                                $skipBadges[] = 'Libur';
                            }
                            if (! empty($s['skip_leave'])) {
                                $skipBadges[] = 'Cuti';
                            }
                            if (! empty($s['skip_travel'])) {
                                $skipBadges[] = 'Dinas luar';
                            }
                            ?>
                            <?php if ($skipBadges !== []): ?>
                                <div style="margin-top: 0.25rem; font-size: 0.78rem;">
                                    <span style="color: var(--text-muted);">Lewati:</span>
                                    <?php foreach ($skipBadges as $skipBadge): ?>
                                        <span class="badge badge-warning"><?= esc($skipBadge) ?></span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td style="font-size: 0.85rem;">
                            <div><?= $repeatLabel ?></div>
                            <div style="color: var(--text-muted);"><?= esc($window) ?></div>
                        </td>
                        <td>
                            <span class="badge badge-primary"><?= (int) ($messageCounts[(int) $s['id']] ?? 0) ?> pesan</span>
                        </td>
                        <td>
                            <?php if (! empty($s['is_active'])): ?>
                                <span class="badge badge-success">Aktif</span>
                            <?php else: ?>
                                <span class="badge badge-danger">Nonaktif</span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align: right; white-space: nowrap;">
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/pengingat/' . (int) $s['id']) ?>">Detail</a>
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/pengingat/' . (int) $s['id'] . '/edit') ?>">Edit</a>
                            <form action="<?= site_url('panel/pengingat/' . (int) $s['id'] . '/toggle') ?>" method="post" style="display: inline;" onsubmit="return confirm('<?= empty($s['is_active']) ? 'Aktifkan' : 'Nonaktifkan' ?> jadwal ini?');">
                                <?= csrf_field() ?>
                                <button class="btn btn-outline btn-sm" type="submit"><?= empty($s['is_active']) ? 'Aktifkan' : 'Nonaktifkan' ?></button>
                            </form>
                            <form action="<?= site_url('panel/pengingat/' . (int) $s['id'] . '/hapus') ?>" method="post" style="display: inline;" onsubmit="return confirm('Hapus jadwal beserta pesan dan log kirimnya?');">
                                <?= csrf_field() ?>
                                <button class="btn btn-outline btn-sm" type="submit" style="color: var(--danger); border-color: #fecaca;">Hapus</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<?= $this->endSection() ?>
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
            <h2 style="margin: 0; font-size: 1.15rem;">Jadwal Absensi</h2>
            <p style="margin: 0.25rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Satu jadwal dapat mencetak sesi harian (mingguan) atau satu sesi khusus (rapat). Sesi dibuat otomatis saat jadwal berlaku.
            </p>
        </div>
        <a class="btn btn-primary btn-sm" href="<?= site_url('panel/absensi/jadwal/tambah') ?>">+ Buat Jadwal</a>
    </div>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Jadwal</th>
                <th>Jenis &amp; Pola</th>
                <th>Lokasi &amp; Metode</th>
                <th>PJ</th>
                <th>Sesi Hari Ini</th>
                <th style="text-align: right;">Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($schedules)): ?>
                <tr><td colspan="6" style="text-align:center; padding:1.75rem; color:var(--text-muted);">Belum ada jadwal absensi.</td></tr>
            <?php else: ?>
                <?php foreach ($schedules as $s): ?>
                    <tr>
                        <td>
                            <strong><?= esc((string) $s['name']) ?></strong><br>
                            <small style="color:var(--text-muted);"><?= esc((string) ($s['description'] ?? '')) ?></small>
                        </td>
                        <td>
                            <?= esc((string) ($kindLabels[$s['kind']] ?? $s['kind'])) ?><br>
                            <small style="color:var(--text-muted);">
                                <?php if (($s['schedule_mode'] ?? '') === 'once'): ?>
                                    Sekali: <?= esc((string) ($s['event_date'] ?? '-')) ?>
                                <?php else: ?>
                                    <?php
                                    $days = array_filter(array_map('intval', explode(',', (string) ($s['days_of_week'] ?? ''))));
                                    $labels = [];
                                    foreach ($days as $d) { $labels[] = $dayLabels[$d] ?? (string) $d; }
                                    echo esc(implode(', ', $labels));
                                    ?>
                                <?php endif; ?>
                                &bull; <?= esc(substr((string) $s['open_time'], 0, 5)) ?>&ndash;<?= esc(substr((string) $s['close_time'], 0, 5)) ?>
                            </small>
                        </td>
                        <td>
                            <?= esc((string) ($s['location_name'] ?? '-')) ?><br>
                            <small style="color:var(--text-muted);">
                                <?= esc((string) ($methodLabels[$s['method']] ?? $s['method'])) ?>
                                &bull; radius <?= esc((string) ((int) ($s['radius_m'] ?: 100))) ?> m
                                <?php if (in_array($s['method'], ['qr', 'both'], true)): ?>
                                    &bull; QR <?= esc((string) ($s['qr_mode'] ?? 'static')) ?>
                                <?php endif; ?>
                            </small>
                        </td>
                        <td><?= esc((string) ($s['pic_name'] ?? '-')) ?></td>
                        <td>
                            <?php if (! empty($s['today_session_id'])): ?>
                                <span class="badge <?= ($s['today_session_status'] ?? '') === 'open' ? 'badge-success' : 'badge-warning' ?>"><?= esc((string) ($s['today_session_status'] ?? '')) ?></span>
                            <?php elseif (! empty($s['next_session_date'])): ?>
                                <small style="color:var(--text-muted);">Berikutnya <?= esc((string) $s['next_session_date']) ?></small>
                            <?php else: ?>
                                <small style="color:var(--text-muted);">Tidak ada hari ini</small>
                            <?php endif; ?>
                        </td>
                        <td style="text-align: right; white-space: nowrap;">
                            <?php if (! empty($s['today_session_id'])): ?>
                                <a class="btn btn-primary btn-sm" href="<?= site_url('panel/absensi/sesi/' . (int) $s['today_session_id']) ?>">Sesi PJ</a>
                            <?php endif; ?>
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/absensi/jadwal/' . (int) $s['id'] . '/edit') ?>">Edit</a>
                            <form method="post" action="<?= site_url('panel/absensi/jadwal/' . (int) $s['id'] . '/hapus') ?>" style="display:inline;" onsubmit="return confirm('Hapus jadwal ini beserta seluruh sesi dan riwayatnya?');">
                                <?= csrf_field() ?>
                                <button class="btn btn-outline btn-sm" type="submit">Hapus</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<?= $this->endSection() ?>

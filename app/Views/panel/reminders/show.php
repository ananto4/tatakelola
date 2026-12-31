<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php
$modulePath = static function (string $code): string {
    $path = \App\Libraries\ReminderTargets::modulePath($code);

    return $path === null ? $code : $path;
};
?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2" style="margin-bottom: 1rem;">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;"><?= esc((string) $schedule['name']) ?></h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                <?php
                $repeatLabel = match ((string) $schedule['repeat_type']) {
                    'daily'        => 'Harian',
                    'weekly'       => 'Mingguan',
                    'monthly'      => 'Bulanan',
                    'custom_dates' => 'Tanggal tertentu',
                    default        => 'Sekali',
                };
                $audienceLabel = $schedule['audience_type'] === 'selected_pegawai'
                    ? 'Pegawai terpilih (' . count(json_decode((string) ($schedule['audience_ids'] ?? '[]'), true) ?: []) . ' orang)'
                    : 'Semua pegawai';
                echo esc($repeatLabel . ' • ' . $audienceLabel);
                ?>
            </p>
        </div>
        <div class="flex gap-1">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/pengingat/' . (int) $schedule['id'] . '/edit') ?>">Edit Jadwal</a>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/pengingat') ?>">&larr; Kembali</a>
        </div>
    </div>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 0.75rem; font-size: 0.88rem;">
        <div><strong>Jendela:</strong><br><?= esc((string) ($schedule['start_date'] ?? '-')) ?> s.d. <?= esc((string) ($schedule['end_date'] ?? '-')) ?></div>
        <div><strong>Status:</strong><br>
            <?php if (! empty($schedule['is_active'])): ?>
                <span class="badge badge-success">Aktif</span>
            <?php else: ?>
                <span class="badge badge-danger">Nonaktif</span>
            <?php endif; ?>
        </div>
        <div><strong>Dibuat:</strong><br><?= esc((string) ($schedule['created_at'] ?? '-')) ?></div>
        <div><strong>Diperbarui:</strong><br><?= esc((string) ($schedule['updated_at'] ?? '-')) ?></div>
        <div><strong>Lewati saat:</strong><br>
            <?php
            $skipLabels = [];
            if (! empty($schedule['skip_holidays'])) {
                $skipLabels[] = 'Hari libur';
            }
            if (! empty($schedule['skip_leave'])) {
                $skipLabels[] = 'Cuti';
            }
            if (! empty($schedule['skip_travel'])) {
                $skipLabels[] = 'Dinas luar';
            }
            ?>
            <?php if ($skipLabels === []): ?>
                <span style="color: var(--text-muted);">Tidak ada (selalu kirim)</span>
            <?php else: ?>
                <?php foreach ($skipLabels as $skipLabel): ?>
                    <span class="badge badge-warning"><?= esc($skipLabel) ?></span>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($schedule['repeat_type'] === 'weekly'): ?>
        <div style="margin-top: 0.75rem; font-size: 0.88rem;">
            <strong>Hari:</strong>
            <?php
            $names = [0 => 'Senin', 1 => 'Selasa', 2 => 'Rabu', 3 => 'Kamis', 4 => 'Jumat', 5 => 'Sabtu', 6 => 'Minggu'];
            $days = json_decode((string) ($schedule['week_days'] ?? '[]'), true) ?: [];
            $labels = array_map(static fn ($d) => $names[((int) $d) - 1] ?? ('?' . $d), $days);
            echo esc(implode(', ', $labels));
            ?>
        </div>
    <?php elseif ($schedule['repeat_type'] === 'monthly'): ?>
        <div style="margin-top: 0.75rem; font-size: 0.88rem;">
            <strong>Tanggal:</strong> <?= esc(implode(', ', json_decode((string) ($schedule['month_days'] ?? '[]'), true) ?: [])) ?>
        </div>
    <?php elseif ($schedule['repeat_type'] === 'custom_dates'): ?>
        <div style="margin-top: 0.75rem; font-size: 0.88rem;">
            <strong>Tanggal tertentu:</strong> <?= esc(implode(', ', json_decode((string) ($schedule['specific_dates'] ?? '[]'), true) ?: [])) ?>
        </div>
    <?php endif; ?>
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
                <?= $hb['last_run_at'] ? esc((string) $hb['last_run_at']) : 'belum pernah' ?>
                <?= $hb['age_seconds'] !== null ? '(umur ' . (int) $hb['age_seconds'] . ' dtk)' : '' ?>
            </span>
        </div>
    <?php endforeach; ?>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <h3 style="margin: 0 0 0.75rem; font-size: 1rem;">Pesan Pengingat (<?= count($messages) ?>)</h3>

    <?php foreach ($messages as $m): ?>
        <?php
        $times = json_decode((string) ($m['times'] ?? '[]'), true) ?: [];
        $targetLabel = $m['target_type'] === 'module'
            ? 'Modul: ' . ($modulePath((string) $m['target_value']))
            : 'Tautan: ' . ($m['target_value'] ?? '-');
        ?>
        <details style="border: 1px solid var(--border, #e5e7eb); border-radius: 8px; padding: 0.6rem 0.75rem; margin-bottom: 0.6rem;">
            <summary style="cursor: pointer; font-weight: 600;">
                #<?= (int) $m['sequence'] ?> — <?= esc((string) $m['title']) ?>
                <?php if (! empty($m['is_active'])): ?>
                    <span class="badge badge-success">Aktif</span>
                <?php else: ?>
                    <span class="badge badge-danger">Nonaktif</span>
                <?php endif; ?>
            </summary>
            <div style="margin-top: 0.6rem; font-size: 0.88rem;">
                <div><strong>Isi:</strong> <?= esc((string) ($m['body'] ?? '-')) ?></div>
                <div><strong>Target:</strong> <?= esc($targetLabel) ?></div>
                <div><strong>Waktu:</strong> <?= esc(implode(', ', $times) ?: '-') ?></div>
                <?php if (! empty($m['week_days']) || ! empty($m['month_days']) || ! empty($m['specific_dates'])): ?>
                    <div style="color: var(--text-muted);">
                        Override child:
                        <?= ! empty($m['week_days']) ? 'hari ' . esc(implode(',', json_decode((string) $m['week_days'], true) ?: [])) : '' ?>
                        <?= ! empty($m['month_days']) ? 'tgl ' . esc(implode(',', json_decode((string) $m['month_days'], true) ?: [])) : '' ?>
                        <?= ! empty($m['specific_dates']) ? 'tanggal ' . esc(implode(',', json_decode((string) $m['specific_dates'], true) ?: [])) : '' ?>
                    </div>
                <?php endif; ?>
            </div>
            <div class="flex wrap gap-1" style="margin-top: 0.6rem;">
                <form action="<?= site_url('panel/pengingat/' . (int) $schedule['id'] . '/pesan/' . (int) $m['id'] . '/toggle') ?>" method="post" style="display: inline;">
                    <?= csrf_field() ?>
                    <button class="btn btn-outline btn-sm" type="submit"><?= empty($m['is_active']) ? 'Aktifkan' : 'Nonaktifkan' ?></button>
                </form>
                <form action="<?= site_url('panel/pengingat/' . (int) $schedule['id'] . '/pesan/' . (int) $m['id'] . '/hapus') ?>" method="post" style="display: inline;" onsubmit="return confirm('Hapus pesan ini beserta log kirimnya?');">
                    <?= csrf_field() ?>
                    <button class="btn btn-outline btn-sm" type="submit" style="color: var(--danger); border-color: #fecaca;">Hapus</button>
                </form>
            </div>

            <details style="margin-top: 0.6rem;">
                <summary style="cursor: pointer; font-size: 0.85rem;">Ubah pesan ini</summary>
                <form method="post" action="<?= site_url('panel/pengingat/' . (int) $schedule['id'] . '/pesan/' . (int) $m['id'] . '/update') ?>" style="margin-top: 0.6rem;">
                    <?= csrf_field() ?>
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 0.75rem;">
                        <div class="form-group">
                            <label class="form-label">Judul *</label>
                            <input class="form-control" name="title" type="text" maxlength="150" value="<?= esc((string) $m['title'], 'attr') ?>" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Isi Pesan</label>
                            <textarea class="form-control" name="body" rows="2" maxlength="500"><?= esc((string) ($m['body'] ?? '')) ?></textarea>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Jenis Target *</label>
                            <select class="form-control" name="target_type">
                                <option value="link" <?= $m['target_type'] === 'link' ? 'selected' : '' ?>>Tautan</option>
                                <option value="module" <?= $m['target_type'] === 'module' ? 'selected' : '' ?>>Modul Panel</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Target *</label>
                            <input class="form-control" name="target_value" type="text" maxlength="500" value="<?= esc((string) ($m['target_value'] ?? ''), 'attr') ?>" placeholder="/panel/rapat atau kode modul">
                        </div>
                        <div class="form-group" style="grid-column: 1 / -1;">
                            <label class="form-label">Waktu Kirim * (HH:MM, pisahkan koma)</label>
                            <input class="form-control" name="times" type="text" value="<?= esc(implode(', ', $times), 'attr') ?>" required>
                        </div>
                    </div>
                    <div class="flex gap-1" style="margin-top: 0.5rem;">
                        <button class="btn btn-primary btn-sm" type="submit">Simpan Pesan</button>
                    </div>
                </form>
            </details>
        </details>
    <?php endforeach; ?>

    <?php if ($messages === []): ?>
        <div style="color: var(--text-muted); font-size: 0.88rem; margin-bottom: 0.75rem;">Belum ada pesan. Tambahkan lewat form di bawah.</div>
    <?php endif; ?>

    <details style="margin-top: 0.5rem;">
        <summary style="cursor: pointer; font-weight: 600;">+ Tambah Pesan Baru</summary>
        <form method="post" action="<?= site_url('panel/pengingat/' . (int) $schedule['id'] . '/pesan/simpan') ?>" style="margin-top: 0.6rem;">
            <?= csrf_field() ?>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 0.75rem;">
                <div class="form-group">
                    <label class="form-label">Judul *</label>
                    <input class="form-control" name="title" type="text" maxlength="150" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Isi Pesan</label>
                    <textarea class="form-control" name="body" rows="2" maxlength="500"></textarea>
                </div>
                <div class="form-group">
                    <label class="form-label">Jenis Target *</label>
                    <select class="form-control" name="target_type">
                        <option value="link">Tautan</option>
                        <option value="module">Modul Panel</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Target *</label>
                    <input class="form-control" name="target_value" type="text" maxlength="500" placeholder="/panel/rapat atau kode modul">
                </div>
                <div class="form-group" style="grid-column: 1 / -1;">
                    <label class="form-label">Waktu Kirim * (HH:MM, pisahkan koma)</label>
                    <input class="form-control" name="times" type="text" placeholder="08:00, 13:30" required>
                </div>
            </div>
            <div class="flex gap-1" style="margin-top: 0.5rem;">
                <button class="btn btn-primary btn-sm" type="submit">Tambah Pesan</button>
            </div>
        </form>
    </details>
</section>

<section class="table-wrap">
    <div class="flex-between wrap gap-2" style="margin-bottom: 0.75rem;">
        <h3 style="margin: 0; font-size: 1rem;">Log Kirim (100 terakhir)</h3>
    </div>
    <table class="data-table">
        <thead>
            <tr>
                <th>Waktu Terjadwal (due)</th>
                <th>Pesan</th>
                <th>Penerima</th>
                <th>Terkirim</th>
                <th>Dilewati</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($logs === []): ?>
                <tr>
                    <td colspan="6" style="text-align: center; padding: 1.5rem; color: var(--text-muted);">Belum ada log kirim.</td>
                </tr>
            <?php else: ?>
                <?php foreach ($logs as $log): ?>
                    <tr>
                        <td style="font-size: 0.85rem;"><?= esc((string) ($log['fired_at'] ?? '-')) ?><div style="color: var(--text-muted);"><code><?= esc((string) $log['due_key']) ?></code></div></td>
                        <td style="font-size: 0.85rem;"><?= esc((string) ($log['message_title'] ?? ('#' . (int) $log['message_id']))) ?></td>
                        <td><?= (int) $log['recipient_count'] ?></td>
                        <td><?= (int) $log['sent_count'] ?></td>
                        <td><?= (int) ($log['skipped_count'] ?? 0) ?></td>
                        <td>
                            <?php
                            $status = (string) $log['status'];
                            $badge = match ($status) {
                                'sent'    => 'badge-success',
                                'partial' => 'badge-warning',
                                'failed'  => 'badge-danger',
                                default   => 'badge-primary',
                            };
                            $skipReason = (string) ($log['skip_reason'] ?? '');
                            ?>
                            <span class="badge <?= $badge ?>"><?= esc($status) ?></span>
                            <?php if ($skipReason === 'holiday'): ?>
                                <span class="badge badge-warning">Hari libur</span>
                            <?php elseif ($skipReason !== ''): ?>
                                <span class="badge badge-warning"><?= esc($skipReason) ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<?= $this->endSection() ?>
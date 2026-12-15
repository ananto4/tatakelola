<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<?php
$typeLabels = [
    'manual'       => 'Manual',
    'pre_update'   => 'Pra-Update',
    'pre_restore'  => 'Pra-Restore (Pengaman)',
    'cron'         => 'Cron / CLI',
];
$humanSize = static function ($bytes): string {
    $b = (int) ($bytes ?? 0);
    if ($b < 1024) return $b . ' B';
    if ($b < 1024 * 1024) return round($b / 1024, 1) . ' KB';
    return round($b / (1024 * 1024), 2) . ' MB';
};
?>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.4rem; font-size: 1.15rem;">Backup Database</h2>
    <p style="margin: 0; font-size: 0.88rem; color: var(--text-secondary);">
        Setiap cadangan berisi dump database (<code>.sql.gz</code>), manifest SHA-256, dan arsip
        <code>writable/uploads/</code> (lampiran cuti, kop, logo, template DOCX, foto BMN).
        Backup <strong>pra-update</strong> dibuat otomatis sebelum Pembaruan Sistem memasang rilis baru.
        Restore selalu membuat backup pengaman keadaan sekarang terlebih dulu.
    </p>
    <p style="margin: 0.6rem 0 0; font-size: 0.85rem; color: var(--text-muted);">
        Peringatan: berkas <code>.env</code> (kredensial database) <strong>tidak</strong> ikut dicadangkan modul ini
        dan tidak boleh ikut paket update — amankan manual di luar aplikasi.
    </p>

    <form method="post" action="<?= site_url('panel/backup/buat') ?>" class="flex wrap gap-2" style="margin-top: 1rem; align-items: end;">
        <?= csrf_field() ?>
        <div style="flex: 1 1 260px;">
            <label class="form-label" for="label" style="display: block; margin-bottom: 0.3rem;">Label cadangan (opsional)</label>
            <input class="form-control" id="label" name="label" type="text" maxlength="120" placeholder="mis. Backup sebelum rapat anggaran">
        </div>
        <button class="btn btn-primary" type="submit" onclick="return confirm('Buat cadangan database sekarang?');">Buat Cadangan Sekarang</button>
    </form>

    <form method="post" action="<?= site_url('panel/backup/retensi') ?>" class="flex wrap gap-2" style="margin-top: 0.75rem; align-items: end;">
        <?= csrf_field() ?>
        <div style="flex: 0 1 160px;">
            <label class="form-label" for="keep" style="display: block; margin-bottom: 0.3rem;">Retensi per jenis</label>
            <input class="form-control" id="keep" name="keep" type="number" min="1" max="100" value="10">
        </div>
        <button class="btn btn-outline" type="submit" onclick="return confirm('Hapus cadangan yang melebihi jumlah retensi per jenis?');">Terapkan Retensi</button>
    </form>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Cadangan</th>
                <th>Tanggal</th>
                <th>Jenis / Build</th>
                <th>Isi</th>
                <th>Ukuran</th>
                <th>SHA-256</th>
                <th style="text-align: right;">Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php if (($backups ?? []) === []): ?>
                <tr>
                    <td colspan="7" style="text-align: center; padding: 1.75rem; color: var(--text-muted);">
                        Belum ada cadangan. Buat cadangan pertama dengan tombol di atas.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($backups as $r): ?>
                    <tr>
                        <td>
                            <strong><?= esc((string) ($r['filename'] ?? '-')) ?></strong>
                            <?php if (! empty($r['label'])): ?>
                                <div style="font-size: 0.8rem; color: var(--text-muted);"><?= esc((string) $r['label']) ?></div>
                            <?php endif; ?>
                            <?php if (! empty($r['files_filename'])): ?>
                                <div style="font-size: 0.8rem; color: var(--text-muted);">+ <?= esc((string) $r['files_filename']) ?></div>
                            <?php endif; ?>
                            <?php if (empty($r['file_exists'])): ?>
                                <div style="font-size: 0.8rem; color: var(--danger);">Berkas tidak ada di disk (hanya catatan log)</div>
                            <?php endif; ?>
                            <?php if (! empty($r['notes'])): ?>
                                <div style="font-size: 0.8rem; color: var(--text-muted);"><?= esc((string) $r['notes']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td style="white-space: nowrap;"><?= esc((string) ($r['created_at'] ?? '-')) ?></td>
                        <td>
                            <?= esc($typeLabels[$r['type'] ?? ''] ?? (string) ($r['type'] ?? '-')) ?>
                            <div style="font-size: 0.8rem; color: var(--text-muted);">
                                build <?= esc((string) ($r['app_build'] ?? '-')) ?>
                                <?php if (! empty($r['target_build'])): ?> &rarr; <?= esc((string) $r['target_build']) ?><?php endif; ?>
                            </div>
                            <?php if (! empty($r['code_snapshot'])): ?>
                                <div style="font-size: 0.8rem; color: var(--text-muted);">Snapshot kode: ya</div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?= esc((string) ($r['table_count'] ?? '-')) ?> tabel
                            <div style="font-size: 0.8rem; color: var(--text-muted);"><?= esc(number_format((int) ($r['row_count'] ?? 0))) ?> baris</div>
                        </td>
                        <td style="white-space: nowrap;">
                            <?= esc($humanSize($r['size_bytes'] ?? 0)) ?>
                            <?php if (! empty($r['files_size_bytes'])): ?>
                                <div style="font-size: 0.8rem; color: var(--text-muted);">files <?= esc($humanSize($r['files_size_bytes'])) ?></div>
                            <?php endif; ?>
                        </td>
                        <td style="font-size: 0.75rem; word-break: break-all;"><?= esc((string) ($r['sha256'] ?? '-')) ?></td>
                        <td style="text-align: right; white-space: nowrap;">
                            <?php if (! empty($r['file_exists'])): ?>
                                <a class="btn btn-outline btn-sm" href="<?= site_url('panel/backup/' . rawurlencode((string) $r['filename']) . '/unduh') ?>">Unduh</a>
                                <details style="display: inline-block; text-align: left;">
                                    <summary class="btn btn-outline btn-sm" style="cursor: pointer;">Pulihkan…</summary>
                                    <div class="card" style="position: absolute; z-index: 20; min-width: 320px; margin-top: 0.4rem;">
                                        <p style="color: var(--danger); font-weight: 600; margin-top: 0;">Perhatian</p>
                                        <p style="font-size: 0.88rem;">Seluruh data sekarang akan diganti dengan cadangan ini. Backup pengaman keadaan sekarang dibuat otomatis sebelum restore.</p>
                                        <form method="post" action="<?= site_url('panel/backup/' . rawurlencode((string) $r['filename']) . '/restore') ?>">
                                            <?= csrf_field() ?>
                                            <label style="display: block; font-size: 0.88rem;"><input type="checkbox" name="restore_files" value="1"> Pulihkan juga arsip <code>writable/uploads/</code></label>
                                            <?php if (! empty($r['code_snapshot'])): ?>
                                                <label style="display: block; font-size: 0.88rem;"><input type="checkbox" name="rollback_code" value="1"> Pulihkan juga kode (trio versi + berkas rilis dari snapshot)</label>
                                            <?php endif; ?>
                                            <div class="form-group" style="margin-top: 0.6rem;">
                                                <label class="form-label" for="confirm-<?= (int) ($r['id'] ?? 0) ?>-<?= esc(md5((string) $r['filename'])) ?>">Ketik <strong>RESTORE</strong> untuk mengonfirmasi</label>
                                                <input class="form-control" id="confirm-<?= (int) ($r['id'] ?? 0) ?>-<?= esc(md5((string) $r['filename'])) ?>" name="confirm_restore" type="text" autocomplete="off" required>
                                            </div>
                                            <button class="btn btn-primary" type="submit" style="background: var(--danger); border-color: var(--danger);" onclick="return confirm('Pulihkan cadangan ini? Seluruh data sekarang akan diganti.');">Pulihkan Sekarang</button>
                                        </form>
                                    </div>
                                </details>
                                <form method="post" action="<?= site_url('panel/backup/' . rawurlencode((string) $r['filename']) . '/hapus') ?>" style="display: inline;" onsubmit="return confirm('Hapus cadangan ini beserta berkasnya?');">
                                    <?= csrf_field() ?>
                                    <button class="btn btn-outline btn-sm" type="submit" style="color: var(--danger); border-color: #fecaca;">Hapus</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<?= $this->endSection() ?>

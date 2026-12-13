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
            <h2 style="margin: 0; font-size: 1.15rem;">Master Ruangan</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Ruangan tempat BMN berada beserta penanggung jawabnya (PIC). PIC tampil otomatis pada kartu perawatan.
            </p>
        </div>
        <div class="flex gap-1">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/bmn') ?>">Data BMN</a>
            <a class="btn btn-primary btn-sm" href="<?= site_url('panel/bmn/ruangan/tambah') ?>">+ Tambah Ruangan</a>
        </div>
    </div>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Ruangan</th>
                <th>Unit Kerja</th>
                <th>Penanggung Jawab</th>
                <th>Jumlah BMN</th>
                <th>Status</th>
                <th style="text-align: right;">Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($rooms === []): ?>
                <tr>
                    <td colspan="6" style="text-align: center; padding: 1.75rem; color: var(--text-muted);">
                        Belum ada data ruangan.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($rooms as $room): ?>
                    <tr>
                        <td><strong><?= esc((string) $room['name']) ?></strong></td>
                        <td><?= esc((string) ($room['work_unit_name'] ?? '') ?: '-') ?></td>
                        <td>
                            <?php if (! empty($room['pic_display_name'])): ?>
                                <div><?= esc((string) $room['pic_display_name']) ?></div>
                                <?php if (! empty($room['pic_nip']) || ! empty($room['pic_position_name'])): ?>
                                    <div style="font-size: 0.82rem; color: var(--text-muted);">
                                        <?= esc(trim((string) ($room['pic_position_name'] ?? '') . (! empty($room['pic_nip']) ? ' • NIP ' . (string) $room['pic_nip'] : ''))) ?>
                                    </div>
                                <?php endif; ?>
                            <?php else: ?>-<?php endif; ?>
                        </td>
                        <td><?= esc((string) ($room['asset_count'] ?? 0)) ?></td>
                        <td>
                            <?php if (! empty($room['is_active'])): ?>
                                <span class="badge badge-success">Aktif</span>
                            <?php else: ?>
                                <span class="badge badge-danger">Nonaktif</span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align: right; white-space: nowrap;">
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/bmn/ruangan/' . (int) $room['id'] . '/edit') ?>">Edit</a>
                            <form action="<?= site_url('panel/bmn/ruangan/' . (int) $room['id'] . '/hapus') ?>" method="post" style="display: inline;" onsubmit="return confirm('Hapus atau nonaktifkan ruangan ini?');">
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

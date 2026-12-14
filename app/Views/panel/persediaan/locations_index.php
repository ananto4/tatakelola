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
            <h2 style="margin: 0; font-size: 1.15rem;">Gudang Persediaan</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">Lokasi penyimpanan persediaan dan PIC-nya.</p>
        </div>
        <a class="btn btn-primary btn-sm" href="<?= site_url('panel/persediaan/gudang/tambah') ?>">+ Tambah Gudang</a>
    </div>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead><tr><th>Kode</th><th>Nama Gudang</th><th>Unit Kerja</th><th>PIC</th><th>Status</th><th style="text-align: right;">Aksi</th></tr></thead>
        <tbody>
            <?php if (($locations ?? []) === []): ?>
                <tr><td colspan="6" style="text-align: center; padding: 1.5rem; color: var(--text-muted);">Belum ada gudang.</td></tr>
            <?php else: ?>
                <?php foreach ($locations as $loc): ?>
                    <tr>
                        <td><code><?= esc((string) $loc['code']) ?></code></td>
                        <td><strong><?= esc((string) $loc['name']) ?></strong><br><span style="color: var(--text-muted); font-size: 0.85rem;"><?= esc((string) ($loc['address'] ?? '')) ?></span></td>
                        <td><?= esc((string) ($loc['work_unit_name'] ?? '-')) ?></td>
                        <td><?= esc((string) ($loc['pic_name'] ?? '-')) ?></td>
                        <td><?= ! empty($loc['is_active']) ? '<span class="badge badge-success">Aktif</span>' : '<span class="badge badge-warning">Nonaktif</span>' ?></td>
                        <td style="text-align: right;"><a class="btn btn-outline btn-sm" href="<?= site_url('panel/persediaan/gudang/' . (int) $loc['id'] . '/edit') ?>">Edit</a></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<?= $this->endSection() ?>

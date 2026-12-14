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
            <h2 style="margin: 0; font-size: 1.15rem;">Stock Opname</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">Pencocokan fisik dengan kartu stok per gudang. Posting membuat penyesuaian bila ada selisih.</p>
        </div>
        <a class="btn btn-primary btn-sm" href="<?= site_url('panel/persediaan/opname/tambah') ?>">+ Buat Opname</a>
    </div>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead><tr><th>Tanggal</th><th>Gudang</th><th>Status</th><th>Petugas Hitung</th><th>Diposting Oleh</th><th style="text-align: right;">Aksi</th></tr></thead>
        <tbody>
            <?php if (($opnames ?? []) === []): ?>
                <tr><td colspan="6" style="text-align: center; padding: 1.5rem; color: var(--text-muted);">Belum ada stock opname.</td></tr>
            <?php else: ?>
                <?php foreach ($opnames as $op): ?>
                    <tr>
                        <td><?= esc((string) ($op['opname_date'] ?? '-')) ?></td>
                        <td><?= esc((string) ($op['location_name'] ?? '-')) ?></td>
                        <td><?= ($op['status'] ?? '') === 'posted' ? '<span class="badge badge-success">Diposting</span>' : '<span class="badge badge-warning">Draft</span>' ?></td>
                        <td><?= esc((string) ($op['counted_by_name'] ?? '-')) ?></td>
                        <td><?= esc((string) ($op['posted_by_name'] ?? '-')) ?></td>
                        <td style="text-align: right;"><a class="btn btn-primary btn-sm" href="<?= site_url('panel/persediaan/opname/' . (int) $op['id']) ?>">Detail</a></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<?= $this->endSection() ?>

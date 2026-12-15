<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.3rem; font-size: 1.15rem;">Tujuan Kunjungan</h2>
    <p style="margin: 0 0 1rem; font-size: 0.86rem; color: var(--text-muted);">Master tujuan yang tampil di form publik dan pencatatan manual petugas.</p>

    <form method="post" action="<?= site_url('panel/buku-tamu/tujuan/simpan') ?>" class="flex wrap gap-2" style="align-items: end;">
        <?= csrf_field() ?>
        <div style="flex: 1 1 260px;">
            <label class="form-label" for="name">Tujuan Baru</label>
            <input class="form-control" id="name" name="name" type="text" required maxlength="100" placeholder="Contoh: Koordinasi lintas instansi">
        </div>
        <button class="btn btn-primary" type="submit">Tambah</button>
    </form>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Tujuan</th>
                <th>Status</th>
                <th style="text-align: right;">Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($rows === []): ?>
                <tr>
                    <td colspan="3" style="text-align: center; padding: 1.75rem; color: var(--text-muted);">Belum ada tujuan.</td>
                </tr>
            <?php else: ?>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td><strong><?= esc((string) $r['name']) ?></strong></td>
                        <td>
                            <?php if (! empty($r['is_active'])): ?>
                                <span class="badge badge-success">Aktif</span>
                            <?php else: ?>
                                <span class="badge badge-secondary">Nonaktif</span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align: right;">
                            <form action="<?= site_url('panel/buku-tamu/tujuan/' . (int) $r['id'] . '/toggle') ?>" method="post" style="display: inline;">
                                <?= csrf_field() ?>
                                <button class="btn btn-outline btn-sm" type="submit"><?= ! empty($r['is_active']) ? 'Nonaktifkan' : 'Aktifkan' ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<?= $this->endSection() ?>

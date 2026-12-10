<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<?= $this->include('panel/organization/tabs') ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">Unit Kerja</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Hierarki unit/satuan kerja. Jabatan dan pegawai bernaung di bawah unit.
            </p>
        </div>
        <a class="btn btn-primary btn-sm" href="<?= site_url('panel/organisasi/unit/tambah') ?>">+ Tambah Unit</a>
    </div>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Kode</th>
                <th>Nama Unit</th>
                <th>Jabatan</th>
                <th>Status</th>
                <th style="text-align: right;">Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($units === []): ?>
                <tr><td colspan="5" style="text-align: center; padding: 1.75rem; color: var(--text-muted);">Belum ada unit kerja.</td></tr>
            <?php else: ?>
                <?php foreach ($units as $u): ?>
                    <tr>
                        <td><code><?= esc((string) $u['code']) ?></code></td>
                        <td>
                            <div style="padding-left: <?= (int) $u['depth'] * 1.4 ?>rem; <?= (int) $u['depth'] === 0 ? 'font-weight: 700;' : '' ?>">
                                <?= (int) $u['depth'] > 0 ? '&#8627; ' : '' ?><?= esc((string) $u['name']) ?>
                            </div>
                        </td>
                        <td><a href="<?= site_url('panel/organisasi/jabatan?unit=' . (int) $u['id']) ?>"><?= (int) $u['position_count'] ?> jabatan</a></td>
                        <td><span class="badge badge-primary"><?= (int) $u['is_active'] === 1 ? 'Aktif' : 'Nonaktif' ?></span></td>
                        <td style="text-align: right; white-space: nowrap;">
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/organisasi/unit/' . (int) $u['id'] . '/edit') ?>">Edit</a>
                            <form method="post" action="<?= site_url('panel/organisasi/unit/' . (int) $u['id'] . '/hapus') ?>" style="display: inline; margin: 0;"
                                  onsubmit="return confirm('Hapus unit kerja ini?');">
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
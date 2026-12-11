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
            <h2 style="margin: 0; font-size: 1.15rem;">Peran &amp; Hak Akses</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Peran adalah kumpulan permission. Satu akun boleh memiliki beberapa peran (diatur di menu Akun Pengguna).
                Perubahan berlaku pada permintaan berikutnya, tanpa login ulang.
            </p>
        </div>
        <a class="btn btn-primary btn-sm" href="<?= site_url('panel/peran/tambah') ?>">+ Tambah Peran</a>
    </div>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Peran</th>
                <th>Kode</th>
                <th>Jenis</th>
                <th>Akun</th>
                <th>Permission</th>
                <th style="text-align: right;">Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($roles as $r): ?>
                <?php $isAdmin = $r['code'] === 'admin'; ?>
                <tr>
                    <td>
                        <div style="font-weight: 700;"><?= esc((string) $r['name']) ?></div>
                        <?php if (! empty($r['description'])): ?>
                            <div style="font-size: 0.8rem; color: var(--text-muted);"><?= esc((string) $r['description']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td><code><?= esc((string) $r['code']) ?></code></td>
                    <td><span class="badge badge-primary"><?= (int) $r['is_system'] === 1 ? 'Sistem' : 'Kustom' ?></span></td>
                    <td><?= (int) $r['user_count'] ?></td>
                    <td><?= $isAdmin ? 'Semua' : (int) $r['permission_count'] . ' dari ' . (int) $totalPermissions ?></td>
                    <td style="text-align: right; white-space: nowrap;">
                        <a class="btn btn-primary btn-sm" href="<?= site_url('panel/peran/' . (int) $r['id'] . '/edit') ?>">Atur</a>
                        <?php if ((int) $r['is_system'] === 0): ?>
                            <form method="post" action="<?= site_url('panel/peran/' . (int) $r['id'] . '/hapus') ?>" style="display: inline; margin: 0;"
                                  onsubmit="return confirm('Hapus peran ini?');">
                                <?= csrf_field() ?>
                                <button class="btn btn-outline btn-sm" type="submit">Hapus</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</section>

<?= $this->endSection() ?>
<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert">
        <?= esc((string) session()->getFlashdata('success')) ?>
    </div>
<?php endif; ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert">
        <?= esc((string) session()->getFlashdata('error')) ?>
    </div>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2" style="margin-bottom: 1rem;">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">Daftar Akun Pengguna</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Kelola kredensial login, hak akses peran (`role`), status blokir/kunci akun, dan tautan pegawai.
            </p>
        </div>
        <a class="btn btn-primary btn-sm" href="<?= site_url('panel/users/tambah') ?>">+ Tambah Akun</a>
    </div>

    <form method="get" action="<?= site_url('panel/users') ?>" class="flex wrap gap-2" style="align-items: end;">
        <div style="flex: 1 1 240px;">
            <label class="form-label" for="q" style="display: block; margin-bottom: 0.3rem;">Cari Username / Email / NIP / Nama</label>
            <input class="form-control" id="q" name="q" type="text" value="<?= esc($filters['q'] ?? '', 'attr') ?>" placeholder="Ketik kata kunci...">
        </div>

        <div style="flex: 0 1 170px;">
            <label class="form-label" for="role" style="display: block; margin-bottom: 0.3rem;">Role Akses</label>
            <select class="form-control" id="role" name="role">
                <option value="">Semua Role</option>
                <?php foreach (($roleOptions ?? []) as $rCode => $rName): ?>
                    <option value="<?= esc($rCode, 'attr') ?>" <?= ($filters['role'] ?? '') === $rCode ? 'selected' : '' ?>><?= esc($rName) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div style="flex: 0 1 160px;">
            <label class="form-label" for="status" style="display: block; margin-bottom: 0.3rem;">Status</label>
            <select class="form-control" id="status" name="status">
                <option value="">Semua Status</option>
                <option value="1" <?= ($filters['status'] ?? '') === '1' ? 'selected' : '' ?>>Aktif</option>
                <option value="0" <?= ($filters['status'] ?? '') === '0' ? 'selected' : '' ?>>Nonaktif</option>
            </select>
        </div>

        <div class="flex gap-1">
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-outline" href="<?= site_url('panel/users') ?>">Reset</a>
        </div>
    </form>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Username &amp; Email</th>
                <th>Pegawai Terhubung</th>
                <th>Role</th>
                <th>Keamanan &amp; Login</th>
                <th>Status</th>
                <th style="text-align: right;">Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($users === []): ?>
                <tr>
                    <td colspan="6" style="text-align: center; padding: 1.75rem; color: var(--text-muted);">
                        Belum ada data akun pengguna.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($users as $u): ?>
                    <?php
                    $isLocked = ! empty($u['locked_until']) && strtotime((string) $u['locked_until']) > time();
                    ?>
                    <tr>
                        <td>
                            <div style="font-weight: 700;"><code><?= esc((string) $u['username']) ?></code></div>
                            <div style="font-size: 0.82rem; color: var(--text-muted);">
                                <?= esc((string) ($u['email'] ?: '-')) ?>
                            </div>
                        </td>
                        <td>
                            <?php if (! empty($u['employee_id'])): ?>
                                <div style="font-weight: 600;"><?= esc((string) $u['employee_display_name']) ?></div>
                                <div style="font-size: 0.8rem; color: var(--text-muted);">NIP: <?= esc((string) ($u['nip'] ?? '-')) ?></div>
                            <?php else: ?>
                                <span style="font-size: 0.82rem; color: var(--text-muted);">Tidak terhubung pegawai</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php foreach (($u['roles'] ?? [(string) $u['role']]) as $r): ?>
                                <span class="badge badge-primary"><?= esc((string) (($roleOptions ?? [])[$r] ?? strtoupper((string) $r))) ?></span>
                            <?php endforeach; ?>
                            <?php if ((int) ($u['must_change_password'] ?? 0) === 1): ?>
                                <div style="margin-top: 0.25rem;"><span class="badge badge-warning">Wajib Ganti Sandi</span></div>
                            <?php endif; ?>
                        </td>
                        <td style="font-size: 0.82rem; color: var(--text-secondary);">
                            <?php if ($isLocked): ?>
                                <span class="badge badge-danger">Terkunci s/d <?= esc((string) $u['locked_until']) ?></span>
                            <?php else: ?>
                                <div>Gagal login: <strong><?= esc((string) ($u['failed_login_attempts'] ?? 0)) ?></strong>x</div>
                            <?php endif; ?>
                            <div style="margin-top: 0.2rem; color: var(--text-muted);">
                                Login: <?= esc((string) ($u['last_login_at'] ?: 'Belum pernah')) ?>
                            </div>
                        </td>
                        <td>
                            <?php if ((int) $u['is_active'] === 1): ?>
                                <span class="badge badge-success">Aktif</span>
                            <?php else: ?>
                                <span class="badge badge-danger">Nonaktif</span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align: right; white-space: nowrap;">
                            <?php if (\App\Libraries\AccessGuard::canManageRoles((array) ($u['roles'] ?? []))): ?>
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/users/' . (int) $u['id'] . '/edit') ?>">Edit</a>
                            <?php if ((int) ($u['fcm_device_count'] ?? 0) > 0): ?>
                            <form action="<?= site_url('panel/users/' . (int) $u['id'] . '/uji-fcm') ?>" method="post" style="display: inline;">
                                <?= csrf_field() ?>
                                <button class="btn btn-outline btn-sm" type="submit" title="Kirim push uji FCM ke semua perangkat akun ini (<?= (int) $u['fcm_device_count'] ?> terdaftar)">Uji FCM</button>
                            </form>
                            <form action="<?= site_url('panel/users/' . (int) $u['id'] . '/uji-fcm-cron') ?>" method="post" style="display: inline;">
                                <?= csrf_field() ?>
                                <button class="btn btn-outline btn-sm" type="submit" title="Uji FCM lewat jalur cron: buat notifikasi pending lalu jalankan notifications:retry (<?= (int) $u['fcm_device_count'] ?> perangkat terdaftar)">Uji FCM (Cron)</button>
                            </form>
                            <?php endif; ?>
                            <form action="<?= site_url('panel/users/' . (int) $u['id'] . '/hapus') ?>" method="post" style="display: inline;" onsubmit="return confirm('Hapus akun pengguna ini?');">
                                <?= csrf_field() ?>
                                <button class="btn btn-outline btn-sm" type="submit" style="color: var(--danger); border-color: #fecaca;">Hapus</button>
                            </form>
                            <?php else: ?>
                                <span style="font-size: 0.8rem; color: var(--text-muted);">Di luar hak Anda</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<?= $this->endSection() ?>
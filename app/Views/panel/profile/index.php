<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php
$fmtDateTime = static function (?string $v): string {
    $v = trim((string) ($v ?? ''));
    if ($v === '' || str_starts_with($v, '0000-00-00')) {
        return '-';
    }
    $ts = strtotime($v);
    return $ts ? date('d/m/Y H:i', $ts) : $v;
};
$fmtDate = static function (?string $v): string {
    $v = trim((string) ($v ?? ''));
    if ($v === '' || str_starts_with($v, '0000-00-00')) {
        return '-';
    }
    $ts = strtotime($v);
    return $ts ? date('d/m/Y', $ts) : $v;
};
$roleLabel = static function (string $code) use ($roleLabels): string {
    $code = strtolower(trim($code));
    return $roleLabels[$code] ?? strtoupper($code);
};
$errors = session()->getFlashdata('errors');
$avatarText = mb_strtoupper(mb_substr(trim((string) ($displayName ?? 'P')) ?: 'P', 0, 1));
?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert">
        <?= esc((string) session()->getFlashdata('error')) ?>
    </div>
<?php endif; ?>

<?php if (is_array($errors) && $errors !== []): ?>
    <div class="alert alert-danger" role="alert">
        <ul style="margin:0; padding-left:1.1rem;">
            <?php foreach ($errors as $err): ?>
                <li><?= esc((string) $err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert">
        <?= esc((string) session()->getFlashdata('success')) ?>
    </div>
<?php endif; ?>

<?php if (! empty($mustChangePw)): ?>
    <div class="alert alert-warning" role="alert">
        Akun ini ditandai <strong>wajib mengganti kata sandi</strong>. Silakan ubah kata sandi Anda melalui formulir di halaman ini.
    </div>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;" aria-label="Ringkasan profil">
    <div class="flex-between wrap gap-2" style="align-items:center;">
        <div style="display:flex; align-items:center; gap:1rem; min-width:0;">
            <?php if (! empty($photoUrl)): ?>
                <img src="<?= esc((string) $photoUrl) ?>" alt="Foto profil <?= esc((string) $displayName) ?>"
                     style="width:72px; height:72px; flex:0 0 72px; object-fit:cover; border-radius:50%; border:1px solid var(--border);">
            <?php else: ?>
                <span aria-hidden="true" style="width:72px; height:72px; flex:0 0 72px; display:grid; place-items:center; border-radius:50%; background:#eaf1ff; color:#155eef; font-size:1.7rem; font-weight:800;">
                    <?= esc($avatarText) ?>
                </span>
            <?php endif; ?>
            <div style="min-width:0;">
                <h2 style="margin:0; font-size:1.3rem; overflow-wrap:anywhere;"><?= esc((string) $displayName) ?></h2>
                <p style="margin:.3rem 0 0; font-size:.9rem; color:var(--text-muted);">
                    <?= esc((string) ($user['username'] ?? '-')) ?>
                    <?php if (! empty($employee['nip'])): ?>
                        &bull; NIP <?= esc((string) $employee['nip']) ?>
                    <?php endif; ?>
                </p>
                <p style="margin:.45rem 0 0;">
                    <?php foreach ($roles as $r): ?>
                        <span class="badge badge-primary"><?= esc(strtoupper((string) $r)) ?></span>
                    <?php endforeach; ?>
                    <?php if (! empty($isActive)): ?>
                        <span class="badge badge-success">Aktif</span>
                    <?php else: ?>
                        <span class="badge badge-danger">Nonaktif</span>
                    <?php endif; ?>
                    <?php if (! empty($mustChangePw)): ?>
                        <span class="badge badge-warning">Wajib Ganti Sandi</span>
                    <?php endif; ?>
                </p>
            </div>
        </div>
        <a class="btn btn-outline btn-sm" href="<?= site_url('panel/notifikasi') ?>">Buka Notifikasi</a>
    </div>
</section>

<section class="card" style="margin-bottom: 1.25rem;" aria-label="Identitas akun">
    <h3 style="margin:0 0 .9rem; font-size:1.05rem;">Identitas Akun</h3>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr><th>Item</th><th>Nilai</th></tr>
            </thead>
            <tbody>
                <tr>
                    <td>ID Pengguna</td>
                    <td><?= esc((string) ($user['id'] ?? '-')) ?></td>
                </tr>
                <tr>
                    <td>Username / NIP Login</td>
                    <td><?= esc((string) ($user['username'] ?? '-')) ?></td>
                </tr>
                <tr>
                    <td>Email</td>
                    <td><?= esc(trim((string) ($user['email'] ?? '')) !== '' ? (string) $user['email'] : '-') ?></td>
                </tr>
                <tr>
                    <td>NIP Pegawai</td>
                    <td><?= esc((string) ($employee['nip'] ?? '-')) ?></td>
                </tr>
                <tr>
                    <td>Peran Utama</td>
                    <td><?= esc($roleLabel((string) ($primaryRole ?? 'employee'))) ?> <small style="color:var(--text-muted);">(<?= esc(strtoupper((string) ($primaryRole ?? 'employee'))) ?>)</small></td>
                </tr>
                <tr>
                    <td>Semua Peran</td>
                    <td>
                        <?php if ($roles === []): ?>
                            -
                        <?php else: ?>
                            <?php foreach ($roles as $r): ?>
                                <span class="badge badge-primary"><?= esc(strtoupper((string) $r)) ?></span>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <td>Status Akun</td>
                    <td><?= ! empty($isActive) ? 'Aktif' : 'Nonaktif' ?></td>
                </tr>
                <tr>
                    <td>Terakhir Login</td>
                    <td><?= esc($fmtDateTime($user['last_login_at'] ?? null)) ?></td>
                </tr>
                <tr>
                    <td>IP Terakhir Login</td>
                    <td><?= esc(trim((string) ($user['last_login_ip'] ?? '')) !== '' ? (string) $user['last_login_ip'] : '-') ?></td>
                </tr>
                <tr>
                    <td>Dibuat Pada</td>
                    <td><?= esc($fmtDateTime($user['created_at'] ?? null)) ?></td>
                </tr>
                <tr>
                    <td>Terakhir Diperbarui</td>
                    <td><?= esc($fmtDateTime($user['updated_at'] ?? null)) ?></td>
                </tr>
            </tbody>
        </table>
    </div>
</section>

<section class="card" style="margin-bottom: 1.25rem;" aria-label="Identitas pegawai">
    <h3 style="margin:0 0 .9rem; font-size:1.05rem;">Identitas Pegawai</h3>
    <?php if ($employee): ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr><th>Item</th><th>Nilai</th></tr>
                </thead>
                <tbody>
                    <tr>
                        <td>Nama Lengkap</td>
                        <td><?= esc((string) $displayName) ?></td>
                    </tr>
                    <tr>
                        <td>NIP</td>
                        <td><?= esc((string) ($employee['nip'] ?? '-')) ?></td>
                    </tr>
                    <tr>
                        <td>Jabatan</td>
                        <td><?= esc(trim((string) ($employee['position_name'] ?? '')) !== '' ? (string) $employee['position_name'] : '-') ?></td>
                    </tr>
                    <tr>
                        <td>Unit Kerja</td>
                        <td><?= esc(trim((string) ($employee['work_unit_name'] ?? '')) !== '' ? (string) $employee['work_unit_name'] : '-') ?></td>
                    </tr>
                    <tr>
                        <td>Pangkat / Golongan Ruang</td>
                        <td><?= esc(trim((string) ($employee['rank_grade'] ?? '')) !== '' ? (string) $employee['rank_grade'] : '-') ?></td>
                    </tr>
                    <tr>
                        <td>Status Kepegawaian</td>
                        <td><?= esc(strtoupper(trim((string) ($employee['employment_type'] ?? '')) ?: '-')) ?></td>
                    </tr>
                    <tr>
                        <td>TMT CPNS / PPPK</td>
                        <td><?= esc($fmtDate($employee['appointment_date'] ?? null)) ?></td>
                    </tr>
                    <tr>
                        <td>Akhir Kontrak (PPPK)</td>
                        <td><?= esc($fmtDate($employee['contract_end_date'] ?? null)) ?></td>
                    </tr>
                    <tr>
                        <td>Peran Sistem Pegawai</td>
                        <td><?= esc($roleLabel((string) ($employee['system_role'] ?? ''))) ?></td>
                    </tr>
                    <tr>
                        <td>Status Pegawai</td>
                        <td><?= ! empty($employee['emp_is_active']) ? 'Aktif' : 'Nonaktif' ?></td>
                    </tr>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <p style="margin:0; color:var(--text-muted);">
            Akun ini belum terhubung ke data pegawai (<code>employees</code>). Hubungi administrator atau verifikator SDM bila data Anda belum tampil.
        </p>
    <?php endif; ?>
</section>

<section class="card" style="margin-bottom: 1.25rem;" aria-label="Perangkat dan notifikasi push">
    <h3 style="margin:0 0 .9rem; font-size:1.05rem;">Perangkat &amp; Notifikasi Push</h3>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr><th>Item</th><th>Nilai</th></tr>
            </thead>
            <tbody>
                <tr>
                    <td>Status Push FCM (Utama)</td>
                    <td>
                        <?php if (($fcmTokenMask ?? '') !== ''): ?>
                            <span class="badge badge-success">Terdaftar</span>
                        <?php else: ?>
                            <span class="badge badge-warning">Belum Terdaftar</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <td><code>fcm_token</code> (ter-sensor)</td>
                    <td>
                        <?php if (($fcmTokenMask ?? '') !== ''): ?>
                            <code style="overflow-wrap:anywhere;"><?= esc((string) $fcmTokenMask) ?></code>
                        <?php else: ?>
                            - <small style="color:var(--text-muted);">(belum ada perangkat yang opt-in FCM)</small>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <td>Konfigurasi Server FCM</td>
                    <td>
                        <?php if (! empty($fcmReady)): ?>
                            <span class="badge badge-success">Aktif</span>
                        <?php else: ?>
                            <span class="badge badge-secondary">Belum Dikonfigurasi</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <td>Status Push OneSignal (Cadangan)</td>
                    <td>
                        <?php if ($onesignalId !== ''): ?>
                            <span class="badge badge-success">Terdaftar</span>
                        <?php else: ?>
                            <span class="badge badge-warning">Belum Terdaftar</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <td><code>onesignal_id</code> (Player ID)</td>
                    <td>
                        <?php if ($onesignalId !== ''): ?>
                            <code style="overflow-wrap:anywhere;"><?= esc((string) $onesignalId) ?></code>
                        <?php else: ?>
                            - <small style="color:var(--text-muted);">(belum ada perangkat yang opt-in)</small>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <td>Konfigurasi Server OneSignal</td>
                    <td>
                        <?php if (! empty($onesignalReady)): ?>
                            <span class="badge badge-success">Aktif</span>
                        <?php else: ?>
                            <span class="badge badge-secondary">Belum Dikonfigurasi</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <td>Notifikasi Belum Dibaca</td>
                    <td>
                        <?= (int) ($unreadCount ?? 0) ?>
                        &bull; <a href="<?= site_url('panel/notifikasi') ?>">Buka kotak masuk</a>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
    <?php if (($fcmTokenMask ?? '') !== ''): ?>
    <div style="margin-top: 1rem;">
        <form method="post" action="<?= site_url('panel/profil/uji-fcm') ?>" style="display: inline;">
            <?= csrf_field() ?>
            <button class="btn btn-primary btn-sm" type="submit">Kirim Uji Notifikasi FCM ke Perangkat Ini</button>
        </form>
        <span style="font-size: 0.85rem; color: var(--text-muted);">Push uji dikirim ke token FCM perangkat terakhir Anda.</span>
    </div>
    <?php endif; ?>
    <p style="margin:.85rem 0 0; font-size:.88rem; color:var(--text-muted);">
        Urutan pengiriman push sekarang: <strong>FCM dulu</strong>, lalu OneSignal sebagai cadangan server.
        <code>fcm_token</code> adalah token Firebase perangkat terakhir yang menekan
        <strong>Aktifkan Push FCM</strong> pada halaman Notifikasi — ditampilkan ter-sensor karena
        merupakan kredensial perangkat. <code>onesignal_id</code> adalah Player ID cadangan.
        Nilai-nilai ini hanya milik akun Anda dan hanya tampil di profil Anda sendiri.
        Pendaftaran dan penghapusan perangkat dilakukan di
        <a href="<?= site_url('panel/notifikasi') ?>">halaman Notifikasi</a>; push hanya bekerja bila situs dibuka lewat HTTPS dan izin notifikasi browser diberikan.
    </p>
</section>

<section class="card" aria-label="Ganti kata sandi">
    <h3 style="margin:0 0 .4rem; font-size:1.05rem;">Ganti Kata Sandi</h3>
    <p style="margin:0 0 1rem; font-size:.88rem; color:var(--text-muted);">
        Kata sandi baru minimal 8 karakter dan tidak boleh sama dengan kata sandi saat ini.
        Setelah berhasil diubah, status wajib ganti sandi pada akun Anda akan dicabut.
    </p>

    <form method="post" action="<?= site_url('panel/profil/ganti-sandi') ?>">
        <?= csrf_field() ?>

        <div class="form-group">
            <label class="form-label" for="current_password">Kata Sandi Saat Ini *</label>
            <input class="form-control" id="current_password" name="current_password" type="password"
                   autocomplete="current-password" required>
        </div>

        <div class="form-group">
            <label class="form-label" for="new_password">Kata Sandi Baru *</label>
            <input class="form-control" id="new_password" name="new_password" type="password"
                   autocomplete="new-password" minlength="8" required>
        </div>

        <div class="form-group">
            <label class="form-label" for="confirm_password">Konfirmasi Kata Sandi Baru *</label>
            <input class="form-control" id="confirm_password" name="confirm_password" type="password"
                   autocomplete="new-password" minlength="8" required>
        </div>

        <button class="btn btn-primary" type="submit">Ubah Kata Sandi</button>
    </form>
</section>

<?= $this->endSection() ?>

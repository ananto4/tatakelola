<?= $this->extend('layouts/install') ?>

<?= $this->section('content') ?>
<?php
$step = 'form';
$old = $old ?? [];
$errors = $errors ?? [];
$val = static function (string $key, string $default = '') use ($old): string {
    $v = trim((string) ($old[$key] ?? ''));
    return $v !== '' ? $v : $default;
};
$err = static function (string $key) use ($errors): string {
    return isset($errors[$key]) ? '<div class="field-error">' . esc((string) $errors[$key]) . '</div>' : '';
};
?>

<?php if (! empty($errors['install'])): ?>
    <div class="alert alert-danger" role="alert" style="margin-bottom:1rem;"><?= esc((string) $errors['install']) ?></div>
<?php endif; ?>

<form method="post" action="<?= site_url('install/run') ?>" id="installForm">
    <?= csrf_field() ?>

    <div class="install-card" style="margin-bottom:1rem;">
        <h2 style="margin-top:0;">Database</h2>
        <div class="grid2">
            <div class="form-group">
                <label class="form-label" for="db_host">Hostname *</label>
                <input class="form-control" id="db_host" name="db_host" value="<?= esc($val('db_host', 'localhost'), 'attr') ?>" required>
                <?= $err('db_host') ?>
            </div>
            <div class="form-group">
                <label class="form-label" for="db_port">Port *</label>
                <input class="form-control" id="db_port" name="db_port" type="number" min="1" max="65535" value="<?= esc($val('db_port', '3306'), 'attr') ?>" required>
                <?= $err('db_port') ?>
            </div>
            <div class="form-group">
                <label class="form-label" for="db_database">Nama Database *</label>
                <input class="form-control" id="db_database" name="db_database" value="<?= esc($val('db_database'), 'attr') ?>" required>
                <?= $err('db_database') ?>
            </div>
            <div class="form-group">
                <label class="form-label" for="db_prefix">Prefix Tabel (opsional)</label>
                <input class="form-control" id="db_prefix" name="db_prefix" value="<?= esc($val('db_prefix'), 'attr') ?>">
                <?= $err('db_prefix') ?>
            </div>
            <div class="form-group">
                <label class="form-label" for="db_username">Username *</label>
                <input class="form-control" id="db_username" name="db_username" value="<?= esc($val('db_username'), 'attr') ?>" required autocomplete="off">
                <?= $err('db_username') ?>
            </div>
            <div class="form-group">
                <label class="form-label" for="db_password">Kata Sandi Database</label>
                <input class="form-control" id="db_password" name="db_password" type="password" value="" autocomplete="new-password">
            </div>
        </div>
        <label style="display:flex; gap:.5rem; align-items:flex-start; margin-top:.6rem;">
            <input type="checkbox" name="db_create" value="1" checked style="margin-top:.2rem;">
            <span>Buat database bila belum ada (memerlukan hak CREATE pada user database)</span>
        </label>
        <div class="install-actions" style="margin-top:.8rem;">
            <button class="btn btn-outline" type="button" id="testDbBtn">Tes Koneksi Database</button>
            <span id="testDbResult" style="align-self:center; font-size:.88rem;"></span>
        </div>
    </div>

    <div class="install-card" style="margin-bottom:1rem;">
        <h2 style="margin-top:0;">Akun Administrator</h2>
        <p style="color:var(--text-muted); margin-top:.3rem; font-size:.88rem;">
            Akun ini menjadi admin pertama. Kata sandi wajib diganti saat login pertama.
        </p>
        <div class="grid2">
            <div class="form-group">
                <label class="form-label" for="admin_name">Nama Lengkap *</label>
                <input class="form-control" id="admin_name" name="admin_name" value="<?= esc($val('admin_name'), 'attr') ?>" required>
                <?= $err('admin_name') ?>
            </div>
            <div class="form-group">
                <label class="form-label" for="admin_nip">NIP (opsional)</label>
                <input class="form-control" id="admin_nip" name="admin_nip" value="<?= esc($val('admin_nip'), 'attr') ?>">
                <?= $err('admin_nip') ?>
            </div>
            <div class="form-group">
                <label class="form-label" for="admin_username">Username *</label>
                <input class="form-control" id="admin_username" name="admin_username" value="<?= esc($val('admin_username'), 'attr') ?>" required autocomplete="off">
                <?= $err('admin_username') ?>
            </div>
            <div class="form-group">
                <label class="form-label" for="admin_email">Email *</label>
                <input class="form-control" id="admin_email" name="admin_email" type="email" value="<?= esc($val('admin_email'), 'attr') ?>" required>
                <?= $err('admin_email') ?>
            </div>
            <div class="form-group">
                <label class="form-label" for="admin_password">Kata Sandi *</label>
                <input class="form-control" id="admin_password" name="admin_password" type="password" required minlength="8" autocomplete="new-password">
                <?= $err('admin_password') ?>
            </div>
            <div class="form-group">
                <label class="form-label" for="admin_password_confirm">Konfirmasi Kata Sandi *</label>
                <input class="form-control" id="admin_password_confirm" name="admin_password_confirm" type="password" required minlength="8" autocomplete="new-password">
                <?= $err('admin_password_confirm') ?>
            </div>
        </div>
    </div>

    <div class="install-card" style="margin-bottom:1rem;">
        <h2 style="margin-top:0;">Pengaturan Satuan Kerja</h2>
        <div class="grid2">
            <div class="form-group">
                <label class="form-label" for="institution_name">Nama Resmi Satuan Kerja *</label>
                <input class="form-control" id="institution_name" name="institution_name" value="<?= esc($val('institution_name'), 'attr') ?>" placeholder="Contoh: Pengadilan Agama Sengkang" required>
                <?= $err('institution_name') ?>
            </div>
            <div class="form-group">
                <label class="form-label" for="app_name">Nama Aplikasi</label>
                <input class="form-control" id="app_name" name="app_name" value="<?= esc($val('app_name', 'Tata Kelola'), 'attr') ?>">
                <?= $err('app_name') ?>
            </div>
            <div class="form-group">
                <label class="form-label" for="address">Alamat Satuan Kerja</label>
                <input class="form-control" id="address" name="address" value="<?= esc($val('address'), 'attr') ?>">
                <?= $err('address') ?>
            </div>
            <div class="form-group">
                <label class="form-label" for="form_city">Kota (kop formulir)</label>
                <input class="form-control" id="form_city" name="form_city" value="<?= esc($val('form_city'), 'attr') ?>" placeholder="Contoh: Sengkang">
                <?= $err('form_city') ?>
            </div>
            <div class="form-group">
                <label class="form-label" for="form_paper">Ukuran Kertas Formulir &amp; Surat Izin</label>
                <select class="form-control" id="form_paper" name="form_paper">
                    <option value="A4" <?= $val('form_paper', 'A4') === 'A4' ? 'selected' : '' ?>>A4</option>
                    <option value="F4" <?= $val('form_paper') === 'F4' ? 'selected' : '' ?>>F4 / Folio</option>
                </select>
                <?= $err('form_paper') ?>
            </div>
            <div class="form-group">
                <label class="form-label" for="environment">Mode Aplikasi</label>
                <select class="form-control" id="environment" name="environment">
                    <option value="production" <?= $val('environment', 'production') === 'production' ? 'selected' : '' ?>>Production (disarankan)</option>
                    <option value="development" <?= $val('environment') === 'development' ? 'selected' : '' ?>>Development (debug aktif)</option>
                </select>
                <?= $err('environment') ?>
            </div>
            <div class="form-group" style="grid-column:1/-1;">
                <label class="form-label" for="base_url">URL Dasar Aplikasi (baseURL)</label>
                <input class="form-control" id="base_url" name="base_url" value="<?= esc($val('base_url', (string) ($baseUrlSuggestion ?? '')), 'attr') ?>">
                <div class="req-hint">Otomatis terdeteksi dari alamat yang dipakai membuka wizard. Ubah bila aplikasi dipublikasikan lewat domain lain.</div>
                <?= $err('base_url') ?>
            </div>
        </div>
        <label style="display:flex; gap:.5rem; align-items:flex-start; margin-top:.8rem;">
            <input type="checkbox" name="seed_organization" value="1" style="margin-top:.2rem;">
            <span>Seed struktur organisasi bawaan (9 unit + 14 jabatan, untuk Pengadilan Agama Sengkang)</span>
        </label>
    </div>

    <div class="install-card">
        <p style="margin-top:0; color:var(--text-muted); font-size:.9rem;">
            Sekali klik: koneksi database dites, <code>.env</code> dibuat, lalu halaman berikutnya
            menjalankan migrasi dan seed. Wizard tidak dapat dibuka lagi setelah selesai.
        </p>
        <div class="install-actions" style="margin-top:.4rem;">
            <button class="btn btn-primary" type="submit" id="installBtn">Install Sekarang</button>
            <a class="btn btn-outline" href="<?= site_url('install') ?>">Kembali ke Pemeriksaan</a>
        </div>
    </div>
</form>

<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function () {
    var btn = document.getElementById('testDbBtn');
    var out = document.getElementById('testDbResult');
    var form = document.getElementById('installForm');
    if (!btn || !form) { return; }

    btn.addEventListener('click', function () {
        out.textContent = 'Menguji koneksi...';
        out.style.color = '';
        var fd = new FormData(form);
        fd.set('db_password', document.getElementById('db_password').value || '');
        fetch('<?= site_url('install/tes-db') ?>', {
            method: 'POST',
            body: fd,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (r) {
            // Token CSRF diregenerasi setiap POST: ambil yang baru dari
            // header respons agar submit utama tidak ditolak 403.
            var fresh = r.headers.get('X-CSRF-TOKEN');
            var tname = r.headers.get('X-CSRF-TOKEN-NAME') || 'csrf_test_name';
            if (fresh) {
                var hidden = form.querySelector('input[name="' + tname + '"]');
                if (hidden) { hidden.value = fresh; }
            }
            return r.json();
        }).then(function (data) {
            out.textContent = data.message || (data.ok ? 'Berhasil.' : 'Gagal.');
            out.style.color = data.ok ? '#137333' : '#b3261e';
        }).catch(function () {
            out.textContent = 'Gagal menghubungi server instalasi.';
            out.style.color = '#b3261e';
        });
    });

    form.addEventListener('submit', function () {
        var submit = document.getElementById('installBtn');
        if (submit) {
            submit.disabled = true;
            submit.textContent = 'Memproses instalasi...';
        }
    });
})();
</script>
<?= $this->endSection() ?>

<?= $this->extend('layouts/install') ?>

<?= $this->section('content') ?>
<?php $step = 'done'; ?>

<div class="install-card" style="text-align:center;">
    <h2 style="margin-top:0; color:#137333;">Aplikasi siap digunakan</h2>
    <p style="color:var(--text-muted); max-width:520px; margin:.4rem auto 1.2rem;">
        Database telah dimigrasi dan di-seed. File <code>.env</code> sudah terbentuk dengan permission aman.
        Wizard instalasi kini tertutup permanen.
    </p>
    <a class="btn btn-primary" href="<?= site_url('login') ?>">Masuk ke Aplikasi</a>
    <div style="margin-top:1rem; font-size:.85rem; color:var(--text-muted);">
        Login pertama: gunakan akun administrator dari formulir instalasi,
        lalu segera ganti kata sandinya.
    </div>
</div>

<?= $this->endSection() ?>

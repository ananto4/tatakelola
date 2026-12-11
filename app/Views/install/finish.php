<?= $this->extend('layouts/install') ?>

<?= $this->section('content') ?>
<?php $step = 'finish'; ?>

<div class="install-card">
    <?php if ($error !== null && $error !== ''): ?>
        <h2 style="margin-top:0; color:#b3261e;">Instalasi belum selesai</h2>
        <div class="alert alert-danger" role="alert"><?= esc((string) $error) ?></div>
        <p style="color:var(--text-muted);">
            Jangan panik: file <code>.env</code> sudah terbentuk dan migrasi/seed bersifat idempotent.
            Tekan tombol di bawah untuk melanjutkan dari titik gagal.
        </p>
        <div class="install-actions">
            <a class="btn btn-primary" href="<?= site_url('install/finish?token=' . $token) ?>">Coba Lanjutkan Instalasi</a>
        </div>
    <?php elseif (!empty($result)): ?>
        <h2 style="margin-top:0; color:#137333;">Instalasi selesai</h2>
        <table class="req-table">
            <tbody>
                <tr><th style="width:38%;">Batch migrasi terakhir</th><td><?= esc((string) ($result['migrated'] ?? '-')) ?></td></tr>
                <tr><th>Seed dijalankan</th><td><?= esc(implode(', ', (array) ($result['seeded'] ?? []))) ?></td></tr>
                <tr><th>Akun administrator</th><td><?= esc((string) ($adminUsername ?? '')) ?> (wajib ganti kata sandi saat login pertama)</td></tr>
            </tbody>
        </table>
        <div class="install-actions">
            <a class="btn btn-primary" href="<?= site_url('install/selesai') ?>">Selesai — ke Halaman Masuk</a>
        </div>
    <?php else: ?>
        <h2 style="margin-top:0;">Memproses…</h2>
        <p style="color:var(--text-muted);">Mohon tunggu, migrasi dan seed sedang berjalan.</p>
    <?php endif; ?>
</div>

<?= $this->endSection() ?>

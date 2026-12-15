<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#102b46">
    <title><?= esc($title ?? ('Buku Tamu — ' . app_name())) ?></title>
    <link rel="stylesheet" href="<?= base_url('assets/css/tatakelola.css') ?>">
    <style>
        .guest-shell { max-width: 560px; margin: 0 auto; padding: 2.5rem 1rem; text-align: center; }
    </style>
</head>
<body>
<main class="guest-shell">
    <section class="card">
        <h1 style="margin: 0 0 0.5rem; font-size: 1.35rem; color: var(--success, #137333);">Data Terkirim</h1>
        <?php if (session()->getFlashdata('success')): ?>
            <p style="margin: 0 0 1rem;"><?= esc((string) session()->getFlashdata('success')) ?></p>
        <?php else: ?>
            <p style="margin: 0 0 1rem; color: var(--text-muted);">Data kunjungan Anda telah tercatat. Silakan menunggu dipanggil petugas.</p>
        <?php endif; ?>
        <p style="margin: 0; font-size: 0.88rem; color: var(--text-muted);">Anda dapat menutup halaman ini dan melapor ke meja petugas.</p>
    </section>
</main>
</body>
</html>

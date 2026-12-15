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
        <h1 style="margin: 0 0 0.5rem; font-size: 1.35rem;">Buku Tamu Belum Aktif</h1>
        <p style="color: var(--text-muted); margin: 0;">
            Form buku tamu digital sedang tidak dibuka. Silakan lapor langsung ke petugas di meja resepsionis,
            atau coba lagi setelah QR baru ditempel.
        </p>
    </section>
</main>
</body>
</html>

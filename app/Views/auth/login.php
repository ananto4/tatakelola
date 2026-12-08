<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk — Tata Kelola</title>
    <link rel="stylesheet" href="<?= base_url('assets/css/tatakelola.css') ?>">
</head>
<body class="auth-page">

<main class="auth-card">
    <div style="margin-bottom: 1.5rem;">
        <a class="brand" href="<?= site_url('/') ?>" style="margin-bottom: 0.85rem;">
            <span class="brand-mark">TK</span>
            <span>Tata Kelola</span>
        </a>
        <h1 style="margin: 0 0 0.25rem; font-size: 1.4rem;">Masuk ke Portal</h1>
        <p style="margin: 0; color: var(--text-muted); font-size: 0.9rem;">Gunakan NIP atau nama pengguna yang terdaftar.</p>
    </div>

    <?php if (session()->getFlashdata('error')): ?>
        <div class="alert alert-danger" role="alert">
            <?= esc((string) session()->getFlashdata('error')) ?>
        </div>
    <?php endif; ?>

    <form action="<?= site_url('login') ?>" method="post">
        <?= csrf_field() ?>

        <div class="form-group">
            <label class="form-label" for="username">NIP / Username</label>
            <input class="form-control" id="username" name="username" type="text" value="<?= esc((string) old('username'), 'attr') ?>" required autofocus autocomplete="username">
        </div>

        <div class="form-group">
            <label class="form-label" for="password">Kata Sandi</label>
            <input class="form-control" id="password" name="password" type="password" required autocomplete="current-password">
        </div>

        <button class="btn btn-primary btn-block" type="submit" style="margin-top: 0.5rem;">Masuk</button>
    </form>

    <div style="margin-top: 1.25rem; text-align: center; font-size: 0.86rem;">
        <a href="<?= site_url('/') ?>">&larr; Kembali ke Beranda</a>
    </div>
</main>

</body>
</html>
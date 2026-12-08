<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Tata Kelola - CodeIgniter 4</title>
    <style>
        body { font-family: system-ui, sans-serif; max-width: 720px; margin: 3rem auto; padding: 0 1rem; line-height: 1.6; }
        .card { border: 1px solid #ddd; border-radius: 8px; padding: 1.5rem; }
        .btn { display: inline-block; padding: .55rem 1rem; background: #0d6efd; color: #fff; text-decoration: none; border-radius: 6px; }
    </style>
</head>
<body>
    <div class="card">
        <h1>Aplikasi Tata Kelola</h1>
        <p>Starter CodeIgniter 4 dengan mekanisme pembaruan bertanda tangan dari GitHub.</p>
        <p><strong>Versi Terpasang:</strong> <?= esc($local['name']) ?> (Build #<?= esc((string) $local['build']) ?>)</p>
        <a class="btn" href="<?= site_url('updater') ?>">Cek Pembaruan Aplikasi</a>
    </div>
</body>
</html>
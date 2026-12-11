<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Update Aplikasi - Tata Kelola</title>
    <style>
        body { font-family: system-ui, sans-serif; max-width: 760px; margin: 3rem auto; padding: 0 1rem; line-height: 1.6; }
        .card { border: 1px solid #ddd; border-radius: 8px; padding: 1.5rem; margin-bottom: 1rem; }
        .alert { padding: .85rem 1rem; border-radius: 6px; margin-bottom: 1rem; }
        .alert-ok { background: #d1e7dd; color: #0f5132; }
        .alert-err { background: #f8d7da; color: #842029; }
        .btn { padding: .6rem 1.1rem; background: #198754; color: #fff; border: 0; border-radius: 6px; cursor: pointer; }
    </style>
</head>
<body>
    <p><a href="<?= site_url('/') ?>">&larr; Kembali ke Beranda</a></p>

    <?php if (session()->getFlashdata('message')): ?>
        <div class="alert alert-ok"><?= esc(session()->getFlashdata('message')) ?></div>
    <?php endif; ?>

    <?php if (session()->getFlashdata('error')): ?>
        <div class="alert alert-err"><?= esc(session()->getFlashdata('error')) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert alert-err"><?= esc($error) ?></div>
    <?php endif; ?>

    <div class="card">
        <h2>Pembaruan Sistem</h2>
        <p><strong>Versi Lokal:</strong> <?= esc($local['name']) ?> (Build #<?= esc((string) $local['build']) ?>)</p>

        <?php if ($status): ?>
            <p><strong>Versi Terbaru di GitHub:</strong> <?= esc($status['remote']['name'] ?? '-') ?> (Build #<?= esc((string) ($status['remote']['build'] ?? 0)) ?>)</p>

            <?php if ($status['has_update']): ?>
                <h3>Catatan Perubahan:</h3>
                <ul>
                    <?php foreach ($status['changelog'] as $rel): ?>
                        <li>
                            <strong>v<?= esc($rel['name']) ?></strong> (<?= esc($rel['version']) ?>):
                            <?= esc($rel['notes']) ?>
                        </li>
                    <?php endforeach; ?>
                </ul>

                <form method="post" action="<?= site_url('updater/run') ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn" onclick="return confirm('Pasang pembaruan sekarang?')">
                        Pasang Pembaruan Sekarang
                    </button>
                </form>
            <?php else: ?>
                <p>Sistem sudah berada pada versi paling baru.</p>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</body>
</html>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Verifikasi BMN — <?= esc((string) $institutionName) ?></title>
    <link rel="stylesheet" href="<?= base_url('assets/css/tatakelola.css') ?>">
</head>
<body class="auth-page">

<main class="auth-card" style="max-width: 560px;">
    <div style="margin-bottom: 1.25rem;">
        <div class="brand" style="justify-content:center;">
            <?php $logoUrl = institution_logo_url(); ?>
            <?php if ($logoUrl !== ''): ?>
                <img src="<?= esc($logoUrl) ?>" alt="" style="width:38px; height:38px; object-fit:contain;" aria-hidden="true">
            <?php else: ?>
                <span class="brand-mark"><?= esc(app_short_name()) ?></span>
            <?php endif; ?>
            <span><?= esc((string) $institutionName) ?></span>
        </div>
        <h1 style="margin: 1rem 0 0; color: var(--text-muted); font-size: 1rem; font-weight: 600; text-align:center;">Verifikasi Kartu Perawatan BMN</h1>
    </div>

    <?php if ($result === 'VALID' && ! empty($asset)): ?>
        <div class="alert alert-success" role="status" style="text-align:center;">
            <strong>DATA BMN DITEMUKAN</strong>
        </div>
        <p style="font-size:.82rem; color: var(--text-muted); text-align:center; margin:0 0 0.5rem;">
            Data di bawah ini adalah data terkini dari sistem resmi <?= esc(app_name()) ?>.
        </p>
        <dl style="display:grid; grid-template-columns: 150px 1fr; gap: .45rem .9rem; margin: 1rem 0; font-size: .94rem;">
            <dt style="color: var(--text-muted);">Kode BMN</dt>
            <dd style="margin:0; font-weight:600;"><code><?= esc((string) $asset['asset_code']) ?></code></dd>

            <dt style="color: var(--text-muted);">Nama Barang</dt>
            <dd style="margin:0;"><?= esc((string) $asset['name']) ?></dd>

            <dt style="color: var(--text-muted);">Kategori</dt>
            <dd style="margin:0;"><?= esc((string) $categoryLabel) ?><?= ! empty($detailLine) ? ' &bull; ' . esc((string) $detailLine) : '' ?></dd>

            <dt style="color: var(--text-muted);">Kondisi</dt>
            <dd style="margin:0;"><?= esc((string) $conditionLabel) ?></dd>

            <dt style="color: var(--text-muted);">Ruangan</dt>
            <dd style="margin:0;"><?= esc((string) ($asset['room_name'] ?? '') ?: '-') ?></dd>

            <dt style="color: var(--text-muted);">Penanggung Jawab</dt>
            <dd style="margin:0;"><?= esc((string) ($picName ?? '-')) ?></dd>
        </dl>

        <?php if ($maintenances !== []): ?>
            <h2 style="font-size:.95rem; margin:1rem 0 .5rem;">Perawatan Terakhir</h2>
            <ul style="margin:0; padding-left:1.2rem; font-size:.9rem;">
                <?php foreach ($maintenances as $m): ?>
                    <li style="margin-bottom:.35rem;">
                        <strong><?= esc($formatDate((string) ($m['maintained_date'] ?? ''))) ?></strong>
                        — <?= esc((string) $maintenanceTypeLabel((string) ($m['type'] ?? ''))) ?>:
                        <?= esc((string) ($m['description'] ?? '')) ?>
                        <?php if (! empty($m['technician'])): ?><span style="color: var(--text-muted);">(<?= esc((string) $m['technician']) ?>)</span><?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

    <?php else: ?>
        <div class="alert alert-danger" role="status" style="text-align:center;">
            <strong>KODE TIDAK DITEMUKAN</strong>
        </div>
        <p style="font-size:.94rem;">
            Kode verifikasi yang Anda pindai tidak terdaftar di sistem kami. Pastikan Anda memindai QR
            dari kartu perawatan BMN asli, atau hubungi <?= esc((string) $institutionName) ?>.
        </p>
    <?php endif; ?>
</main>

</body>
</html>

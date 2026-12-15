<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>QR Buku Tamu — <?= esc((string) ($institution['name'] ?? 'Instansi')) ?></title>
    <link rel="stylesheet" href="<?= base_url('assets/css/tatakelola.css') ?>">
    <style>
        @page { size: A4 portrait; margin: 14mm; }
        body { background: #eef1f5; }
        .qr-print { background: #fff; max-width: 640px; margin: 0 auto; padding: 28px 24px; border: 2px solid #111; text-align: center; }
        .inst-name { font-size: 19px; font-weight: 700; text-transform: uppercase; }
        .inst-addr { font-size: 13px; color: #555; }
        .qr-title { font-size: 26px; font-weight: 700; margin: 14px 0 4px; }
        .qr-sub { font-size: 14px; color: #444; }
        .qr-img { width: 300px; height: 300px; margin: 18px auto 6px; }
        .qr-url { font-size: 11px; color: #555; word-break: break-all; margin-top: 8px; }
        .qr-exp { font-size: 12px; color: #b3261e; margin-top: 6px; }
        .toolbar { max-width: 640px; margin: 0 auto 12px; display: flex; gap: 8px; flex-wrap: wrap; }
        @media print {
            body { background: #fff; }
            .toolbar, .no-print { display: none !important; }
            .qr-print { border: 2px solid #111; max-width: none; margin: 0; }
        }
    </style>
</head>
<body style="padding: 16px;">
    <div class="toolbar no-print">
        <a class="btn btn-outline btn-sm" href="<?= site_url('panel/buku-tamu') ?>">&larr; Kembali ke Buku Tamu</a>
        <button class="btn btn-primary btn-sm" type="button" onclick="window.print()">Cetak / Simpan PDF</button>
    </div>

    <main class="qr-print">
        <div class="inst-name"><?= esc((string) ($institution['name'] ?? 'Instansi')) ?></div>
        <?php if (! empty($institution['address'])): ?>
            <div class="inst-addr"><?= esc((string) $institution['address']) ?></div>
        <?php endif; ?>
        <?php if (! empty($institution['city'])): ?>
            <div class="inst-addr"><?= esc((string) $institution['city']) ?></div>
        <?php endif; ?>

        <div class="qr-title">BUKU TAMU DIGITAL</div>
        <div class="qr-sub">
            Pindai QR code ini untuk mengisi buku tamu.<br>
            Posisi Anda harus berada di lingkungan kantor (radius 100 meter).
        </div>

        <div style="margin-top: 6px;">
            <?php if (! empty($qrDataUri)): ?>
                <img class="qr-img" src="<?= $qrDataUri ?>" alt="QR Buku Tamu">
            <?php else: ?>
                <div class="qr-img" style="border:2px solid #111; display:flex; align-items:center; justify-content:center; color:#64748b; font-size:13px;">QR tidak tersedia</div>
            <?php endif; ?>
        </div>

        <div class="qr-url"><?= esc((string) $publicUrl) ?></div>
        <div class="qr-exp">Tautan aktif sampai: <?= esc((string) $expiresLabel) ?> — setelah itu minta petugas mengaktifkan kembali.</div>
    </main>
</body>
</html>

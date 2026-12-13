<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kartu Perawatan BMN — <?= esc((string) $institution['name']) ?></title>
    <link rel="stylesheet" href="<?= base_url('assets/css/tatakelola.css') ?>">
    <style>
        @page { size: A5 landscape; margin: 10mm; }
        body { background: #eef1f5; }
        .card-print { background: #fff; max-width: 760px; margin: 0 auto; padding: 18px 20px; border: 1px solid #cbd5e1; }
        .kop { border-bottom: 2px solid #111; padding-bottom: 6px; margin-bottom: 8px; }
        .kop-table { width: 100%; border-collapse: collapse; }
        .inst-name { font-size: 15px; font-weight: 700; text-transform: uppercase; }
        .inst-addr { font-size: 11px; color: #555; }
        h1 { font-size: 14px; text-align: center; margin: 4px 0 8px; }
        .layout { display: flex; gap: 12px; }
        .photo { width: 160px; height: 120px; object-fit: cover; border-radius: 6px; border: 1px solid #e5e7eb; }
        .photo-empty { width: 160px; height: 120px; border: 1px dashed #94a3b8; color: #64748b; font-size: 12px; display: flex; align-items: center; justify-content: center; text-align: center; border-radius: 6px; }
        table.data { width: 100%; border-collapse: collapse; font-size: 13px; }
        table.data td { padding: 3px 6px; border-bottom: 1px dotted #cbd5e1; vertical-align: top; }
        table.data td.k { width: 140px; color: #475569; font-weight: 700; }
        .qr-box { text-align: center; }
        .qr-box img { width: 110px; height: 110px; }
        .qr-url { font-size: 9px; color: #64748b; word-break: break-all; margin-top: 4px; max-width: 130px; }
        table.hist { width: 100%; border-collapse: collapse; font-size: 12px; margin-top: 6px; }
        table.hist th, table.hist td { border: 1px solid #94a3b8; padding: 4px 6px; vertical-align: top; text-align: left; }
        table.hist th { background: #e2e8f0; }
        .toolbar { max-width: 760px; margin: 0 auto 10px; display: flex; gap: 8px; flex-wrap: wrap; }
        @media print {
            body { background: #fff; }
            .toolbar, .no-print { display: none !important; }
            .card-print { border: none; max-width: none; padding: 0; }
        }
    </style>
</head>
<body style="padding: 16px;">
    <div class="toolbar no-print">
        <a class="btn btn-outline btn-sm" href="<?= site_url('panel/bmn/' . (int) $asset['id']) ?>">&larr; Kembali ke Detail</a>
        <button class="btn btn-primary btn-sm" type="button" onclick="window.print()">Cetak</button>
        <a class="btn btn-outline btn-sm" href="<?= site_url('panel/bmn/' . (int) $asset['id'] . '/kartu/pdf') ?>">Unduh PDF A5</a>
    </div>

    <main class="card-print">
        <div class="kop">
            <table class="kop-table">
                <tr>
                    <td style="width:52px; vertical-align:middle;">
                        <?php if (! empty($institution['logo_path'])): ?>
                            <img src="<?= site_url('pengaturan/logo') ?>" alt="" style="height:40px; max-width:52px; object-fit:contain;">
                        <?php endif; ?>
                    </td>
                    <td style="vertical-align:middle; text-align:left;">
                        <div class="inst-name"><?= esc((string) ($institution['name'] ?: 'Satuan Kerja')) ?></div>
                        <?php if (! empty($institution['address'])): ?><div class="inst-addr"><?= esc((string) $institution['address']) ?></div><?php endif; ?>
                    </td>
                </tr>
            </table>
        </div>

        <h1>KARTU PERAWATAN BMN</h1>

        <div class="layout">
            <div>
                <?php if (! empty($photoDataUri)): ?>
                    <img class="photo" src="<?= $photoDataUri ?>" alt="Foto BMN">
                <?php else: ?>
                    <div class="photo-empty">Tidak ada foto</div>
                <?php endif; ?>
            </div>

            <div style="flex:1;">
                <table class="data">
                    <tr><td class="k">Kode BMN</td><td><code><?= esc((string) $asset['asset_code']) ?></code></td></tr>
                    <tr><td class="k">Nama Barang</td><td><strong><?= esc((string) $asset['name']) ?></strong></td></tr>
                    <tr><td class="k">Kategori</td><td><?= esc((string) ($asset['category_label'] ?? '')) ?></td></tr>
                    <tr><td class="k">Merek / Tipe</td><td><?= esc(trim((string) ($asset['brand'] ?? '') . ' ' . (string) ($asset['model_type'] ?? '')) ?: '-') ?></td></tr>
                    <tr><td class="k">Detail</td><td><?= esc((string) ($asset['detail_line'] ?? '') ?: '-') ?></td></tr>
                    <tr><td class="k">Tahun Perolehan</td><td><?= esc((string) ($asset['year_acquired'] ?? '') ?: '-') ?></td></tr>
                    <tr><td class="k">Kondisi</td><td><?= esc((string) ($asset['condition_label'] ?? '')) ?></td></tr>
                    <tr><td class="k">Ruangan</td><td><?= esc((string) ($asset['room_name'] ?? '') ?: '-') ?></td></tr>
                    <tr><td class="k">Penanggung Jawab</td><td><?= esc((string) ($asset['pic_display_name'] ?? '') ?: '-') ?></td></tr>
                </table>
            </div>

            <div class="qr-box">
                <?php if (! empty($qrDataUri)): ?>
                    <img src="<?= $qrDataUri ?>" alt="QR Verifikasi">
                <?php else: ?>
                    <div style="width:110px;height:110px;border:1px dashed #94a3b8;display:flex;align-items:center;justify-content:center;color:#64748b;font-size:11px;">QR tidak tersedia</div>
                <?php endif; ?>
                <div class="qr-url"><?= esc((string) $verifyUrl) ?></div>
                <div style="font-size:11px; color:#475569; margin-top:4px;">Pindai untuk verifikasi</div>
            </div>
        </div>

        <h2 style="font-size:13px; margin:10px 0 4px;">Riwayat Perawatan Terakhir</h2>
        <table class="hist">
            <thead><tr><th style="width:110px;">Tanggal</th><th style="width:130px;">Jenis</th><th>Keterangan</th><th style="width:140px;">Pelaksana</th></tr></thead>
            <tbody>
                <?php if ($maintenances === []): ?>
                    <tr><td colspan="4" style="text-align:center; color:#64748b;">Belum ada catatan perawatan.</td></tr>
                <?php else: ?>
                    <?php $typeLabels = ['periodic' => 'Perawatan Berkala', 'repair' => 'Perbaikan', 'inspection' => 'Pemeriksaan', 'cleaning' => 'Pembersihan', 'other' => 'Lainnya']; ?>
                    <?php foreach ($maintenances as $m): ?>
                        <tr>
                            <td><?= esc(\App\Libraries\LeaveFormDocx::formatDate((string) ($m['maintained_date'] ?? ''))) ?></td>
                            <td><?= esc($typeLabels[(string) ($m['type'] ?? '')] ?? (string) ($m['type'] ?? '')) ?></td>
                            <td><?= esc((string) ($m['description'] ?? '')) ?></td>
                            <td><?= esc((string) ($m['technician'] ?? '') ?: '-') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <p style="font-size:11px; color:#64748b; margin-top:8px;">
            Kartu ini wajib menyertai aset. Pindai QR pada kartu untuk melihat data terkini di sistem.
            Halaman publik tidak menampilkan NIP maupun nilai aset.
        </p>
    </main>
</body>
</html>

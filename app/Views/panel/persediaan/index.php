<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2" style="margin-bottom: 1rem;">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">Persediaan</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Barang habis pakai (ATK, kebersihan, dsb.) berbasis batch FEFO/FIFO. Tanpa approval berjenjang — pegawai mengajukan bon, pengurus memverifikasi, menyiapkan, dan menyerahkan dengan tanda terima.
            </p>
        </div>
        <div class="flex gap-1">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/persediaan/persediaan.csv') ?>">Rekap CSV</a>
            <a class="btn btn-primary btn-sm" href="<?= site_url('panel/persediaan/permintaan/tambah') ?>">+ Buat Bon Permintaan</a>
            <?php if (! empty($canManage)): ?>
                <a class="btn btn-outline btn-sm" href="<?= site_url('panel/persediaan/penerimaan/tambah') ?>">Terima Barang</a>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php if (! empty($canManage)): ?>
<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2">
        <div>
            <h3 style="margin: 0 0 0.3rem;">Contoh Data Persediaan</h3>
            <?php if (! empty($sampleCounts['exists'])): ?>
                <p style="margin: 0; font-size: 0.88rem; color: var(--text-muted);">
                    Contoh aktif: Gudang <strong>CONTOH — Gudang Utama</strong> &bull; <?= esc((string) ($sampleCounts['items'] ?? 0)) ?> jenis barang &bull; <?= esc((string) ($sampleCounts['receipts'] ?? 0)) ?> penerimaan &bull; <?= esc((string) ($sampleCounts['batches'] ?? 0)) ?> batch. Semua bertanda <strong>CONTOH</strong>.
                </p>
            <?php else: ?>
                <p style="margin: 0; font-size: 0.88rem; color: var(--text-muted);">
                    Belum ada contoh. Buat 1 gudang + 20 jenis barang perkantoran (konsep umum) + 2 penerimaan contoh, agar katalog dan kartu stok langsung bisa dicoba. Tanpa bon contoh.
                </p>
            <?php endif; ?>
        </div>
        <div class="flex gap-1">
            <?php if (empty($sampleCounts['exists'])): ?>
                <form method="post" action="<?= site_url('panel/persediaan/contoh/buat') ?>" onsubmit="return confirm('Buat contoh data persediaan (1 gudang, 20 barang, 2 penerimaan)? Semua bertanda CONTOH.');">
                    <?= csrf_field() ?>
                    <button class="btn btn-outline btn-sm" type="submit">Buat Contoh Data</button>
                </form>
            <?php else: ?>
                <form method="post" action="<?= site_url('panel/persediaan/contoh/hapus') ?>" onsubmit="return confirm('Hapus SELURUH contoh data persediaan? Data asli tidak tersentuh. Penghapusan ditolak bila contoh sudah dipakai transaksi asli.');">
                    <?= csrf_field() ?>
                    <button class="btn btn-sm" type="submit" style="background: var(--danger, #c0392b); color: #fff;">Hapus Contoh Data</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<section class="kpi-grid" aria-label="Ringkasan Persediaan" style="margin-bottom: 1.25rem;">
    <article class="card">
        <div class="stat-label">Nilai Persediaan</div>
        <p class="stat-value" style="font-size: 1.45rem;">Rp <?= esc(number_format((float) ($summary['total_value'] ?? 0), 0, ',', '.')) ?></p>
        <p style="margin: 0.3rem 0 0; font-size: 0.84rem; color: var(--text-muted);">Seluruh batch di gudang</p>
    </article>
    <article class="card">
        <div class="stat-label">Item Menipis</div>
        <p class="stat-value" style="font-size: 1.45rem;"><?= esc((string) ($summary['low_items'] ?? 0)) ?> Jenis</p>
        <p style="margin: 0.3rem 0 0; font-size: 0.84rem; color: var(--text-muted);">Di bawah stok minimum</p>
    </article>
    <article class="card">
        <div class="stat-label">Kedaluwarsa ≤ 30 Hari</div>
        <p class="stat-value" style="font-size: 1.45rem;"><?= esc((string) ($summary['expiring30'] ?? 0)) ?> Batch</p>
        <p style="margin: 0.3rem 0 0; font-size: 0.84rem; color: var(--text-muted);"><?= esc((string) ($summary['expired'] ?? 0)) ?> batch sudah lewat tanggal</p>
    </article>
    <article class="card">
        <div class="stat-label">Antrean Bon</div>
        <p class="stat-value" style="font-size: 1.45rem;"><?= esc((string) ($summary['pending_req'] ?? 0)) ?> Menunggu</p>
        <p style="margin: 0.3rem 0 0; font-size: 0.84rem; color: var(--text-muted);"><?= esc((string) ($summary['reserved_req'] ?? 0)) ?> sedang disiapkan/diserahkan sebagian</p>
    </article>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <h3 style="margin-top: 0;">Stok per Jenis Barang</h3>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr><th>Kode</th><th>Nama Barang</th><th>Satuan</th><th>On Hand</th><th>Reserved</th><th>Tersedia</th><th>Stok Min.</th><th style="text-align: right;">Aksi</th></tr>
            </thead>
            <tbody>
                <?php if (($items ?? []) === []): ?>
                    <tr><td colspan="8" style="text-align: center; padding: 1.5rem; color: var(--text-muted);">Belum ada jenis barang. Tambahkan lewat menu Jenis Barang, lalu catat penerimaan.</td></tr>
                <?php else: ?>
                    <?php foreach ($items as $it): ?>
                        <?php $avail = (float) $it['on_hand'] - (float) $it['reserved']; ?>
                        <tr>
                            <td><code><?= esc((string) $it['code']) ?></code></td>
                            <td><strong><?= esc((string) $it['name']) ?></strong></td>
                            <td><?= esc((string) $it['unit']) ?></td>
                            <td><?= esc(\App\Libraries\StockService::qty($it['on_hand'])) ?></td>
                            <td><?= esc(\App\Libraries\StockService::qty($it['reserved'])) ?></td>
                            <td><?= esc(\App\Libraries\StockService::qty($avail)) ?></td>
                            <td><?= esc(\App\Libraries\StockService::qty($it['min_stock'])) ?></td>
                            <td style="text-align: right;">
                                <a class="btn btn-outline btn-sm" href="<?= site_url('panel/persediaan/barang/' . (int) $it['id'] . '/kartu-stok') ?>">Kartu Stok</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 340px), 1fr)); gap: 1.25rem;">
    <section class="card">
        <h3 style="margin-top: 0;">Penerimaan Terakhir</h3>
        <?php if (($recentReceipts ?? []) === []): ?>
            <p style="color: var(--text-muted); font-size: 0.9rem;">Belum ada penerimaan.</p>
        <?php else: ?>
            <ul style="margin: 0; padding-left: 1.1rem;">
                <?php foreach ($recentReceipts as $r): ?>
                    <li style="margin-bottom: 0.4rem;">
                        <a href="<?= site_url('panel/persediaan/penerimaan/' . (int) $r['id']) ?>"><strong><?= esc((string) ($r['number_text'] ?? ('#' . $r['id']))) ?></strong></a>
                        <span style="color: var(--text-muted); font-size: 0.86rem;">&bull; <?= esc((string) $r['receipt_date']) ?> &bull; <?= esc((string) ($r['location_name'] ?? '-')) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <section class="card">
        <h3 style="margin-top: 0;">Bon Permintaan Terakhir</h3>
        <?php if (($recentRequests ?? []) === []): ?>
            <p style="color: var(--text-muted); font-size: 0.9rem;">Belum ada permintaan.</p>
        <?php else: ?>
            <ul style="margin: 0; padding-left: 1.1rem;">
                <?php foreach ($recentRequests as $r): ?>
                    <li style="margin-bottom: 0.4rem;">
                        <a href="<?= site_url('panel/persediaan/permintaan/' . (int) $r['id']) ?>"><strong><?= esc((string) ($r['number_text'] ?? ('#' . $r['id']))) ?></strong></a>
                        <span style="color: var(--text-muted); font-size: 0.86rem;">&bull; <?= esc((string) $r['request_date']) ?> &bull; <?= esc((string) ($r['requester_name'] ?? '-')) ?> &bull; <?= esc((string) $r['status']) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <p style="margin-top: 0.75rem;"><a href="<?= site_url('panel/persediaan/permintaan') ?>">Lihat semua bon</a></p>
    </section>
</div>

<?= $this->endSection() ?>

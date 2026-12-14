<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php $qty = static fn ($v): string => \App\Libraries\StockService::qty($v); ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">Kartu Stok</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                <code><?= esc((string) ($item['code'] ?? '')) ?></code> — <strong><?= esc((string) ($item['name'] ?? '')) ?></strong>
                (<?= esc((string) ($item['unit'] ?? '')) ?>) &bull; stok minimum <?= esc($qty($item['min_stock'] ?? 0)) ?>
            </p>
        </div>
        <div class="flex gap-1">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/persediaan/barang/' . (int) $item['id'] . '/kartu-stok.csv') ?>">Unduh CSV</a>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/persediaan/barang') ?>">Jenis Barang</a>
        </div>
    </div>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <h3 style="margin-top: 0;">Batch Tersimpan</h3>
    <div class="table-wrap">
        <table class="data-table">
            <thead><tr><th>Batch</th><th>Gudang</th><th>Tgl Terima</th><th>Kedaluwarsa</th><th>Harga Satuan</th><th>Diterima</th><th>On Hand</th><th>Reserved</th><th>Tersedia</th></tr></thead>
            <tbody>
                <?php if (($batches ?? []) === []): ?>
                    <tr><td colspan="9" style="text-align: center; padding: 1.5rem; color: var(--text-muted);">Belum ada batch.</td></tr>
                <?php else: ?>
                    <?php foreach ($batches as $b): ?>
                        <tr>
                            <td><code><?= esc((string) ($b['batch_code'] ?? ('#' . $b['id']))) ?></code></td>
                            <td><?= esc((string) ($b['location_name'] ?? '-')) ?></td>
                            <td><?= esc((string) ($b['received_date'] ?? '-')) ?></td>
                            <td><?= esc((string) ($b['expiry_date'] ?? '-')) ?></td>
                            <td>Rp <?= esc(number_format((float) ($b['unit_price'] ?? 0), 0, ',', '.')) ?></td>
                            <td><?= esc($qty($b['qty_received'] ?? 0)) ?></td>
                            <td><?= esc($qty($b['qty_on_hand'] ?? 0)) ?></td>
                            <td><?= esc($qty($b['qty_reserved'] ?? 0)) ?></td>
                            <td><strong><?= esc($qty((float) ($b['qty_on_hand'] ?? 0) - (float) ($b['qty_reserved'] ?? 0))) ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="card">
    <h3 style="margin-top: 0;">Mutasi (Kartu Stok)</h3>
    <div class="table-wrap">
        <table class="data-table">
            <thead><tr><th>Tanggal</th><th>Tipe</th><th>Batch</th><th>Qty</th><th>Saldo Batch</th><th>Keterangan</th></tr></thead>
            <tbody>
                <?php if (($movements ?? []) === []): ?>
                    <tr><td colspan="6" style="text-align: center; padding: 1.5rem; color: var(--text-muted);">Belum ada mutasi.</td></tr>
                <?php else: ?>
                    <?php $types = ['receipt' => 'Receipt', 'issue' => 'Pengeluaran', 'return' => 'Pengembalian', 'adjustment' => 'Penyesuaian Opname', 'disposal' => 'Penghapusan', 'reversal' => 'Pembalik']; ?>
                    <?php foreach ($movements as $m): ?>
                        <tr>
                            <td><?= esc((string) ($m['movement_date'] ?? '-')) ?></td>
                            <td><span class="badge badge-primary"><?= esc($types[$m['movement_type']] ?? (string) $m['movement_type']) ?></span></td>
                            <td><code><?= esc((string) ($m['batch_code'] ?? ('#' . $m['batch_id']))) ?></code></td>
                            <td><?= esc($qty($m['qty_delta'] ?? 0)) ?></td>
                            <td><?= esc($qty($m['balance_after'] ?? 0)) ?></td>
                            <td><?= esc((string) ($m['notes'] ?? '')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?= $this->endSection() ?>

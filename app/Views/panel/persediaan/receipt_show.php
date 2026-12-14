<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">Detail Penerimaan Barang</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Nomor <strong><?= esc((string) ($receipt['number_text'] ?? ('#' . $receipt['id']))) ?></strong>
                &bull; <?= esc((string) ($receipt['receipt_date'] ?? '-')) ?>
                &bull; Gudang: <?= esc((string) ($receipt['location_name'] ?? '-')) ?>
            </p>
        </div>
        <a class="btn btn-outline btn-sm" href="<?= site_url('panel/persediaan') ?>">Ringkasan Stok</a>
    </div>

    <div class="table-wrap" style="margin-top: 1rem;">
        <table class="data-table">
            <thead><tr><th>No</th><th>Barang</th><th>Batch</th><th>Kedaluwarsa</th><th>Jumlah</th><th>Satuan</th><th>Harga Satuan</th></tr></thead>
            <tbody>
                <?php if (($lines ?? []) === []): ?>
                    <tr><td colspan="7" style="text-align: center; padding: 1.5rem; color: var(--text-muted);">Tidak ada barang.</td></tr>
                <?php else: ?>
                    <?php foreach ($lines as $idx => $line): ?>
                        <tr>
                            <td><?= esc((string) ($idx + 1)) ?></td>
                            <td><strong><?= esc((string) ($line['item_name_snapshot'] ?? '')) ?></strong><br><span style="color: var(--text-muted); font-size: 0.85rem;"><?= esc((string) ($line['item_code_snapshot'] ?? '')) ?></span></td>
                            <td><code><?= esc((string) ($line['batch_code'] ?? '-')) ?></code></td>
                            <td><?= esc((string) ($line['expiry_date'] ?? '-')) ?></td>
                            <td><?= esc(\App\Libraries\StockService::qty($line['qty_received'] ?? 0)) ?></td>
                            <td><?= esc((string) ($line['unit_snapshot'] ?? '')) ?></td>
                            <td>Rp <?= esc(number_format((float) ($line['unit_price'] ?? 0), 0, ',', '.')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <p style="margin-top: 1rem; font-size: 0.9rem; color: var(--text-muted);">
        Pemasok: <?= esc((string) ($receipt['supplier_name'] ?? '-')) ?>
        <?php if (! empty($receipt['reference_text'])): ?> &bull; Referensi: <?= esc((string) $receipt['reference_text']) ?><?php endif; ?>
        <?php if (! empty($receipt['received_by_name'])): ?> &bull; Diterima oleh: <?= esc((string) $receipt['received_by_name']) ?><?php endif; ?>
    </p>
    <?php if (! empty($receipt['notes'])): ?>
        <p style="font-size: 0.9rem;"><?= esc((string) $receipt['notes']) ?></p>
    <?php endif; ?>
</section>

<?= $this->endSection() ?>

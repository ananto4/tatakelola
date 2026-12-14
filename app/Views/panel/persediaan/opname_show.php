<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php $qty = static fn ($v): string => \App\Libraries\StockService::qty($v); $isPosted = (($opname['status'] ?? '') === 'posted'); ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">Detail Stock Opname</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                <?= esc((string) ($opname['opname_date'] ?? '-')) ?> &bull; Gudang: <?= esc((string) ($opname['location_name'] ?? '-')) ?>
                &bull; <?= $isPosted ? '<span class="badge badge-success">Diposting</span>' : '<span class="badge badge-warning">Draft</span>' ?>
            </p>
        </div>
        <a class="btn btn-outline btn-sm" href="<?= site_url('panel/persediaan/opname') ?>">Semua Opname</a>
    </div>

    <form method="post" action="<?= site_url('panel/persediaan/opname/' . (int) $opname['id'] . '/posting') ?>">
        <?= csrf_field() ?>
        <div class="table-wrap" style="margin-top: 1rem;">
            <table class="data-table">
                <thead><tr><th>Barang</th><th>Batch</th><th>Kedaluwarsa</th><th>Qty Sistem</th><th>Qty Hitungan Fisik</th><th>Selisih</th></tr></thead>
                <tbody>
                    <?php if (($lines ?? []) === []): ?>
                        <tr><td colspan="6" style="text-align: center; padding: 1.5rem; color: var(--text-muted);">Tidak ada batch pada gudang ini.</td></tr>
                    <?php else: ?>
                        <?php foreach ($lines as $line): ?>
                            <?php $diff = (float) ($line['qty_counted'] ?? 0) - (float) ($line['qty_system_snapshot'] ?? 0); ?>
                            <tr>
                                <td><strong><?= esc((string) ($line['item_name'] ?? '')) ?></strong><br><span style="color: var(--text-muted); font-size: 0.85rem;"><?= esc((string) ($line['item_code'] ?? '')) ?> &bull; <?= esc((string) ($line['unit'] ?? '')) ?></span></td>
                                <td><code><?= esc((string) ($line['batch_code'] ?? ('#' . $line['batch_id']))) ?></code></td>
                                <td><?= esc((string) ($line['expiry_date'] ?? '-')) ?></td>
                                <td><?= esc($qty($line['qty_system_snapshot'] ?? 0)) ?></td>
                                <td>
                                    <?php if ($isPosted): ?>
                                        <?= esc($qty($line['qty_counted'] ?? 0)) ?>
                                    <?php else: ?>
                                        <input class="form-control" type="number" step="0.001" min="0" name="qty_counted[<?= (int) $line['id'] ?>]" value="<?= esc((string) ($line['qty_counted'] ?? 0), 'attr') ?>">
                                    <?php endif; ?>
                                </td>
                                <td><?= esc($qty($diff)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if (! $isPosted && ($lines ?? []) !== []): ?>
            <button class="btn btn-primary" type="submit" style="margin-top: 1rem;" onclick="return confirm('Posting opname akan menerapkan penyesuaian stok dan tidak dapat diubah. Lanjutkan?')">Posting Opname</button>
        <?php endif; ?>
    </form>
</section>

<?= $this->endSection() ?>

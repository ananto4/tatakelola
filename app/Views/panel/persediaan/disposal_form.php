<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<section class="card">
    <h2 style="margin-top: 0;">Penghapusan Persediaan</h2>
    <p style="color: var(--text-muted); font-size: 0.9rem; margin-top: 0;">
        Catat penghapusan barang rusak, kedaluwarsa, atau usang. Jumlah tidak boleh melebihi stok tersedia di luar reservasi. Mutasi tercatat permanen pada kartu stok.
    </p>

    <form method="post" action="<?= site_url('panel/persediaan/penghapusan/simpan') ?>">
        <?= csrf_field() ?>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 1rem;">
            <div style="grid-column: 1 / -1;">
                <label class="form-label" for="batch_id">Batch Barang *</label>
                <select class="form-control" id="batch_id" name="batch_id" required>
                    <option value="">— Pilih batch —</option>
                    <?php foreach ($batches ?? [] as $b): ?>
                        <option value="<?= (int) $b['id'] ?>" <?= (string) old('batch_id') === (string) $b['id'] ? 'selected' : '' ?>>
                            <?= esc((string) ($b['item_name'] ?? '')) ?> (<?= esc((string) ($b['item_code'] ?? '')) ?>)
                            — Batch <?= esc((string) ($b['batch_code'] ?? ('#' . $b['id']))) ?>
                            — <?= esc((string) ($b['location_name'] ?? '')) ?>
                            — Tersedia <?= esc(\App\Libraries\StockService::qty((float) $b['qty_on_hand'] - (float) $b['qty_reserved'])) ?> <?= esc((string) ($b['unit'] ?? '')) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (($batches ?? []) === []): ?>
                    <div style="font-size: 0.85rem; color: var(--text-muted); margin-top: 0.35rem;">Tidak ada batch dengan stok tersedia.</div>
                <?php endif; ?>
            </div>
            <div>
                <label class="form-label" for="disposal_date">Tanggal Penghapusan *</label>
                <input class="form-control" id="disposal_date" name="disposal_date" type="date" required value="<?= esc((string) old('disposal_date', $today ?? date('Y-m-d')), 'attr') ?>">
            </div>
            <div>
                <label class="form-label" for="qty_disposed">Jumlah Dihapus *</label>
                <input class="form-control" id="qty_disposed" name="qty_disposed" type="number" step="0.001" min="0" required value="<?= esc((string) old('qty_disposed', ''), 'attr') ?>">
            </div>
            <div>
                <label class="form-label" for="reason">Alasan</label>
                <select class="form-control" id="reason" name="reason">
                    <option value="damaged" <?= old('reason', 'damaged') === 'damaged' ? 'selected' : '' ?>>Rusak</option>
                    <option value="expired" <?= old('reason') === 'expired' ? 'selected' : '' ?>>Kedaluwarsa</option>
                    <option value="obsolete" <?= old('reason') === 'obsolete' ? 'selected' : '' ?>>Usang / Tidak Terpakai</option>
                    <option value="other" <?= old('reason') === 'other' ? 'selected' : '' ?>>Lainnya</option>
                </select>
            </div>
            <div>
                <label class="form-label" for="method">Metode</label>
                <input class="form-control" id="method" name="method" type="text" list="method-list" value="<?= esc((string) old('method', ''), 'attr') ?>" placeholder="Musnah / Lelang / Lainnya">
                <datalist id="method-list"><option value="Musnah"></option><option value="Lelang"></option><option value="Diserahkan"></option></datalist>
            </div>
            <div style="grid-column: 1 / -1;">
                <label class="form-label" for="notes">Keterangan</label>
                <textarea class="form-control" id="notes" name="notes" rows="3"><?= esc((string) old('notes', '')) ?></textarea>
            </div>
        </div>
        <div class="flex gap-1" style="margin-top: 1.25rem;">
            <button class="btn btn-primary" type="submit">Catat Penghapusan</button>
            <a class="btn btn-outline" href="<?= site_url('panel/persediaan') ?>">Batal</a>
        </div>
    </form>
</section>

<?= $this->endSection() ?>

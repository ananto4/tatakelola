<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php $errors = session()->getFlashdata('errors'); ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>
<?php if ($errors): ?>
    <div class="alert alert-danger" role="alert">
        <ul style="margin: 0; padding-left: 1.1rem;">
            <?php foreach ((array) $errors as $e): ?><li><?= esc((string) $e) ?></li><?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<section class="card">
    <h2 style="margin-top: 0;">Terima Barang</h2>
    <p style="color: var(--text-muted); font-size: 0.9rem; margin-top: 0;">
        Catat penerimaan dari pemasok. Sistem membuat batch per barang (FEFO/FIFO saat pengeluaran) dan mencatatnya pada kartu stok.
    </p>

    <form method="post" action="<?= site_url('panel/persediaan/penerimaan/simpan') ?>">
        <?= csrf_field() ?>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem;">
            <div>
                <label class="form-label" for="location_id">Gudang Penerimaan *</label>
                <select class="form-control" id="location_id" name="location_id" required>
                    <option value="">— Pilih gudang —</option>
                    <?php foreach ($locations ?? [] as $loc): ?>
                        <option value="<?= (int) $loc['id'] ?>" <?= (string) old('location_id') === (string) $loc['id'] ? 'selected' : '' ?>><?= esc((string) $loc['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="form-label" for="receipt_date">Tanggal Terima *</label>
                <input class="form-control" id="receipt_date" name="receipt_date" type="date" required value="<?= esc((string) old('receipt_date', $today ?? date('Y-m-d')), 'attr') ?>">
            </div>
            <div>
                <label class="form-label" for="supplier_name">Pemasok</label>
                <input class="form-control" id="supplier_name" name="supplier_name" type="text" value="<?= esc((string) old('supplier_name', ''), 'attr') ?>">
            </div>
            <div>
                <label class="form-label" for="reference_text">Referensi Pengadaan</label>
                <input class="form-control" id="reference_text" name="reference_text" type="text" value="<?= esc((string) old('reference_text', ''), 'attr') ?>" placeholder="No. kontrak/surat pesanan (opsional)">
            </div>
            <div>
                <label class="form-label" for="number_mode">Nomor Tanda Terima</label>
                <select class="form-control" id="number_mode" name="number_mode" onchange="document.getElementById('row-number-manual').style.display=this.value==='auto'?'none':'block';document.getElementById('row-number-auto').style.display=this.value==='auto'?'block':'none';">
                    <option value="manual" <?= old('number_mode', 'manual') === 'manual' ? 'selected' : '' ?>>Manual</option>
                    <option value="auto" <?= old('number_mode') === 'auto' ? 'selected' : '' ?>>Otomatis (dari pola)</option>
                </select>
            </div>
            <div id="row-number-manual">
                <label class="form-label" for="number_text">Isi Nomor Manual</label>
                <input class="form-control" id="number_text" name="number_text" type="text" value="<?= esc((string) old('number_text', ''), 'attr') ?>" placeholder="Contoh: TRM/2026/001">
            </div>
            <div id="row-number-auto" style="display: none;">
                <label class="form-label" for="number_pattern_id">Pola Penomoran</label>
                <select class="form-control" id="number_pattern_id" name="number_pattern_id">
                    <option value="">— Pilih pola —</option>
                    <?php foreach ($patterns ?? [] as $p): ?>
                        <option value="<?= (int) $p['id'] ?>"><?= esc((string) ($p['name'] ?? $p['code'] ?? ('Pola #' . $p['id']))) ?> — <?= esc((string) ($p['template'] ?? '')) ?></option>
                    <?php endforeach; ?>
                </select>
                <div style="font-size: 0.8rem; color: var(--text-muted); margin-top: 0.3rem;">Segmen pola diisi lewat Penomoran bila dibutuhkan; token {seq}/{tahun} otomatis.</div>
            </div>
            <div style="grid-column: 1 / -1;">
                <label class="form-label" for="notes">Keterangan Penerimaan</label>
                <textarea class="form-control" id="notes" name="notes" rows="2"><?= esc((string) old('notes', '')) ?></textarea>
            </div>
        </div>

        <h3 style="margin: 1.5rem 0 0.5rem;">Barang yang Diterima</h3>
        <div id="receipt-lines">
            <?php for ($i = 0; $i < 3; $i++): ?>
                <div class="receipt-line" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 0.75rem; margin-bottom: 0.75rem;">
                    <div>
                        <label class="form-label">Jenis Barang</label>
                        <select class="form-control" name="item_id[]">
                            <option value="">— Pilih barang —</option>
                            <?php foreach ($items ?? [] as $it): ?>
                                <option value="<?= (int) $it['id'] ?>"><?= esc((string) $it['name']) ?> (<?= esc((string) $it['code']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="form-label">Jumlah Diterima</label>
                        <input class="form-control" type="number" step="0.001" min="0" name="qty[]" placeholder="0">
                    </div>
                    <div>
                        <label class="form-label">Harga Satuan (Rp)</label>
                        <input class="form-control" type="text" name="unit_price[]" placeholder="0">
                    </div>
                    <div>
                        <label class="form-label">Kode Batch</label>
                        <input class="form-control" type="text" name="batch_code[]" placeholder="Opsional">
                    </div>
                    <div>
                        <label class="form-label">Tanggal Kedaluwarsa</label>
                        <input class="form-control" type="date" name="expiry_date[]">
                    </div>
                </div>
            <?php endfor; ?>
        </div>
        <button class="btn btn-outline btn-sm" type="button" onclick="cloneReceiptLine()">+ Tambah Baris</button>

        <div class="flex gap-1" style="margin-top: 1.5rem;">
            <button class="btn btn-primary" type="submit">Simpan Penerimaan</button>
            <a class="btn btn-outline" href="<?= site_url('panel/persediaan') ?>">Batal</a>
        </div>
    </form>
</section>

<script>
function cloneReceiptLine() {
    var wrap = document.getElementById('receipt-lines');
    var first = wrap.querySelector('.receipt-line');
    var clone = first.cloneNode(true);
    clone.querySelectorAll('input,select').forEach(function (el) { el.value = ''; });
    wrap.appendChild(clone);
}
</script>

<?= $this->endSection() ?>

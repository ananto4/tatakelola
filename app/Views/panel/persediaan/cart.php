<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php
$qtyFmt = static fn ($v): string => \App\Libraries\StockService::qty($v);
$anyOver = false;
foreach ($lines ?? [] as $l) {
    $av = (float) (($available ?? [])[(int) $l['item_id']] ?? 0);
    if ((float) ($l['qty_requested'] ?? 0) > $av + 0.0005) { $anyOver = true; break; }
}
?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">Keranjang Permintaan</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Keranjang disimpan sebagai draft bon. Stok belum dikunci sampai pengurus memverifikasi dan menyiapkan barang.
            </p>
        </div>
        <div class="flex gap-1">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/persediaan/katalog') ?>">← Kembali ke Katalog</a>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/persediaan/permintaan') ?>">Permintaan (Bon)</a>
        </div>
    </div>

    <?php if (empty($draftExists)): ?>
        <p style="margin-top: 1rem; color: var(--text-muted);">Keranjang masih kosong. Tambahkan barang dari katalog untuk mulai membuat bon.</p>
    <?php else: ?>
        <p style="margin: 1rem 0 0; font-size: 0.9rem;">
            Draft bon #<?= (int) $draft['id'] ?>
            <?php if (! empty($draft['location_name'])): ?> &bull; Gudang: <strong><?= esc((string) $draft['location_name']) ?></strong><?php endif; ?>
            &bull; <?= (int) ($totalItems ?? 0) ?> jenis barang &bull; Total jumlah diminta: <strong><?= esc($qtyFmt($totalQty ?? 0)) ?></strong>
        </p>
    <?php endif; ?>
</section>

<?php if (! empty($draftExists) && ($lines ?? []) !== []): ?>
<section class="table-wrap" style="margin-bottom: 1.25rem;">
    <table class="data-table">
        <thead>
            <tr><th>No</th><th>Barang</th><th style="text-align: center;">Tersedia</th><th style="text-align: center;">Diminta</th><th style="text-align: right;">Aksi</th></tr>
        </thead>
        <tbody>
            <?php $no = 0; foreach ($lines as $l): $no++; $av = (float) (($available ?? [])[(int) $l['item_id']] ?? 0); $over = (float) ($l['qty_requested'] ?? 0) > $av + 0.0005; ?>
                <tr>
                    <td><?= $no ?></td>
                    <td>
                        <strong><?= esc((string) ($l['item_name_snapshot'] ?? '-')) ?></strong>
                        <div style="font-size: 0.82rem; color: var(--text-muted);"><?= esc((string) ($l['item_code_snapshot'] ?? '')) ?> &bull; <?= esc((string) ($l['unit_snapshot'] ?? '')) ?></div>
                        <?php if ($over): ?>
                            <div style="font-size: 0.82rem; color: var(--danger);">Melebihi stok tersedia — sesuaikan jumlah sebelum mengajukan.</div>
                        <?php endif; ?>
                    </td>
                    <td style="text-align: center;"><?= esc($qtyFmt($av)) ?> <?= esc((string) ($l['unit_snapshot'] ?? '')) ?></td>
                    <td style="text-align: center;">
                        <form method="post" action="<?= site_url('panel/persediaan/keranjang/ubah') ?>" class="flex gap-1" style="justify-content: center; align-items: end;">
                            <?= csrf_field() ?>
                            <input type="hidden" name="line_id" value="<?= (int) $l['id'] ?>">
                            <input class="form-control" style="width: 110px;" name="qty" type="number" step="0.001" min="0" value="<?= esc((string) ($l['qty_requested'] ?? ''), 'attr') ?>">
                            <button class="btn btn-outline btn-sm" type="submit">Ubah</button>
                        </form>
                    </td>
                    <td style="text-align: right;">
                        <form method="post" action="<?= site_url('panel/persediaan/keranjang/hapus-bar') ?>" style="display: inline;" onsubmit="return confirm('Hapus barang ini dari keranjang?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="line_id" value="<?= (int) $l['id'] ?>">
                            <button class="btn btn-outline btn-sm" type="submit" style="color: var(--danger); border-color: #fecaca;">Hapus</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</section>

<section class="card">
    <h3 style="margin-top: 0;">Selesaikan Permintaan</h3>
    <?php if ($anyOver): ?>
        <div class="alert alert-warning" role="alert">Ada barang yang jumlahnya melebihi stok tersedia di gudang. Bon belum dapat diajukan sampai jumlah disesuaikan (atau stok ditambah lewat penerimaan).</div>
    <?php endif; ?>

    <form method="post" action="<?= site_url('panel/persediaan/keranjang/checkout') ?>">
        <?= csrf_field() ?>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem;">
            <div>
                <label class="form-label" for="needed_date">Tanggal Dibutuhkan</label>
                <input class="form-control" id="needed_date" name="needed_date" type="date" value="<?= esc((string) old('needed_date', $draft['needed_date'] ?? ''), 'attr') ?>">
            </div>
            <div>
                <label class="form-label" for="receiver_employee_id">Penerima (bila berbeda)</label>
                <select class="form-control" id="receiver_employee_id" name="receiver_employee_id">
                    <option value="">— Sama dengan peminta —</option>
                    <?php foreach ($employees ?? [] as $emp): ?>
                        <option value="<?= (int) $emp['id'] ?>" <?= (string) old('receiver_employee_id', $draft['receiver_employee_id'] ?? '') === (string) $emp['id'] ? 'selected' : '' ?>><?= esc((string) ($emp['display_name'] ?? $emp['full_name'])) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="grid-column: 1 / -1;">
                <label class="form-label" for="purpose_text">Keperluan</label>
                <textarea class="form-control" id="purpose_text" name="purpose_text" rows="2"><?= esc((string) old('purpose_text', $draft['purpose_text'] ?? '')) ?></textarea>
            </div>
            <div style="grid-column: 1 / -1;">
                <label class="form-label" for="notes">Keterangan Tambahan</label>
                <textarea class="form-control" id="notes" name="notes" rows="2"><?= esc((string) old('notes', $draft['notes'] ?? '')) ?></textarea>
            </div>
        </div>

        <fieldset style="margin-top: 1.25rem; border: 1px solid var(--border, #ddd); border-radius: 8px; padding: 1rem;">
            <legend style="padding: 0 0.4rem; font-weight: 600;">Nomor Bon (saat diajukan)</legend>
            <p style="margin: 0 0 0.75rem; font-size: 0.86rem; color: var(--text-muted);">
                Pilih “Manual” lalu isi nomor, atau “Otomatis” lalu pilih pola penomoran.
            </p>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem;">
                <div>
                    <label class="form-label" for="number_mode">Mode Nomor</label>
                    <select class="form-control" id="number_mode" name="number_mode" onchange="document.getElementById('numManualWrap').style.display = this.value === 'auto' ? 'none' : ''; document.getElementById('numAutoWrap').style.display = this.value === 'auto' ? '' : 'none';">
                        <option value="manual">Manual</option>
                        <option value="auto">Otomatis (dari pola)</option>
                    </select>
                </div>
                <div id="numManualWrap">
                    <label class="form-label" for="number_text">Nomor Bon Manual</label>
                    <input class="form-control" id="number_text" name="number_text" type="text" maxlength="500" placeholder="Misal: BON/001/2026">
                </div>
                <div id="numAutoWrap" style="display: none;">
                    <label class="form-label" for="number_pattern_id">Pola Penomoran</label>
                    <select class="form-control" id="number_pattern_id" name="number_pattern_id">
                        <option value="">— Pilih pola —</option>
                        <?php foreach ($patterns ?? [] as $pat): ?>
                            <option value="<?= (int) $pat['id'] ?>"><?= esc((string) ($pat['name'] ?? $pat['code'] ?? '')) ?> (<?= esc((string) ($pat['template'] ?? '')) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </fieldset>

        <div class="flex gap-1 wrap" style="margin-top: 1.5rem;">
            <button class="btn btn-outline" type="submit" name="action" value="draft">Simpan Draft</button>
            <button class="btn btn-primary" type="submit" name="action" value="submit" <?= $anyOver ? 'disabled title="Sesuaikan jumlah yang melebihi stok terlebih dahulu"' : '' ?>>Ajukan Bon</button>
        </div>
    </form>

    <form method="post" action="<?= site_url('panel/persediaan/keranjang/kosongkan') ?>" style="margin-top: 1rem;" onsubmit="return confirm('Kosongkan seluruh isi keranjang?');">
        <?= csrf_field() ?>
        <button class="btn btn-outline btn-sm" type="submit" style="color: var(--danger); border-color: #fecaca;">Kosongkan Keranjang</button>
    </form>
</section>
<?php endif; ?>

<?= $this->endSection() ?>

<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php $isEdit = ($mode ?? 'create') === 'edit'; $req = $request ?? null; $existingLines = $lines ?? []; ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('errors')): ?>
    <div class="alert alert-danger" role="alert"><ul style="margin: 0; padding-left: 1.1rem;"><?php foreach ((array) session()->getFlashdata('errors') as $e): ?><li><?= esc((string) $e) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<section class="card">
    <h2 style="margin-top: 0;"><?= $isEdit ? 'Ubah Bon Permintaan' : 'Buat Bon Permintaan Persediaan' ?></h2>
    <p style="color: var(--text-muted); font-size: 0.9rem; margin-top: 0;">
        Bon disimpan sebagai <strong>Draft</strong> terlebih dahulu. Nomor bon diterbitkan saat diajukan (manual/otomatis) dari halaman detail.
    </p>

    <form method="post" action="<?= site_url($isEdit ? 'panel/persediaan/permintaan/' . (int) $req['id'] . '/update' : 'panel/persediaan/permintaan/simpan') ?>">
        <?= csrf_field() ?>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem;">
            <div>
                <label class="form-label" for="request_date">Tanggal Permintaan *</label>
                <input class="form-control" id="request_date" name="request_date" type="date" required value="<?= esc((string) old('request_date', $req['request_date'] ?? ($today ?? date('Y-m-d'))), 'attr') ?>">
            </div>
            <div>
                <label class="form-label" for="needed_date">Tanggal Dibutuhkan</label>
                <input class="form-control" id="needed_date" name="needed_date" type="date" value="<?= esc((string) old('needed_date', $req['needed_date'] ?? ''), 'attr') ?>">
            </div>
            <div>
                <label class="form-label" for="location_id">Gudang</label>
                <select class="form-control" id="location_id" name="location_id">
                    <option value="">— Semua gudang —</option>
                    <?php foreach ($locations ?? [] as $loc): ?>
                        <option value="<?= (int) $loc['id'] ?>" <?= (string) old('location_id', $req['location_id'] ?? '') === (string) $loc['id'] ? 'selected' : '' ?>><?= esc((string) $loc['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="form-label" for="requester_employee_id">Peminta</label>
                <select class="form-control" id="requester_employee_id" name="requester_employee_id">
                    <option value="">— Pegawai yang login —</option>
                    <?php foreach ($employees ?? [] as $emp): ?>
                        <option value="<?= (int) $emp['id'] ?>" <?= (string) old('requester_employee_id', $req['requester_employee_id'] ?? '') === (string) $emp['id'] ? 'selected' : '' ?>><?= esc((string) ($emp['display_name'] ?? $emp['full_name'])) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="form-label" for="receiver_employee_id">Penerima (bila berbeda)</label>
                <select class="form-control" id="receiver_employee_id" name="receiver_employee_id">
                    <option value="">— Sama dengan peminta —</option>
                    <?php foreach ($employees ?? [] as $emp): ?>
                        <option value="<?= (int) $emp['id'] ?>" <?= (string) old('receiver_employee_id', $req['receiver_employee_id'] ?? '') === (string) $emp['id'] ? 'selected' : '' ?>><?= esc((string) ($emp['display_name'] ?? $emp['full_name'])) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="grid-column: 1 / -1;">
                <label class="form-label" for="purpose_text">Keperluan</label>
                <textarea class="form-control" id="purpose_text" name="purpose_text" rows="2"><?= esc((string) old('purpose_text', $req['purpose_text'] ?? '')) ?></textarea>
            </div>
            <div style="grid-column: 1 / -1;">
                <label class="form-label" for="notes">Keterangan Tambahan</label>
                <textarea class="form-control" id="notes" name="notes" rows="2"><?= esc((string) old('notes', $req['notes'] ?? '')) ?></textarea>
            </div>
        </div>

        <h3 style="margin: 1.5rem 0 0.5rem;">Barang yang Diminta</h3>
        <div id="request-lines">
            <?php $lineCount = max(3, count(old('item_id', [])) ?: count($existingLines)); ?>
            <?php for ($i = 0; $i < $lineCount; $i++): ?>
                <?php $line = $existingLines[$i] ?? null; $oldItems = (array) old('item_id', []); ?>
                <div class="request-line" style="display: grid; grid-template-columns: 2fr 1fr auto; gap: 0.75rem; margin-bottom: 0.75rem; align-items: end;">
                    <div>
                        <label class="form-label">Jenis Barang</label>
                        <select class="form-control" name="item_id[]">
                            <option value="">— Pilih barang —</option>
                            <?php foreach ($items ?? [] as $it): ?>
                                <?php $selId = old('item_id.' . $i, $line['item_id'] ?? ''); ?>
                                <option value="<?= (int) $it['id'] ?>" <?= (string) $selId === (string) $it['id'] ? 'selected' : '' ?>><?= esc((string) $it['name']) ?> (<?= esc((string) $it['code']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="form-label">Jumlah Diminta</label>
                        <input class="form-control" type="number" step="0.001" min="0" name="qty_requested[]" value="<?= esc((string) old('qty_requested.' . $i, $line['qty_requested'] ?? ''), 'attr') ?>" placeholder="0">
                    </div>
                    <button class="btn btn-outline btn-sm" type="button" onclick="this.closest('.request-line').remove()">Hapus Baris</button>
                </div>
            <?php endfor; ?>
        </div>
        <button class="btn btn-outline btn-sm" type="button" onclick="cloneRequestLine()">+ Tambah Baris</button>

        <h3 style="margin: 1.5rem 0 0.5rem;">Barang Belum Terdaftar di Master (Usulan Barang Baru)</h3>
        <p style="color: var(--text-muted); font-size: 0.9rem; margin-top: 0;">
            Isi bagian ini bila barang yang diminta belum ada di daftar barang persediaan. Pengurus persediaan akan memetakan ke barang master
            atau membuat barang baru; bila stok belum ada, usulan masuk daftar pembelian berikutnya.
        </p>
        <div id="new-item-lines">
            <?php for ($j = 0; $j < 2; $j++): ?>
                <div class="new-item-line" style="display: grid; grid-template-columns: 2fr 0.8fr 1fr 0.8fr auto; gap: 0.75rem; margin-bottom: 0.75rem; align-items: end;">
                    <div>
                        <label class="form-label">Nama Barang</label>
                        <input class="form-control" type="text" name="new_name[]" placeholder="Contoh: Kertas HVS A4 80gr">
                    </div>
                    <div>
                        <label class="form-label">Satuan</label>
                        <input class="form-control" type="text" name="new_unit[]" placeholder="rim/pcs/box">
                    </div>
                    <div>
                        <label class="form-label">Kategori (opsional)</label>
                        <input class="form-control" type="text" name="new_category[]" placeholder="ATK / Kebersihan">
                    </div>
                    <div>
                        <label class="form-label">Jumlah Diminta</label>
                        <input class="form-control" type="number" step="0.001" min="0" name="new_qty[]" placeholder="0">
                    </div>
                    <button class="btn btn-outline btn-sm" type="button" onclick="this.closest('.new-item-line').remove()">Hapus Baris</button>
                </div>
            <?php endfor; ?>
        </div>
        <button class="btn btn-outline btn-sm" type="button" onclick="cloneNewItemLine()">+ Tambah Barang Baru</button>

        <div class="flex gap-1" style="margin-top: 1.5rem;">
            <button class="btn btn-primary" type="submit"><?= $isEdit ? 'Simpan Perubahan' : 'Simpan Draft Bon' ?></button>
            <a class="btn btn-outline" href="<?= site_url('panel/persediaan/permintaan') ?>">Batal</a>
        </div>
    </form>
</section>

<script>
function cloneRequestLine() {
    var wrap = document.getElementById('request-lines');
    var first = wrap.querySelector('.request-line');
    var clone = first.cloneNode(true);
    clone.querySelectorAll('input,select').forEach(function (el) { el.value = ''; });
    wrap.appendChild(clone);
}
function cloneNewItemLine() {
    var wrap = document.getElementById('new-item-lines');
    var first = wrap.querySelector('.new-item-line');
    var clone = first.cloneNode(true);
    clone.querySelectorAll('input').forEach(function (el) { el.value = ''; });
    wrap.appendChild(clone);
}
</script>

<?= $this->endSection() ?>

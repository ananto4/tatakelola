<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php
$qty = static fn ($v): string => \App\Libraries\StockService::qty($v);
$statusLabels = $statusLabels ?? [];
$sourceLabels = $sourceLabels ?? [];
$badgeMap = [
    'open'        => 'badge-warning',
    'in_purchase' => 'badge-primary',
    'received'    => 'badge-success',
    'closed'      => 'badge-secondary',
    'cancelled'   => 'badge-danger',
];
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
            <h2 style="margin: 0; font-size: 1.15rem;">Usulan Pembelian Persediaan</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Kekurangan stok dari bon, stok di bawah minimum, dan usulan barang baru yang perlu dibelanjakan pada pengadaan berikutnya.
                Penandaan "Dalam Pembelian" menyimpan nomor dokumen pengadaan; penerimaan barang lewat <em>Terima Barang</em> otomatis memenuhi usulan dan mereservasi bon yang menunggu.
            </p>
        </div>
        <div class="flex gap-1">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/persediaan/usulan-belanja.csv') ?>">Ekspor CSV</a>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/persediaan/penerimaan/tambah') ?>">Terima Barang</a>
        </div>
    </div>

    <form method="get" action="<?= site_url('panel/persediaan/usulan-belanja') ?>" class="flex wrap gap-2" style="align-items: end; margin-top: 1rem;">
        <div style="flex: 0 1 220px;">
            <label class="form-label" for="status">Status</label>
            <select class="form-control" id="status" name="status">
                <option value="">Semua Status</option>
                <?php foreach ($statusLabels as $k => $v): ?>
                    <option value="<?= esc((string) $k, 'attr') ?>" <?= ($filters['status'] ?? '') === (string) $k ? 'selected' : '' ?>><?= esc((string) $v) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div style="flex: 0 1 220px;">
            <label class="form-label" for="sumber">Sumber</label>
            <select class="form-control" id="sumber" name="sumber">
                <option value="">Semua Sumber</option>
                <?php foreach ($sourceLabels as $k => $v): ?>
                    <option value="<?= esc((string) $k, 'attr') ?>" <?= ($filters['sumber'] ?? '') === (string) $k ? 'selected' : '' ?>><?= esc((string) $v) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="flex gap-1">
            <button class="btn btn-primary" type="submit">Tampilkan</button>
            <a class="btn btn-outline" href="<?= site_url('panel/persediaan/usulan-belanja') ?>">Reset</a>
        </div>
    </form>
</section>

<?php if (($needs ?? []) === []): ?>
    <section class="card" style="margin-bottom: 1.25rem;">
        <p style="text-align: center; color: var(--text-muted); margin: 1.5rem 0;">Belum ada usulan pembelian yang cocok dengan filter.</p>
    </section>
<?php else: ?>
    <section class="card" style="margin-bottom: 1.25rem;">
        <h3 style="margin-top: 0;">Daftar Usulan Pembelian</h3>
        <form method="post" action="<?= site_url('panel/persediaan/usulan-belanja/tandai') ?>" id="mark-purchase-form">
            <?= csrf_field() ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th style="width: 34px;"><input type="checkbox" aria-label="Pilih semua" onclick="document.querySelectorAll('.need-check').forEach(function(c){c.checked=this.checked;}.bind(this));"></th>
                            <th>Barang</th>
                            <th>Dibutuhkan</th>
                            <th>Diterima</th>
                            <th>Sumber</th>
                            <th>Status</th>
                            <th>Tgl Butuh</th>
                            <th>Bon / Referensi</th>
                            <th>Pengusul</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($needs as $n): ?>
                            <?php $st = (string) $n['status']; ?>
                            <tr>
                                <td>
                                    <?php if (in_array($st, ['open', 'in_purchase'], true)): ?>
                                        <input class="need-check" type="checkbox" name="need_ids[]" value="<?= (int) $n['id'] ?>" aria-label="Pilih usulan <?= esc((string) $n['item_name'], 'attr') ?>">
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong><?= esc((string) $n['item_name']) ?></strong><br>
                                    <span style="color: var(--text-muted); font-size: 0.85rem;"><?= esc((string) ($n['item_code'] ?? '')) ?><?= ! empty($n['category']) ? ' • ' . esc((string) $n['category']) : '' ?></span>
                                </td>
                                <td><?= esc($qty($n['qty_needed'])) ?> <?= esc((string) $n['unit']) ?></td>
                                <td><?= esc($qty($n['qty_received'])) ?></td>
                                <td><?= esc((string) ($sourceLabels[$n['source']] ?? $n['source'])) ?></td>
                                <td><span class="badge <?= esc($badgeMap[$st] ?? 'badge-primary', 'attr') ?>"><?= esc((string) ($statusLabels[$st] ?? $st)) ?></span></td>
                                <td><?= esc((string) ($n['needed_date'] ?? '-')) ?></td>
                                <td>
                                    <?php if (! empty($n['request_id'])): ?>
                                        <a href="<?= site_url('panel/persediaan/permintaan/' . (int) $n['request_id']) ?>"><?= esc((string) ($n['request_number'] ?? ('Bon #' . $n['request_id']))) ?></a><br>
                                    <?php endif; ?>
                                    <?php if (! empty($n['purchase_ref'])): ?>
                                        <span style="font-size: 0.85rem;"><?= esc((string) $n['purchase_ref']) ?><?= ! empty($n['purchase_date']) ? ' • ' . esc((string) $n['purchase_date']) : '' ?></span>
                                    <?php endif; ?>
                                </td>
                                <td><?= esc((string) ($n['requested_by_name'] ?? '-')) ?></td>
                                <td>
                                    <?php if (in_array($st, ['open', 'in_purchase'], true)): ?>
                                        <button class="btn btn-outline btn-sm" type="submit" form="cancel-need-<?= (int) $n['id'] ?>" style="color: var(--danger); border-color: #fecaca;">Batalkan</button>
                                    <?php else: ?>
                                        <span style="color: var(--text-muted);">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 0.75rem; margin-top: 1rem; align-items: end;">
                <div>
                    <label class="form-label" for="purchase_ref">Nomor Dokumen Pengadaan / Kontrak *</label>
                    <input class="form-control" id="purchase_ref" name="purchase_ref" type="text" placeholder="Contoh: SP/2027/001">
                </div>
                <div>
                    <label class="form-label" for="purchase_date">Tanggal Pengadaan</label>
                    <input class="form-control" id="purchase_date" name="purchase_date" type="date" value="<?= esc(date('Y-m-d'), 'attr') ?>">
                </div>
                <div>
                    <label class="form-label" for="purchase_notes">Catatan Pembelian</label>
                    <input class="form-control" id="purchase_notes" name="purchase_notes" type="text" placeholder="Opsional">
                </div>
                <div>
                    <button class="btn btn-primary" type="submit">Tandai Dalam Pembelian</button>
                </div>
            </div>
        </form>

        <?php foreach ($needs as $n): ?>
            <?php if (in_array((string) $n['status'], ['open', 'in_purchase'], true)): ?>
                <form method="post" action="<?= site_url('panel/persediaan/usulan-belanja/' . (int) $n['id'] . '/batal') ?>" id="cancel-need-<?= (int) $n['id'] ?>" style="display: none;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="reason" value="Dibatalkan oleh pengelola">
                </form>
            <?php endif; ?>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

<?php if (($suggestions ?? []) !== []): ?>
<section class="card" style="margin-bottom: 1.25rem;">
    <h3 style="margin-top: 0;">Saran dari Stok Minimum / Stok Habis</h3>
    <p style="color: var(--text-muted); font-size: 0.9rem; margin-top: 0;">Barang aktif yang tersedia nol atau di bawah stok minimum dan belum punya usulan terbuka.</p>
    <div class="table-wrap">
        <table class="data-table">
            <thead><tr><th>Kode</th><th>Barang</th><th>Kategori</th><th>Tersedia</th><th>Min. Stok</th><th>Saran Jumlah</th><th>Aksi</th></tr></thead>
            <tbody>
                <?php foreach ($suggestions as $it): ?>
                    <tr>
                        <td><code><?= esc((string) $it['code']) ?></code></td>
                        <td><?= esc((string) $it['name']) ?></td>
                        <td><?= esc((string) ($it['category'] ?? '-')) ?></td>
                        <td><?= esc($qty($it['available'])) ?> <?= esc((string) $it['unit']) ?></td>
                        <td><?= esc($qty($it['min_stock'])) ?></td>
                        <td><?= esc($qty($it['suggest_qty'])) ?> <?= esc((string) $it['unit']) ?></td>
                        <td>
                            <form method="post" action="<?= site_url('panel/persediaan/usulan-belanja/tambah') ?>" class="flex gap-1" style="align-items: end;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="item_id" value="<?= (int) $it['id'] ?>">
                                <input type="hidden" name="source" value="min_stock">
                                <input class="form-control" style="width: 110px;" type="number" step="0.001" min="0.001" name="qty" value="<?= esc($qty($it['suggest_qty']), 'attr') ?>" aria-label="Jumlah usulan <?= esc((string) $it['name'], 'attr') ?>">
                                <button class="btn btn-primary btn-sm" type="submit">Tambah ke Usulan</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<section class="card">
    <h3 style="margin-top: 0;">Tambah Usulan Barang yang Belum Ada di Master</h3>
    <p style="color: var(--text-muted); font-size: 0.9rem; margin-top: 0;">
        Usulan barang baru dari pengelola. Saat penerimaan, buat barang master lewat menu <a href="<?= site_url('panel/persediaan/barang/tambah') ?>">Jenis Barang</a>, lalu tautkan usulan ke barang tersebut.
    </p>
    <form method="post" action="<?= site_url('panel/persediaan/usulan-belanja/tambah') ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="source" value="manual">
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 0.75rem; align-items: end;">
            <div>
                <label class="form-label" for="need_item_name">Nama Barang *</label>
                <input class="form-control" id="need_item_name" name="name" type="text" required placeholder="Contoh: Kertas HVS A4 80gr">
            </div>
            <div>
                <label class="form-label" for="need_item_unit">Satuan</label>
                <input class="form-control" id="need_item_unit" name="unit" type="text" value="pcs">
            </div>
            <div>
                <label class="form-label" for="need_item_category">Kategori</label>
                <input class="form-control" id="need_item_category" name="category" type="text" placeholder="ATK / Kebersihan">
            </div>
            <div>
                <label class="form-label" for="need_qty">Jumlah *</label>
                <input class="form-control" id="need_qty" name="qty" type="number" step="0.001" min="0.001" value="1" required>
            </div>
            <div>
                <label class="form-label" for="need_needed_date">Tanggal Dibutuhkan</label>
                <input class="form-control" id="need_needed_date" name="needed_date" type="date">
            </div>
            <div>
                <label class="form-label" for="need_notes">Catatan</label>
                <input class="form-control" id="need_notes" name="notes" type="text" placeholder="Opsional">
            </div>
            <div>
                <button class="btn btn-primary" type="submit">Tambah Usulan</button>
            </div>
        </div>
    </form>
</section>

<?= $this->endSection() ?>

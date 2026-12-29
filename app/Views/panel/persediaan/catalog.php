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
            <h2 style="margin: 0; font-size: 1.15rem;">Katalog Persediaan</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Pilih barang, tentukan jumlah, lalu masukkan ke keranjang. Satu keranjang untuk satu gudang.
            </p>
        </div>
        <div class="flex gap-1">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/persediaan/permintaan') ?>">Permintaan (Bon)</a>
            <a class="btn btn-primary btn-sm" href="<?= site_url('panel/persediaan/keranjang') ?>">
                Keranjang<?php if (! empty($cartCount)): ?> (<?= (int) $cartCount ?>)<?php endif; ?>
            </a>
        </div>
    </div>

    <?php if (empty($employeeLinked)): ?>
        <div class="alert alert-warning" role="alert" style="margin-top: 1rem;">
            Akun Anda belum tertaut ke data pegawai, sehingga barang tidak dapat dimasukkan ke keranjang.
            Hubungi administrator untuk menautkan akun Anda.
        </div>
    <?php endif; ?>

    <form method="get" action="<?= site_url('panel/persediaan/katalog') ?>" class="flex wrap gap-2" style="align-items: end; margin-top: 1rem;">
        <div style="flex: 1 1 200px;">
            <label class="form-label" for="q">Cari barang</label>
            <input class="form-control" id="q" name="q" type="text" placeholder="Nama / kode barang" value="<?= esc($filters['q'] ?? '', 'attr') ?>">
        </div>
        <div style="flex: 0 1 200px;">
            <label class="form-label" for="kategori">Kategori</label>
            <select class="form-control" id="kategori" name="kategori">
                <option value="">Semua Kategori</option>
                <?php foreach ($categories ?? [] as $cat): ?>
                    <option value="<?= esc((string) $cat, 'attr') ?>" <?= ($filters['kategori'] ?? '') === (string) $cat ? 'selected' : '' ?>><?= esc((string) $cat) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div style="flex: 0 1 220px;">
            <label class="form-label" for="gudang">Gudang</label>
            <select class="form-control" id="gudang" name="gudang">
                <option value="">— Semua gudang —</option>
                <?php foreach ($locations ?? [] as $loc): ?>
                    <option value="<?= (int) $loc['id'] ?>" <?= (int) ($locationId ?? 0) === (int) $loc['id'] ? 'selected' : '' ?>><?= esc((string) $loc['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="flex gap-1">
            <button class="btn btn-primary" type="submit">Tampilkan</button>
            <a class="btn btn-outline" href="<?= site_url('panel/persediaan/katalog') ?>">Reset</a>
        </div>
    </form>
</section>

<?php if (($items ?? []) === []): ?>
    <section class="card">
        <p style="text-align: center; color: var(--text-muted); margin: 1.5rem 0;">Belum ada barang aktif yang cocok dengan filter.</p>
    </section>
<?php else: ?>
    <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 1rem;">
        <?php foreach ($items as $it): ?>
            <?php $avail = (float) ($it['available'] ?? 0); $habis = $avail <= 0; $low = ! $habis && ! empty($it['low']); ?>
            <div class="card" style="margin: 0; display: flex; flex-direction: column;">
                <div class="flex-between wrap gap-1">
                    <code style="font-size: 0.8rem;"><?= esc((string) ($it['code'] ?? '')) ?></code>
                    <?php if (! empty($it['category'])): ?>
                        <span class="badge badge-primary"><?= esc((string) $it['category']) ?></span>
                    <?php endif; ?>
                </div>
                <h3 style="margin: 0.5rem 0 0.25rem; font-size: 1.02rem;"><?= esc((string) ($it['name'] ?? '-')) ?></h3>
                <p style="margin: 0 0 0.75rem; font-size: 0.86rem; color: var(--text-muted);">
                    Satuan: <?= esc((string) ($it['unit'] ?? 'pcs')) ?>
                </p>
                <p style="margin: 0 0 1rem;">
                    <?php if ($habis): ?>
                        <span class="badge badge-danger">Stok habis</span>
                    <?php elseif ($low): ?>
                        <span class="badge badge-warning">Menipis — tersisa <?= esc(\App\Libraries\StockService::qty($avail)) ?> <?= esc((string) ($it['unit'] ?? '')) ?></span>
                    <?php else: ?>
                        <span class="badge badge-success">Tersedia <?= esc(\App\Libraries\StockService::qty($avail)) ?> <?= esc((string) ($it['unit'] ?? '')) ?></span>
                    <?php endif; ?>
                </p>
                <?php if ($habis): ?>
                    <form method="post" action="<?= site_url('panel/persediaan/usulan-belanja/tambah') ?>" style="margin-top: auto;">
                        <?= csrf_field() ?>
                        <input type="hidden" name="item_id" value="<?= (int) $it['id'] ?>">
                        <input type="hidden" name="source" value="catalog">
                        <input type="hidden" name="return_to" value="katalog">
                        <input type="hidden" name="notes" value="Diajukan pegawai dari katalog (stok habis)">
                        <div class="flex gap-1" style="align-items: end;">
                            <div style="flex: 1;">
                                <label class="form-label" for="need-qty-<?= (int) $it['id'] ?>">Jumlah dibutuhkan</label>
                                <input class="form-control" id="need-qty-<?= (int) $it['id'] ?>" name="qty" type="number" step="0.001" min="0.001" value="1">
                            </div>
                            <button class="btn btn-outline btn-sm" type="submit">Ajukan ke Pembelian</button>
                        </div>
                    </form>
                <?php else: ?>
                    <form method="post" action="<?= site_url('panel/persediaan/keranjang/tambah') ?>" style="margin-top: auto;">
                        <?= csrf_field() ?>
                        <input type="hidden" name="item_id" value="<?= (int) $it['id'] ?>">
                        <input type="hidden" name="location_id" value="<?= (int) ($locationId ?? 0) ?>">
                        <div class="flex gap-1" style="align-items: end;">
                            <div style="flex: 1;">
                                <label class="form-label" for="qty-<?= (int) $it['id'] ?>">Jumlah</label>
                                <input class="form-control" id="qty-<?= (int) $it['id'] ?>" name="qty" type="number" step="0.001" min="0.001" value="1">
                            </div>
                            <button class="btn btn-primary btn-sm" type="submit">+ Keranjang</button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?= $this->endSection() ?>

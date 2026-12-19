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
            <h2 style="margin: 0; font-size: 1.15rem;">Standar Prosedur Operasional</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                SOP terbit bernomor (manual/otomatis dari pola penomoran) dan terkunci; revisi dibuat sebagai
                versi baru dengan nomor rantai yang sama.
                <?php if (! $manage): ?>
                    Anda melihat SOP berstatus terbit/digantikan.
                <?php endif; ?>
            </p>
        </div>
        <?php if ($manage): ?>
            <a class="btn btn-primary btn-sm" href="<?= site_url('panel/sop/tambah') ?>">+ Tambah SOP</a>
        <?php endif; ?>
    </div>

    <form method="get" action="<?= site_url('panel/sop') ?>" class="flex wrap gap-2" style="align-items: end;">
        <div style="flex: 1 1 240px;">
            <label class="form-label" for="q">Cari Judul / Nomor</label>
            <input class="form-control" id="q" name="q" type="text" value="<?= esc($filters['q'] ?? '', 'attr') ?>" placeholder="Contoh: prosedur penyimpanan barang...">
        </div>
        <div style="flex: 0 1 200px;">
            <label class="form-label" for="category_id">Kategori</label>
            <select class="form-control" id="category_id" name="category_id">
                <option value="">Semua</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= (int) $cat['id'] ?>" <?= (int) ($filters['category_id'] ?? 0) === (int) $cat['id'] ? 'selected' : '' ?>><?= esc((string) $cat['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php if ($manage): ?>
            <div style="flex: 0 1 160px;">
                <label class="form-label" for="status">Status</label>
                <select class="form-control" id="status" name="status">
                    <option value="">Semua</option>
                    <?php foreach ($statusLabels as $key => $label): ?>
                        <option value="<?= esc($key, 'attr') ?>" <?= ($filters['status'] ?? '') === $key ? 'selected' : '' ?>><?= esc($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>
        <div class="flex gap-1">
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-outline" href="<?= site_url('panel/sop') ?>">Reset</a>
        </div>
    </form>
</section>

<?php if ($manage): ?>
    <section class="card" style="margin-bottom: 1.25rem;">
        <h3 style="margin: 0 0 0.75rem; font-size: 1rem;">Kelola Kategori SOP</h3>
        <div class="flex wrap gap-2" style="margin-bottom: 0.75rem;">
            <?php foreach ($categories as $cat): ?>
                <form action="<?= site_url('panel/sop/kategori/' . (int) $cat['id'] . '/toggle') ?>" method="post" style="display: inline;">
                    <?= csrf_field() ?>
                    <button class="btn btn-outline btn-sm" type="submit" title="Klik untuk <?= empty($cat['is_active']) ? 'mengaktifkan' : 'menonaktifkan' ?>">
                        <?= esc((string) $cat['name']) ?>
                        <?= empty($cat['is_active']) ? '<span class="badge badge-danger" style="margin-left:4px;">Nonaktif</span>' : '' ?>
                    </button>
                </form>
            <?php endforeach; ?>
            <?php if ($categories === []): ?>
                <span style="font-size: 0.86rem; color: var(--text-muted);">Belum ada kategori — tambahkan lewat form di bawah.</span>
            <?php endif; ?>
        </div>
        <form action="<?= site_url('panel/sop/kategori/simpan') ?>" method="post" class="flex wrap gap-2" style="align-items: end;">
            <?= csrf_field() ?>
            <div style="flex: 0 1 160px;">
                <label class="form-label" for="cat_code">Kode</label>
                <input class="form-control" id="cat_code" name="code" type="text" maxlength="50" placeholder="MISAL: PEMERINTAHAN" required>
            </div>
            <div style="flex: 1 1 240px;">
                <label class="form-label" for="cat_name">Nama Kategori</label>
                <input class="form-control" id="cat_name" name="name" type="text" maxlength="150" placeholder="Contoh: Pemerintahan" required>
            </div>
            <div style="flex: 1 1 240px;">
                <label class="form-label" for="cat_desc">Deskripsi (opsional)</label>
                <input class="form-control" id="cat_desc" name="description" type="text" maxlength="500">
            </div>
            <button class="btn btn-primary" type="submit">+ Kategori</button>
        </form>
    </section>
<?php endif; ?>

<section class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Judul &amp; Nomor</th>
                <th>Kategori &amp; Unit</th>
                <th>Versi</th>
                <th>Lampiran</th>
                <th>Status</th>
                <?php if ($manage): ?>
                    <th style="text-align: right;">Aksi</th>
                <?php endif; ?>
            </tr>
        </thead>
        <tbody>
            <?php if ($sops === []): ?>
                <tr>
                    <td colspan="<?= $manage ? 6 : 5 ?>" style="text-align: center; padding: 1.75rem; color: var(--text-muted);">
                        Belum ada SOP<?= $manage ? '' : ' yang terbit' ?>.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($sops as $s): ?>
                    <?php $status = (string) $s['status']; ?>
                    <tr>
                        <td>
                            <div><strong><?= esc((string) $s['title']) ?></strong></div>
                            <div style="font-size: 0.82rem; color: var(--text-muted);">
                                Nomor: <?= esc((string) ($s['number_text'] ?? '') !== '' ? (string) $s['number_text'] : '—') ?>
                            </div>
                        </td>
                        <td style="font-size: 0.85rem;">
                            <div><?= esc((string) ($s['category_name'] ?? '—')) ?></div>
                            <div style="color: var(--text-muted);"><?= esc((string) ($s['work_unit_name'] ?? '—')) ?></div>
                        </td>
                        <td>v<?= (int) $s['version'] ?></td>
                        <td>
                            <span class="badge badge-primary"><?= (int) ($attachCounts[(int) $s['id']] ?? 0) ?> berkas</span>
                        </td>
                        <td>
                            <?php
                            $badge = match ($status) {
                                'issued'    => 'badge-success',
                                'draft'     => 'badge-warning',
                                'superseded' => 'badge-primary',
                                default     => 'badge-primary',
                            };
                            ?>
                            <span class="badge <?= $badge ?>"><?= esc((string) ($statusLabels[$status] ?? $status)) ?></span>
                        </td>
                        <?php if ($manage): ?>
                            <td style="text-align: right; white-space: nowrap;">
                                <a class="btn btn-outline btn-sm" href="<?= site_url('panel/sop/' . (int) $s['id']) ?>">Detail</a>
                                <?php if ($status === 'draft'): ?>
                                    <a class="btn btn-outline btn-sm" href="<?= site_url('panel/sop/' . (int) $s['id'] . '/edit') ?>">Edit</a>
                                    <form action="<?= site_url('panel/sop/' . (int) $s['id'] . '/hapus') ?>" method="post" style="display: inline;" onsubmit="return confirm('Hapus draft SOP beserta lampirannya?');">
                                        <?= csrf_field() ?>
                                        <button class="btn btn-outline btn-sm" type="submit" style="color: var(--danger); border-color: #fecaca;">Hapus</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<?= $this->endSection() ?>
<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<?= $this->include('panel/organization/tabs') ?>

<?php $pageUrl = static fn (int $p): string => site_url('panel/organisasi/jabatan') . '?' . http_build_query(array_filter($filters, static fn ($v) => $v !== '') + ['page' => $p]); ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2" style="margin-bottom: 1rem;">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">Jabatan</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Jabatan induk menentukan atasan langsung pada alur persetujuan cuti. <?= (int) $total ?> jabatan.
            </p>
        </div>
        <a class="btn btn-primary btn-sm" href="<?= site_url('panel/organisasi/jabatan/tambah') ?>">+ Tambah Jabatan</a>
    </div>

    <form method="get" action="<?= site_url('panel/organisasi/jabatan') ?>" class="flex wrap gap-2" style="align-items: end;">
        <div style="flex: 1 1 220px;">
            <label class="form-label" for="q" style="display: block; margin-bottom: 0.3rem;">Cari Kode / Nama</label>
            <input class="form-control" id="q" name="q" type="text" value="<?= esc($filters['q'], 'attr') ?>" placeholder="Ketik kata kunci...">
        </div>
        <div style="flex: 1 1 220px;">
            <label class="form-label" for="unit" style="display: block; margin-bottom: 0.3rem;">Unit Kerja</label>
            <select class="form-control" id="unit" name="unit">
                <option value="">Semua Unit</option>
                <?php foreach ($units as $un): ?>
                    <option value="<?= (int) $un['id'] ?>" <?= $filters['unit'] === (string) $un['id'] ? 'selected' : '' ?>><?= esc((string) $un['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div style="flex: 0 1 160px;">
            <label class="form-label" for="status" style="display: block; margin-bottom: 0.3rem;">Status</label>
            <select class="form-control" id="status" name="status">
                <option value="">Semua</option>
                <option value="1" <?= $filters['status'] === '1' ? 'selected' : '' ?>>Aktif</option>
                <option value="0" <?= $filters['status'] === '0' ? 'selected' : '' ?>>Nonaktif</option>
            </select>
        </div>
        <div class="flex gap-1">
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-outline" href="<?= site_url('panel/organisasi/jabatan') ?>">Reset</a>
        </div>
    </form>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Kode</th>
                <th>Jabatan</th>
                <th>Unit Kerja</th>
                <th>Atasan (Jabatan Induk)</th>
                <th>Pegawai</th>
                <th>Status</th>
                <th style="text-align: right;">Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($positions === []): ?>
                <tr><td colspan="7" style="text-align: center; padding: 1.75rem; color: var(--text-muted);">Tidak ada jabatan.</td></tr>
            <?php else: ?>
                <?php foreach ($positions as $p): ?>
                    <tr>
                        <td><code><?= esc((string) $p['code']) ?></code></td>
                        <td>
                            <div style="font-weight: 700; padding-left: <?= str_repeat('1.25rem', (int) ($p['depth'] ?? 0)) ?>;"><?= esc((string) $p['name']) ?></div>
                            <div style="font-size: 0.78rem; color: var(--text-muted);">
                                <?= esc((string) ($p['echelon_level'] ?? '')) ?>
                                <?php if ((int) $p['is_unit_head'] === 1): ?> &bull; Pimpinan unit<?php endif; ?>
                                <?php if ((int) $p['is_delegated_leave_approver'] === 1): ?> &bull; Penerima delegasi PyB<?php endif; ?>
                            </div>
                        </td>
                        <td><?= esc((string) ($p['work_unit_name'] ?? '-')) ?></td>
                        <td><?= esc((string) ($p['parent_name'] ?? '—')) ?></td>
                        <td><?= (int) $p['employee_count'] ?></td>
                        <td><span class="badge badge-primary"><?= (int) $p['is_active'] === 1 ? 'Aktif' : 'Nonaktif' ?></span></td>
                        <td style="text-align: right; white-space: nowrap;">
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/organisasi/jabatan/' . (int) $p['id'] . '/edit') ?>">Edit</a>
                            <form method="post" action="<?= site_url('panel/organisasi/jabatan/' . (int) $p['id'] . '/hapus') ?>" style="display: inline; margin: 0;"
                                  onsubmit="return confirm('Hapus jabatan ini?');">
                                <?= csrf_field() ?>
                                <button class="btn btn-outline btn-sm" type="submit" style="color: var(--danger); border-color: #fecaca;">Hapus</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<?php if ($pages > 1): ?>
    <div class="flex gap-1" style="margin-top: 1rem; align-items: center;">
        <?php if ($page > 1): ?><a class="btn btn-outline btn-sm" href="<?= esc($pageUrl($page - 1), 'attr') ?>">&larr; Sebelumnya</a><?php endif; ?>
        <span style="font-size: 0.86rem; color: var(--text-muted);">Halaman <?= (int) $page ?> dari <?= (int) $pages ?></span>
        <?php if ($page < $pages): ?><a class="btn btn-outline btn-sm" href="<?= esc($pageUrl($page + 1), 'attr') ?>">Berikutnya &rarr;</a><?php endif; ?>
    </div>
<?php endif; ?>

<?= $this->endSection() ?>
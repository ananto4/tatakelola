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
            <h2 style="margin: 0; font-size: 1.15rem;">Master Jenis Cuti</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Atur kode, aturan pemotongan saldo tahunan, batas hari per pengajuan, dan kewajiban lampiran.
            </p>
        </div>
        <a class="btn btn-primary btn-sm" href="<?= site_url('panel/jenis-cuti/tambah') ?>">+ Tambah Jenis Cuti</a>
    </div>

    <form method="get" action="<?= site_url('panel/jenis-cuti') ?>" class="flex wrap gap-2" style="align-items: end;">
        <div style="flex: 1 1 240px;">
            <label class="form-label" for="q">Cari Kode / Nama Jenis Cuti</label>
            <input class="form-control" id="q" name="q" type="text" value="<?= esc($filters['q'] ?? '', 'attr') ?>" placeholder="Contoh: CT, Cuti Tahunan, Sakit...">
        </div>
        <div style="flex: 0 1 160px;">
            <label class="form-label" for="status">Status</label>
            <select class="form-control" id="status" name="status">
                <option value="">Semua</option>
                <option value="1" <?= ($filters['status'] ?? '') === '1' ? 'selected' : '' ?>>Aktif</option>
                <option value="0" <?= ($filters['status'] ?? '') === '0' ? 'selected' : '' ?>>Nonaktif</option>
            </select>
        </div>
        <div class="flex gap-1">
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-outline" href="<?= site_url('panel/jenis-cuti') ?>">Reset</a>
        </div>
    </form>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Kode &amp; Nama</th>
                <th>Aturan Saldo &amp; Durasi</th>
                <th>Lampiran</th>
                <th>Status</th>
                <th style="text-align: right;">Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($leaveTypes === []): ?>
                <tr>
                    <td colspan="5" style="text-align: center; padding: 1.75rem; color: var(--text-muted);">
                        Belum ada data jenis cuti.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($leaveTypes as $lt): ?>
                    <tr>
                        <td>
                            <div><code><?= esc((string) $lt['code']) ?></code> <strong><?= esc((string) $lt['name']) ?></strong></div>
                            <?php if (! empty($lt['description'])): ?>
                                <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 0.2rem;"><?= esc((string) $lt['description']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td style="font-size: 0.85rem;">
                            <div>
                                Potong Saldo Tahunan:
                                <strong><?= ! empty($lt['deducts_annual_balance']) ? 'Ya (FIFO)' : 'Tidak' ?></strong>
                            </div>
                            <div style="color: var(--text-muted);">
                                Batas/Pengajuan: <?= ! empty($lt['max_days_per_request']) ? esc((string) $lt['max_days_per_request']) . ' hari' : 'Mengikuti saldo/aturan' ?>
                                &bull; <?= ! empty($lt['counts_working_days']) ? 'Hari Kerja' : 'Hari Kalender' ?>
                            </div>
                        </td>
                        <td>
                            <?php if (! empty($lt['requires_attachment'])): ?>
                                <span class="badge badge-warning">Wajib Lampiran</span>
                            <?php else: ?>
                                <span class="badge badge-primary">Opsional</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (! empty($lt['is_active'])): ?>
                                <span class="badge badge-success">Aktif</span>
                            <?php else: ?>
                                <span class="badge badge-danger">Nonaktif</span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align: right; white-space: nowrap;">
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/jenis-cuti/' . (int) $lt['id'] . '/edit') ?>">Edit</a>
                            <form action="<?= site_url('panel/jenis-cuti/' . (int) $lt['id'] . '/hapus') ?>" method="post" style="display: inline;" onsubmit="return confirm('Hapus atau nonaktifkan jenis cuti ini?');">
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

<?= $this->endSection() ?>
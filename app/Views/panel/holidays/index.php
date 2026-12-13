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
            <h2 style="margin: 0; font-size: 1.15rem;">Master Hari Libur</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Tanggal di sini dikecualikan dari hitungan hari kerja cuti. Cuti Bersama yang memotong saldo ditandai khusus.
            </p>
        </div>
        <div class="flex gap-1">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/hari-libur/impor') ?>">Impor Hari Libur</a>
            <a class="btn btn-primary btn-sm" href="<?= site_url('panel/hari-libur/tambah') ?>">+ Tambah Hari Libur</a>
        </div>
    </div>

    <form method="get" action="<?= site_url('panel/hari-libur') ?>" class="flex wrap gap-2" style="align-items: end;">
        <div style="flex: 1 1 240px;">
            <label class="form-label" for="q">Cari Keterangan</label>
            <input class="form-control" id="q" name="q" type="text" value="<?= esc($filters['q'] ?? '', 'attr') ?>" placeholder="Contoh: Tahun Baru, Idul Fitri, Cuti Bersama...">
        </div>
        <div style="flex: 0 1 160px;">
            <label class="form-label" for="tahun">Tahun</label>
            <select class="form-control" id="tahun" name="tahun">
                <option value="">Semua Tahun</option>
                <?php foreach ($years ?? [] as $year): ?>
                    <option value="<?= (int) $year ?>" <?= (string) ($filters['tahun'] ?? '') === (string) $year ? 'selected' : '' ?>><?= (int) $year ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div style="flex: 0 1 180px;">
            <label class="form-label" for="jenis">Jenis</label>
            <select class="form-control" id="jenis" name="jenis">
                <option value="">Semua</option>
                <option value="regular" <?= ($filters['jenis'] ?? '') === 'regular' ? 'selected' : '' ?>>Hari Libur</option>
                <option value="joint" <?= ($filters['jenis'] ?? '') === 'joint' ? 'selected' : '' ?>>Cuti Bersama</option>
            </select>
        </div>
        <div class="flex gap-1">
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-outline" href="<?= site_url('panel/hari-libur') ?>">Reset</a>
        </div>
    </form>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Tanggal</th>
                <th>Keterangan</th>
                <th>Jenis</th>
                <th style="text-align: right;">Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($holidays === []): ?>
                <tr>
                    <td colspan="4" style="text-align: center; padding: 1.75rem; color: var(--text-muted);">
                        Belum ada data hari libur.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($holidays as $holiday): ?>
                    <tr>
                        <td>
                            <div style="font-weight: 700;"><?= esc((string) ($holiday['date_display'] ?? $holiday['holiday_date'])) ?></div>
                            <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 0.15rem;">
                                <?= esc((string) ($holiday['day_name'] ?? '-')) ?> &bull; <code><?= esc((string) $holiday['holiday_date']) ?></code>
                            </div>
                        </td>
                        <td><?= esc((string) $holiday['description']) ?></td>
                        <td>
                            <?php if (! empty($holiday['is_joint_leave'])): ?>
                                <span class="badge badge-warning">Cuti Bersama</span>
                                <?php if (! empty($holiday['deducts_annual_leave'])): ?>
                                    <div style="margin-top: 0.35rem;">
                                        <span class="badge badge-success">Potong Saldo Cuti</span>
                                    </div>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="badge badge-primary">Hari Libur</span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align: right; white-space: nowrap;">
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/hari-libur/' . (int) $holiday['id'] . '/edit') ?>">Edit</a>
                            <form action="<?= site_url('panel/hari-libur/' . (int) $holiday['id'] . '/hapus') ?>" method="post" style="display: inline;" onsubmit="return confirm('Hapus hari libur ini? Tanggal tersebut tidak lagi dikecualikan dari hitungan hari kerja cuti.');">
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

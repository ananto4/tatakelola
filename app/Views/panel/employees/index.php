<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert">
        <?= esc((string) session()->getFlashdata('success')) ?>
    </div>
<?php endif; ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert">
        <?= esc((string) session()->getFlashdata('error')) ?>
    </div>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2" style="margin-bottom: 1rem;">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">Daftar Pegawai</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Kelola profil PNS/PPPK, jabatan struktural/fungsional, dan akun login terkait.
            </p>
        </div>
        <a class="btn btn-primary btn-sm" href="<?= site_url('panel/pegawai/tambah') ?>">+ Tambah Pegawai</a>
    </div>

    <form method="get" action="<?= site_url('panel/pegawai') ?>" class="flex wrap gap-2" style="align-items: end;">
        <div style="flex: 1 1 240px;">
            <label class="form-label" for="q" style="display: block; margin-bottom: 0.3rem;">Cari NIP / Nama / Jabatan</label>
            <input class="form-control" id="q" name="q" type="text" value="<?= esc($filters['q'] ?? '', 'attr') ?>" placeholder="Ketik kata kunci...">
        </div>

        <div style="flex: 0 1 160px;">
            <label class="form-label" for="type" style="display: block; margin-bottom: 0.3rem;">Jenis Pegawai</label>
            <select class="form-control" id="type" name="type">
                <option value="">Semua</option>
                <option value="PNS" <?= ($filters['type'] ?? '') === 'PNS' ? 'selected' : '' ?>>PNS</option>
                <option value="PPPK" <?= ($filters['type'] ?? '') === 'PPPK' ? 'selected' : '' ?>>PPPK</option>
            </select>
        </div>

        <div style="flex: 0 1 160px;">
            <label class="form-label" for="status" style="display: block; margin-bottom: 0.3rem;">Status</label>
            <select class="form-control" id="status" name="status">
                <option value="">Semua Status</option>
                <option value="1" <?= ($filters['status'] ?? '') === '1' ? 'selected' : '' ?>>Aktif</option>
                <option value="0" <?= ($filters['status'] ?? '') === '0' ? 'selected' : '' ?>>Nonaktif</option>
            </select>
        </div>

        <div class="flex gap-1">
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-outline" href="<?= site_url('panel/pegawai') ?>">Reset</a>
        </div>
    </form>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Pegawai</th>
                <th>NIP &amp; Jenis</th>
                <th>Jabatan &amp; Unit Kerja</th>
                <th>Akun Login</th>
                <th>Role</th>
                <th>Status</th>
                <th style="text-align: right;">Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($employees === []): ?>
                <tr>
                    <td colspan="7" style="text-align: center; padding: 1.75rem; color: var(--text-muted);">
                        Tidak ada data pegawai yang sesuai filter.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($employees as $emp): ?>
                    <tr>
                        <td>
                            <div style="font-weight: 700;"><?= esc((string) $emp['display_name']) ?></div>
                            <div style="font-size: 0.82rem; color: var(--text-muted);">
                                <?= esc((string) ($emp['rank_grade'] ?: '-')) ?> &bull; TMT <?= esc((string) $emp['appointment_date']) ?>
                            </div>
                        </td>
                        <td>
                            <div><code><?= esc((string) $emp['nip']) ?></code></div>
                            <div style="margin-top: 0.25rem;">
                                <span class="badge badge-primary"><?= esc((string) $emp['employment_type']) ?></span>
                            </div>
                        </td>
                        <td>
                            <div style="font-weight: 600;"><?= esc((string) ($emp['position_name'] ?? 'Belum ditetapkan')) ?></div>
                            <div style="font-size: 0.82rem; color: var(--text-muted);"><?= esc((string) ($emp['work_unit_name'] ?? '-')) ?></div>
                        </td>
                        <td>
                            <?php if (! empty($emp['username'])): ?>
                                <code><?= esc((string) $emp['username']) ?></code>
                            <?php else: ?>
                                <span style="font-size: 0.82rem; color: var(--text-muted);">Belum ada akun</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge badge-warning"><?= esc(strtoupper((string) $emp['system_role'])) ?></span>
                        </td>
                        <td>
                            <?php if ((int) $emp['is_active'] === 1): ?>
                                <span class="badge badge-success">Aktif</span>
                            <?php else: ?>
                                <span class="badge badge-danger">Nonaktif</span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align: right; white-space: nowrap;">
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/pegawai/' . (int) $emp['id'] . '/edit') ?>">Edit</a>
                            <form action="<?= site_url('panel/pegawai/' . (int) $emp['id'] . '/hapus') ?>" method="post" style="display: inline;" onsubmit="return confirm('Hapus atau nonaktifkan data pegawai ini?');">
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
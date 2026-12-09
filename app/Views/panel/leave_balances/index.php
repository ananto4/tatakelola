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
            <h2 style="margin: 0; font-size: 1.15rem;">Saldo Cuti Tahunan (Tahun <?= esc((string) ($year ?? date('Y'))) ?>)</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Kelola kuota cuti tahun berjalan (N) serta sisa penangguhan tahun sebelumnya (N-1 &amp; N-2) untuk alokasi FIFO.
            </p>
        </div>
        <a class="btn btn-primary btn-sm" href="<?= site_url('panel/saldo-cuti/tambah?year=' . (int) ($year ?? date('Y'))) ?>">
            + Tambah Manual
        </a>
    </div>

    <form method="get" action="<?= site_url('panel/saldo-cuti') ?>" class="flex wrap gap-2" style="align-items: end;">
        <div style="flex: 0 1 130px;">
            <label class="form-label" for="year">Tahun Cuti</label>
            <input class="form-control" id="year" name="year" type="number" min="2020" max="2099" value="<?= (int) ($year ?? date('Y')) ?>">
        </div>

        <div style="flex: 1 1 220px;">
            <label class="form-label" for="q">Cari NIP / Nama / Jabatan</label>
            <input class="form-control" id="q" name="q" type="text" value="<?= esc((string) ($keyword ?? ''), 'attr') ?>" placeholder="Ketik kata kunci...">
        </div>

        <div class="flex gap-1">
            <button class="btn btn-primary" type="submit">Tampilkan</button>
            <a class="btn btn-outline" href="<?= site_url('panel/saldo-cuti') ?>">Tahun Ini</a>
        </div>
    </form>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <h3 style="margin: 0 0 0.5rem; font-size: 1rem;">Inisialisasi Massal Pegawai Aktif</h3>
    <p style="margin: 0 0 0.85rem; font-size: 0.84rem; color: var(--text-muted);">
        Membuatkan record saldo otomatis hanya untuk pegawai aktif yang belum memiliki saldo pada tahun yang dipilih.
    </p>

    <form method="post" action="<?= site_url('panel/saldo-cuti/inisialisasi') ?>" class="flex wrap gap-2" style="align-items: end;" onsubmit="return confirm('Generate saldo massal untuk pegawai aktif yang belum terdaftar pada tahun ini?');">
        <?= csrf_field() ?>
        <input type="hidden" name="year" value="<?= (int) ($year ?? date('Y')) ?>">

        <div style="flex: 0 1 150px;">
            <label class="form-label" for="init_quota">Kuota Tahun N</label>
            <input class="form-control" id="init_quota" name="current_year_quota" type="number" min="0" max="60" value="12" required>
        </div>

        <div style="flex: 0 1 150px;">
            <label class="form-label" for="init_n1">Sisa N-1</label>
            <input class="form-control" id="init_n1" name="previous_year_remaining" type="number" min="0" max="60" value="0">
        </div>

        <div style="flex: 0 1 150px;">
            <label class="form-label" for="init_n2">Sisa N-2</label>
            <input class="form-control" id="init_n2" name="two_years_ago_remaining" type="number" min="0" max="60" value="0">
        </div>

        <button class="btn btn-primary" type="submit">Generate Saldo Tahun <?= (int) ($year ?? date('Y')) ?></button>
    </form>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Pegawai</th>
                <th>Sisa N-2</th>
                <th>Sisa N-1</th>
                <th>Sisa Tahun N</th>
                <th>Total Tersedia</th>
                <th style="text-align: right;">Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($balances === []): ?>
                <tr>
                    <td colspan="6" style="text-align: center; padding: 1.75rem; color: var(--text-muted);">
                        Belum ada data saldo cuti untuk tahun <?= (int) ($year ?? date('Y')) ?>. Gunakan form inisialisasi massal di atas atau tambah manual.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($balances as $b): ?>
                    <tr>
                        <td>
                            <div style="font-weight: 700;"><?= esc((string) $b['display_name']) ?></div>
                            <div style="font-size: 0.8rem; color: var(--text-muted);">
                                NIP: <?= esc((string) $b['nip']) ?> &bull; <?= esc((string) ($b['position_name'] ?? '-')) ?>
                            </div>
                        </td>
                        <td>
                            <?= (int) $b['rem_n2'] ?> hr
                            <span style="font-size: 0.78rem; color: var(--text-muted);">
                                (<?= (int) $b['used_two_years_ago'] ?>/<?= (int) $b['two_years_ago_remaining'] ?>)
                            </span>
                        </td>
                        <td>
                            <?= (int) $b['rem_n1'] ?> hr
                            <span style="font-size: 0.78rem; color: var(--text-muted);">
                                (<?= (int) $b['used_previous_year'] ?>/<?= (int) $b['previous_year_remaining'] ?>)
                            </span>
                        </td>
                        <td>
                            <?= (int) $b['rem_n'] ?> hr
                            <span style="font-size: 0.78rem; color: var(--text-muted);">
                                (<?= (int) $b['used_current_year'] ?>/<?= (int) $b['current_year_quota'] ?>)
                            </span>
                        </td>
                        <td>
                            <span class="badge badge-success"><?= (int) $b['total_rem'] ?> Hari</span>
                        </td>
                        <td style="text-align: right; white-space: nowrap;">
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/saldo-cuti/' . (int) $b['id'] . '/edit') ?>">Edit</a>
                            <form action="<?= site_url('panel/saldo-cuti/' . (int) $b['id'] . '/hapus') ?>" method="post" style="display: inline;" onsubmit="return confirm('Hapus data saldo cuti ini?');">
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
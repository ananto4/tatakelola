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
            <h2 style="margin: 0; font-size: 1.15rem;">Surat Tugas &amp; SPPD</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Satu Surat Tugas untuk banyak pegawai; SPPD dicetak terpisah per orang. Tanpa approval — petugas langsung mencatat dan mencetak Word.
            </p>
        </div>
        <div class="flex gap-1">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/surat-tugas-sppd/templates') ?>">Template Cetak</a>
            <a class="btn btn-primary btn-sm" href="<?= site_url('panel/surat-tugas-sppd/tambah') ?>">+ Tambah Surat Tugas</a>
        </div>
    </div>

    <form method="get" action="<?= site_url('panel/surat-tugas-sppd') ?>" class="flex wrap gap-2" style="align-items: end;">
        <div style="flex: 1 1 240px;">
            <label class="form-label" for="q">Cari Nomor / Maksud / Tujuan / Peserta</label>
            <input class="form-control" id="q" name="q" type="text" value="<?= esc($filters['q'] ?? '', 'attr') ?>" placeholder="Contoh: ST/001, pembinaan, Makassar">
        </div>
        <div style="flex: 0 1 170px;">
            <label class="form-label" for="bulan">Bulan Berangkat</label>
            <input class="form-control" id="bulan" name="bulan" type="month" value="<?= esc($filters['bulan'] ?? '', 'attr') ?>">
        </div>
        <div class="flex gap-1">
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-outline" href="<?= site_url('panel/surat-tugas-sppd') ?>">Reset</a>
        </div>
    </form>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Surat Tugas</th>
                <th>Perjalanan</th>
                <th>Peserta &amp; SPPD</th>
                <th>Dokumen</th>
                <th style="text-align: right;">Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($orders === []): ?>
                <tr>
                    <td colspan="5" style="text-align: center; padding: 1.75rem; color: var(--text-muted);">
                        Belum ada Surat Tugas.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($orders as $order): ?>
                    <tr>
                        <td>
                            <div><code><?= esc((string) ($order['st_number'] ?? 'Belum bernomor')) ?></code></div>
                            <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 0.2rem;">
                                <?= esc(trim((string) ($order['purpose'] ?? '')) !== '' ? mb_strimwidth((string) $order['purpose'], 0, 90, '…') : '-') ?>
                            </div>
                        </td>
                        <td>
                            <div><?= esc((string) ($order['origin_text'] ?? '-')) ?> → <?= esc((string) ($order['destination_text'] ?? '-')) ?></div>
                            <div style="font-size: 0.82rem; color: var(--text-muted);">
                                <?= esc((string) ($order['departure_date'] ?? '')) ?> s.d. <?= esc((string) ($order['return_date'] ?? '')) ?>
                                <?php if (! empty($order['duration_days'])): ?>(<?= (int) $order['duration_days'] ?> hari)<?php endif; ?>
                            </div>
                        </td>
                        <td>
                            <div><?= (int) ($order['participant_count'] ?? 0) ?> peserta</div>
                            <div style="font-size: 0.82rem; color: var(--text-muted);">
                                SPPD <?= (int) ($order['sppd_numbered'] ?? 0) ?> / <?= (int) ($order['sppd_total'] ?? 0) ?> bernomor
                            </div>
                        </td>
                        <td>
                            <?php if (($order['document_state'] ?? '') === 'Siap Cetak'): ?>
                                <span class="badge badge-success">Siap Cetak</span>
                            <?php elseif (($order['document_state'] ?? '') === 'SPPD Belum Lengkap'): ?>
                                <span class="badge badge-warning">SPPD Belum Lengkap</span>
                            <?php else: ?>
                                <span class="badge badge-danger">Belum Lengkap</span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align: right; white-space: nowrap;">
                            <a class="btn btn-primary btn-sm" href="<?= site_url('panel/surat-tugas-sppd/' . (int) $order['id']) ?>">Detail</a>
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/surat-tugas-sppd/' . (int) $order['id'] . '/word') ?>">Word ST</a>
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/surat-tugas-sppd/' . (int) $order['id'] . '/edit') ?>">Edit</a>
                            <form action="<?= site_url('panel/surat-tugas-sppd/' . (int) $order['id'] . '/hapus') ?>" method="post" style="display: inline;" onsubmit="return confirm('Hapus Surat Tugas ini beserta peserta dan SPPD-nya?');">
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

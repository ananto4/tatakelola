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
            <h2 style="margin: 0; font-size: 1.15rem;">Semua Kunjungan</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">Riwayat buku tamu dengan filter periode dan ekspor CSV.</p>
        </div>
        <a class="btn btn-outline btn-sm" href="<?= site_url('panel/buku-tamu/semua?' . http_build_query(array_merge($filters, ['unduh' => 'csv']))) ?>">Unduh CSV</a>
    </div>

    <form method="get" action="<?= site_url('panel/buku-tamu/semua') ?>" class="flex wrap gap-2" style="align-items: end;">
        <div style="flex: 1 1 220px;">
            <label class="form-label" for="q">Cari</label>
            <input class="form-control" id="q" name="q" type="text" value="<?= esc($filters['q'] ?? '', 'attr') ?>" placeholder="Nama tamu, instansi, pegawai, tujuan...">
        </div>
        <div style="flex: 0 1 150px;">
            <label class="form-label" for="dari">Dari</label>
            <input class="form-control" id="dari" name="dari" type="date" value="<?= esc($filters['dari'] ?? '', 'attr') ?>">
        </div>
        <div style="flex: 0 1 150px;">
            <label class="form-label" for="sampai">Sampai</label>
            <input class="form-control" id="sampai" name="sampai" type="date" value="<?= esc($filters['sampai'] ?? '', 'attr') ?>">
        </div>
        <div style="flex: 0 1 180px;">
            <label class="form-label" for="status">Status</label>
            <select class="form-control" id="status" name="status">
                <option value="">Semua Status</option>
                <?php foreach ($statusLabels as $code => $meta): ?>
                    <option value="<?= esc($code, 'attr') ?>" <?= ($filters['status'] ?? '') === $code ? 'selected' : '' ?>><?= esc($meta['label']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="flex gap-1">
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-outline" href="<?= site_url('panel/buku-tamu/semua') ?>">Reset</a>
        </div>
    </form>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Tanggal &amp; Tamu</th>
                <th>Instansi / Tujuan</th>
                <th>Pegawai Ditemui</th>
                <th>Status</th>
                <th>Masuk – Keluar</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($rows === []): ?>
                <tr>
                    <td colspan="5" style="text-align: center; padding: 1.75rem; color: var(--text-muted);">
                        Belum ada kunjungan pada filter ini.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($rows as $r): ?>
                    <?php $meta = $statusLabels[(string) $r['status']] ?? ['label' => (string) $r['status'], 'class' => 'badge-secondary']; ?>
                    <tr>
                        <td>
                            <div style="font-weight: 700;"><?= esc((string) $r['visitor_name']) ?></div>
                            <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 0.15rem;">
                                <?= esc((string) ($r['created_at'] ?? '-')) ?> &bull; <?= ($r['source'] ?? '') === 'publik' ? 'Form QR' : 'Petugas' ?>
                            </div>
                        </td>
                        <td>
                            <div><?= esc((string) ($r['organization'] ?? '-')) ?></div>
                            <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 0.15rem;"><?= esc((string) ($r['purpose_name'] ?? '')) ?></div>
                        </td>
                        <td><?= esc((string) ($r['employee_name'] ?? '')) !== '' ? esc((string) $r['employee_name']) : '<span style="color: var(--text-muted);">— tanpa pegawai —</span>' ?></td>
                        <td><span class="badge <?= esc($meta['class']) ?>"><?= esc($meta['label']) ?></span></td>
                        <td style="font-size: 0.85rem;">
                            <?= esc((string) ($r['checked_in_at'] ?? '—')) ?><br><?= esc((string) ($r['checked_out_at'] ?? '—')) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<?= $this->endSection() ?>

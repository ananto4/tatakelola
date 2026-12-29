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
            <h2 style="margin: 0; font-size: 1.15rem;">SK Pengguna BMN</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Satu SK Pengguna dapat menetapkan banyak aset BMN; BAST penyerahan dan pengembalian dicatat per aset.
                Nomor SK terkunci setelah diterbitkan.
            </p>
        </div>
        <div class="flex gap-1">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/bmn') ?>">Data BMN</a>
            <a class="btn btn-primary btn-sm" href="<?= site_url('panel/bmn/sk/tambah') ?>">+ Terbitkan SK Pengguna</a>
        </div>
    </div>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Nomor SK</th>
                <th>Tanggal SK</th>
                <th>Pengguna BMN</th>
                <th>Aset</th>
                <th>BAST Serah</th>
                <th>BAST Kembali</th>
                <th style="text-align: right;">Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($skList === []): ?>
                <tr>
                    <td colspan="7" style="text-align: center; padding: 1.75rem; color: var(--text-muted);">
                        Belum ada SK Pengguna BMN.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($skList as $sk): ?>
                    <tr>
                        <td><strong><?= esc((string) $sk['sk_number']) ?></strong></td>
                        <td><?= esc((string) ($sk['sk_date'] ?? '-')) ?></td>
                        <td>
                            <div><?= esc((string) $sk['user_full_name']) ?></div>
                            <div style="font-size: 0.82rem; color: var(--text-muted);">
                                <?= esc(trim((string) (($sk['user_position_name'] ?? '') !== '' ? $sk['user_position_name'] . ' • ' : '') . (! empty($sk['user_nip']) ? 'NIP ' . (string) $sk['user_nip'] : ''))) ?>
                            </div>
                        </td>
                        <td><?= (int) ($sk['asset_count'] ?? 0) ?> <span style="color: var(--text-muted); font-size: 0.82rem;">(<?= (int) ($sk['active_count'] ?? 0) ?> aktif)</span></td>
                        <td><?= (int) ($sk['handover_count'] ?? 0) ?> / <?= (int) ($sk['asset_count'] ?? 0) ?></td>
                        <td><?= (int) ($sk['return_count'] ?? 0) ?> / <?= (int) ($sk['asset_count'] ?? 0) ?></td>
                        <td style="text-align: right; white-space: nowrap;">
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/bmn/sk/' . (int) $sk['id']) ?>">Detail</a>
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/bmn/sk/' . (int) $sk['id'] . '/word') ?>">Unduh SK Word</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<?= $this->endSection() ?>

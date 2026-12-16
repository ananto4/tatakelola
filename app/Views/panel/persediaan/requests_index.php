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
            <h2 style="margin: 0; font-size: 1.15rem;">Permintaan Persediaan (Bon)</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                <?= ! empty($canManage) ? 'Seluruh bon permintaan.' : 'Bon permintaan milik Anda.' ?>
                Bon yang diajukan dapat dicetak (PDF/Word); tanda terima tersedia setelah barang dikeluarkan.
            </p>
        </div>
        <div class="flex gap-1">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/persediaan/katalog') ?>">Katalog Barang</a>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/persediaan/keranjang') ?>">Keranjang Saya</a>
            <a class="btn btn-primary btn-sm" href="<?= site_url('panel/persediaan/permintaan/tambah') ?>">+ Buat Bon Permintaan</a>
        </div>
    </div>

    <form method="get" action="<?= site_url('panel/persediaan/permintaan') ?>" class="flex wrap gap-2" style="align-items: end; margin-top: 1rem;">
        <div style="flex: 1 1 240px;">
            <label class="form-label" for="q">Cari Nomor / Peminta</label>
            <input class="form-control" id="q" name="q" type="text" value="<?= esc($filters['q'] ?? '', 'attr') ?>">
        </div>
        <div style="flex: 0 1 200px;">
            <label class="form-label" for="status">Status</label>
            <select class="form-control" id="status" name="status">
                <option value="">Semua Status</option>
                <?php foreach ($statusLabels ?? [] as $key => $label): ?>
                    <option value="<?= esc((string) $key, 'attr') ?>" <?= ($filters['status'] ?? '') === $key ? 'selected' : '' ?>><?= esc((string) $label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="flex gap-1">
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-outline" href="<?= site_url('panel/persediaan/permintaan') ?>">Reset</a>
        </div>
    </form>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead><tr><th>Nomor Bon</th><th>Tanggal</th><th>Peminta</th><th>Gudang</th><th>Status</th><th style="text-align: right;">Aksi</th></tr></thead>
        <tbody>
            <?php if (($requests ?? []) === []): ?>
                <tr><td colspan="6" style="text-align: center; padding: 1.5rem; color: var(--text-muted);">Belum ada bon permintaan.</td></tr>
            <?php else: ?>
                <?php $badges = ['draft' => 'badge-warning', 'submitted' => 'badge-primary', 'reserved' => 'badge-primary', 'partially_issued' => 'badge-warning', 'fulfilled' => 'badge-success', 'rejected' => 'badge-danger', 'cancelled' => 'badge-danger']; ?>
                <?php foreach ($requests as $req): ?>
                    <tr>
                        <td><code><?= esc((string) ($req['number_text'] ?? ('#' . $req['id']))) ?></code></td>
                        <td><?= esc((string) ($req['request_date'] ?? '-')) ?></td>
                        <td><strong><?= esc((string) ($req['requester_name'] ?? '-')) ?></strong></td>
                        <td><?= esc((string) ($req['location_name'] ?? '-')) ?></td>
                        <td><span class="badge <?= esc($badges[$req['status']] ?? 'badge-primary') ?>"><?= esc((string) (($statusLabels ?? [])[$req['status']] ?? $req['status'])) ?></span></td>
                        <td style="text-align: right;">
                            <a class="btn btn-primary btn-sm" href="<?= site_url('panel/persediaan/permintaan/' . (int) $req['id']) ?>">Detail</a>
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/persediaan/permintaan/' . (int) $req['id'] . '/bon/pdf') ?>">Bon PDF</a>
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/persediaan/permintaan/' . (int) $req['id'] . '/bon/word') ?>">Bon Word</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<?= $this->endSection() ?>

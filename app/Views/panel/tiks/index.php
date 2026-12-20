<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<section class="card">
    <div style="display: flex; justify-content: space-between; align-items: center; gap: 1rem; flex-wrap: wrap;">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">Daftar Aplikasi &amp; Infrastruktur TI</h2>
            <p style="color: var(--text-muted); margin: 0.25rem 0 0; font-size: 0.9rem;">
                Inventaris perangkat lunak &amp; perangkat TI non-BMN beserta lisensi dan masa berlakunya.
                Aset fisik TIK tercatat di modul BMN.
            </p>
        </div>
        <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
            <a class="btn btn-outline" href="<?= site_url('panel/tik/ekspor/excel') ?>">Ekspor Excel</a>
            <?php if ($canManage): ?>
                <a class="btn btn-primary" href="<?= site_url('panel/tik/tambah') ?>">+ Tambah Item</a>
            <?php endif; ?>
        </div>
    </div>

    <div style="display: flex; gap: 0.5rem; flex-wrap: wrap; margin-top: 1rem;">
        <span class="badge badge-primary">Total <?= (int) $chips['total'] ?></span>
        <span class="badge badge-success">Aktif <?= (int) $chips['aktif'] ?></span>
        <?php if ((int) $chips['dekat'] > 0): ?>
            <a class="badge badge-warning" style="text-decoration: none;" href="<?= site_url('panel/tik?expiry=dekat') ?>">Masa berlaku ≤<?= \App\Models\TikItemModel::EXPIRY_WARN_DAYS ?> hari: <?= (int) $chips['dekat'] ?></a>
        <?php else: ?>
            <span class="badge badge-warning">Masa berlaku ≤<?= \App\Models\TikItemModel::EXPIRY_WARN_DAYS ?> hari: 0</span>
        <?php endif; ?>
        <?php if ((int) $chips['lampau'] > 0): ?>
            <a class="badge badge-danger" style="text-decoration: none;" href="<?= site_url('panel/tik?expiry=lampau') ?>">Lisensi lampau: <?= (int) $chips['lampau'] ?></a>
        <?php endif; ?>
    </div>

    <form method="get" action="<?= site_url('panel/tik') ?>" style="display: flex; gap: 0.5rem; flex-wrap: wrap; margin-top: 1rem; align-items: end;">
        <div>
            <label class="form-label" for="f-q">Cari</label>
            <input class="form-control" id="f-q" type="text" name="q" value="<?= esc($keyword) ?>" placeholder="Nama / vendor...">
        </div>
        <div>
            <label class="form-label" for="f-kind">Jenis</label>
            <select class="form-control" id="f-kind" name="kind">
                <option value="">Semua</option>
                <?php foreach ($kinds as $key => $label): ?>
                    <option value="<?= esc($key) ?>" <?= $kindFilter === $key ? 'selected' : '' ?>><?= esc($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="form-label" for="f-status">Status</label>
            <select class="form-control" id="f-status" name="status">
                <option value="">Semua</option>
                <?php foreach ($statusLabels as $key => $label): ?>
                    <option value="<?= esc($key) ?>" <?= $statusFilter === $key ? 'selected' : '' ?>><?= esc($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="form-label" for="f-expiry">Masa berlaku</label>
            <select class="form-control" id="f-expiry" name="expiry">
                <option value="">Semua</option>
                <option value="dekat" <?= $expiryFilter === 'dekat' ? 'selected' : '' ?>>≤<?= \App\Models\TikItemModel::EXPIRY_WARN_DAYS ?> hari</option>
                <option value="lampau" <?= $expiryFilter === 'lampau' ? 'selected' : '' ?>>Lampau</option>
            </select>
        </div>
        <button class="btn btn-primary" type="submit">Filter</button>
        <a class="btn btn-outline" href="<?= site_url('panel/tik') ?>">Reset</a>
    </form>

    <div class="table-wrap" style="margin-top: 1rem;">
        <table class="table">
            <thead>
                <tr>
                    <th>Nama / Vendor</th>
                    <th>Jenis</th>
                    <th>PIC</th>
                    <th>Status</th>
                    <th>Lisensi</th>
                    <th>Masa Berlaku s.d.</th>
                    <th>Pengguna</th>
                    <?php if ($canManage): ?>
                        <th>Aksi</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if ($items === []): ?>
                    <tr>
                        <td colspan="<?= $canManage ? 8 : 7 ?>" style="text-align: center; color: var(--text-muted); padding: 1.5rem;">
                            Belum ada item TI tercatat.
                        </td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($items as $item): ?>
                    <?php $cat = \App\Models\TikItemModel::expiryCategory($item['valid_until'] !== null ? (string) $item['valid_until'] : null); ?>
                    <tr>
                        <td>
                            <strong><?= esc((string) $item['name']) ?></strong>
                            <?php if (($item['vendor'] ?? '') !== ''): ?>
                                <div style="font-size: 0.8rem; color: var(--text-muted);"><?= esc((string) $item['vendor']) ?></div>
                            <?php endif; ?>
                            <?php if (($item['specifications'] ?? '') !== ''): ?>
                                <div style="font-size: 0.8rem; color: var(--text-muted);"><?= esc(mb_strimwidth((string) $item['specifications'], 0, 60, '...')) ?></div>
                            <?php endif; ?>
                        </td>
                        <td><?= esc($kinds[(string) $item['kind']] ?? (string) $item['kind']) ?></td>
                        <td><?= esc((string) ($item['assigned_name'] ?? '—')) ?></td>
                        <td>
                            <span class="badge badge-<?= $item['status'] === \App\Models\TikItemModel::STATUS_AKTIF ? 'success' : 'primary' ?>">
                                <?= esc($statusLabels[(string) $item['status']] ?? (string) $item['status']) ?>
                            </span>
                        </td>
                        <td><?= esc($licenseTypes[(string) ($item['license_type'] ?? '')] ?? ($item['license_type'] !== null && $item['license_type'] !== '' ? (string) $item['license_type'] : '—')) ?></td>
                        <td>
                            <?= esc((string) ($item['valid_until'] ?? '')) !== '' ? esc((string) $item['valid_until']) : '—' ?>
                            <?php if ($cat === 'lampau'): ?>
                                <span class="badge badge-danger">Lampau</span>
                            <?php elseif ($cat === 'dekat'): ?>
                                <span class="badge badge-warning">≤<?= \App\Models\TikItemModel::EXPIRY_WARN_DAYS ?> hari</span>
                            <?php endif; ?>
                        </td>
                        <td><?= $item['user_count'] !== null ? (int) $item['user_count'] : '—' ?></td>
                        <?php if ($canManage): ?>
                            <td style="white-space: nowrap;">
                                <a class="btn btn-sm btn-outline" href="<?= site_url('panel/tik/' . (int) $item['id'] . '/edit') ?>">Edit</a>
                                <form method="post" action="<?= site_url('panel/tik/' . (int) $item['id'] . '/hapus') ?>"
                                      onsubmit="return confirm('Hapus item TI \"<?= esc((string) $item['name'], 'js') ?>\"? Tindakan ini permanen.');"
                                      style="display: inline;">
                                    <?= csrf_field() ?>
                                    <button class="btn btn-sm btn-danger" type="submit">Hapus</button>
                                </form>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?= $this->endSection() ?>
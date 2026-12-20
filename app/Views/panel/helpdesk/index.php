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
            <h2 style="margin: 0; font-size: 1.15rem;">Helpdesk / Insiden TI</h2>
            <p style="color: var(--text-muted); margin: 0.25rem 0 0; font-size: 0.9rem;">
                <?= $canManage
                    ? 'Antrean aduan & permintaan TIK seluruh pegawai — urut status belum-tuntas lalu prioritas.'
                    : 'Tiket aduan/permintaan TIK Anda — urut status belum-tuntas lalu prioritas.' ?>
            </p>
        </div>
        <a class="btn btn-primary" href="<?= site_url('panel/helpdesk/tambah') ?>">+ Buat Tiket</a>
    </div>

    <div style="display: flex; gap: 0.5rem; flex-wrap: wrap; margin-top: 1rem;">
        <span class="badge">Total <?= (int) $totalAll ?></span>
        <span class="badge badge-warning">Terbuka: <?= (int) $chips['terbuka'] ?></span>
        <span class="badge badge-primary">Diproses: <?= (int) $chips['diproses'] ?></span>
        <span class="badge badge-success">Selesai: <?= (int) $chips['selesai'] ?></span>
        <?php if ((int) $chips['ditutup'] > 0): ?>
            <span class="badge">Ditutup: <?= (int) $chips['ditutup'] ?></span>
        <?php endif; ?>
        <?php if ((int) $chips['dibatalkan'] > 0): ?>
            <span class="badge badge-danger">Dibatalkan: <?= (int) $chips['dibatalkan'] ?></span>
        <?php endif; ?>
    </div>

    <form method="get" action="<?= site_url('panel/helpdesk') ?>" style="display: flex; gap: 0.5rem; flex-wrap: wrap; margin-top: 1rem; align-items: end;">
        <div>
            <label class="form-label" for="f-q">Cari</label>
            <input class="form-control" id="f-q" type="text" name="q" value="<?= esc($keyword) ?>" placeholder="Nomor / judul...">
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
            <label class="form-label" for="f-prio">Prioritas</label>
            <select class="form-control" id="f-prio" name="priority">
                <option value="">Semua</option>
                <?php foreach ($priorities as $key => $label): ?>
                    <option value="<?= esc($key) ?>" <?= $prioFilter === $key ? 'selected' : '' ?>><?= esc($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="form-label" for="f-kat">Kategori</label>
            <select class="form-control" id="f-kat" name="category">
                <option value="">Semua</option>
                <?php foreach ($kategories as $key => $label): ?>
                    <option value="<?= esc($key) ?>" <?= $katFilter === $key ? 'selected' : '' ?>><?= esc($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button class="btn btn-primary" type="submit">Filter</button>
        <a class="btn btn-outline" href="<?= site_url('panel/helpdesk') ?>">Reset</a>
    </form>

    <div class="table-wrap" style="margin-top: 1rem;">
        <table class="table">
            <thead>
                <tr>
                    <th>Nomor / Judul</th>
                    <th>Kategori</th>
                    <th>Prioritas</th>
                    <th>Status</th>
                    <th>PIC</th>
                    <?php if ($canManage): ?>
                        <th>Pemohon</th>
                    <?php endif; ?>
                    <th>Dibuat</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php if ($tickets === []): ?>
                    <tr>
                        <td colspan="<?= $canManage ? 8 : 7 ?>" style="text-align: center; color: var(--text-muted); padding: 1.5rem;">
                            Belum ada tiket.
                        </td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($tickets as $t): ?>
                    <tr>
                        <td>
                            <a href="<?= site_url('panel/helpdesk/' . (int) $t['id']) ?>"><strong><?= esc((string) $t['ticket_number']) ?></strong></a>
                            <div style="font-size: 0.85rem;"><?= esc(mb_strimwidth((string) $t['title'], 0, 90, '...')) ?></div>
                        </td>
                        <td><?= esc($kategories[(string) $t['category']] ?? (string) $t['category']) ?></td>
                        <td>
                            <span class="badge badge-<?= $t['priority'] === 'tinggi' ? 'danger' : ($t['priority'] === 'sedang' ? 'warning' : 'primary') ?>">
                                <?= esc($priorities[(string) $t['priority']] ?? (string) $t['priority']) ?>
                            </span>
                        </td>
                        <td>
                            <?php $stClass = match ((string) $t['status']) {
                                'terbuka'  => 'badge-warning',
                                'diproses' => 'badge-primary',
                                'selesai'  => 'badge-success',
                                'dibatalkan' => 'badge-danger',
                                default    => 'badge',
                            }; ?>
                            <span class="<?= $stClass ?>"><?= esc($statusLabels[(string) $t['status']] ?? (string) $t['status']) ?></span>
                        </td>
                        <td><?= esc((string) ($t['assigned_name'] ?? '—')) ?></td>
                        <?php if ($canManage): ?>
                            <td><?= esc((string) ($t['creator_name'] ?? '—')) ?></td>
                        <?php endif; ?>
                        <td style="white-space: nowrap;"><?= esc(date('d/m/Y H:i', strtotime((string) $t['created_at']))) ?></td>
                        <td><a class="btn btn-sm btn-outline" href="<?= site_url('panel/helpdesk/' . (int) $t['id']) ?>">Detail</a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?= $this->endSection() ?>
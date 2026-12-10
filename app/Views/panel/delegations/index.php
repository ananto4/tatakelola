<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<?php
$statusMeta = [
    'running'  => ['Berlaku', 'badge-success'],
    'upcoming' => ['Akan datang', 'badge-warning'],
    'ended'    => ['Berakhir', 'badge-primary'],
    'inactive' => ['Nonaktif', 'badge-danger'],
];
$pageUrl = static fn (int $p): string => site_url('panel/delegasi') . '?' . http_build_query(array_filter($filters, static fn ($v) => $v !== '') + ['page' => $p]);
?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2" style="margin-bottom: 1rem;">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">Plt / Plh &amp; Delegasi Wewenang (PPK)</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Penunjukan pelaksana yang menggantikan pejabat berhalangan. Selama berlaku, pelaksana dapat memberi pertimbangan
                atau memutuskan cuti atas nama pejabat tersebut. <?= (int) $total ?> penunjukan.
            </p>
        </div>
        <a class="btn btn-primary btn-sm" href="<?= site_url('panel/delegasi/tambah') ?>">+ Tambah Penunjukan</a>
    </div>

    <form method="get" action="<?= site_url('panel/delegasi') ?>" class="flex wrap gap-2" style="align-items: end;">
        <div style="flex: 1 1 220px;">
            <label class="form-label" for="q" style="display: block; margin-bottom: 0.3rem;">Cari</label>
            <input class="form-control" id="q" name="q" type="text" value="<?= esc($filters['q'], 'attr') ?>" placeholder="Jabatan, pelaksana, NIP, no. SK...">
        </div>
        <div style="flex: 0 1 220px;">
            <label class="form-label" for="type" style="display: block; margin-bottom: 0.3rem;">Jenis</label>
            <select class="form-control" id="type" name="type">
                <option value="">Semua</option>
                <?php foreach ($types as $code => $label): ?>
                    <option value="<?= esc($code, 'attr') ?>" <?= $filters['type'] === $code ? 'selected' : '' ?>><?= esc($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div style="flex: 0 1 180px;">
            <label class="form-label" for="status" style="display: block; margin-bottom: 0.3rem;">Status</label>
            <select class="form-control" id="status" name="status">
                <option value="">Semua</option>
                <?php foreach ($statusMeta as $k => [$label]): ?>
                    <option value="<?= $k ?>" <?= $filters['status'] === $k ? 'selected' : '' ?>><?= esc($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="flex gap-1">
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-outline" href="<?= site_url('panel/delegasi') ?>">Reset</a>
        </div>
    </form>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Jenis</th>
                <th>Jabatan yang Digantikan</th>
                <th>Pelaksana</th>
                <th>Periode</th>
                <th>No. SK / Surat Perintah</th>
                <th>Status</th>
                <th style="text-align: right;">Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($rows === []): ?>
                <tr><td colspan="7" style="text-align: center; padding: 1.75rem; color: var(--text-muted);">Belum ada penunjukan.</td></tr>
            <?php else: ?>
                <?php foreach ($rows as $r): ?>
                    <?php [$stLabel, $stClass] = $statusMeta[$r['status']]; ?>
                    <tr>
                        <td><?= esc($types[$r['acting_type']] ?? (string) $r['acting_type']) ?></td>
                        <td>
                            <div style="font-weight: 700;"><?= esc((string) ($r['position_name'] ?? '-')) ?></div>
                            <div style="font-size: 0.78rem; color: var(--text-muted);">
                                <?= esc((string) ($r['unit_name'] ?? '')) ?>
                                &bull; Pemangku: <?= esc((string) ($r['holder_name'] ?: 'kosong')) ?>
                            </div>
                        </td>
                        <td>
                            <div style="font-weight: 600;"><?= esc((string) $r['acting_display']) ?></div>
                            <div style="font-size: 0.78rem; color: var(--text-muted);">NIP <?= esc((string) ($r['acting_nip'] ?? '-')) ?></div>
                        </td>
                        <td style="white-space: nowrap;"><?= esc((string) $r['start_date']) ?><br>s/d <?= esc((string) $r['end_date']) ?></td>
                        <td><?= esc((string) ($r['decree_number'] ?: '-')) ?></td>
                        <td><span class="badge <?= $stClass ?>"><?= esc($stLabel) ?></span></td>
                        <td style="text-align: right; white-space: nowrap;">
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/delegasi/' . (int) $r['id'] . '/edit') ?>">Edit</a>
                            <?php if ((int) $r['is_active'] === 1): ?>
                                <form method="post" action="<?= site_url('panel/delegasi/' . (int) $r['id'] . '/nonaktifkan') ?>" style="display: inline; margin: 0;"
                                      onsubmit="return confirm('Nonaktifkan penunjukan ini? Wewenang pelaksana berhenti seketika.');">
                                    <?= csrf_field() ?>
                                    <button class="btn btn-outline btn-sm" type="submit">Nonaktifkan</button>
                                </form>
                            <?php endif; ?>
                            <form method="post" action="<?= site_url('panel/delegasi/' . (int) $r['id'] . '/hapus') ?>" style="display: inline; margin: 0;"
                                  onsubmit="return confirm('Hapus catatan penunjukan ini?');">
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

<?php if ($pages > 1): ?>
    <div class="flex gap-1" style="margin-top: 1rem; align-items: center;">
        <?php if ($page > 1): ?><a class="btn btn-outline btn-sm" href="<?= esc($pageUrl($page - 1), 'attr') ?>">&larr; Sebelumnya</a><?php endif; ?>
        <span style="font-size: 0.86rem; color: var(--text-muted);">Halaman <?= (int) $page ?> dari <?= (int) $pages ?></span>
        <?php if ($page < $pages): ?><a class="btn btn-outline btn-sm" href="<?= esc($pageUrl($page + 1), 'attr') ?>">Berikutnya &rarr;</a><?php endif; ?>
    </div>
<?php endif; ?>

<?= $this->endSection() ?>
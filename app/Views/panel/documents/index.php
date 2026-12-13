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
            <h2 style="margin: 0; font-size: 1.15rem;">Dokumen &amp; SK</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Semua dokumen tahunan dalam satu modul berdasarkan jenis dokumen. Nomor manual atau otomatis dari pola penomoran; masa berlaku terhitung dari tanggal hari ini.
            </p>
            <p style="margin: 0.35rem 0 0; font-size: 0.86rem;">
                <?php if (($expiredCount ?? 0) > 0): ?>
                    <span class="badge badge-danger"><?= (int) $expiredCount ?> kedaluwarsa</span>
                <?php endif; ?>
                <?php if (($expiringCount ?? 0) > 0): ?>
                    <span class="badge badge-warning"><?= (int) $expiringCount ?> segera berakhir (≤30 hari)</span>
                <?php endif; ?>
                <?php if (($expiredCount ?? 0) === 0 && ($expiringCount ?? 0) === 0): ?>
                    <span style="color: var(--text-muted);">Tidak ada dokumen kedaluwarsa/segera berakhir.</span>
                <?php endif; ?>
            </p>
        </div>
        <div class="flex gap-1">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/dokumen-sk/jenis') ?>">Jenis Dokumen</a>
            <a class="btn btn-primary btn-sm" href="<?= site_url('panel/dokumen-sk/tambah') ?>">+ Tambah Dokumen</a>
        </div>
    </div>

    <form method="get" action="<?= site_url('panel/dokumen-sk') ?>" class="flex wrap gap-2" style="align-items: end;">
        <div style="flex: 1 1 220px;">
            <label class="form-label" for="q">Cari Nomor / Judul / Jenis / Penandatangan</label>
            <input class="form-control" id="q" name="q" type="text" value="<?= esc($filters['q'] ?? '', 'attr') ?>" placeholder="Contoh: SAKIP, HK.1.1">
        </div>
        <div style="flex: 0 1 170px;">
            <label class="form-label" for="template">Jenis Dokumen</label>
            <select class="form-control" id="template" name="template">
                <option value="">Semua jenis</option>
                <?php foreach ($templates ?? [] as $t): ?>
                    <option value="<?= (int) $t['id'] ?>" <?= (string) ($filters['template'] ?? '') === (string) $t['id'] ? 'selected' : '' ?>>
                        <?= esc((string) $t['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div style="flex: 0 1 150px;">
            <label class="form-label" for="status">Status</label>
            <select class="form-control" id="status" name="status">
                <option value="">Semua status</option>
                <option value="draft" <?= ($filters['status'] ?? '') === 'draft' ? 'selected' : '' ?>>Draft</option>
                <option value="issued" <?= ($filters['status'] ?? '') === 'issued' ? 'selected' : '' ?>>Sudah Terbit</option>
            </select>
        </div>
        <div style="flex: 0 1 170px;">
            <label class="form-label" for="masa">Masa Berlaku</label>
            <select class="form-control" id="masa" name="masa">
                <option value="">Semua masa</option>
                <option value="expired" <?= ($filters['masa'] ?? '') === 'expired' ? 'selected' : '' ?>>Kedaluwarsa</option>
                <option value="expiring" <?= ($filters['masa'] ?? '') === 'expiring' ? 'selected' : '' ?>>Segera berakhir (≤30 hari)</option>
                <option value="none" <?= ($filters['masa'] ?? '') === 'none' ? 'selected' : '' ?>>Tanpa masa berlaku</option>
            </select>
        </div>
        <div class="flex gap-1">
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-outline" href="<?= site_url('panel/dokumen-sk') ?>">Reset</a>
        </div>
    </form>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Dokumen</th>
                <th>Nomor</th>
                <th>Masa Berlaku</th>
                <th>Status</th>
                <th style="text-align: right;">Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php if (($documents ?? []) === []): ?>
                <tr>
                    <td colspan="5" style="text-align: center; padding: 1.75rem; color: var(--text-muted);">
                        Belum ada dokumen.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($documents as $doc): ?>
                    <?php $v = $doc['validity'] ?? ['state' => 'none', 'label' => 'Tanpa masa berlaku', 'days_left' => null]; ?>
                    <tr>
                        <td>
                            <div><strong><?= esc((string) ($doc['title'] ?? '-')) ?></strong></div>
                            <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 0.2rem;">
                                <?= esc((string) ($doc['template_name_snapshot'] ?? ($doc['template_name'] ?? '-'))) ?>
                                &bull; <?= esc((string) ($doc['document_date'] ?? '')) ?>
                                &bull; <?= (int) ($doc['member_count'] ?? 0) ?> anggota/pihak
                            </div>
                        </td>
                        <td>
                            <code><?= esc(trim((string) ($doc['number_text'] ?? '')) !== '' ? (string) $doc['number_text'] : 'Belum bernomor') ?></code>
                            <div style="font-size: 0.82rem; color: var(--text-muted);">
                                <?= ($doc['number_mode'] ?? '') === 'auto' ? 'Otomatis' : 'Manual' ?>
                            </div>
                        </td>
                        <td>
                            <?php if ($v['state'] === 'expired'): ?>
                                <span class="badge badge-danger">Kedaluwarsa</span>
                                <div style="font-size: 0.82rem; color: var(--danger); margin-top: 0.2rem;">
                                    Berakhir <?= esc((string) ($doc['valid_until'] ?? '')) ?> (<?= abs((int) ($v['days_left'] ?? 0)) ?> hari lalu)
                                </div>
                            <?php elseif ($v['state'] === 'expiring'): ?>
                                <span class="badge badge-warning"><?= esc((string) $v['label']) ?></span>
                                <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 0.2rem;">
                                    Berlaku s.d. <?= esc((string) ($doc['valid_until'] ?? '')) ?>
                                </div>
                            <?php elseif ($v['state'] === 'valid'): ?>
                                <span class="badge badge-success">Berlaku</span>
                                <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 0.2rem;">
                                    s.d. <?= esc((string) ($doc['valid_until'] ?? '')) ?> (<?= (int) ($v['days_left'] ?? 0) ?> hari lagi)
                                </div>
                            <?php else: ?>
                                <span style="color: var(--text-muted); font-size: 0.86rem;">Tanpa masa berlaku</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (($doc['status'] ?? '') === 'issued'): ?>
                                <span class="badge badge-success">Sudah Terbit</span>
                            <?php else: ?>
                                <span class="badge badge-warning">Draft</span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align: right; white-space: nowrap;">
                            <a class="btn btn-primary btn-sm" href="<?= site_url('panel/dokumen-sk/' . (int) $doc['id']) ?>">Detail</a>
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/dokumen-sk/' . (int) $doc['id'] . '/word') ?>">Word</a>
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/dokumen-sk/' . (int) $doc['id'] . '/gandakan') ?>" title="Gandakan sebagai draft baru (nomor kosong)">Gandakan</a>
                            <?php if (($doc['status'] ?? '') !== 'issued'): ?>
                                <a class="btn btn-outline btn-sm" href="<?= site_url('panel/dokumen-sk/' . (int) $doc['id'] . '/edit') ?>">Edit</a>
                                <form action="<?= site_url('panel/dokumen-sk/' . (int) $doc['id'] . '/hapus') ?>" method="post" style="display: inline;" onsubmit="return confirm('Hapus draft dokumen ini beserta anggotanya?');">
                                    <?= csrf_field() ?>
                                    <button class="btn btn-outline btn-sm" type="submit" style="color: var(--danger); border-color: #fecaca;">Hapus</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<?= $this->endSection() ?>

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
            <h2 style="margin: 0; font-size: 1.15rem;">Jenis Dokumen</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Template per jenis dokumen: pola nomor default, penandatangan default, dan masa berlaku default. Defaults hanya awal pengisian — setiap dokumen tetap dapat memilih sendiri.
            </p>
        </div>
        <div class="flex gap-1">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/dokumen-sk') ?>">Daftar Dokumen</a>
            <a class="btn btn-primary btn-sm" href="<?= site_url('panel/dokumen-sk/jenis/tambah') ?>">+ Tambah Jenis</a>
        </div>
    </div>

    <form method="get" action="<?= site_url('panel/dokumen-sk/jenis') ?>" class="flex wrap gap-2" style="align-items: end;">
        <div style="flex: 1 1 240px;">
            <label class="form-label" for="q">Cari Kode / Nama / Kategori</label>
            <input class="form-control" id="q" name="q" type="text" value="<?= esc($filters['q'] ?? '', 'attr') ?>" placeholder="Contoh: sk_tim_sakip, BAST">
        </div>
        <div class="flex gap-1">
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-outline" href="<?= site_url('panel/dokumen-sk/jenis') ?>">Reset</a>
        </div>
    </form>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Jenis Dokumen</th>
                <th>Default Penomoran</th>
                <th>Template DOCX</th>
                <th>Dokumen</th>
                <th>Status</th>
                <th style="text-align: right;">Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php if (($templates ?? []) === []): ?>
                <tr>
                    <td colspan="6" style="text-align: center; padding: 1.75rem; color: var(--text-muted);">
                        Belum ada jenis dokumen.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($templates as $t): ?>
                    <tr>
                        <td>
                            <div><strong><?= esc((string) $t['name']) ?></strong></div>
                            <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 0.2rem;">
                                <code><?= esc((string) $t['code']) ?></code>
                                <?php if (! empty($t['document_kind'])): ?> &bull; <?= esc((string) $t['document_kind']) ?><?php endif; ?>
                                &bull; masa berlaku default: <?= (int) ($t['default_validity_months'] ?? 0) > 0 ? (int) $t['default_validity_months'] . ' bulan' : 'tanpa masa berlaku' ?>
                            </div>
                        </td>
                        <td>
                            <?php if (! empty($t['pattern_name'])): ?>
                                <?= esc((string) $t['pattern_name']) ?>
                            <?php else: ?>
                                <span style="color: var(--text-muted);">Tidak ada pola default</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (! empty($t['current_template_version_id'])): ?>
                                <span class="badge badge-success">Custom v#<?= (int) $t['current_template_version_id'] ?></span>
                                <div style="font-size: 0.8rem; color: var(--text-muted); margin-top: 0.2rem;">
                                    <?= esc((string) ($t['tpl_file_name'] ?? '')) ?>
                                    &bull; <?= (int) ($t['tpl_version_count'] ?? 0) ?> versi
                                </div>
                            <?php else: ?>
                                <span style="color: var(--text-muted);">Standar</span>
                                <?php if ((int) ($t['tpl_version_count'] ?? 0) > 0): ?>
                                    <div style="font-size: 0.8rem; color: var(--text-muted); margin-top: 0.2rem;"><?= (int) $t['tpl_version_count'] ?> versi tersimpan</div>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div><?= (int) ($t['doc_count'] ?? 0) ?> dokumen</div>
                            <div style="font-size: 0.82rem; color: var(--text-muted);"><?= (int) ($t['issued_count'] ?? 0) ?> sudah terbit</div>
                        </td>
                        <td>
                            <?php if (! empty($t['is_active'])): ?>
                                <span class="badge badge-success">Aktif</span>
                            <?php else: ?>
                                <span class="badge badge-warning">Nonaktif</span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align: right; white-space: nowrap;">
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/dokumen-sk/tambah?template=' . (int) $t['id']) ?>">+ Dokumen</a>
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/dokumen-sk/jenis/' . (int) $t['id'] . '/edit') ?>">Edit</a>
                            <form action="<?= site_url('panel/dokumen-sk/jenis/' . (int) $t['id'] . '/hapus') ?>" method="post" style="display: inline;" onsubmit="return confirm('Hapus jenis dokumen ini?');">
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

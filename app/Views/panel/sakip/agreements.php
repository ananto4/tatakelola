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
            <h2 style="margin: 0; font-size: 1.15rem;">Perjanjian Kinerja</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">Banyak revisi per tahun dimungkinkan; target terkunci setelah diaktifkan. Mengaktifkan revisi baru menutup revisi lama secara otomatis.</p>
        </div>
        <a class="btn btn-outline btn-sm" href="<?= site_url('panel/sakip') ?>">Kembali ke SAKIP</a>
    </div>

    <form method="post" action="<?= site_url('panel/sakip/perjanjian-kerja/simpan') ?>" class="flex wrap gap-2" style="margin-top: 1rem; align-items: end;">
        <?= csrf_field() ?>
        <div style="flex: 0 1 150px;">
            <label class="form-label" for="year" style="display:block;margin-bottom:.3rem;">Tahun</label>
            <input class="form-control" id="year" name="year" type="number" min="2024" max="2100" required value="<?= esc((string) old('year', (string) date('Y')), 'attr') ?>">
        </div>
        <div style="flex: 1 1 300px;">
            <label class="form-label" for="title" style="display:block;margin-bottom:.3rem;">Judul (opsional)</label>
            <input class="form-control" id="title" name="title" maxlength="255" value="<?= esc((string) old('title', ''), 'attr') ?>" placeholder="Perjanjian Kinerja 2026">
        </div>
        <button class="btn btn-primary" type="submit">+ Buat Draft PK</button>
    </form>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead><tr><th>Tahun / Rev</th><th>Judul</th><th>Jumlah IKU</th><th>Status</th><th style="text-align:right;">Aksi</th></tr></thead>
        <tbody>
        <?php if (($agreements ?? []) === []): ?>
            <tr><td colspan="5" style="text-align:center;padding:1.75rem;color:var(--text-muted);">Belum ada Perjanjian Kinerja.</td></tr>
        <?php else: ?>
            <?php foreach ($agreements as $a): ?>
                <tr>
                    <td><strong><?= esc((string) $a['year']) ?></strong><?php if ((int) ($a['revision'] ?? 1) > 1): ?><div><span class="badge badge-info">Revisi <?= (int) $a['revision'] ?></span></div><?php endif; ?></td>
                    <td><?= esc((string) $a['title']) ?></td>
                    <td><?= esc((string) ($a['target_count'] ?? 0)) ?> IKU</td>
                    <td><span class="badge <?= ($a['status'] ?? '') === 'active' ? 'badge-success' : (($a['status'] ?? '') === 'closed' ? 'badge-danger' : 'badge-warning') ?>"><?= esc((string) $a['status']) ?></span></td>
                    <td style="text-align:right; white-space:nowrap;">
                        <a class="btn btn-outline btn-sm" href="<?= site_url('panel/sakip/perjanjian-kerja/' . (int) $a['id']) ?>">Buka</a>
                        <?php if (($a['status'] ?? '') !== 'draft'): ?>
                            <form method="post" action="<?= site_url('panel/sakip/perjanjian-kerja/' . (int) $a['id'] . '/revisi') ?>" style="display:inline;" onsubmit="return confirm('Buat draft revisi baru dari PK ini? Seluruh target akan ter-copy.');">
                                <?= csrf_field() ?>
                                <button class="btn btn-outline btn-sm" type="submit">Buat Revisi</button>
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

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
            <h2 style="margin: 0; font-size: 1.15rem;">Sasaran Strategis</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">Master tujuan strategis satker; IKU ditautkan ke sasaran ini.</p>
        </div>
        <a class="btn btn-outline btn-sm" href="<?= site_url('panel/sakip') ?>">Kembali ke SAKIP</a>
    </div>

    <form method="post" action="<?= site_url('panel/sakip/sasaran/simpan') ?>" class="flex wrap gap-2" style="margin-top: 1rem; align-items: end;">
        <?= csrf_field() ?>
        <div style="flex: 0 1 140px;">
            <label class="form-label" for="code" style="display:block;margin-bottom:.3rem;">Kode</label>
            <input class="form-control" id="code" name="code" required maxlength="30" value="<?= esc((string) old('code', ''), 'attr') ?>" placeholder="SS1">
        </div>
        <div style="flex: 1 1 260px;">
            <label class="form-label" for="title" style="display:block;margin-bottom:.3rem;">Judul Sasaran Strategis</label>
            <input class="form-control" id="title" name="title" required maxlength="255" value="<?= esc((string) old('title', ''), 'attr') ?>">
        </div>
        <div style="flex: 1 1 260px;">
            <label class="form-label" for="description" style="display:block;margin-bottom:.3rem;">Keterangan (opsional)</label>
            <input class="form-control" id="description" name="description" value="<?= esc((string) old('description', ''), 'attr') ?>">
        </div>
        <div style="flex: 0 1 110px;">
            <label class="form-label" for="sort_order" style="display:block;margin-bottom:.3rem;">Urutan</label>
            <input class="form-control" id="sort_order" name="sort_order" type="number" min="0" value="<?= esc((string) old('sort_order', '0'), 'attr') ?>">
        </div>
        <button class="btn btn-primary" type="submit">+ Tambah</button>
    </form>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead><tr><th>Kode</th><th>Sasaran Strategis</th><th>Keterangan</th><th style="text-align:right;">Aksi</th></tr></thead>
        <tbody>
        <?php if (($goals ?? []) === []): ?>
            <tr><td colspan="4" style="text-align:center;padding:1.75rem;color:var(--text-muted);">Belum ada Sasaran Strategis.</td></tr>
        <?php else: ?>
            <?php foreach ($goals as $g): ?>
                <tr>
                    <td><strong><?= esc((string) $g['code']) ?></strong></td>
                    <td><?= esc((string) $g['title']) ?></td>
                    <td><?= esc((string) ($g['description'] ?? '')) ?></td>
                    <td style="text-align:right;">
                        <details style="display:inline-block;">
                            <summary class="btn btn-outline btn-sm" style="cursor:pointer;">Ubah</summary>
                            <form method="post" action="<?= site_url('panel/sakip/sasaran/' . (int) $g['id'] . '/update') ?>" style="text-align:left; margin-top:0.5rem; min-width:320px;">
                                <?= csrf_field() ?>
                                <div style="display:grid;gap:0.5rem;">
                                    <div>
                                        <label class="form-label" style="font-size:0.78rem;">Kode (terkunci)</label>
                                        <input class="form-control" value="<?= esc((string) $g['code'], 'attr') ?>" disabled>
                                    </div>
                                    <div>
                                        <label class="form-label" style="font-size:0.78rem;">Judul</label>
                                        <input class="form-control" name="title" required maxlength="255" value="<?= esc((string) $g['title'], 'attr') ?>">
                                    </div>
                                    <div>
                                        <label class="form-label" style="font-size:0.78rem;">Keterangan</label>
                                        <input class="form-control" name="description" value="<?= esc((string) ($g['description'] ?? ''), 'attr') ?>">
                                    </div>
                                    <div>
                                        <label class="form-label" style="font-size:0.78rem;">Urutan</label>
                                        <input class="form-control" name="sort_order" type="number" min="0" value="<?= esc((string) ($g['sort_order'] ?? 0), 'attr') ?>">
                                    </div>
                                    <button class="btn btn-primary btn-sm" type="submit">Simpan Perubahan</button>
                                </div>
                            </form>
                        </details>
                        <form method="post" action="<?= site_url('panel/sakip/sasaran/' . (int) $g['id'] . '/hapus') ?>" style="display:inline;" onsubmit="return confirm('Hapus sasaran strategis ini?');">
                            <?= csrf_field() ?>
                            <button class="btn btn-outline btn-sm" type="submit">Hapus</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</section>

<?= $this->endSection() ?>

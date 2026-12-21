<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0; font-size: 1.15rem;">Tipe Sumber Penghasilan</h2>
    <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
        Katalog custom: Gaji, Uang Makan, Tunjangan Kinerja, dan tambahan bebas bendahara.
        Tipe yang sudah dipakai isian penghasilan tidak bisa dihapus — nonaktifkan saja.
    </p>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.75rem; font-size: 1.05rem;">Tambah Tipe</h2>
    <form method="post" action="<?= site_url('panel/bendahara/tipe-penghasilan/simpan') ?>" class="flex wrap gap-2" style="align-items: end;">
        <?= csrf_field() ?>
        <div style="flex: 1 1 220px;">
            <label class="form-label" style="display:block;margin-bottom:.3rem;">Nama Tipe</label>
            <input class="form-control" name="name" required maxlength="100" placeholder="mis. Tunjangan Kinerja">
        </div>
        <div style="flex: 0 1 100px;">
            <label class="form-label" style="display:block;margin-bottom:.3rem;">Urutan</label>
            <input class="form-control" name="sort_order" type="number" value="0">
        </div>
        <div style="flex: 1 1 260px;">
            <label class="form-label" style="display:block;margin-bottom:.3rem;">Catatan (opsional)</label>
            <input class="form-control" name="notes" maxlength="255">
        </div>
        <button class="btn btn-primary" type="submit">Tambah</button>
    </form>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead><tr><th>Nama</th><th>Catatan</th><th style="text-align:right;">Dipakai</th><th>Status</th><th style="text-align:right;">Aksi</th></tr></thead>
        <tbody>
        <?php if (($types ?? []) === []): ?>
            <tr><td colspan="5" style="text-align:center;padding:1.75rem;color:var(--text-muted);">Belum ada tipe penghasilan — tambahkan lewat form di atas.</td></tr>
        <?php else: ?>
            <?php foreach ($types as $t): ?>
                <?php $tid = (int) $t['id']; $used = (int) ($usage[$tid] ?? 0); ?>
                <tr>
                    <td>
                        <strong><?= esc((string) $t['name']) ?></strong>
                        <details style="margin-top:0.3rem;">
                            <summary style="font-size:0.8rem;color:var(--text-muted);cursor:pointer;">Edit</summary>
                            <form method="post" action="<?= site_url('panel/bendahara/tipe-penghasilan/' . $tid . '/update') ?>" class="flex wrap gap-1" style="margin-top:0.4rem;align-items:end;">
                                <?= csrf_field() ?>
                                <div style="flex:1 1 180px;">
                                    <input class="form-control" name="name" value="<?= esc((string) $t['name'], 'attr') ?>" maxlength="100" required>
                                </div>
                                <div style="flex:1 1 220px;">
                                    <input class="form-control" name="notes" value="<?= esc((string) ($t['notes'] ?? ''), 'attr') ?>" maxlength="255" placeholder="Catatan">
                                </div>
                                <button class="btn btn-outline btn-sm" type="submit">Simpan</button>
                            </form>
                        </details>
                    </td>
                    <td><?= esc((string) ($t['notes'] ?? '-')) ?></td>
                    <td style="text-align:right;"><?= esc((string) $used) ?> baris</td>
                    <td>
                        <?php if ((int) $t['is_active'] === 1): ?>
                            <span class="badge badge-success">Aktif</span>
                        <?php else: ?>
                            <span class="badge badge-warning">Nonaktif</span>
                        <?php endif; ?>
                    </td>
                    <td style="text-align:right;">
                        <form method="post" action="<?= site_url('panel/bendahara/tipe-penghasilan/' . $tid . '/toggle') ?>" style="display:inline;">
                            <?= csrf_field() ?>
                            <button class="btn btn-outline btn-sm" type="submit"><?= (int) $t['is_active'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?></button>
                        </form>
                        <?php if ($used === 0): ?>
                            <form method="post" action="<?= site_url('panel/bendahara/tipe-penghasilan/' . $tid . '/hapus') ?>" style="display:inline;" onsubmit="return confirm('Hapus tipe \"<?= esc(addslashes((string) $t['name'])) ?>\"?');">
                                <?= csrf_field() ?>
                                <button class="btn btn-outline btn-sm" type="submit">Hapus</button>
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
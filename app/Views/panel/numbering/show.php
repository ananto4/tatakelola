<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>
<?php $errors = session()->getFlashdata('errors') ?? []; ?>
<?php if ($errors !== []): ?>
    <div class="alert alert-danger" role="alert">
        <ul style="margin: 0; padding-left: 1.2rem;">
            <?php foreach ((array) $errors as $err): ?>
                <li><?= esc((string) $err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2" style="margin-bottom: 1rem;">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;"><?= esc((string) $pattern['name']) ?></h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                <code><?= esc((string) $pattern['code']) ?></code>
                <?php if (! empty($pattern['document_type'])): ?> &bull; <?= esc((string) $pattern['document_type']) ?><?php endif; ?>
                &bull; <?= ! empty($pattern['is_active']) ? 'Aktif' : 'Nonaktif' ?>
            </p>
        </div>
        <div class="flex gap-1">
            <a class="btn btn-outline btn-sm" href="#terbit">Uji Terbit</a>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/penomoran/' . (int) $pattern['id'] . '/edit') ?>">Edit</a>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/penomoran') ?>">&larr; Daftar</a>
        </div>
    </div>

    <dl style="display:grid; grid-template-columns: 170px 1fr; gap: .4rem .8rem; margin: 0; font-size: .92rem;">
        <dt style="color: var(--text-muted);">Template</dt><dd style="margin:0;"><code style="word-break: break-all;"><?= esc((string) $pattern['template']) ?></code></dd>
        <dt style="color: var(--text-muted);">Segmen dari template</dt>
        <dd style="margin:0;">
            <?php if ($segmentTokens === []): ?>Tidak ada segmen khusus (hanya token bawaan).<?php else: ?><?= esc(implode(', ', $segmentTokens)) ?><?php endif; ?>
        </dd>
        <?php if (! empty($pattern['notes'])): ?>
            <dt style="color: var(--text-muted);">Keterangan</dt><dd style="margin:0;"><?= nl2br(esc((string) $pattern['notes'])) ?></dd>
        <?php endif; ?>
    </dl>
</section>

<section class="card" id="segmen" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.35rem; font-size: 1.05rem;">Nilai Segmen</h2>
    <p style="margin: 0 0 1rem; font-size: 0.86rem; color: var(--text-muted);">
        Kode yang dicetak pada nomor. Contoh: segmen <code>satker</code> dengan kode <code>4210</code>.
    </p>

    <?php if ($segmentTokens !== []): ?>
        <form method="post" action="<?= site_url('panel/penomoran/' . (int) $pattern['id'] . '/segmen/simpan') ?>" style="margin-bottom: 1.25rem;">
            <?= csrf_field() ?>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem;">
                <div class="form-group">
                    <label class="form-label" for="seg_code">Jenis Segmen *</label>
                    <select class="form-control" id="seg_code" name="segment_code" required>
                        <option value="">— Pilih segmen —</option>
                        <?php foreach ($segmentTokens as $token): ?>
                            <option value="<?= esc($token, 'attr') ?>" <?= (string) old('segment_code', '') === $token ? 'selected' : '' ?>><?= esc($token) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="seg_value">Kode Nilai *</label>
                    <input class="form-control" id="seg_value" name="value_code" type="text" value="<?= esc((string) old('value_code', ''), 'attr') ?>" required maxlength="150" placeholder="Misal: 4210">
                </div>
                <div class="form-group">
                    <label class="form-label" for="seg_name">Nama Nilai</label>
                    <input class="form-control" id="seg_name" name="value_name" type="text" value="<?= esc((string) old('value_name', ''), 'attr') ?>" maxlength="255" placeholder="Opsional, untuk dropdown">
                </div>
            </div>
            <label style="display: inline-flex; align-items: center; gap: 0.45rem; font-weight: 600; cursor: pointer; margin: 0.35rem 0 0.75rem;">
                <input type="checkbox" name="is_active" value="1" checked>
                <span>Aktif</span>
            </label>
            <br>
            <button class="btn btn-primary btn-sm" type="submit">+ Tambah Nilai Segmen</button>
        </form>
    <?php else: ?>
        <p style="margin: 0 0 1rem; color: var(--text-muted);">Pola ini tidak memakai segmen khusus.</p>
    <?php endif; ?>

    <?php if ($segments === []): ?>
        <p style="margin: 0; color: var(--text-muted);">Belum ada nilai segmen.</p>
    <?php else: ?>
        <section class="table-wrap">
            <table class="data-table">
                <thead><tr><th>Segmen</th><th>Kode Nilai</th><th>Nama Nilai</th><th>Status</th><th style="text-align:right;">Aksi</th></tr></thead>
                <tbody>
                    <?php foreach ($segments as $s): ?>
                        <tr>
                            <td><code><?= esc((string) $s['segment_code']) ?></code></td>
                            <td><code><?= esc((string) $s['value_code']) ?></code></td>
                            <td><?= esc((string) ($s['value_name'] ?? '') ?: '-') ?></td>
                            <td><?= ! empty($s['is_active']) ? '<span class="badge badge-success">Aktif</span>' : '<span class="badge badge-warning">Nonaktif</span>' ?></td>
                            <td style="text-align:right; white-space:nowrap;">
                                <form action="<?= site_url('panel/penomoran/' . (int) $pattern['id'] . '/segmen/' . (int) $s['id'] . '/hapus') ?>" method="post" style="display:inline;" onsubmit="return confirm('Hapus nilai segmen ini?');">
                                    <?= csrf_field() ?>
                                    <button class="btn btn-outline btn-sm" type="submit" style="color: var(--danger); border-color: #fecaca;">Hapus</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>
    <?php endif; ?>
</section>

<section class="card" id="terbit" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.35rem; font-size: 1.05rem;">Pratinjau &amp; Uji Terbit</h2>
    <p style="margin: 0 0 1rem; font-size: 0.86rem; color: var(--text-muted);">
        Pratinjau hanya membaca urutan terakhir. Tombol terbitkan benar-benar menaikkan counter dan nomor uji tercatat permanen.
    </p>

    <form method="get" action="<?= site_url('panel/penomoran/' . (int) $pattern['id'] . '/pratinjau') ?>" class="flex wrap gap-2" style="align-items: end; margin-bottom: 1.25rem;">
        <div style="flex: 0 1 170px;">
            <label class="form-label" for="preview_date">Tanggal Dokumen</label>
            <input class="form-control" id="preview_date" name="document_date" type="date" value="<?= esc((string) (old('document_date') ?? date('Y-m-d')), 'attr') ?>">
        </div>
        <?php foreach ($segmentTokens as $token): ?>
            <?php $options = []; foreach ($segments as $s) { if ((string) $s['segment_code'] === $token && ! empty($s['is_active'])) { $options[] = $s; } } ?>
            <div style="flex: 1 1 180px;">
                <label class="form-label" for="preview_seg_<?= esc($token, 'attr') ?>">Segmen {<?= esc($token) ?>}</label>
                <?php if ($options !== []): ?>
                    <select class="form-control" id="preview_seg_<?= esc($token, 'attr') ?>" name="seg_<?= esc($token, 'attr') ?>">
                        <option value="">— Pilih nilai —</option>
                        <?php foreach ($options as $opt): ?>
                            <option value="<?= esc((string) $opt['value_code'], 'attr') ?>"><?= esc((string) $opt['value_code']) ?><?= ! empty($opt['value_name']) ? ' — ' . esc((string) $opt['value_name']) : '' ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php else: ?>
                    <input class="form-control" id="preview_seg_<?= esc($token, 'attr') ?>" name="seg_<?= esc($token, 'attr') ?>" type="text" maxlength="150" placeholder="Ketik kode segmen">
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
        <div class="flex gap-1">
            <button class="btn btn-outline" type="submit">Pratinjau Berikutnya</button>
        </div>
    </form>

    <form method="post" action="<?= site_url('panel/penomoran/' . (int) $pattern['id'] . '/terbit-uji') ?>">
        <?= csrf_field() ?>
        <div class="flex wrap gap-2" style="align-items: end;">
            <div style="flex: 0 1 170px;">
                <label class="form-label" for="issue_date">Tanggal Dokumen</label>
                <input class="form-control" id="issue_date" name="document_date" type="date" value="<?= date('Y-m-d') ?>" required>
            </div>
            <?php foreach ($segmentTokens as $token): ?>
                <?php $options = []; foreach ($segments as $s) { if ((string) $s['segment_code'] === $token && ! empty($s['is_active'])) { $options[] = $s; } } ?>
                <div style="flex: 1 1 180px;">
                    <label class="form-label" for="issue_seg_<?= esc($token, 'attr') ?>">Segmen {<?= esc($token) ?>} *</label>
                    <?php if ($options !== []): ?>
                        <select class="form-control" id="issue_seg_<?= esc($token, 'attr') ?>" name="seg_<?= esc($token, 'attr') ?>" required>
                            <option value="">— Pilih nilai —</option>
                            <?php foreach ($options as $opt): ?>
                                <option value="<?= esc((string) $opt['value_code'], 'attr') ?>"><?= esc((string) $opt['value_code']) ?><?= ! empty($opt['value_name']) ? ' — ' . esc((string) $opt['value_name']) : '' ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php else: ?>
                        <input class="form-control" id="issue_seg_<?= esc($token, 'attr') ?>" name="seg_<?= esc($token, 'attr') ?>" type="text" required maxlength="150">
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
            <div class="flex gap-1">
                <button class="btn btn-primary" type="submit">Terbitkan Nomor Uji</button>
            </div>
        </div>
        <p style="margin: 0.5rem 0 0; font-size: 0.84rem; color: var(--text-muted);">
            Hanya untuk pengujian fondasi. Di modul dokumen sungguhan, tombol ini diganti service yang sama saat dokumen diterbitkan.
        </p>
    </form>

    <h3 style="margin: 1.5rem 0 0.5rem; font-size: 0.98rem;">Counter Terakhir per Tahun</h3>
    <?php if ($counters === []): ?>
        <p style="margin: 0; color: var(--text-muted);">Belum ada nomor terbit.</p>
    <?php else: ?>
        <section class="table-wrap">
            <table class="data-table">
                <thead><tr><th>Tahun</th><th>Urutan Terakhir</th><th>Berikutnya</th></tr></thead>
                <tbody>
                    <?php foreach ($counters as $c): ?>
                        <tr>
                            <td><?= (int) $c['year'] ?></td>
                            <td><strong><?= (int) $c['last_sequence'] ?></strong></td>
                            <td><?= (int) $c['last_sequence'] + 1 ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>
    <?php endif; ?>

    <h3 style="margin: 1.5rem 0 0.5rem; font-size: 0.98rem;">Nomor Terakhir Terbit</h3>
    <?php if ($issues === []): ?>
        <p style="margin: 0; color: var(--text-muted);">Belum ada nomor terbit.</p>
    <?php else: ?>
        <section class="table-wrap">
            <table class="data-table">
                <thead><tr><th>Nomor</th><th>Urutan</th><th>Tanggal Dokumen</th><th>Penerbit</th></tr></thead>
                <tbody>
                    <?php foreach ($issues as $i): ?>
                        <tr>
                            <td><code><?= esc((string) $i['number_text']) ?></code></td>
                            <td><?= (int) $i['year'] ?> / <?= (int) $i['sequence_no'] ?></td>
                            <td><?= esc((string) $i['document_date']) ?></td>
                            <td><?= esc((string) ($i['issued_by_name'] ?? '') ?: '-') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>
    <?php endif; ?>
</section>

<?= $this->endSection() ?>

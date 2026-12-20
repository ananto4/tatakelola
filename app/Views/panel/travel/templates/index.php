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
            <h2 style="margin: 0; font-size: 1.15rem;">Template Cetak Word — Surat Tugas &amp; SPPD</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Atur layout Word Surat Tugas dan SPPD. Unggah berkas
                <code>.docx</code> berisi variabel <code>{{...}}</code>; unggahan terbaru langsung menjadi template aktif.
                Tanpa template aktif (atau bila render gagal), cetakan memakai <strong>layout bawaan aplikasi</strong>.
                Berkas gabungan semua SPPD tidak memakai template.
            </p>
        </div>
        <div class="flex gap-1">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/surat-tugas-sppd') ?>">&larr; Daftar ST &amp; SPPD</a>
        </div>
    </div>
</section>

<?php foreach ($types as $type => $meta): ?>
    <?php
    /** @var array<string,mixed>|null $active */
    $active   = $meta['active'];
    $versions = $meta['versions'];
    ?>
    <section class="card" style="margin-bottom: 1.25rem;">
        <div class="flex-between wrap gap-2" style="margin-bottom: 0.75rem;">
            <div>
                <h3 style="margin: 0; font-size: 1.02rem;"><?= esc((string) $meta['label']) ?></h3>
                <p style="margin: 0.25rem 0 0; font-size: 0.85rem; color: var(--text-muted);">
                    <?php if ($active !== null): ?>
                        Template aktif: <strong><?= esc((string) $active['file_name_asli']) ?></strong>
                        (v<?= (int) ($active['urut'] ?? 0) ?>, <?= round(((int) $active['file_size_bytes']) / 1024, 1) ?> KB)
                        <?php if (! empty($active['uploaded_by_name'])): ?>
                            &bull; diunggah oleh <?= esc((string) $active['uploaded_by_name']) ?>
                        <?php endif; ?>
                        <?php if (! empty($active['created_at'])): ?>
                            &bull; <?= esc(date('d/m/Y H:i', strtotime((string) $active['created_at'])) ?: '-') ?>
                        <?php endif; ?>
                    <?php else: ?>
                        Belum ada template aktif — cetakan memakai <strong>layout bawaan aplikasi</strong>.
                    <?php endif; ?>
                </p>
            </div>
            <?php if ($active !== null): ?>
                <form action="<?= site_url('panel/surat-tugas-sppd/templates/nonaktif/' . $type) ?>" method="post"
                      onsubmit="return confirm('Nonaktifkan template <?= esc($meta['label'], 'js') ?>? Cetakan akan kembali ke layout bawaan aplikasi.');">
                    <?= csrf_field() ?>
                    <button class="btn btn-outline btn-sm" type="submit">Nonaktifkan Template</button>
                </form>
            <?php endif; ?>
        </div>

        <details style="margin-bottom: 0.75rem;" <?= $type === 'st' ? 'open' : '' ?>>
            <summary style="cursor: pointer; font-size: 0.86rem; color: var(--primary);">
                Variabel yang tersedia (<?= count($meta['docs']) ?>)
            </summary>
            <div class="flex wrap gap-1" style="margin-top: 0.5rem;">
                <?php foreach ($meta['docs'] as $var => $desc): ?>
                    <span title="<?= esc((string) $desc, 'attr') ?>"
                          style="font-size: 0.8rem; border: 1px solid var(--border); border-radius: 999px; padding: 0.15rem 0.6rem;">
                        <code>{{<?= esc((string) $var) ?>}}</code> — <?= esc((string) $desc) ?>
                    </span>
                <?php endforeach; ?>
            </div>
            <p style="margin: 0.5rem 0 0; font-size: 0.8rem; color: var(--text-muted);">
                Kop, judul, Menimbang/Mengingat, dan blok tanda tangan ditulis langsung di berkas template.
                Nilai multi-baris (maksud/catatan) otomatis dipenggal dengan enter Word.
                <?php if ($type === 'st'): ?>
                    Baris tabel berisi <code>{{peserta.no}}</code> ... <code>{{peserta.unit}}</code> digandakan
                    otomatis per peserta Surat Tugas.
                <?php endif; ?>
            </p>
        </details>

        <form action="<?= site_url('panel/surat-tugas-sppd/templates/unggah/' . $type) ?>" method="post" enctype="multipart/form-data"
              class="flex wrap gap-2" style="align-items: end; margin-bottom: 0.75rem;">
            <?= csrf_field() ?>
            <div style="flex: 1 1 260px;">
                <label class="form-label" for="template_file_<?= esc($type, 'attr') ?>">Berkas template .docx (maks 10 MB, tanpa makro)</label>
                <input class="form-control" id="template_file_<?= esc($type, 'attr') ?>" type="file" name="template_file" accept=".docx" required>
            </div>
            <button class="btn btn-primary" type="submit">Unggah &amp; Jadikan Aktif</button>
        </form>

        <?php if ($versions !== []): ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Versi</th>
                            <th>Berkas Asli</th>
                            <th>Ukuran</th>
                            <th>Variabel</th>
                            <th>Diunggah</th>
                            <th>Status</th>
                            <th style="text-align: right;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($versions as $version): ?>
                            <tr>
                                <td><strong>v<?= (int) $version['urut'] ?></strong></td>
                                <td><?= esc((string) $version['file_name_asli']) ?></td>
                                <td><?= round(((int) $version['file_size_bytes']) / 1024, 1) ?> KB</td>
                                <td><?= count($version['variables']) ?> terdeteksi</td>
                                <td>
                                    <?php if (! empty($version['uploaded_by_name'])): ?>
                                        <div><?= esc((string) $version['uploaded_by_name']) ?></div>
                                    <?php endif; ?>
                                    <?php if (! empty($version['created_at'])): ?>
                                        <div style="font-size: 0.8rem; color: var(--text-muted);"><?= esc(date('d/m/Y H:i', strtotime((string) $version['created_at'])) ?: '-') ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($version['is_active']): ?>
                                        <span class="badge badge-success">Aktif</span>
                                    <?php else: ?>
                                        <span style="color: var(--text-muted);">—</span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align: right; white-space: nowrap;">
                                    <a class="btn btn-outline btn-sm" href="<?= site_url('panel/surat-tugas-sppd/templates/unduh/' . (int) $version['id']) ?>">Unduh</a>
                                    <?php if (! $version['is_active']): ?>
                                        <form action="<?= site_url('panel/surat-tugas-sppd/templates/aktifkan/' . (int) $version['id']) ?>" method="post"
                                              style="display: inline;"
                                              onsubmit="return confirm('Aktifkan versi ini sebagai template <?= esc($meta['label'], 'js') ?>?');">
                                            <?= csrf_field() ?>
                                            <button class="btn btn-outline btn-sm" type="submit">Aktifkan</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php endforeach; ?>

<?= $this->endSection() ?>

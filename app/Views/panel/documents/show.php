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
            <h2 style="margin: 0; font-size: 1.15rem;"><?= esc((string) ($document['title'] ?? '-')) ?></h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                <?= esc((string) ($document['template_name_snapshot'] ?? '-')) ?>
                &bull; <?= esc((string) ($document['document_date'] ?? '')) ?>
                &bull; <?= ($document['status'] ?? '') === 'issued' ? 'Sudah Terbit' : 'Draft' ?>
                &bull; Nomor <?= ($document['number_mode'] ?? '') === 'auto' ? 'otomatis' : 'manual' ?>
            </p>
            <p style="margin: 0.35rem 0 0;">
                <?php if (($validity['state'] ?? 'none') === 'expired'): ?>
                    <span class="badge badge-danger">Kedaluwarsa sejak <?= esc((string) ($document['valid_until'] ?? '')) ?> (<?= abs((int) ($validity['days_left'] ?? 0)) ?> hari lalu)</span>
                <?php elseif (($validity['state'] ?? 'none') === 'expiring'): ?>
                    <span class="badge badge-warning"><?= esc((string) $validity['label']) ?> — berlaku s.d. <?= esc((string) ($document['valid_until'] ?? '')) ?></span>
                <?php elseif (($validity['state'] ?? 'none') === 'valid'): ?>
                    <span class="badge badge-success">Berlaku s.d. <?= esc((string) ($document['valid_until'] ?? '')) ?> (<?= (int) ($validity['days_left'] ?? 0) ?> hari lagi)</span>
                <?php else: ?>
                    <span style="color: var(--text-muted); font-size: 0.86rem;">Tanpa masa berlaku</span>
                <?php endif; ?>
            </p>
        </div>
        <div class="flex gap-1">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/dokumen-sk/' . (int) $document['id'] . '/word') ?>">Unduh Word</a>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/dokumen-sk/' . (int) $document['id'] . '/gandakan') ?>">Gandakan</a>
            <?php if (! $locked): ?>
                <a class="btn btn-outline btn-sm" href="<?= site_url('panel/dokumen-sk/' . (int) $document['id'] . '/edit') ?>">Edit</a>
            <?php endif; ?>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/dokumen-sk') ?>">&larr; Daftar</a>
        </div>
    </div>

    <dl style="display:grid; grid-template-columns: 180px 1fr; gap: .4rem .8rem; margin: 0; font-size: .92rem;">
        <dt style="color: var(--text-muted);">Template Cetak</dt>
        <dd style="margin:0;">
            <?php if (! empty($templateIsCustom)): ?>
                <span class="badge badge-success">DOCX Custom</span>
                versi #<?= (int) ($templateVersionId ?? 0) ?>
                &bull; <?= esc((string) ($templateVersion['file_name_asli'] ?? 'template.docx')) ?>
                <?php if (! empty($templateVersion['created_at'])): ?> &bull; diunggah <?= esc((string) $templateVersion['created_at']) ?><?php endif; ?>
                <?php if (($document['status'] ?? '') === 'issued'): ?> &bull; <em>snapshot terkunci saat terbit</em><?php endif; ?>
            <?php else: ?>
                Layout standar dari kode
            <?php endif; ?>
        </dd>
        <dt style="color: var(--text-muted);">Nomor</dt>
        <dd style="margin:0;">
            <?php if ($locked): ?>
                <code><?= esc((string) $document['number_text']) ?></code>
                <?php if (($document['number_mode'] ?? '') === 'auto' && ! empty($document['number_sequence_no'])): ?>
                    &bull; urutan <?= (int) $document['number_sequence_no'] ?> tahun <?= (int) ($document['number_year'] ?? 0) ?>
                <?php endif; ?>
                <?php if (! empty($document['issued_at'])): ?> &bull; diterbitkan <?= esc((string) $document['issued_at']) ?><?php if (! empty($document['issued_by_name'])): ?> oleh <?= esc((string) $document['issued_by_name']) ?><?php endif; ?><?php endif; ?>
            <?php else: ?>
                Belum diterbitkan (draft) — cara nomor: <?= ($document['number_mode'] ?? '') === 'auto' ? 'otomatis dari pola' : 'manual' ?>
            <?php endif; ?>
        </dd>
        <dt style="color: var(--text-muted);">Masa Berlaku</dt>
        <dd style="margin:0;">
            <?= esc((string) ($document['valid_from'] ?? '') ?: '—') ?> s.d. <?= esc((string) ($document['valid_until'] ?? '') ?: '—') ?>
            &bull; <?= esc((string) ($validity['label'] ?? '')) ?>
        </dd>
        <?php if (! empty($document['considerations_text'])): ?>
            <dt style="color: var(--text-muted);">Menimbang</dt><dd style="margin:0;"><?= nl2br(esc((string) $document['considerations_text'])) ?></dd>
        <?php endif; ?>
        <?php if (! empty($document['legal_basis'])): ?>
            <dt style="color: var(--text-muted);">Dasar</dt><dd style="margin:0;"><?= nl2br(esc((string) $document['legal_basis'])) ?></dd>
        <?php endif; ?>
        <?php if (! empty($document['content_text'])): ?>
            <dt style="color: var(--text-muted);">Isi Dokumen</dt><dd style="margin:0;"><?= nl2br(esc((string) $document['content_text'])) ?></dd>
        <?php endif; ?>
        <?php if (! empty($document['attachment_note'])): ?>
            <dt style="color: var(--text-muted);">Lampiran</dt><dd style="margin:0;"><?= esc((string) $document['attachment_note']) ?></dd>
        <?php endif; ?>
        <dt style="color: var(--text-muted);">Penandatangan</dt>
        <dd style="margin:0;">
            <?php if (! empty($document['signature_name'])): ?>
                <?= esc((string) $document['signature_name']) ?><?php if (! empty($document['signature_position'])): ?> — <?= esc((string) $document['signature_position']) ?><?php endif; ?><?php if (! empty($document['signature_nip'])): ?> <span style="color: var(--text-muted);">(NIP <?= esc((string) $document['signature_nip']) ?>)</span><?php endif; ?>
            <?php else: ?>—<?php endif; ?>
        </dd>
        <?php if (! empty($document['created_by_name'])): ?>
            <dt style="color: var(--text-muted);">Dibuat Oleh</dt><dd style="margin:0;"><?= esc((string) $document['created_by_name']) ?></dd>
        <?php endif; ?>
        <?php if (! empty($document['notes'])): ?>
            <dt style="color: var(--text-muted);">Catatan</dt><dd style="margin:0;"><?= nl2br(esc((string) $document['notes'])) ?></dd>
        <?php endif; ?>
    </dl>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.35rem; font-size: 1.05rem;">Anggota / Pihak</h2>
    <?php if (($members ?? []) === []): ?>
        <p style="margin: 0; color: var(--text-muted);">Belum ada anggota/pihak. Tambahkan dari tombol Edit (hanya saat draft).</p>
    <?php else: ?>
        <div class="table-wrap" style="box-shadow: none; border: none;">
            <table class="data-table">
                <thead>
                    <tr><th>No</th><th>Nama</th><th>NIP</th><th>Jabatan / Unit</th><th>Peran</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($members as $idx => $m): ?>
                        <tr>
                            <td><?= (int) ($idx + 1) ?></td>
                            <td><strong><?= esc((string) ($m['member_name'] ?? '')) ?></strong></td>
                            <td><?= esc((string) ($m['member_nip'] ?? '') ?: '-') ?></td>
                            <td>
                                <?= esc((string) ($m['member_position_name'] ?? '') ?: '-') ?>
                                <?php if (! empty($m['member_work_unit_name'])): ?>
                                    <div style="font-size: 0.82rem; color: var(--text-muted);"><?= esc((string) $m['member_work_unit_name']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge badge-success"><?= esc((string) ($m['role_text'] ?? '')) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php if (! $locked): ?>
<section class="card" id="terbit" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.35rem; font-size: 1.05rem;">Terbitkan Nomor</h2>
    <p style="margin: 0 0 1rem; font-size: 0.86rem; color: var(--text-muted);">
        Cara nomor dokumen ini: <strong><?= ($document['number_mode'] ?? '') === 'auto' ? 'Otomatis dari pola penomoran' : 'Manual oleh petugas' ?></strong>.
        Sesudah diterbitkan, nomor dan isi dokumen terkunci dan tidak dapat diubah lagi.
    </p>

    <?php if (($document['number_mode'] ?? '') === 'manual'): ?>
        <form method="post" action="<?= site_url('panel/dokumen-sk/' . (int) $document['id'] . '/terbitkan') ?>">
            <?= csrf_field() ?>
            <div class="form-group" style="margin-bottom: 1rem;">
                <label class="form-label" for="manual_number">Nomor Dokumen (manual) *</label>
                <input class="form-control" id="manual_number" name="manual_number" type="text" maxlength="500" required placeholder="Isi nomor resmi dokumen ini">
                <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 0.25rem;">Nomor harus unik di seluruh modul Dokumen &amp; SK dan langsung terkunci sesudah disimpan.</div>
            </div>
            <div class="flex gap-1">
                <button class="btn btn-primary" type="submit" onclick="return confirm('Terbitkan nomor manual ini? Nomor dan isi dokumen langsung terkunci.');">Terbitkan Nomor Manual</button>
                <a class="btn btn-outline" href="<?= site_url('panel/penomoran') ?>">Kelola Pola</a>
            </div>
        </form>
    <?php else: ?>
        <?php if (($patterns ?? []) === []): ?>
            <p style="color: var(--text-muted);">
                Belum ada pola penomoran aktif. Buat dulu di <a href="<?= site_url('panel/penomoran/tambah') ?>">Penomoran Dokumen</a>.
            </p>
        <?php else: ?>
            <form method="post" action="<?= site_url('panel/dokumen-sk/' . (int) $document['id'] . '/terbitkan') ?>" id="issueForm">
                <?= csrf_field() ?>
                <div class="form-group" style="margin-bottom: 1rem;">
                    <label class="form-label" for="number_pattern_id">Pola Penomoran *</label>
                    <select class="form-control" id="number_pattern_id" name="number_pattern_id" required>
                        <option value="">— Pilih pola —</option>
                        <?php foreach ($patterns as $p): ?>
                            <option value="<?= (int) $p['id'] ?>" <?= (string) ($template['number_pattern_id'] ?? '') === (string) $p['id'] ? 'selected' : '' ?><?= (string) old('number_pattern_id', '') === (string) $p['id'] ? ' selected' : '' ?>>
                                <?= esc((string) $p['name']) ?> &mdash; <?= esc((string) $p['template']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 0.25rem;">Pola default dari jenis dokumen terpilih otomatis bila ada.</div>
                </div>

                <?php foreach ($patterns as $p): ?>
                    <?php $pid = (int) $p['id']; ?>
                    <div class="issue-segments" data-pattern="<?= $pid ?>" hidden>
                        <?php $tokens = $segTokensByPattern[$pid] ?? []; ?>
                        <?php if ($tokens === []): ?>
                            <p style="font-size: 0.86rem; color: var(--text-muted); margin: 0 0 0.5rem;">Pola ini tidak memakai segmen khusus.</p>
                        <?php else: ?>
                            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem;">
                                <?php foreach ($tokens as $token): ?>
                                    <?php
                                    $options = [];
                                    foreach (($segmentsByPattern[$pid] ?? []) as $s) {
                                        if ((string) $s['segment_code'] === $token) {
                                            $options[] = $s;
                                        }
                                    }
                                    ?>
                                    <div class="form-group">
                                        <label class="form-label" for="seg_<?= $pid ?>_<?= esc($token, 'attr') ?>">Segmen {<?= esc($token) ?>} *</label>
                                        <?php if ($options !== []): ?>
                                            <select class="form-control issue-seg" id="seg_<?= $pid ?>_<?= esc($token, 'attr') ?>" name="seg_<?= esc($token, 'attr') ?>" data-pattern="<?= $pid ?>" disabled>
                                                <option value="">— Pilih nilai —</option>
                                                <?php foreach ($options as $opt): ?>
                                                    <option value="<?= esc((string) $opt['value_code'], 'attr') ?>" <?= (string) old('seg_' . $token, '') === (string) $opt['value_code'] ? 'selected' : '' ?>>
                                                        <?= esc((string) $opt['value_code']) ?><?php if (! empty($opt['value_name'])): ?> — <?= esc((string) $opt['value_name']) ?><?php endif; ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        <?php else: ?>
                                            <input class="form-control issue-seg" id="seg_<?= $pid ?>_<?= esc($token, 'attr') ?>" name="seg_<?= esc($token, 'attr') ?>" type="text" maxlength="150" placeholder="Ketik kode segmen" data-pattern="<?= $pid ?>" disabled>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>

                <div class="flex gap-1" style="margin-top: 1rem;">
                    <button class="btn btn-primary" type="submit" onclick="return confirm('Terbitkan nomor otomatis untuk dokumen ini? Nomor langsung terkunci.');">Terbitkan Nomor Otomatis</button>
                    <a class="btn btn-outline" href="<?= site_url('panel/penomoran') ?>">Kelola Pola</a>
                </div>
            </form>
            <script>
            (function () {
                var sel = document.getElementById('number_pattern_id');
                function apply() {
                    var pid = sel.value;
                    document.querySelectorAll('.issue-segments').forEach(function (box) {
                        box.hidden = box.getAttribute('data-pattern') !== pid;
                    });
                    document.querySelectorAll('.issue-seg').forEach(function (el) {
                        el.disabled = el.getAttribute('data-pattern') !== pid;
                        el.required = ! el.disabled;
                    });
                }
                sel.addEventListener('change', apply);
                apply();
            })();
            </script>
        <?php endif; ?>
    <?php endif; ?>
</section>
<?php else: ?>
<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.35rem; font-size: 1.05rem;">Nomor Terkunci</h2>
    <p style="margin: 0; font-size: 0.86rem; color: var(--text-muted);">
        Dokumen ini sudah diterbitkan dengan nomor <code><?= esc((string) $document['number_text']) ?></code>.
        Isi dokumen dan nomor tidak dapat diubah maupun dihapus dari aplikasi.
        <?php if (($validity['state'] ?? 'none') === 'expired'): ?>
            Masa berlaku dokumen ini sudah <strong style="color: var(--danger);">kedaluwarsa</strong> sejak <?= esc((string) ($document['valid_until'] ?? '')) ?>.
        <?php endif; ?>
    </p>
</section>
<?php endif; ?>

<?= $this->endSection() ?>

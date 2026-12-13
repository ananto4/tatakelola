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
            <h2 style="margin: 0; font-size: 1.15rem;">Surat Keluar <?= esc(trim((string) ($letter['number_text'] ?? '')) !== '' ? (string) $letter['number_text'] : '(draft, belum bernomor)') ?></h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                <?= esc((string) ($letter['destination_text'] ?? '-')) ?>
                &bull; <?= esc((string) ($letter['letter_date'] ?? '')) ?>
                &bull; <?= ($letter['status'] ?? '') === 'issued' ? 'Sudah Terbit' : 'Draft' ?>
            </p>
        </div>
        <div class="flex gap-1">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/surat-keluar/' . (int) $letter['id'] . '/word') ?>">Unduh Word</a>
            <?php if (! $locked): ?>
                <a class="btn btn-outline btn-sm" href="<?= site_url('panel/surat-keluar/' . (int) $letter['id'] . '/edit') ?>">Edit</a>
            <?php endif; ?>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/surat-keluar') ?>">&larr; Daftar</a>
        </div>
    </div>

    <dl style="display:grid; grid-template-columns: 180px 1fr; gap: .4rem .8rem; margin: 0; font-size: .92rem;">
        <dt style="color: var(--text-muted);">Nomor</dt>
        <dd style="margin:0;">
            <?php if ($locked): ?>
                <code><?= esc((string) $letter['number_text']) ?></code>
                &bull; urutan <?= (int) ($letter['number_sequence_no'] ?? 0) ?> tahun <?= (int) ($letter['number_year'] ?? 0) ?>
                <?php if (! empty($patternName)): ?> &bull; pola <?= esc((string) $patternName) ?><?php endif; ?>
                <?php if (! empty($letter['issued_at'])): ?> &bull; diterbitkan <?= esc((string) $letter['issued_at']) ?><?php if (! empty($letter['issued_by_name'])): ?> oleh <?= esc((string) $letter['issued_by_name']) ?><?php endif; ?><?php endif; ?>
            <?php else: ?>
                Belum diterbitkan (draft)
            <?php endif; ?>
        </dd>
        <dt style="color: var(--text-muted);">Perihal</dt><dd style="margin:0;"><?= esc((string) ($letter['subject'] ?? '')) ?></dd>
        <dt style="color: var(--text-muted);">Tujuan</dt><dd style="margin:0;"><?= esc((string) ($letter['destination_text'] ?? '')) ?></dd>
        <dt style="color: var(--text-muted);">Klasifikasi</dt><dd style="margin:0;"><?= esc(trim((string) ($letter['classification_code'] ?? '')) !== '' ? (string) $letter['classification_code'] : '-') ?></dd>
        <?php if (! empty($letter['legal_basis'])): ?>
            <dt style="color: var(--text-muted);">Dasar</dt><dd style="margin:0;"><?= nl2br(esc((string) $letter['legal_basis'])) ?></dd>
        <?php endif; ?>
        <?php if (! empty($letter['summary'])): ?>
            <dt style="color: var(--text-muted);">Isi Ringkas</dt><dd style="margin:0;"><?= nl2br(esc((string) $letter['summary'])) ?></dd>
        <?php endif; ?>
        <?php if (! empty($letter['attachment_note'])): ?>
            <dt style="color: var(--text-muted);">Lampiran</dt><dd style="margin:0;"><?= esc((string) $letter['attachment_note']) ?></dd>
        <?php endif; ?>
        <dt style="color: var(--text-muted);">Penandatangan</dt>
        <dd style="margin:0;">
            <?php if (! empty($letter['signature_name'])): ?>
                <?= esc((string) $letter['signature_name']) ?><?php if (! empty($letter['signature_position'])): ?> — <?= esc((string) $letter['signature_position']) ?><?php endif; ?><?php if (! empty($letter['signature_nip'])): ?> <span style="color: var(--text-muted);">(NIP <?= esc((string) $letter['signature_nip']) ?>)</span><?php endif; ?>
            <?php else: ?>—<?php endif; ?>
        </dd>
        <?php if (! empty($letter['created_by_name'])): ?>
            <dt style="color: var(--text-muted);">Dibuat Oleh</dt><dd style="margin:0;"><?= esc((string) $letter['created_by_name']) ?></dd>
        <?php endif; ?>
        <?php if (! empty($letter['notes'])): ?>
            <dt style="color: var(--text-muted);">Catatan</dt><dd style="margin:0;"><?= nl2br(esc((string) $letter['notes'])) ?></dd>
        <?php endif; ?>
    </dl>
</section>

<?php if (! $locked): ?>
<section class="card" id="terbit" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.35rem; font-size: 1.05rem;">Terbitkan Nomor</h2>
    <p style="margin: 0 0 1rem; font-size: 0.86rem; color: var(--text-muted);">
        Pilih pola penomoran dan isi nilai segmennya (mis. {klasifikasi}). Nomor final diambil dari counter pola per tahun tanggal surat
        (<?= esc((string) ($letter['letter_date'] ?? '')) ?>) dan langsung terkunci — surat tidak dapat diedit lagi sesudah diterbitkan.
    </p>

    <?php if (($patterns ?? []) === []): ?>
        <p style="color: var(--text-muted);">
            Belum ada pola penomoran aktif. Buat dulu di <a href="<?= site_url('panel/penomoran/tambah') ?>">Penomoran Dokumen</a>,
            lalu kembali ke halaman ini untuk menerbitkan nomor.
        </p>
    <?php else: ?>
        <form method="post" action="<?= site_url('panel/surat-keluar/' . (int) $letter['id'] . '/terbitkan') ?>" id="issueForm">
            <?= csrf_field() ?>
            <div class="form-group" style="margin-bottom: 1rem;">
                <label class="form-label" for="number_pattern_id">Pola Penomoran *</label>
                <select class="form-control" id="number_pattern_id" name="number_pattern_id" required>
                    <option value="">— Pilih pola —</option>
                    <?php foreach ($patterns as $p): ?>
                        <option value="<?= (int) $p['id'] ?>" <?= (string) old('number_pattern_id', '') === (string) $p['id'] ? 'selected' : '' ?>>
                            <?= esc((string) $p['name']) ?> &mdash; <?= esc((string) $p['template']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <?php foreach ($patterns as $p): ?>
                <?php $pid = (int) $p['id']; ?>
                <div class="issue-segments" data-pattern="<?= $pid ?>" hidden>
                    <?php $tokens = $segTokensByPattern[$pid] ?? []; ?>
                    <?php if ($tokens === []): ?>
                        <p style="font-size: 0.86rem; color: var(--text-muted); margin: 0 0 0.5rem;">Pola ini tidak memakai segmen khusus (hanya urutan/bulan/tahun bawaan).</p>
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
                                        <select class="form-control issue-seg" id="seg_<?= $pid ?>_<?= esc($token, 'attr') ?>" name="seg_<?= esc($token, 'attr') ?>" data-pattern="<?= $pid ?>" data-token="<?= esc($token, 'attr') ?>" disabled>
                                            <option value="">— Pilih nilai —</option>
                                            <?php foreach ($options as $opt): ?>
                                                <option value="<?= esc((string) $opt['value_code'], 'attr') ?>" <?= (string) old('seg_' . $token, '') === (string) $opt['value_code'] ? 'selected' : '' ?>>
                                                    <?= esc((string) $opt['value_code']) ?><?php if (! empty($opt['value_name'])): ?> — <?= esc((string) $opt['value_name']) ?><?php endif; ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    <?php else: ?>
                                        <input class="form-control issue-seg" id="seg_<?= $pid ?>_<?= esc($token, 'attr') ?>" name="seg_<?= esc($token, 'attr') ?>" type="text" maxlength="150" placeholder="Ketik kode segmen" data-pattern="<?= $pid ?>" data-token="<?= esc($token, 'attr') ?>" disabled>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>

            <div class="flex gap-1" style="margin-top: 1rem;">
                <button class="btn btn-primary" type="submit" onclick="return confirm('Terbitkan nomor untuk surat ini? Nomor langsung terkunci dan surat tidak dapat diedit lagi.');">Terbitkan Nomor</button>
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
                    if (el.disabled) { el.required = false; }
                    else { el.required = true; }
                });
            }
            sel.addEventListener('change', apply);
            apply();
        })();
        </script>
    <?php endif; ?>
</section>
<?php else: ?>
<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.35rem; font-size: 1.05rem;">Nomor Terkunci</h2>
    <p style="margin: 0; font-size: 0.86rem; color: var(--text-muted);">
        Surat ini sudah diterbitkan dengan nomor <code><?= esc((string) $letter['number_text']) ?></code>.
        Isi surat dan nomor tidak dapat diubah maupun dihapus dari aplikasi.
    </p>
</section>
<?php endif; ?>

<?= $this->endSection() ?>

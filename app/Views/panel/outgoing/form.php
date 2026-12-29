<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php
$errors = session()->getFlashdata('errors') ?? [];
$isEdit = ($mode ?? 'create') === 'edit';
$l = $letter ?? null;
$val = static function (string $field, string $fallback = '') use ($l): string {
    $v = old($field);
    if ($v === null) {
        $v = $l[$field] ?? $fallback;
    }
    return esc((string) ($v ?? ''), 'attr');
};
?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>
<?php if ($errors !== []): ?>
    <div class="alert alert-danger" role="alert">
        <ul style="margin: 0; padding-left: 1.1rem;">
            <?php foreach ((array) $errors as $msg): ?>
                <li><?= esc((string) $msg) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<section class="card">
    <form method="post" action="<?= site_url($isEdit ? 'panel/surat-keluar/' . (int) $l['id'] . '/update' : 'panel/surat-keluar/simpan') ?>">
        <?= csrf_field() ?>

        <div class="flex-between wrap gap-2" style="margin-bottom: 1.25rem;">
            <div>
                <h2 style="margin: 0; font-size: 1.1rem;"><?= $isEdit ? 'Edit Surat Keluar' : 'Tambah Surat Keluar' ?></h2>
                <p style="margin: 0.25rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                    Nomor surat langsung diterbitkan dan terkunci saat data disimpan.
                </p>
            </div>
            <a class="btn btn-outline btn-sm" href="<?= $isEdit ? site_url('panel/surat-keluar/' . (int) $l['id']) : site_url('panel/surat-keluar') ?>">Batal</a>
        </div>

        <div class="form-grid">
            <div>
                <label class="form-label" for="letter_date">Tanggal Surat *</label>
                <input class="form-control" id="letter_date" name="letter_date" type="date" value="<?= $val('letter_date', date('Y-m-d')) ?>" required>
                <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 0.25rem;">Nomor surat terbit otomatis saat disimpan; tahun tanggal ini menentukan tahun counter nomor.</div>
            </div>
            <div>
                <label class="form-label" for="destination_text">Tujuan Surat *</label>
                <input class="form-control" id="destination_text" name="destination_text" type="text" value="<?= $val('destination_text') ?>" required maxlength="255" placeholder="Instansi / orang tujuan">
            </div>
            <?php /* Field disembunyikan (permintaan pengguna): tetap dikirim sebagai
                   hidden agar nilai existing di form edit tidak hilang. */ ?>
            <input type="hidden" id="classification_code" name="classification_code" value="<?= $val('classification_code') ?>">
            <input type="hidden" id="attachment_note" name="attachment_note" value="<?= $val('attachment_note') ?>">
        </div>

        <div style="margin-top: 1rem;">
            <label class="form-label" for="number_pattern_id">Pola Penomoran *</label>
            <?php if (($patterns ?? []) === []): ?>
                <p style="font-size: 0.86rem; color: var(--text-muted); margin: 0.25rem 0 0;">
                    Belum ada pola penomoran aktif. Pola bawaan akan dibuat otomatis saat surat disimpan.
                </p>
            <?php else: ?>
                <select class="form-control" id="number_pattern_id" name="number_pattern_id" required>
                    <?php foreach ($patterns as $p): ?>
                        <option value="<?= (int) $p['id'] ?>" <?= (int) $p['id'] === (int) ($selectedPatternId ?? 0) ? 'selected' : '' ?>>
                            <?= esc((string) $p['name']) ?> &mdash; <?= esc((string) $p['template']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 0.25rem;">
                    Nilai segmen di bawah menyesuaikan pola yang dipilih.
                </div>

                <?php foreach ($patterns as $p): ?>
                    <?php $pid = (int) $p['id']; ?>
                    <div class="outgoing-segments" data-pattern="<?= $pid ?>" <?= $pid === (int) ($selectedPatternId ?? 0) ? '' : 'hidden' ?> style="margin-top: 0.85rem;">
                        <?php $tokens = $segTokensByPattern[$pid] ?? []; ?>
                        <?php if ($tokens === []): ?>
                            <p style="font-size: 0.86rem; color: var(--text-muted); margin: 0;">
                                Pola ini tidak memakai segmen khusus (hanya urutan/bulan/tahun bawaan).
                            </p>
                        <?php else: ?>
                            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem;">
                                <?php foreach ($tokens as $token): ?>
                                    <?php
                                    $options = [];
                                    foreach (($segmentsByPattern[$pid] ?? []) as $seg) {
                                        if ((string) $seg['segment_code'] === $token) {
                                            $options[] = $seg;
                                        }
                                    }
                                    $segOld = old('seg_' . $token);
                                    ?>
                                    <div class="form-group">
                                        <label class="form-label" for="seg_<?= $pid ?>_<?= esc($token, 'attr') ?>">Segmen {<?= esc($token) ?>} *</label>
                                        <?php if ($options !== []): ?>
                                            <select class="form-control outgoing-seg" id="seg_<?= $pid ?>_<?= esc($token, 'attr') ?>" name="seg_<?= esc($token, 'attr') ?>" data-pattern="<?= $pid ?>" data-token="<?= esc($token, 'attr') ?>">
                                                <option value="">— Pilih nilai —</option>
                                                <?php foreach ($options as $opt): ?>
                                                    <option value="<?= esc((string) $opt['value_code'], 'attr') ?>" <?= (string) $segOld === (string) $opt['value_code'] ? 'selected' : '' ?>>
                                                        <?= esc((string) $opt['value_code']) ?><?php if (! empty($opt['value_name']) && (string) $opt['value_name'] !== (string) $opt['value_code']): ?> — <?= esc((string) $opt['value_name']) ?><?php endif; ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        <?php else: ?>
                                            <input class="form-control outgoing-seg" id="seg_<?= $pid ?>_<?= esc($token, 'attr') ?>" name="seg_<?= esc($token, 'attr') ?>" type="text" maxlength="150" placeholder="Ketik kode segmen" data-pattern="<?= $pid ?>" data-token="<?= esc($token, 'attr') ?>" value="<?= esc((string) $segOld, 'attr') ?>">
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>

                <script>
                (function () {
                    var sel = document.getElementById('number_pattern_id');
                    if (!sel) { return; }
                    function apply() {
                        var pid = sel.value;
                        document.querySelectorAll('.outgoing-segments').forEach(function (box) {
                            box.hidden = box.getAttribute('data-pattern') !== pid;
                        });
                        document.querySelectorAll('.outgoing-seg').forEach(function (el) {
                            var active = el.getAttribute('data-pattern') === pid;
                            el.disabled = !active;
                            el.required = active;
                        });
                    }
                    sel.addEventListener('change', apply);
                    apply();
                })();
                </script>
            <?php endif; ?>
        </div>

        <div style="margin-top: 1rem;">
            <label class="form-label" for="subject">Perihal *</label>
            <input class="form-control" id="subject" name="subject" type="text" value="<?= $val('subject') ?>" required maxlength="255">
        </div>

        <?php /* Dasar & Isi Ringkas disembunyikan: tetap dikirim sebagai hidden
               agar nilai existing di form edit tidak hilang. */ ?>
        <input type="hidden" id="legal_basis" name="legal_basis" value="<?= esc((string) (old('legal_basis') ?? ($l['legal_basis'] ?? '')), 'attr') ?>">
        <input type="hidden" id="summary" name="summary" value="<?= esc((string) (old('summary') ?? ($l['summary'] ?? '')), 'attr') ?>">

        <div style="margin-top: 1rem;">
            <label class="form-label" for="notes">Catatan Internal</label>
            <textarea class="form-control" id="notes" name="notes" rows="2" maxlength="5000"><?= esc((string) (old('notes') ?? ($l['notes'] ?? ''))) ?></textarea>
        </div>

        <div class="flex gap-1" style="margin-top: 1.5rem;">
            <button class="btn btn-primary" type="submit">Simpan Surat</button>
            <a class="btn btn-outline" href="<?= $isEdit ? site_url('panel/surat-keluar/' . (int) $l['id']) : site_url('panel/surat-keluar') ?>">Batal</a>
        </div>
    </form>
</section>

<?= $this->endSection() ?>

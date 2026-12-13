<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php
$errors = session()->getFlashdata('errors') ?? [];
$isEdit = ($mode ?? 'create') === 'edit';
$doc = $document ?? null;
$prefill = $prefill ?? null;
$val = static function (string $field, string $fallback = '') use ($doc): string {
    $v = old($field);
    if ($v === null) {
        $v = $doc[$field] ?? $fallback;
    }
    return esc((string) ($v ?? ''), 'attr');
};

$selectedTemplate = (string) (old('template_id') ?? ($doc['template_id'] ?? ($prefill['id'] ?? '')));
$selectedMode = (string) (old('number_mode') ?? ($doc['number_mode'] ?? (! empty($prefill['number_pattern_id']) ? 'auto' : 'manual')));
$selectedSignatory = (string) (old('signature_employee_id') ?? ($doc['signature_employee_id'] ?? ($prefill['default_signatory_employee_id'] ?? '')));

if (! $isEdit && $prefill !== null && (int) ($prefill['default_validity_months'] ?? 0) > 0 && old('valid_until') === null) {
    $docDate = (string) (old('document_date') ?? date('Y-m-d'));
    $until = date('Y-m-d', strtotime($docDate . ' +' . (int) $prefill['default_validity_months'] . ' months'));
} else {
    $until = null;
}

$memberRows = $members ?? [];
if (old('members') !== null) {
    $memberRows = old('members');
}
if ($memberRows === []) {
    $memberRows = [['employee_id' => '', 'member_name' => '', 'role_text' => '']];
}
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
    <form method="post" action="<?= site_url($isEdit ? 'panel/dokumen-sk/' . (int) $doc['id'] . '/update' : 'panel/dokumen-sk/simpan') ?>" id="docForm">
        <?= csrf_field() ?>

        <div class="flex-between wrap gap-2" style="margin-bottom: 1.25rem;">
            <div>
                <h2 style="margin: 0; font-size: 1.1rem;"><?= $isEdit ? 'Edit Dokumen' : 'Tambah Dokumen' ?></h2>
                <p style="margin: 0.25rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                    Simpan sebagai draft dulu. Nomor diterbitkan dari halaman detail: manual atau otomatis dari pola penomoran.
                </p>
            </div>
            <a class="btn btn-outline btn-sm" href="<?= $isEdit ? site_url('panel/dokumen-sk/' . (int) $doc['id']) : site_url('panel/dokumen-sk') ?>">Batal</a>
        </div>

        <div class="form-grid">
            <div>
                <label class="form-label" for="template_id">Jenis Dokumen *</label>
                <select class="form-control" id="template_id" name="template_id" required>
                    <option value="">— Pilih jenis dokumen —</option>
                    <?php foreach ($templates ?? [] as $t): ?>
                        <option value="<?= (int) $t['id'] ?>" <?= $selectedTemplate === (string) $t['id'] ? 'selected' : '' ?>>
                            <?= esc((string) $t['name']) ?><?php if (! empty($t['document_kind'])): ?> (<?= esc((string) $t['document_kind']) ?>)<?php endif; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="form-label" for="document_date">Tanggal Dokumen *</label>
                <input class="form-control" id="document_date" name="document_date" type="date" value="<?= $val('document_date', date('Y-m-d')) ?>" required>
                <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 0.25rem;">Tahun tanggal ini menentukan tahun counter nomor otomatis.</div>
            </div>
            <div>
                <label class="form-label" for="number_mode">Cara Penomoran *</label>
                <select class="form-control" id="number_mode" name="number_mode" required>
                    <option value="manual" <?= $selectedMode === 'manual' ? 'selected' : '' ?>>Manual (diisi petugas saat terbit)</option>
                    <option value="auto" <?= $selectedMode === 'auto' ? 'selected' : '' ?>>Otomatis (dari pola penomoran)</option>
                </select>
            </div>
            <div>
                <label class="form-label" for="signature_employee_id">Penandatangan</label>
                <select class="form-control" id="signature_employee_id" name="signature_employee_id">
                    <option value="">— Pilih penandatangan —</option>
                    <?php foreach ($employees ?? [] as $emp): ?>
                        <option value="<?= (int) $emp['id'] ?>" <?= $selectedSignatory === (string) $emp['id'] ? 'selected' : '' ?>>
                            <?= esc(trim((string) ($emp['full_name'] ?? ''))) ?><?php if (! empty($emp['position_name'])): ?> — <?= esc((string) $emp['position_name']) ?><?php endif; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 0.25rem;">Dipilih manual per dokumen. Kosongkan pada edit = tetap snapshot lama.</div>
            </div>
            <div>
                <label class="form-label" for="valid_from">Berlaku Mulai</label>
                <input class="form-control" id="valid_from" name="valid_from" type="date" value="<?= $val('valid_from') ?>">
            </div>
            <div>
                <label class="form-label" for="valid_until">Berlaku Sampai</label>
                <input class="form-control" id="valid_until" name="valid_until" type="date" value="<?= $until !== null ? esc($until, 'attr') : $val('valid_until') ?>">
                <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 0.25rem;">Kosongkan = tanpa masa berlaku. Lewat tanggal ini dokumen berstatus Kedaluwarsa pada daftar.</div>
            </div>
            <div>
                <label class="form-label" for="attachment_note">Keterangan Lampiran</label>
                <input class="form-control" id="attachment_note" name="attachment_note" type="text" value="<?= $val('attachment_note') ?>" maxlength="255" placeholder="Misal: 1 berkas">
            </div>
        </div>

        <div style="margin-top: 1rem;">
            <label class="form-label" for="title">Judul Dokumen *</label>
            <input class="form-control" id="title" name="title" type="text" value="<?= $val('title') ?>" required maxlength="255">
        </div>

        <div style="margin-top: 1rem;">
            <label class="form-label" for="considerations_text">Menimbang</label>
            <textarea class="form-control" id="considerations_text" name="considerations_text" rows="3" maxlength="10000"><?= esc((string) (old('considerations_text') ?? ($doc['considerations_text'] ?? ''))) ?></textarea>
        </div>

        <div style="margin-top: 1rem;">
            <label class="form-label" for="legal_basis">Dasar / Mengingat</label>
            <textarea class="form-control" id="legal_basis" name="legal_basis" rows="3" maxlength="10000"><?= esc((string) (old('legal_basis') ?? ($doc['legal_basis'] ?? ''))) ?></textarea>
        </div>

        <div style="margin-top: 1rem;">
            <label class="form-label" for="content_text">Isi Dokumen</label>
            <textarea class="form-control" id="content_text" name="content_text" rows="5" maxlength="20000"><?= esc((string) (old('content_text') ?? ($doc['content_text'] ?? ''))) ?></textarea>
        </div>

        <div style="margin-top: 1.5rem;">
            <div class="flex-between wrap gap-2">
                <label class="form-label" style="margin:0;">Anggota / Pihak</label>
                <button class="btn btn-outline btn-sm" type="button" id="addMemberBtn">+ Tambah Anggota</button>
            </div>
            <p style="font-size: 0.86rem; color: var(--text-muted); margin: 0.35rem 0 0.75rem;">
                Pilih pegawai dari daftar, atau isi nama bebas untuk pihak non-pegawai. Peran bebas: Ketua, Sekretaris, Anggota, Pihak Pertama, Pihak Kedua, dan sebagainya.
            </p>
            <div id="membersWrap">
                <?php foreach ($memberRows as $idx => $row): ?>
                    <div class="member-row" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 0.75rem; margin-bottom: 0.75rem; border: 1px solid #e5e7eb; border-radius: 8px; padding: 0.75rem;">
                        <div>
                            <label class="form-label">Pegawai</label>
                            <select class="form-control member-emp" name="members[<?= (int) $idx ?>][employee_id]">
                                <option value="">— Nama bebas / kosongkan —</option>
                                <?php foreach ($employees ?? [] as $emp): ?>
                                    <option value="<?= (int) $emp['id'] ?>" <?= (string) ($row['employee_id'] ?? '') === (string) $emp['id'] ? 'selected' : '' ?>>
                                        <?= esc(trim((string) ($emp['full_name'] ?? ''))) ?><?php if (! empty($emp['position_name'])): ?> — <?= esc((string) $emp['position_name']) ?><?php endif; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="form-label">Nama Bebas (non-pegawai)</label>
                            <input class="form-control member-name" name="members[<?= (int) $idx ?>][member_name]" type="text" maxlength="255" value="<?= esc((string) ($row['member_name'] ?? ''), 'attr') ?>" placeholder="Hanya bila bukan pegawai">
                        </div>
                        <div>
                            <label class="form-label">Peran</label>
                            <input class="form-control member-role" name="members[<?= (int) $idx ?>][role_text]" type="text" maxlength="100" value="<?= esc((string) ($row['role_text'] ?? ''), 'attr') ?>" placeholder="Ketua / Anggota / Pihak Pertama">
                        </div>
                        <div style="align-self: end;">
                            <button class="btn btn-outline btn-sm remove-member" type="button" style="color: var(--danger); border-color: #fecaca;">Hapus Baris</button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <template id="memberTemplate">
                <div class="member-row" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 0.75rem; margin-bottom: 0.75rem; border: 1px solid #e5e7eb; border-radius: 8px; padding: 0.75rem;">
                    <div>
                        <label class="form-label">Pegawai</label>
                        <select class="form-control member-emp">
                            <option value="">— Nama bebas / kosongkan —</option>
                            <?php foreach ($employees ?? [] as $emp): ?>
                                <option value="<?= (int) $emp['id'] ?>"><?= esc(trim((string) ($emp['full_name'] ?? ''))) ?><?php if (! empty($emp['position_name'])): ?> — <?= esc((string) $emp['position_name']) ?><?php endif; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="form-label">Nama Bebas (non-pegawai)</label>
                        <input class="form-control member-name" type="text" maxlength="255" placeholder="Hanya bila bukan pegawai">
                    </div>
                    <div>
                        <label class="form-label">Peran</label>
                        <input class="form-control member-role" type="text" maxlength="100" placeholder="Ketua / Anggota / Pihak Pertama">
                    </div>
                    <div style="align-self: end;">
                        <button class="btn btn-outline btn-sm remove-member" type="button" style="color: var(--danger); border-color: #fecaca;">Hapus Baris</button>
                    </div>
                </div>
            </template>
        </div>

        <div style="margin-top: 1rem;">
            <label class="form-label" for="notes">Catatan Internal</label>
            <textarea class="form-control" id="notes" name="notes" rows="2" maxlength="5000"><?= esc((string) (old('notes') ?? ($doc['notes'] ?? ''))) ?></textarea>
        </div>

        <div class="flex gap-1" style="margin-top: 1.5rem;">
            <button class="btn btn-primary" type="submit">Simpan Draft Dokumen</button>
            <a class="btn btn-outline" href="<?= $isEdit ? site_url('panel/dokumen-sk/' . (int) $doc['id']) : site_url('panel/dokumen-sk') ?>">Batal</a>
        </div>
    </form>
</section>

<script>
(function () {
    var wrap = document.getElementById('membersWrap');
    var tpl = document.getElementById('memberTemplate');
    var nextIdx = wrap.querySelectorAll('.member-row').length;

    function renumber() {
        wrap.querySelectorAll('.member-row').forEach(function (row, i) {
            row.querySelectorAll('[name]').forEach(function (el) {
                el.name = el.name.replace(/members\[\d+\]/, 'members[' + i + ']');
            });
        });
    }
    function bindRemove(row) {
        var btn = row.querySelector('.remove-member');
        if (btn) {
            btn.addEventListener('click', function () {
                row.remove();
                renumber();
            });
        }
    }
    wrap.querySelectorAll('.member-row').forEach(bindRemove);

    document.getElementById('addMemberBtn').addEventListener('click', function () {
        var clone = tpl.content.firstElementChild.cloneNode(true);
        clone.querySelectorAll('select, input').forEach(function (el) {
            var cls = el.classList.contains('member-emp') ? 'employee_id'
                : (el.classList.contains('member-name') ? 'member_name' : 'role_text');
            el.name = 'members[' + nextIdx + '][' + cls + ']';
        });
        nextIdx++;
        wrap.appendChild(clone);
        bindRemove(clone);
        renumber();
    });
})();
</script>

<?= $this->endSection() ?>

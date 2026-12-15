<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php
$errors = session()->getFlashdata('errors') ?? [];
$isEdit = ($mode ?? 'create') === 'edit';
$o = $order ?? null;
$locked = $isEdit && trim((string) ($o['st_number'] ?? '')) !== '';
$val = static function (string $field, string $fallback = '') use ($o): string {
    $v = old($field);
    if ($v === null) {
        $v = $o[$field] ?? $fallback;
    }
    return esc((string) ($v ?? ''), 'attr');
};
$checkedParticipants = old('participants') ?? ($participantIds ?? []);
if (! is_array($checkedParticipants)) {
    $checkedParticipants = [];
}
$checkedMap = array_flip(array_map('intval', $checkedParticipants));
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
    <form method="post" action="<?= site_url($isEdit ? 'panel/surat-tugas-sppd/' . (int) $o['id'] . '/update' : 'panel/surat-tugas-sppd/simpan') ?>">
        <?= csrf_field() ?>

        <div class="flex-between wrap gap-2" style="margin-bottom: 1.25rem;">
            <div>
                <h2 style="margin: 0; font-size: 1.1rem;"><?= $isEdit ? 'Edit Surat Tugas' : 'Tambah Surat Tugas' ?></h2>
                <?php if ($locked): ?>
                    <p style="margin: 0.25rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                        Nomor ST sudah terisi sehingga identitas dokumen terkunci. Perubahan peserta dan isi ST dilakukan sebelum nomor terbit.
                    </p>
                <?php endif; ?>
            </div>
            <a class="btn btn-outline btn-sm" href="<?= $isEdit ? site_url('panel/surat-tugas-sppd/' . (int) $o['id']) : site_url('panel/surat-tugas-sppd') ?>">Batal</a>
        </div>

        <div class="form-grid">
            <div>
                <label class="form-label" for="st_number">Nomor Surat Tugas</label>
                <input class="form-control" id="st_number" name="st_number" type="text" value="<?= $val('st_number') ?>" maxlength="100" placeholder="Manual, terkunci sesudah disimpan" <?= $locked ? 'disabled' : '' ?>>
                <?php if ($locked): ?><input type="hidden" name="st_number" value="<?= esc((string) $o['st_number'], 'attr') ?>"><?php endif; ?>
            </div>
            <div>
                <label class="form-label" for="st_date">Tanggal Surat Tugas</label>
                <input class="form-control" id="st_date" name="st_date" type="date" value="<?= $val('st_date', date('Y-m-d')) ?>" <?= $locked ? 'disabled' : '' ?>>
                <?php if ($locked): ?><input type="hidden" name="st_date" value="<?= esc((string) ($o['st_date'] ?? ''), 'attr') ?>"><?php endif; ?>
            </div>
            <div>
                <label class="form-label" for="origin_text">Tempat Berangkat *</label>
                <input class="form-control" id="origin_text" name="origin_text" type="text" value="<?= $val('origin_text', (string) ($defaultOrigin ?? '')) ?>" required maxlength="255" <?= $locked ? 'disabled' : '' ?>>
                <?php if ($locked): ?><input type="hidden" name="origin_text" value="<?= esc((string) $o['origin_text'], 'attr') ?>"><?php endif; ?>
            </div>
            <div>
                <label class="form-label" for="destination_text">Tempat Tujuan *</label>
                <input class="form-control" id="destination_text" name="destination_text" type="text" value="<?= $val('destination_text') ?>" required maxlength="255" <?= $locked ? 'disabled' : '' ?>>
                <?php if ($locked): ?><input type="hidden" name="destination_text" value="<?= esc((string) $o['destination_text'], 'attr') ?>"><?php endif; ?>
            </div>
            <div>
                <label class="form-label" for="departure_date">Tanggal Berangkat *</label>
                <input class="form-control" id="departure_date" name="departure_date" type="date" value="<?= $val('departure_date', date('Y-m-d')) ?>" required <?= $locked ? 'disabled' : '' ?>>
                <?php if ($locked): ?><input type="hidden" name="departure_date" value="<?= esc((string) $o['departure_date'], 'attr') ?>"><?php endif; ?>
            </div>
            <div>
                <label class="form-label" for="return_date">Tanggal Kembali *</label>
                <input class="form-control" id="return_date" name="return_date" type="date" value="<?= $val('return_date', date('Y-m-d')) ?>" required <?= $locked ? 'disabled' : '' ?>>
                <?php if ($locked): ?><input type="hidden" name="return_date" value="<?= esc((string) $o['return_date'], 'attr') ?>"><?php endif; ?>
            </div>
            <div>
                <label class="form-label" for="transport_text">Alat Angkut</label>
                <input class="form-control" id="transport_text" name="transport_text" type="text" value="<?= $val('transport_text') ?>" maxlength="255" placeholder="Misal: Kendaraan dinas / umum" <?= $locked ? 'disabled' : '' ?>>
                <?php if ($locked): ?><input type="hidden" name="transport_text" value="<?= esc((string) ($o['transport_text'] ?? ''), 'attr') ?>"><?php endif; ?>
            </div>
            <div>
                <label class="form-label" for="vehicle_asset_id">Kendaraan Dinas (BMN)</label>
                <select class="form-control" id="vehicle_asset_id" name="vehicle_asset_id" <?= $locked ? 'disabled' : '' ?>>
                    <option value="">Tidak menggunakan kendaraan dinas</option>
                    <?php foreach ($vehicles ?? [] as $v): ?>
                        <option value="<?= (int) $v['id'] ?>" <?= (string) ($o['vehicle_asset_id'] ?? '') === (string) $v['id'] ? 'selected' : '' ?>>
                            <?= esc(trim((string) $v['name'] . (! empty($v['vehicle_plate']) ? ' — ' . (string) $v['vehicle_plate'] : ''))) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if ($locked): ?><input type="hidden" name="vehicle_asset_id" value="<?= esc((string) ($o['vehicle_asset_id'] ?? ''), 'attr') ?>"><?php endif; ?>
            </div>
            <div>
                <label class="form-label" for="st_signature_employee_id">Penandatangan ST</label>
                <select class="form-control" id="st_signature_employee_id" name="st_signature_employee_id" <?= $locked ? 'disabled' : '' ?>>
                    <option value="">— Pilih penandatangan —</option>
                    <?php foreach ($employees ?? [] as $emp): ?>
                        <option value="<?= (int) $emp['id'] ?>" <?= (string) ($o['st_signature_employee_id'] ?? '') === (string) $emp['id'] ? 'selected' : '' ?>>
                            <?= esc((string) ($empModelName ?? '')) ?><?= esc(trim((string) ($emp['full_name'] ?? ''))) ?><?php if (! empty($emp['position_name'])): ?> — <?= esc((string) $emp['position_name']) ?><?php endif; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if ($locked): ?><input type="hidden" name="st_signature_employee_id" value="<?= esc((string) ($o['st_signature_employee_id'] ?? ''), 'attr') ?>"><?php endif; ?>
                <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 0.25rem;">Dipilih manual per dokumen. Kosongkan bila belum ditentukan.</div>
            </div>
        </div>

        <div style="margin-top: 1rem;">
            <label class="form-label" for="legal_basis">Dasar Penugasan</label>
            <textarea class="form-control" id="legal_basis" name="legal_basis" rows="2" maxlength="5000" <?= $locked ? 'disabled' : '' ?> placeholder="Surat Edaran / undangan / disposisi pimpinan"><?= esc((string) (old('legal_basis') ?? ($o['legal_basis'] ?? ''))) ?></textarea>
            <?php if ($locked): ?><input type="hidden" name="legal_basis" value="<?= esc((string) ($o['legal_basis'] ?? ''), 'attr') ?>"><?php endif; ?>
        </div>

        <div style="margin-top: 1rem;">
            <label class="form-label" for="purpose">Maksud / Uraian Tugas *</label>
            <textarea class="form-control" id="purpose" name="purpose" rows="3" required maxlength="5000" <?= $locked ? 'disabled' : '' ?>><?= esc((string) (old('purpose') ?? ($o['purpose'] ?? ''))) ?></textarea>
            <?php if ($locked): ?><input type="hidden" name="purpose" value="<?= esc((string) $o['purpose'], 'attr') ?>"><?php endif; ?>
        </div>
        <div class="form-grid" style="margin-top: 1rem;">
            <div>
                <label class="form-label" for="event_date">Tanggal Acara</label>
                <input class="form-control" id="event_date" name="event_date" type="date" value="<?= $val('event_date') ?>" <?= $locked ? 'disabled' : '' ?>>
                <?php if ($locked): ?><input type="hidden" name="event_date" value="<?= esc((string) ($o['event_date'] ?? ''), 'attr') ?>"><?php endif; ?>
                <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 0.25rem;">Kosongkan bila acara mengikuti tanggal berangkat.</div>
            </div>
            <div>
                <label class="form-label" for="event_time">Waktu Acara</label>
                <input class="form-control" id="event_time" name="event_time" type="text" value="<?= $val('event_time') ?>" maxlength="100" placeholder="Misal: 08.00 WITA s.d. selesai" <?= $locked ? 'disabled' : '' ?>>
                <?php if ($locked): ?><input type="hidden" name="event_time" value="<?= esc((string) ($o['event_time'] ?? ''), 'attr') ?>"><?php endif; ?>
            </div>
            <div>
                <label class="form-label" for="event_place">Tempat Acara</label>
                <input class="form-control" id="event_place" name="event_place" type="text" value="<?= $val('event_place') ?>" maxlength="255" placeholder="Kosongkan bila mengikuti tempat tujuan" <?= $locked ? 'disabled' : '' ?>>
                <?php if ($locked): ?><input type="hidden" name="event_place" value="<?= esc((string) ($o['event_place'] ?? ''), 'attr') ?>"><?php endif; ?>
            </div>
            <div>
                <label class="form-label" for="event_name">Nama Acara</label>
                <input class="form-control" id="event_name" name="event_name" type="text" value="<?= $val('event_name') ?>" maxlength="255" <?= $locked ? 'disabled' : '' ?>>
                <?php if ($locked): ?><input type="hidden" name="event_name" value="<?= esc((string) ($o['event_name'] ?? ''), 'attr') ?>"><?php endif; ?>
            </div>
        </div>

        <div style="margin-top: 1rem;">
            <label class="form-label" for="budget_text">Pembiayaan (Biaya Perjalanan Dinas)</label>
            <input class="form-control" id="budget_text" name="budget_text" type="text" value="<?= $val('budget_text') ?>" maxlength="500" placeholder="Misal: DIPA Pengadilan Agama Sengkang Tahun Anggaran 2026" <?= $locked ? 'disabled' : '' ?>>
            <?php if ($locked): ?><input type="hidden" name="budget_text" value="<?= esc((string) ($o['budget_text'] ?? ''), 'attr') ?>"><?php endif; ?>
        </div>

        <div style="margin-top: 1rem;">
            <label class="form-label" for="carbon_copy">Tembusan</label>
            <textarea class="form-control" id="carbon_copy" name="carbon_copy" rows="3" maxlength="5000" placeholder="Satu penerima per baris, misal: 1. Para ASN sebagaimana tersebut; 2. Arsip" <?= $locked ? 'disabled' : '' ?>><?= esc((string) (old('carbon_copy') ?? ($o['carbon_copy'] ?? ''))) ?></textarea>
            <?php if ($locked): ?><input type="hidden" name="carbon_copy" value="<?= esc((string) ($o['carbon_copy'] ?? ''), 'attr') ?>"><?php endif; ?>
        </div>

        <div style="margin-top: 1.25rem;">
            <label class="form-label">Peserta Perjalanan *</label>
            <div style="font-size: 0.86rem; color: var(--text-muted); margin-bottom: 0.5rem;">Centang satu atau beberapa pegawai. Urutan peserta mengikuti urutan centang pada daftar ini.</div>
            <div class="flex wrap gap-2">
                <?php foreach ($employees ?? [] as $emp): ?>
                    <label style="display: inline-flex; gap: 0.4rem; align-items: center; border: 1px solid #e5e7eb; border-radius: 8px; padding: 0.4rem 0.6rem;">
                        <input type="checkbox" name="participants[]" value="<?= (int) $emp['id'] ?>" <?= isset($checkedMap[(int) $emp['id']]) ? 'checked' : '' ?> <?= $locked ? 'disabled' : '' ?>>
                        <span><?= esc(trim((string) ($emp['full_name'] ?? ''))) ?><?php if (! empty($emp['position_name'])): ?> <span style="color: var(--text-muted); font-size: 0.82rem;">(<?= esc((string) $emp['position_name']) ?>)</span><?php endif; ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
            <?php if ($locked): ?>
                <?php foreach ($checkedParticipants as $pid): ?>
                    <input type="hidden" name="participants[]" value="<?= (int) $pid ?>">
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div style="margin-top: 1rem;">
            <label class="form-label" for="notes">Catatan</label>
            <textarea class="form-control" id="notes" name="notes" rows="2" maxlength="5000" <?= $locked ? 'disabled' : '' ?>><?= esc((string) (old('notes') ?? ($o['notes'] ?? ''))) ?></textarea>
            <?php if ($locked): ?><input type="hidden" name="notes" value="<?= esc((string) ($o['notes'] ?? ''), 'attr') ?>"><?php endif; ?>
        </div>

        <div class="flex gap-1" style="margin-top: 1.5rem;">
            <button class="btn btn-primary" type="submit">Simpan Surat Tugas</button>
            <a class="btn btn-outline" href="<?= $isEdit ? site_url('panel/surat-tugas-sppd/' . (int) $o['id']) : site_url('panel/surat-tugas-sppd') ?>">Batal</a>
        </div>
    </form>
</section>

<?= $this->endSection() ?>

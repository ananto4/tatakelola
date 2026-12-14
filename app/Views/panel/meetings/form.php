<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php
$errors = session()->getFlashdata('errors') ?? [];
$isEdit = ($mode ?? 'create') === 'edit';
$mtg = $meeting ?? null;
$val = static function (string $field, string $fallback = '') use ($mtg): string {
    $v = old($field);
    if ($v === null) {
        $v = $mtg[$field] ?? $fallback;
    }
    return esc((string) ($v ?? ''), 'attr');
};
$selMethod   = (string) (old('attendance_method') ?? ($mtg['attendance_method'] ?? 'geo'));
$selQrMode   = (string) (old('attendance_qr_mode') ?? ($mtg['attendance_qr_mode'] ?? 'static'));
$selInvMode  = (string) (old('invitation_number_mode') ?? ($mtg['invitation_number_mode'] ?? 'manual'));
$selChair    = (string) (old('chair_employee_id') ?? ($mtg['chair_employee_id'] ?? ''));
$selNote     = (string) (old('note_taker_employee_id') ?? ($mtg['note_taker_employee_id'] ?? ''));
$selSign     = (string) (old('signature_employee_id') ?? ($mtg['signature_employee_id'] ?? ''));
$officeLat = $office['latitude'] ?? null;
$officeLng = $office['longitude'] ?? null;
$officeLoc = (string) ($office['location_name'] ?? '');
if (! $isEdit && ($mtg['latitude'] ?? null) === null && $officeLat !== null) {
    $mtg = array_merge((array) $mtg, ['latitude' => $officeLat, 'longitude' => $officeLng, 'location_name' => $officeLoc !== '' ? $officeLoc : ($mtg['location_name'] ?? '')]);
}

$participantRows = old('participants');
if (! is_array($participantRows)) {
    $participantRows = $participants ?? [];
}
if ($participantRows === []) {
    $participantRows = [['employee_id' => '', 'participant_name' => '', 'role_text' => 'Peserta']];
}

$agendaRows = old('agendas');
if (! is_array($agendaRows)) {
    $agendaRows = $agendas ?? [];
}
if ($agendaRows === []) {
    $agendaRows = [['title' => '', 'description' => '', 'duration_minutes' => '', 'presenter_employee_id' => '', 'presenter_name' => '']];
}

$empOptions = static function ($selected) use ($employees): string {
    $out = '<option value="">— Pilih pegawai —</option>';
    foreach (($employees ?? []) as $emp) {
        $label = esc(trim((string) ($emp['full_name'] ?? '')));
        if (! empty($emp['position_name'])) {
            $label .= ' — ' . esc((string) $emp['position_name']);
        }
        $out .= '<option value="' . (int) $emp['id'] . '"' . ((string) $selected === (string) $emp['id'] ? ' selected' : '') . '>' . $label . '</option>';
    }
    return $out;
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
    <form method="post" action="<?= site_url($isEdit ? 'panel/rapat/' . (int) $mtg['id'] . '/update' : 'panel/rapat/simpan') ?>" id="meetingForm">
        <?= csrf_field() ?>

        <div class="flex-between wrap gap-2" style="margin-bottom: 1.25rem;">
            <div>
                <h2 style="margin: 0; font-size: 1.1rem;"><?= $isEdit ? 'Edit Rapat' : 'Tambah Rapat' ?></h2>
                <p style="margin: 0.25rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                    Simpan sebagai draft dulu. Undangan diterbitkan dari halaman detail: nomor manual atau otomatis, lalu sesi absensi rapat disiapkan.
                </p>
            </div>
            <a class="btn btn-outline btn-sm" href="<?= $isEdit ? site_url('panel/rapat/' . (int) $mtg['id']) : site_url('panel/rapat') ?>">Batal</a>
        </div>

        <div class="form-grid">
            <div style="grid-column: 1 / -1;">
                <label class="form-label" for="title">Judul / Perihal Rapat *</label>
                <input class="form-control" id="title" name="title" type="text" value="<?= $val('title') ?>" required maxlength="255">
            </div>
            <div>
                <label class="form-label" for="meeting_date">Tanggal Rapat *</label>
                <input class="form-control" id="meeting_date" name="meeting_date" type="date" value="<?= $val('meeting_date', date('Y-m-d')) ?>" required>
                <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 0.25rem;">Tahun tanggal ini menentukan tahun counter nomor otomatis.</div>
            </div>
            <div>
                <label class="form-label" for="start_time">Jam Mulai *</label>
                <input class="form-control" id="start_time" name="start_time" type="time" step="1" value="<?= $val('start_time') ?>" required>
            </div>
            <div>
                <label class="form-label" for="end_time">Jam Selesai (rencana)</label>
                <input class="form-control" id="end_time" name="end_time" type="time" step="1" value="<?= $val('end_time') ?>">
            </div>
            <div>
                <label class="form-label" for="place_name">Tempat Rapat</label>
                <input class="form-control" id="place_name" name="place_name" type="text" value="<?= $val('place_name') ?>" maxlength="255" placeholder="Misal: Ruang Rapat Utama">
            </div>
            <div style="grid-column: 1 / -1;">
                <label class="form-label" for="agenda_text">Agenda Umum</label>
                <textarea class="form-control" id="agenda_text" name="agenda_text" rows="3" maxlength="10000"><?= esc((string) (old('agenda_text') ?? ($mtg['agenda_text'] ?? ''))) ?></textarea>
            </div>

            <div>
                <label class="form-label" for="chair_employee_id">Pimpinan Rapat (pegawai)</label>
                <select class="form-control" id="chair_employee_id" name="chair_employee_id">
                    <?= $empOptions($selChair) ?>
                </select>
                <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 0.25rem;">Boleh dikosongkan bila pimpinan adalah pihak luar (isi nama bebas di bawah).</div>
            </div>
            <div>
                <label class="form-label" for="chair_name">Nama Pimpinan (pihak luar / bebas)</label>
                <input class="form-control" id="chair_name" name="chair_name" type="text" value="<?= $val('chair_name') ?>" maxlength="255" placeholder="Hanya bila bukan pegawai">
            </div>
            <div>
                <label class="form-label" for="note_taker_employee_id">Notulis (pegawai)</label>
                <select class="form-control" id="note_taker_employee_id" name="note_taker_employee_id">
                    <?= $empOptions($selNote) ?>
                </select>
            </div>
            <div>
                <label class="form-label" for="note_taker_name">Nama Notulis (pihak luar / bebas)</label>
                <input class="form-control" id="note_taker_name" name="note_taker_name" type="text" value="<?= $val('note_taker_name') ?>" maxlength="255" placeholder="Hanya bila bukan pegawai">
            </div>
            <div>
                <label class="form-label" for="signature_employee_id">Penandatangan Undangan</label>
                <select class="form-control" id="signature_employee_id" name="signature_employee_id">
                    <?= $empOptions($selSign) ?>
                </select>
                <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 0.25rem;">Dipilih manual per rapat dan disimpan sebagai snapshot.</div>
            </div>

            <div>
                <label class="form-label" for="attendance_method">Metode Absensi Rapat</label>
                <select class="form-control" id="attendance_method" name="attendance_method" required>
                    <option value="geo" <?= $selMethod === 'geo' ? 'selected' : '' ?>>Geolokasi saja (tanpa QR)</option>
                    <option value="qr" <?= $selMethod === 'qr' ? 'selected' : '' ?>>Scan QR saja</option>
                    <option value="both" <?= $selMethod === 'both' ? 'selected' : '' ?>>QR + Geolokasi</option>
                </select>
            </div>
            <div>
                <label class="form-label" for="attendance_qr_mode">Mode QR</label>
                <select class="form-control" id="attendance_qr_mode" name="attendance_qr_mode" required>
                    <option value="static" <?= $selQrMode === 'static' ? 'selected' : '' ?>>Statis (tetap selama sesi)</option>
                    <option value="rotating" <?= $selQrMode === 'rotating' ? 'selected' : '' ?>>Berputar 60 detik</option>
                </select>
            </div>
            <div>
                <label class="form-label" for="radius_m">Radius Absensi (meter)</label>
                <input class="form-control" id="radius_m" name="radius_m" type="number" min="10" max="5000" value="<?= $val('radius_m', '100') ?>">
            </div>
            <div>
                <label class="form-label" for="open_before_minutes">Sesi Dibuka (menit sebelum mulai)</label>
                <input class="form-control" id="open_before_minutes" name="open_before_minutes" type="number" min="0" max="1440" value="<?= $val('open_before_minutes', '30') ?>">
            </div>
            <div>
                <label class="form-label" for="close_after_minutes">Sesi Ditutup (menit sesudah selesai)</label>
                <input class="form-control" id="close_after_minutes" name="close_after_minutes" type="number" min="0" max="1440" value="<?= $val('close_after_minutes', '30') ?>">
            </div>
            <div>
                <label class="form-label" for="invitation_number_mode">Cara Penomoran Undangan</label>
                <select class="form-control" id="invitation_number_mode" name="invitation_number_mode" required>
                    <option value="manual" <?= $selInvMode === 'manual' ? 'selected' : '' ?>>Manual (diisi petugas saat terbit)</option>
                    <option value="auto" <?= $selInvMode === 'auto' ? 'selected' : '' ?>>Otomatis (dari pola penomoran)</option>
                </select>
            </div>
            <div>
                <label class="form-label" for="location_name">Nama Titik Lokasi Absensi</label>
                <input class="form-control" id="location_name" name="location_name" type="text" value="<?= $val('location_name') ?>" maxlength="200">
            </div>
            <div>
                <label class="form-label" for="latitude">Latitude Titik Absensi</label>
                <input class="form-control" id="latitude" name="latitude" type="text" inputmode="decimal" value="<?= $val('latitude') ?>" placeholder="-4.1234567">
            </div>
            <div>
                <label class="form-label" for="longitude">Longitude Titik Absensi</label>
                <input class="form-control" id="longitude" name="longitude" type="text" inputmode="decimal" value="<?= $val('longitude') ?>" placeholder="120.1234567">
                <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 0.25rem;">Default mengikuti titik kantor Pengaturan Satker bila kosong.</div>
            </div>
        </div>

        <div style="margin-top: 1.5rem;">
            <div class="flex-between wrap gap-2">
                <h3 style="margin:0; font-size: 1rem;">Peserta / Undangan</h3>
                <button class="btn btn-outline btn-sm" type="button" id="addParticipantBtn">+ Tambah Peserta</button>
            </div>
            <p style="font-size: 0.86rem; color: var(--text-muted); margin: 0.35rem 0 0.75rem;">
                Pilih pegawai dari daftar, atau isi nama bebas untuk pihak luar. Peran bebas: Ketua, Sekretaris, Notulis, Narasumber, Peserta, Tamu.
                Pegawai peserta otomatis menjadi peserta sesi absensi rapat.
            </p>
            <div id="participantsWrap">
                <?php foreach ($participantRows as $idx => $row): ?>
                    <div class="participant-row" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 0.75rem; margin-bottom: 0.75rem; border: 1px solid #e5e7eb; border-radius: 8px; padding: 0.75rem;">
                        <div>
                            <label class="form-label">Pegawai</label>
                            <select class="form-control participant-emp" name="participants[<?= (int) $idx ?>][employee_id]">
                                <?= $empOptions($row['employee_id'] ?? '') ?>
                            </select>
                        </div>
                        <div>
                            <label class="form-label">Nama Bebas (pihak luar)</label>
                            <input class="form-control participant-name" name="participants[<?= (int) $idx ?>][participant_name]" type="text" maxlength="255" value="<?= esc((string) ($row['participant_name'] ?? ''), 'attr') ?>" placeholder="Hanya bila bukan pegawai">
                        </div>
                        <div>
                            <label class="form-label">Peran</label>
                            <input class="form-control participant-role" name="participants[<?= (int) $idx ?>][role_text]" type="text" maxlength="100" value="<?= esc((string) ($row['role_text'] ?? 'Peserta'), 'attr') ?>" placeholder="Peserta / Tamu / Narasumber">
                        </div>
                        <div style="align-self: end;">
                            <button class="btn btn-outline btn-sm remove-row" type="button" style="color: var(--danger); border-color: #fecaca;">Hapus Baris</button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <template id="participantTemplate">
                <div class="participant-row" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 0.75rem; margin-bottom: 0.75rem; border: 1px solid #e5e7eb; border-radius: 8px; padding: 0.75rem;">
                    <div>
                        <label class="form-label">Pegawai</label>
                        <select class="form-control participant-emp">
                            <?= $empOptions('') ?>
                        </select>
                    </div>
                    <div>
                        <label class="form-label">Nama Bebas (pihak luar)</label>
                        <input class="form-control participant-name" type="text" maxlength="255" placeholder="Hanya bila bukan pegawai">
                    </div>
                    <div>
                        <label class="form-label">Peran</label>
                        <input class="form-control participant-role" type="text" maxlength="100" value="Peserta" placeholder="Peserta / Tamu / Narasumber">
                    </div>
                    <div style="align-self: end;">
                        <button class="btn btn-outline btn-sm remove-row" type="button" style="color: var(--danger); border-color: #fecaca;">Hapus Baris</button>
                    </div>
                </div>
            </template>
        </div>

        <div style="margin-top: 1.5rem;">
            <div class="flex-between wrap gap-2">
                <h3 style="margin:0; font-size: 1rem;">Susunan Agenda</h3>
                <button class="btn btn-outline btn-sm" type="button" id="addAgendaBtn">+ Tambah Agenda</button>
            </div>
            <p style="font-size: 0.86rem; color: var(--text-muted); margin: 0.35rem 0 0.75rem;">
                Judul wajib per baris. Penyaji boleh pegawai atau nama bebas.
            </p>
            <div id="agendasWrap">
                <?php foreach ($agendaRows as $idx => $row): ?>
                    <div class="agenda-row" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 0.75rem; margin-bottom: 0.75rem; border: 1px solid #e5e7eb; border-radius: 8px; padding: 0.75rem;">
                        <div style="grid-column: span 2; min-width: 220px;">
                            <label class="form-label">Judul Bahasan *</label>
                            <input class="form-control agenda-title" name="agendas[<?= (int) $idx ?>][title]" type="text" maxlength="255" value="<?= esc((string) ($row['title'] ?? ''), 'attr') ?>">
                        </div>
                        <div>
                            <label class="form-label">Penyaji (pegawai)</label>
                            <select class="form-control agenda-presenter" name="agendas[<?= (int) $idx ?>][presenter_employee_id]">
                                <?= $empOptions($row['presenter_employee_id'] ?? ($row['presenter_employee_id'] ?? '')) ?>
                            </select>
                        </div>
                        <div>
                            <label class="form-label">Penyaji (nama bebas)</label>
                            <input class="form-control agenda-presenter-name" name="agendas[<?= (int) $idx ?>][presenter_name]" type="text" maxlength="255" value="<?= esc((string) ($row['presenter_name'] ?? ''), 'attr') ?>" placeholder="Hanya bila bukan pegawai">
                        </div>
                        <div>
                            <label class="form-label">Durasi (menit)</label>
                            <input class="form-control agenda-duration" name="agendas[<?= (int) $idx ?>][duration_minutes]" type="number" min="0" value="<?= esc((string) ($row['duration_minutes'] ?? ''), 'attr') ?>">
                        </div>
                        <div style="grid-column: 1 / -1;">
                            <label class="form-label">Uraian Bahasan</label>
                            <textarea class="form-control agenda-desc" name="agendas[<?= (int) $idx ?>][description]" rows="2" maxlength="5000"><?= esc((string) ($row['description'] ?? '')) ?></textarea>
                        </div>
                        <div style="align-self: end;">
                            <button class="btn btn-outline btn-sm remove-row" type="button" style="color: var(--danger); border-color: #fecaca;">Hapus Baris</button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <template id="agendaTemplate">
                <div class="agenda-row" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 0.75rem; margin-bottom: 0.75rem; border: 1px solid #e5e7eb; border-radius: 8px; padding: 0.75rem;">
                    <div style="grid-column: span 2; min-width: 220px;">
                        <label class="form-label">Judul Bahasan *</label>
                        <input class="form-control agenda-title" type="text" maxlength="255">
                    </div>
                    <div>
                        <label class="form-label">Penyaji (pegawai)</label>
                        <select class="form-control agenda-presenter">
                            <?= $empOptions('') ?>
                        </select>
                    </div>
                    <div>
                        <label class="form-label">Penyaji (nama bebas)</label>
                        <input class="form-control agenda-presenter-name" type="text" maxlength="255" placeholder="Hanya bila bukan pegawai">
                    </div>
                    <div>
                        <label class="form-label">Durasi (menit)</label>
                        <input class="form-control agenda-duration" type="number" min="0">
                    </div>
                    <div style="grid-column: 1 / -1;">
                        <label class="form-label">Uraian Bahasan</label>
                        <textarea class="form-control agenda-desc" rows="2" maxlength="5000"></textarea>
                    </div>
                    <div style="align-self: end;">
                        <button class="btn btn-outline btn-sm remove-row" type="button" style="color: var(--danger); border-color: #fecaca;">Hapus Baris</button>
                    </div>
                </div>
            </template>
        </div>

        <div style="margin-top: 1rem;">
            <label class="form-label" for="notes">Catatan Internal</label>
            <textarea class="form-control" id="notes" name="notes" rows="2" maxlength="5000"><?= esc((string) (old('notes') ?? ($mtg['notes'] ?? ''))) ?></textarea>
        </div>

        <div class="flex gap-1" style="margin-top: 1.5rem;">
            <button class="btn btn-primary" type="submit">Simpan Draft Rapat</button>
            <a class="btn btn-outline" href="<?= $isEdit ? site_url('panel/rapat/' . (int) $mtg['id']) : site_url('panel/rapat') ?>">Batal</a>
        </div>
    </form>
</section>

<script>
(function () {
    function renumber(wrap, rowClass, prefix, fields) {
        wrap.querySelectorAll('.' + rowClass).forEach(function (row, i) {
            row.querySelectorAll('[name]').forEach(function (el) {
                el.name = el.name.replace(new RegExp(prefix + '\\[\\d+\\]'), prefix + '[' + i + ']');
            });
        });
    }
    function bind(wrapId, rowClass, prefix, fields, addBtnId, tplId) {
        var wrap = document.getElementById(wrapId);
        var tpl = document.getElementById(tplId);
        if (!wrap || !tpl) return;
        var nextIdx = wrap.querySelectorAll('.' + rowClass).length;
        function bindRemove(row) {
            var btn = row.querySelector('.remove-row');
            if (btn) {
                btn.addEventListener('click', function () {
                    row.remove();
                    renumber(wrap, rowClass, prefix, fields);
                });
            }
        }
        wrap.querySelectorAll('.' + rowClass).forEach(bindRemove);
        var addBtn = document.getElementById(addBtnId);
        if (addBtn) {
            addBtn.addEventListener('click', function () {
                var clone = tpl.content.firstElementChild.cloneNode(true);
                clone.querySelectorAll('[name]').forEach(function () {});
                // Beri nama sesuai urutan saat ini
                var idx = wrap.querySelectorAll('.' + rowClass).length;
                clone.querySelectorAll('input, select, textarea').forEach(function (el) {
                    fields.forEach(function (f) {
                        if (el.classList.contains(f[0])) {
                            el.name = prefix + '[' + idx + '][' + f[1] + ']';
                        }
                    });
                });
                wrap.appendChild(clone);
                bindRemove(clone);
                renumber(wrap, rowClass, prefix, fields);
            });
        }
    }
    bind('participantsWrap', 'participant-row', 'participants', [
        ['participant-emp', 'employee_id'],
        ['participant-name', 'participant_name'],
        ['participant-role', 'role_text']
    ], 'addParticipantBtn', 'participantTemplate');
    bind('agendasWrap', 'agenda-row', 'agendas', [
        ['agenda-title', 'title'],
        ['agenda-presenter', 'presenter_employee_id'],
        ['agenda-presenter-name', 'presenter_name'],
        ['agenda-duration', 'duration_minutes'],
        ['agenda-desc', 'description']
    ], 'addAgendaBtn', 'agendaTemplate');
})();
</script>

<?= $this->endSection() ?>

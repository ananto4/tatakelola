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

<?php
$mtg = $meeting;
$st = (string) ($mtg['status'] ?? 'draft');
$invNumber = trim((string) ($mtg['invitation_number_text'] ?? ''));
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
$agendaOptions = static function ($selected) use ($agendas): string {
    $out = '<option value="">— Di luar agenda —</option>';
    foreach (($agendas ?? []) as $a) {
        $out .= '<option value="' . (int) $a['id'] . '"' . ((string) $selected === (string) $a['id'] ? ' selected' : '') . '>' . esc((string) ($a['title'] ?? '')) . '</option>';
    }
    return $out;
};
$minutesSigSelected = (string) (old('signature_employee_id') ?? ($minutes['signature_employee_id'] ?? ($mtg['chair_employee_id'] ?? '')));
$minutesMode = (string) (old('number_mode') ?? ($minutes['number_mode'] ?? 'manual'));
$itemRows = old('items');
if (! is_array($itemRows)) {
    $itemRows = [];
    foreach (($items ?? []) as $it) {
        $itemRows[] = $it;
    }
    if ($itemRows === [] && ($minutes['status'] ?? '') !== 'issued') {
        $itemRows = [['agenda_id' => '', 'discussion_text' => '', 'decision_text' => '', 'follow_up_text' => '', 'pic_employee_id' => '', 'due_date' => '']];
    }
}
?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2" style="margin-bottom: 1rem;">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;"><?= esc((string) ($mtg['title'] ?? '-')) ?></h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                <?= esc((string) ($mtg['meeting_date'] ?? '')) ?>
                &bull; <?= esc(substr((string) ($mtg['start_time'] ?? ''), 0, 5)) ?><?= trim((string) ($mtg['end_time'] ?? '')) !== '' ? '–' . esc(substr((string) $mtg['end_time'], 0, 5)) : '' ?> WITA
                &bull; <?= esc((string) ($mtg['place_name'] ?? '-')) ?>
                &bull; <span class="badge <?= $st === 'completed' ? 'badge-success' : ($st === 'cancelled' ? 'badge-danger' : ($st === 'invitation_issued' ? 'badge-primary' : 'badge-warning')) ?>"><?= esc($statusLabels[$st] ?? $st) ?></span>
            </p>
            <p style="margin: 0.35rem 0 0; font-size: 0.86rem;">Undangan: <code><?= esc($invNumber !== '' ? $invNumber : '(belum bernomor)') ?></code> &bull; Notulen: <code><?= esc(trim((string) ($minutes['number_text'] ?? '')) !== '' ? (string) $minutes['number_text'] : '(belum bernomor)') ?></code></p>
        </div>
        <div class="flex gap-1 wrap">
            <?php if (! empty($canManage) && $st === 'draft'): ?>
                <a class="btn btn-outline btn-sm" href="<?= site_url('panel/rapat/' . (int) $mtg['id'] . '/edit') ?>">Edit</a>
            <?php endif; ?>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/rapat/' . (int) $mtg['id'] . '/undangan/pdf') ?>" target="_blank" rel="noopener">Undangan PDF</a>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/rapat/' . (int) $mtg['id'] . '/undangan/word') ?>">Undangan Word</a>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/rapat') ?>">&larr; Daftar</a>
        </div>
    </div>

    <dl style="display:grid; grid-template-columns: 170px 1fr; gap: .4rem .8rem; margin: 0; font-size: .92rem;">
        <dt style="color: var(--text-muted);">Pimpinan Rapat</dt>
        <dd style="margin:0;"><?= esc(trim((string) ($mtg['chair_name'] ?? '')) !== '' ? (string) $mtg['chair_name'] : '—') ?><?= trim((string) ($mtg['chair_position'] ?? '')) !== '' ? ' — ' . esc((string) $mtg['chair_position']) : '' ?></dd>
        <dt style="color: var(--text-muted);">Notulis</dt>
        <dd style="margin:0;"><?= esc(trim((string) ($mtg['note_taker_name'] ?? '')) !== '' ? (string) $mtg['note_taker_name'] : '—') ?><?= trim((string) ($mtg['note_taker_position'] ?? '')) !== '' ? ' — ' . esc((string) $mtg['note_taker_position']) : '' ?></dd>
        <dt style="color: var(--text-muted);">Penandatangan Undangan</dt>
        <dd style="margin:0;"><?= esc(trim((string) ($mtg['signature_name'] ?? '')) !== '' ? (string) $mtg['signature_name'] : '—') ?><?= trim((string) ($mtg['signature_position'] ?? '')) !== '' ? ' — ' . esc((string) $mtg['signature_position']) : '' ?></dd>
        <dt style="color: var(--text-muted);">Absensi</dt>
        <dd style="margin:0;">
            Metode: <?= esc((string) ($mtg['attendance_method'] ?? 'geo')) ?> (<?= esc((string) ($mtg['attendance_qr_mode'] ?? 'static')) ?>)
            &bull; Radius: <?= (int) ($mtg['radius_m'] ?? 100) ?> m
            &bull; Sesi: <?= ! empty($session) ? esc((string) ($session['status'] ?? '')) . ' (' . esc((string) ($presentCount ?? 0)) . '/' . count($attendanceRows ?? []) . ' hadir)' : 'belum dibuat' ?>
            &bull; <?= (int) ($presentCount ?? 0) ?>/<?= count($attendanceRows ?? []) ?> hadir
        </dd>
        <?php if (trim((string) ($mtg['agenda_text'] ?? '')) !== ''): ?>
            <dt style="color: var(--text-muted);">Agenda Umum</dt>
            <dd style="margin:0;"><?= nl2br(esc((string) $mtg['agenda_text'])) ?></dd>
        <?php endif; ?>
        <?php if ($st === 'cancelled'): ?>
            <dt style="color: var(--text-muted);">Pembatalan</dt>
            <dd style="margin:0;"><?= esc((string) ($mtg['cancelled_at'] ?? '')) ?> oleh <?= esc((string) ($mtg['cancelled_by_name'] ?? '-')) ?><?= trim((string) ($mtg['cancel_reason'] ?? '')) !== '' ? ' — ' . esc((string) $mtg['cancel_reason']) : '' ?></dd>
        <?php endif; ?>
    </dl>

    <?php if (! empty($canManage) && $st === 'invitation_issued'): ?>
        <div class="flex gap-1 wrap" style="margin-top: 1rem;">
            <form method="post" action="<?= site_url('panel/rapat/' . (int) $mtg['id'] . '/selesai') ?>" onsubmit="return confirm('Tandai rapat ini selesai?');">
                <?= csrf_field() ?>
                <button class="btn btn-success btn-sm" type="submit">Tandai Selesai</button>
            </form>
        </div>
    <?php endif; ?>
</section>

<?php if (! empty($canManage) && $st === 'draft'): ?>
<section class="card" id="undangan" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.35rem; font-size: 1.05rem;">Terbitkan Undangan</h2>
    <p style="margin: 0 0 1rem; font-size: 0.86rem; color: var(--text-muted);">
        Sesudah diterbitkan, nomor undangan dan data inti rapat terkunci dan sesi absensi rapat disiapkan.
        Peserta menerima notifikasi.
    </p>
    <form method="post" action="<?= site_url('panel/rapat/' . (int) $mtg['id'] . '/terbitkan-undangan') ?>" id="inviteIssueForm">
        <?= csrf_field() ?>
        <div class="form-grid" style="margin-bottom: 1rem;">
            <div>
                <label class="form-label" for="invitation_number_mode">Cara Penomoran Undangan *</label>
                <select class="form-control" id="invitation_number_mode" name="invitation_number_mode" required>
                    <option value="manual" <?= ($mtg['invitation_number_mode'] ?? 'manual') === 'manual' ? 'selected' : '' ?>>Manual (diisi petugas)</option>
                    <option value="auto" <?= ($mtg['invitation_number_mode'] ?? '') === 'auto' ? 'selected' : '' ?>>Otomatis (dari pola penomoran)</option>
                </select>
            </div>
            <div id="manualNumberBox">
                <label class="form-label" for="manual_number">Nomor Undangan (manual) *</label>
                <input class="form-control" id="manual_number" name="manual_number" type="text" maxlength="500" placeholder="Isi nomor resmi undangan ini">
                <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 0.25rem;">Nomor harus unik di seluruh modul Rapat.</div>
            </div>
            <div id="autoNumberBox" hidden>
                <label class="form-label" for="number_pattern_id">Pola Penomoran *</label>
                <select class="form-control" id="number_pattern_id" name="number_pattern_id">
                    <option value="">— Pilih pola —</option>
                    <?php foreach (($patterns ?? []) as $p): ?>
                        <option value="<?= (int) $p['id'] ?>" <?= (string) old('number_pattern_id', '') === (string) $p['id'] ? ' selected' : '' ?>>
                            <?= esc((string) $p['name']) ?> &mdash; <?= esc((string) $p['template']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <?php foreach (($patterns ?? []) as $p): ?>
            <?php $pid = (int) $p['id']; ?>
            <div class="issue-segments" data-pattern="<?= $pid ?>" hidden>
                <?php $tokens = $segTokensByPattern[$pid] ?? []; ?>
                <?php if ($tokens === []): ?>
                    <p style="font-size: 0.86rem; color: var(--text-muted); margin: 0 0 0.5rem;">Pola ini tidak memakai segmen khusus.</p>
                <?php else: ?>
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin-bottom: 1rem;">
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
                                            <option value="<?= esc((string) $opt['value_code'], 'attr') ?>"><?= esc((string) $opt['value_code']) ?><?= ! empty($opt['value_name']) ? ' — ' . esc((string) $opt['value_name']) : '' ?></option>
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

        <div class="flex gap-1">
            <button class="btn btn-primary" type="submit" onclick="return confirm('Terbitkan undangan ini? Nomor langsung terkunci dan peserta menerima notifikasi.');">Terbitkan Undangan</button>
            <a class="btn btn-outline" href="<?= site_url('panel/penomoran') ?>">Kelola Pola</a>
        </div>
    </form>
    <script>
    (function () {
        var modeSel = document.getElementById('invitation_number_mode');
        var patternSel = document.getElementById('number_pattern_id');
        var manualBox = document.getElementById('manualNumberBox');
        var autoBox = document.getElementById('autoNumberBox');
        function applyMode() {
            var isAuto = modeSel.value === 'auto';
            manualBox.hidden = isAuto;
            autoBox.hidden = !isAuto;
            document.getElementById('manual_number').required = !isAuto;
            patternSel.required = isAuto;
            applyPattern();
        }
        function applyPattern() {
            if (modeSel.value !== 'auto') {
                document.querySelectorAll('.issue-segments').forEach(function (b) { b.hidden = true; });
                document.querySelectorAll('.issue-seg').forEach(function (el) { el.disabled = true; el.required = false; });
                return;
            }
            var pid = patternSel.value;
            document.querySelectorAll('.issue-segments').forEach(function (box) {
                box.hidden = box.getAttribute('data-pattern') !== pid;
            });
            document.querySelectorAll('.issue-seg').forEach(function (el) {
                el.disabled = el.getAttribute('data-pattern') !== pid;
                el.required = !el.disabled;
            });
        }
        modeSel.addEventListener('change', applyMode);
        patternSel.addEventListener('change', applyPattern);
        applyMode();
    })();
    </script>
</section>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2" style="margin-bottom: 1rem;">
        <h2 style="margin: 0; font-size: 1.05rem;">Peserta &amp; Kehadiran</h2>
        <div class="flex gap-1 wrap">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/rapat/' . (int) $mtg['id'] . '/daftar-hadir/pdf') ?>" target="_blank" rel="noopener">Daftar Hadir PDF</a>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/rapat/' . (int) $mtg['id'] . '/daftar-hadir/word') ?>">Word</a>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/rapat/' . (int) $mtg['id'] . '/daftar-hadir/csv') ?>">CSV</a>
            <?php if (! empty($session) && ! empty($canManage)): ?>
                <a class="btn btn-primary btn-sm" href="<?= site_url('panel/absensi/sesi/' . (int) $session['id']) ?>">Kelola Sesi Absensi</a>
            <?php endif; ?>
        </div>
    </div>

    <?php if (($participants ?? []) === []): ?>
        <p style="margin: 0; color: var(--text-muted);">Belum ada peserta.</p>
    <?php else: ?>
        <div class="table-wrap" style="box-shadow: none; border: none;">
            <table class="data-table">
                <thead>
                    <tr><th>No</th><th>Nama</th><th>NIP</th><th>Jabatan / Unit</th><th>Peran</th><th>Waktu Hadir</th><th>Metode</th><th>Status</th><?php if (! empty($canManage)): ?><th style="text-align:right;">Kehadiran Manual (pihak luar)</th><?php endif; ?></tr>
                </thead>
                <tbody>
                    <?php foreach (($attendanceRows ?? []) as $idx => $r): ?>
                        <?php $p = $r['participant']; ?>
                        <tr>
                            <td><?= (int) ($idx + 1) ?></td>
                            <td><strong><?= esc((string) ($p['participant_name'] ?? '')) ?></strong></td>
                            <td><?= esc((string) ($p['participant_nip'] ?? '') ?: '-') ?></td>
                            <td><?= esc(trim((string) ($p['participant_position_name'] ?? '')) !== '' ? (string) $p['participant_position_name'] : '-') ?><?= trim((string) ($p['participant_work_unit_name'] ?? '')) !== '' ? '<div style="font-size:0.82rem;color:var(--text-muted);">' . esc((string) $p['participant_work_unit_name']) . '</div>' : '' ?></td>
                            <td><?= esc((string) ($p['role_text'] ?? 'Peserta')) ?></td>
                            <td><?= esc((string) ($r['time'] ?? '—')) ?></td>
                            <td><?= esc((string) ($r['method'] ?? '—')) ?></td>
                            <td>
                                <?php if (! empty($r['present'])): ?>
                                    <span class="badge badge-success"><?= esc((string) ($r['status'] ?? 'Hadir')) ?></span>
                                <?php else: ?>
                                    <span class="badge badge-warning"><?= esc((string) ($r['status'] ?? 'Belum')) ?></span>
                                <?php endif; ?>
                                <?php if (trim((string) ($r['note'] ?? '')) !== ''): ?><br><small style="color:var(--text-muted);"><?= esc((string) $r['note']) ?></small><?php endif; ?>
                            </td>
                            <?php if (! empty($canManage)): ?>
                                <td style="text-align:right;">
                                    <?php if (empty($p['employee_id'])): ?>
                                        <form method="post" action="<?= site_url('panel/rapat/' . (int) $mtg['id'] . '/kehadiran') ?>" style="display:flex; gap:.35rem; justify-content:flex-end; flex-wrap:wrap;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="participant_id" value="<?= (int) $p['id'] ?>">
                                            <select class="form-control" name="attendance_status" style="max-width:130px;" required>
                                                <option value="present" <?= ($p['attendance_status'] ?? '') === 'present' ? 'selected' : '' ?>>Hadir</option>
                                                <option value="late" <?= ($p['attendance_status'] ?? '') === 'late' ? 'selected' : '' ?>>Terlambat</option>
                                                <option value="absent" <?= ($p['attendance_status'] ?? '') === 'absent' ? 'selected' : '' ?>>Tidak Hadir</option>
                                            </select>
                                            <input class="form-control" name="attendance_note" type="text" placeholder="Alasan (wajib utk Hadir/Terlambat)" value="<?= esc((string) ($p['attendance_note'] ?? ''), 'attr') ?>" style="max-width:190px;">
                                            <button class="btn btn-outline btn-sm" type="submit">Simpan</button>
                                        </form>
                                    <?php else: ?>
                                        <span style="color:var(--text-muted); font-size:0.82rem;">Otomatis dari sesi absensi</span>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php if (($agendas ?? []) !== []): ?>
<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.75rem; font-size: 1.05rem;">Susunan Agenda</h2>
    <div class="table-wrap" style="box-shadow: none; border: none;">
        <table class="data-table">
            <thead><tr><th>No</th><th>Bahasan</th><th>Penyaji</th><th>Waktu</th></tr></thead>
            <tbody>
                <?php foreach ($agendas as $idx => $a): ?>
                    <tr>
                        <td><?= (int) ($idx + 1) ?></td>
                        <td><strong><?= esc((string) ($a['title'] ?? '')) ?></strong><?= trim((string) ($a['description'] ?? '')) !== '' ? '<div style="font-size:0.85rem;color:var(--text-muted);">' . nl2br(esc((string) $a['description'])) . '</div>' : '' ?></td>
                        <td><?= esc(trim((string) ($a['presenter_name'] ?? '')) !== '' ? (string) $a['presenter_name'] : '—') ?></td>
                        <td><?= ! empty($a['duration_minutes']) ? (int) $a['duration_minutes'] . ' menit' : '—' ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<section class="card" id="notulen" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2" style="margin-bottom: 1rem;">
        <h2 style="margin: 0; font-size: 1.05rem;">Notulen</h2>
        <div class="flex gap-1 wrap">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/rapat/' . (int) $mtg['id'] . '/notulen/pdf') ?>" target="_blank" rel="noopener">Notulen PDF</a>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/rapat/' . (int) $mtg['id'] . '/notulen/word') ?>">Notulen Word</a>
        </div>
    </div>

    <?php if ($minutes === null): ?>
        <p style="color: var(--text-muted); margin: 0;">Notulen belum disusun.</p>
    <?php elseif (($minutes['status'] ?? '') === 'issued'): ?>
        <dl style="display:grid; grid-template-columns: 170px 1fr; gap: .4rem .8rem; margin: 0; font-size: .92rem;">
            <dt style="color: var(--text-muted);">Nomor Notulen</dt>
            <dd style="margin:0;"><code><?= esc((string) ($minutes['number_text'] ?? '')) ?></code> &bull; diterbitkan <?= esc((string) ($minutes['issued_at'] ?? '')) ?><?= trim((string) ($minutes['issued_by_name'] ?? '')) !== '' ? ' oleh ' . esc((string) $minutes['issued_by_name']) : '' ?> &bull; <em>terkunci</em></dd>
            <dt style="color: var(--text-muted);">Penandatangan</dt>
            <dd style="margin:0;"><?= esc(trim((string) ($minutes['signature_name'] ?? '')) !== '' ? (string) $minutes['signature_name'] : '—') ?></dd>
            <?php if (trim((string) ($minutes['summary_text'] ?? '')) !== ''): ?>
                <dt style="color: var(--text-muted);">Ringkasan</dt>
                <dd style="margin:0;"><?= nl2br(esc((string) $minutes['summary_text'])) ?></dd>
            <?php endif; ?>
            <?php if (trim((string) ($minutes['notes_text'] ?? '')) !== ''): ?>
                <dt style="color: var(--text-muted);">Catatan</dt>
                <dd style="margin:0;"><?= nl2br(esc((string) $minutes['notes_text'])) ?></dd>
            <?php endif; ?>
        </dl>
    <?php else: ?>
        <p style="font-size: 0.9rem; color: var(--text-muted); margin-top: 0;">Notulen masih draft — lengkapi dan terbitkan dari form di bawah.</p>
    <?php endif; ?>

    <?php if (! empty($canManage) && $st !== 'cancelled' && (($minutes['status'] ?? '') !== 'issued')): ?>
        <form method="post" action="<?= site_url('panel/rapat/' . (int) $mtg['id'] . '/notulen/simpan') ?>" style="margin-top: 1rem;">
            <?= csrf_field() ?>
            <div class="form-grid">
                <div style="grid-column: 1 / -1;">
                    <label class="form-label" for="summary_text">Ringkasan Pembahasan</label>
                    <textarea class="form-control" id="summary_text" name="summary_text" rows="4" maxlength="20000"><?= esc((string) (old('summary_text') ?? ($minutes['summary_text'] ?? ''))) ?></textarea>
                </div>
                <div style="grid-column: 1 / -1;">
                    <label class="form-label" for="notes_text">Catatan Lain</label>
                    <textarea class="form-control" id="notes_text" name="notes_text" rows="3" maxlength="10000"><?= esc((string) (old('notes_text') ?? ($minutes['notes_text'] ?? ''))) ?></textarea>
                </div>
                <div>
                    <label class="form-label" for="minutes_signature_employee_id">Penandatangan Notulen</label>
                    <select class="form-control" id="minutes_signature_employee_id" name="signature_employee_id">
                        <?= $empOptions($minutesSigSelected) ?>
                    </select>
                    <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 0.25rem;">Kosong = pimpinan rapat.</div>
                </div>
                <div>
                    <label class="form-label" for="minutes_number_mode">Cara Penomoran Notulen</label>
                    <select class="form-control" id="minutes_number_mode" name="number_mode" required>
                        <option value="manual" <?= $minutesMode === 'manual' ? 'selected' : '' ?>>Manual (diisi petugas saat terbit)</option>
                        <option value="auto" <?= $minutesMode === 'auto' ? 'selected' : '' ?>>Otomatis (dari pola penomoran)</option>
                    </select>
                </div>
            </div>

            <div style="margin-top: 1.25rem;">
                <div class="flex-between wrap gap-2">
                    <h3 style="margin:0; font-size: 1rem;">Hasil Pembahasan &amp; Tindak Lanjut</h3>
                    <button class="btn btn-outline btn-sm" type="button" id="addItemBtn">+ Tambah Item</button>
                </div>
                <div id="itemsWrap" style="margin-top: 0.75rem;">
                    <?php foreach ($itemRows as $idx => $row): ?>
                        <div class="item-row" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 0.75rem; margin-bottom: 0.75rem; border: 1px solid #e5e7eb; border-radius: 8px; padding: 0.75rem;">
                            <div>
                                <label class="form-label">Agenda Terkait</label>
                                <select class="form-control item-agenda" name="items[<?= (int) $idx ?>][agenda_id]">
                                    <?= $agendaOptions($row['agenda_id'] ?? '') ?>
                                </select>
                            </div>
                            <div>
                                <label class="form-label">PIC Tindak Lanjut</label>
                                <select class="form-control item-pic" name="items[<?= (int) $idx ?>][pic_employee_id]">
                                    <?= $empOptions($row['pic_employee_id'] ?? '') ?>
                                </select>
                            </div>
                            <div>
                                <label class="form-label">Tenggat</label>
                                <input class="form-control item-due" name="items[<?= (int) $idx ?>][due_date]" type="date" value="<?= esc((string) ($row['due_date'] ?? ''), 'attr') ?>">
                            </div>
                            <div style="grid-column: 1 / -1;">
                                <label class="form-label">Pembahasan</label>
                                <textarea class="form-control item-discussion" name="items[<?= (int) $idx ?>][discussion_text]" rows="2" maxlength="5000"><?= esc((string) ($row['discussion_text'] ?? '')) ?></textarea>
                            </div>
                            <div style="grid-column: 1 / -1;">
                                <label class="form-label">Keputusan</label>
                                <textarea class="form-control item-decision" name="items[<?= (int) $idx ?>][decision_text]" rows="2" maxlength="5000"><?= esc((string) ($row['decision_text'] ?? '')) ?></textarea>
                            </div>
                            <div style="grid-column: 1 / -1;">
                                <label class="form-label">Tindak Lanjut</label>
                                <textarea class="form-control item-followup" name="items[<?= (int) $idx ?>][follow_up_text]" rows="2" maxlength="5000"><?= esc((string) ($row['follow_up_text'] ?? '')) ?></textarea>
                            </div>
                            <div style="align-self: end;">
                                <button class="btn btn-outline btn-sm remove-row-item" type="button" style="color: var(--danger); border-color: #fecaca;">Hapus Baris</button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <template id="itemTemplate">
                    <div class="item-row" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 0.75rem; margin-bottom: 0.75rem; border: 1px solid #e5e7eb; border-radius: 8px; padding: 0.75rem;">
                        <div>
                            <label class="form-label">Agenda Terkait</label>
                            <select class="form-control item-agenda">
                                <?= $agendaOptions('') ?>
                            </select>
                        </div>
                        <div>
                            <label class="form-label">PIC Tindak Lanjut</label>
                            <select class="form-control item-pic">
                                <?= $empOptions('') ?>
                            </select>
                        </div>
                        <div>
                            <label class="form-label">Tenggat</label>
                            <input class="form-control item-due" type="date">
                        </div>
                        <div style="grid-column: 1 / -1;">
                            <label class="form-label">Pembahasan</label>
                            <textarea class="form-control item-discussion" rows="2" maxlength="5000"></textarea>
                        </div>
                        <div style="grid-column: 1 / -1;">
                            <label class="form-label">Keputusan</label>
                            <textarea class="form-control item-decision" rows="2" maxlength="5000"></textarea>
                        </div>
                        <div style="grid-column: 1 / -1;">
                            <label class="form-label">Tindak Lanjut</label>
                            <textarea class="form-control item-followup" rows="2" maxlength="5000"></textarea>
                        </div>
                        <div style="align-self: end;">
                            <button class="btn btn-outline btn-sm remove-row-item" type="button" style="color: var(--danger); border-color: #fecaca;">Hapus Baris</button>
                        </div>
                    </div>
                </template>
            </div>

            <button class="btn btn-primary" type="submit">Simpan Notulen Draft</button>
        </form>
        <script>
        (function () {
            var wrap = document.getElementById('itemsWrap');
            var tpl = document.getElementById('itemTemplate');
            var addBtn = document.getElementById('addItemBtn');
            if (!wrap || !tpl) return;
            var fields = [
                ['item-agenda', 'agenda_id'],
                ['item-pic', 'pic_employee_id'],
                ['item-due', 'due_date'],
                ['item-discussion', 'discussion_text'],
                ['item-decision', 'decision_text'],
                ['item-followup', 'follow_up_text']
            ];
            function renumber() {
                wrap.querySelectorAll('.item-row').forEach(function (row, i) {
                    row.querySelectorAll('[name]').forEach(function (el) {
                        el.name = el.name.replace(/items\[\d+\]/, 'items[' + i + ']');
                    });
                });
            }
            function bindRemove(row) {
                var btn = row.querySelector('.remove-row-item');
                if (btn) {
                    btn.addEventListener('click', function () { row.remove(); renumber(); });
                }
            }
            wrap.querySelectorAll('.item-row').forEach(bindRemove);
            if (addBtn) {
                addBtn.addEventListener('click', function () {
                    var clone = tpl.content.firstElementChild.cloneNode(true);
                    var idx = wrap.querySelectorAll('.item-row').length;
                    clone.querySelectorAll('input, select, textarea').forEach(function (el) {
                        fields.forEach(function (f) {
                            if (el.classList.contains(f[0])) {
                                el.name = 'items[' + idx + '][' + f[1] + ']';
                            }
                        });
                    });
                    wrap.appendChild(clone);
                    bindRemove(clone);
                    renumber();
                });
            }
        })();
        </script>
    <?php endif; ?>

    <?php if (! empty($canManage) && $minutes !== null && (($minutes['status'] ?? '') !== 'issued')): ?>
        <div id="terbit-notulen" style="margin-top: 1.5rem; border-top: 1px solid #e5e7eb; padding-top: 1rem;">
            <h3 style="margin: 0 0 0.5rem; font-size: 1rem;">Terbitkan Notulen</h3>
            <p style="margin: 0 0 1rem; font-size: 0.86rem; color: var(--text-muted);">
                Cara nomor notulen ini: <strong><?= ($minutes['number_mode'] ?? 'manual') === 'auto' ? 'Otomatis dari pola penomoran' : 'Manual oleh petugas' ?></strong>.
                Sesudah diterbitkan, nomor dan isi notulen terkunci; status tindak lanjut tetap dapat diperbarui.
            </p>
            <form method="post" action="<?= site_url('panel/rapat/' . (int) $mtg['id'] . '/notulen/terbitkan') ?>" id="minutesIssueForm">
                <?= csrf_field() ?>
                <?php if (($minutes['number_mode'] ?? 'manual') === 'manual'): ?>
                    <div class="form-group" style="max-width: 520px; margin-bottom: 1rem;">
                        <label class="form-label" for="minutes_manual_number">Nomor Notulen (manual) *</label>
                        <input class="form-control" id="minutes_manual_number" name="manual_number" type="text" maxlength="500" required placeholder="Isi nomor resmi notulen ini">
                    </div>
                <?php else: ?>
                    <?php if (($patterns ?? []) === []): ?>
                        <p style="color: var(--text-muted);">Belum ada pola penomoran aktif. Buat dulu di <a href="<?= site_url('panel/penomoran/tambah') ?>">Penomoran Dokumen</a>.</p>
                    <?php else: ?>
                        <div class="form-group" style="max-width: 520px; margin-bottom: 1rem;">
                            <label class="form-label" for="minutes_number_pattern_id">Pola Penomoran *</label>
                            <select class="form-control" id="minutes_number_pattern_id" name="number_pattern_id" required>
                                <option value="">— Pilih pola —</option>
                                <?php foreach ($patterns as $p): ?>
                                    <option value="<?= (int) $p['id'] ?>"><?= esc((string) $p['name']) ?> &mdash; <?= esc((string) $p['template']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php foreach ($patterns as $p): ?>
                            <?php $pid = (int) $p['id']; ?>
                            <div class="minutes-issue-segments" data-pattern="<?= $pid ?>" hidden>
                                <?php $tokens = $segTokensByPattern[$pid] ?? []; ?>
                                <?php if ($tokens === []): ?>
                                    <p style="font-size: 0.86rem; color: var(--text-muted); margin: 0 0 0.5rem;">Pola ini tidak memakai segmen khusus.</p>
                                <?php else: ?>
                                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin-bottom: 1rem;">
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
                                                <label class="form-label" for="mseg_<?= $pid ?>_<?= esc($token, 'attr') ?>">Segmen {<?= esc($token) ?>} *</label>
                                                <?php if ($options !== []): ?>
                                                    <select class="form-control minutes-issue-seg" id="mseg_<?= $pid ?>_<?= esc($token, 'attr') ?>" name="seg_<?= esc($token, 'attr') ?>" data-pattern="<?= $pid ?>" disabled>
                                                        <option value="">— Pilih nilai —</option>
                                                        <?php foreach ($options as $opt): ?>
                                                            <option value="<?= esc((string) $opt['value_code'], 'attr') ?>"><?= esc((string) $opt['value_code']) ?><?= ! empty($opt['value_name']) ? ' — ' . esc((string) $opt['value_name']) : '' ?></option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                <?php else: ?>
                                                    <input class="form-control minutes-issue-seg" id="mseg_<?= $pid ?>_<?= esc($token, 'attr') ?>" name="seg_<?= esc($token, 'attr') ?>" type="text" maxlength="150" placeholder="Ketik kode segmen" data-pattern="<?= $pid ?>" disabled>
                                                <?php endif; ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                        <script>
                        (function () {
                            var sel = document.getElementById('minutes_number_pattern_id');
                            function apply() {
                                var pid = sel.value;
                                document.querySelectorAll('.minutes-issue-segments').forEach(function (box) {
                                    box.hidden = box.getAttribute('data-pattern') !== pid;
                                });
                                document.querySelectorAll('.minutes-issue-seg').forEach(function (el) {
                                    el.disabled = el.getAttribute('data-pattern') !== pid;
                                    el.required = !el.disabled;
                                });
                            }
                            sel.addEventListener('change', apply);
                            apply();
                        })();
                        </script>
                    <?php endif; ?>
                <?php endif; ?>
                <div class="flex gap-1">
                    <button class="btn btn-primary" type="submit" onclick="return confirm('Terbitkan notulen ini? Nomor dan isi langsung terkunci.');">Terbitkan Notulen</button>
                    <a class="btn btn-outline" href="<?= site_url('panel/penomoran') ?>">Kelola Pola</a>
                </div>
            </form>
        </div>
    <?php endif; ?>
</section>

<section class="card" id="tindaklanjut" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2" style="margin-bottom: 1rem;">
        <h2 style="margin: 0; font-size: 1.05rem;">Tindak Lanjut</h2>
        <a class="btn btn-outline btn-sm" href="<?= site_url('panel/rapat/tindak-lanjut.csv') ?>">Unduh Semua (CSV)</a>
    </div>
    <?php if (($items ?? []) === []): ?>
        <p style="margin: 0; color: var(--text-muted);">Belum ada item tindak lanjut.</p>
    <?php else: ?>
        <div class="table-wrap" style="box-shadow: none; border: none;">
            <table class="data-table">
                <thead><tr><th>No</th><th>Agenda / Keputusan</th><th>Tindak Lanjut</th><th>PIC</th><th>Tenggat</th><th>Status</th><th style="text-align:right;">Perbarui</th></tr></thead>
                <tbody>
                    <?php foreach ($items as $idx => $it): ?>
                        <?php $due = $it['due_state'] ?? ['state' => 'none', 'label' => 'Tanpa tenggat', 'days_left' => null]; ?>
                        <tr>
                            <td><?= (int) ($idx + 1) ?></td>
                            <td>
                                <strong><?= esc(trim((string) ($it['agenda_title'] ?? '')) !== '' ? (string) $it['agenda_title'] : '—') ?></strong>
                                <?php if (trim((string) ($it['decision_text'] ?? '')) !== ''): ?><div style="font-size:0.85rem;"><?= nl2br(esc((string) $it['decision_text'])) ?></div><?php endif; ?>
                            </td>
                            <td><?= nl2br(esc((string) ($it['follow_up_text'] ?? ''))) ?></td>
                            <td><?= esc(trim((string) ($it['pic_name'] ?? '')) !== '' ? (string) $it['pic_name'] : '—') ?></td>
                            <td>
                                <?= esc(trim((string) ($it['due_date'] ?? '')) !== '' ? (string) $it['due_date'] : '—') ?>
                                <?php if (($it['follow_up_status'] ?? 'open') !== 'done'): ?>
                                    <div style="font-size:0.82rem; color:<?= ($due['state'] ?? '') === 'overdue' ? 'var(--danger)' : 'var(--text-muted)' ?>;"><?= esc((string) ($due['label'] ?? '')) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (($it['follow_up_status'] ?? 'open') === 'done'): ?>
                                    <span class="badge badge-success">Selesai</span>
                                <?php else: ?>
                                    <span class="badge badge-warning">Belum</span>
                                <?php endif; ?>
                                <?php if (trim((string) ($it['follow_up_note'] ?? '')) !== ''): ?><div style="font-size:0.82rem;color:var(--text-muted);"><?= esc((string) $it['follow_up_note']) ?></div><?php endif; ?>
                            </td>
                            <td style="text-align:right;">
                                <?php
                                $empIdNow = session()->get('employee_id') ? (int) session()->get('employee_id') : null;
                                $isPic = $empIdNow !== null && ! empty($it['pic_employee_id']) && (int) $it['pic_employee_id'] === $empIdNow;
                                ?>
                                <?php if (! empty($canManage) || $isPic): ?>
                                    <form method="post" action="<?= site_url('panel/rapat/' . (int) $mtg['id'] . '/tindak-lanjut/update') ?>" style="display:flex; gap:.35rem; justify-content:flex-end; flex-wrap:wrap;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="item_id" value="<?= (int) $it['id'] ?>">
                                        <select class="form-control" name="follow_up_status" style="max-width:120px;" required>
                                            <option value="open" <?= ($it['follow_up_status'] ?? 'open') === 'open' ? 'selected' : '' ?>>Belum</option>
                                            <option value="done" <?= ($it['follow_up_status'] ?? '') === 'done' ? 'selected' : '' ?>>Selesai</option>
                                        </select>
                                        <input class="form-control" name="follow_up_note" type="text" placeholder="Catatan (wajib bila Selesai)" value="<?= esc((string) ($it['follow_up_note'] ?? ''), 'attr') ?>" style="max-width:180px;">
                                        <button class="btn btn-outline btn-sm" type="submit">Simpan</button>
                                    </form>
                                <?php else: ?>
                                    <span style="color:var(--text-muted); font-size:0.82rem;">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="card" id="lampiran" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.75rem; font-size: 1.05rem;">Lampiran Materi Rapat</h2>
    <?php if (($attachments ?? []) !== []): ?>
        <div class="table-wrap" style="box-shadow: none; border: none; margin-bottom: 1rem;">
            <table class="data-table">
                <thead><tr><th>Label</th><th>Berkas</th><th>Diunggah Oleh</th><th style="text-align:right;">Aksi</th></tr></thead>
                <tbody>
                    <?php foreach ($attachments as $att): ?>
                        <tr>
                            <td><?= esc((string) ($att['label'] ?? '')) ?></td>
                            <td><?= esc((string) ($att['file_name_asli'] ?? '')) ?> <span style="color:var(--text-muted); font-size:0.82rem;">(<?= number_format((int) ($att['file_size_bytes'] ?? 0)) ?> byte)</span></td>
                            <td style="font-size:0.85rem;"><?= esc((string) ($att['uploaded_by_name'] ?? '-')) ?> — <?= esc((string) ($att['created_at'] ?? '')) ?></td>
                            <td style="text-align:right; white-space:nowrap;">
                                <a class="btn btn-outline btn-sm" href="<?= site_url('panel/rapat/' . (int) $mtg['id'] . '/lampiran/' . (int) $att['id']) ?>">Unduh</a>
                                <?php if (! empty($canManage)): ?>
                                    <form action="<?= site_url('panel/rapat/' . (int) $mtg['id'] . '/lampiran/' . (int) $att['id'] . '/hapus') ?>" method="post" style="display:inline;" onsubmit="return confirm('Hapus lampiran ini?');">
                                        <?= csrf_field() ?>
                                        <button class="btn btn-outline btn-sm" type="submit" style="color: var(--danger); border-color: #fecaca;">Hapus</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <p style="color: var(--text-muted); margin-top: 0;">Belum ada lampiran materi.</p>
    <?php endif; ?>

    <?php if (! empty($canManage) && $st !== 'cancelled'): ?>
        <form method="post" action="<?= site_url('panel/rapat/' . (int) $mtg['id'] . '/lampiran/simpan') ?>" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <div class="form-grid">
                <div>
                    <label class="form-label" for="attachment_label">Label Lampiran</label>
                    <input class="form-control" id="attachment_label" name="label" type="text" maxlength="255" placeholder="Misal: Materi paparan">
                </div>
                <div>
                    <label class="form-label" for="attachment_file">Berkas (PDF/Word/Excel/gambar/teks, maks. 10 MB) *</label>
                    <input class="form-control" id="attachment_file" name="attachment" type="file" required>
                </div>
            </div>
            <button class="btn btn-primary btn-sm" type="submit" style="margin-top: 0.75rem;">Unggah Lampiran</button>
        </form>
    <?php endif; ?>
</section>

<?php if (! empty($canManage) && $st !== 'cancelled'): ?>
<section class="card" style="margin-bottom: 1.25rem; border-color: #fecaca;">
    <h2 style="margin: 0 0 0.5rem; font-size: 1rem; color: var(--danger);">Batalkan Rapat</h2>
    <p style="margin: 0 0 0.75rem; font-size: 0.86rem; color: var(--text-muted);">
        Pembatalan tidak menghapus nomor undangan yang sudah terbit. Jadwal absensi khusus rapat dinonaktifkan dan peserta menerima notifikasi.
    </p>
    <form method="post" action="<?= site_url('panel/rapat/' . (int) $mtg['id'] . '/batalkan') ?>" onsubmit="return confirm('Batalkan rapat ini?');">
        <?= csrf_field() ?>
        <div class="form-group" style="max-width: 560px; margin-bottom: 0.75rem;">
            <label class="form-label" for="cancel_reason">Alasan Pembatalan</label>
            <input class="form-control" id="cancel_reason" name="cancel_reason" type="text" maxlength="500" placeholder="Opsional">
        </div>
        <button class="btn btn-outline btn-sm" type="submit" style="color: var(--danger); border-color: #fecaca;">Batalkan Rapat</button>
    </form>
</section>
<?php endif; ?>

<?= $this->endSection() ?>

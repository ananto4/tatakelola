<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php
$isEdit = ($mode ?? 'create') === 'edit';
$s      = $schedule ?? [];
$errors = session()->getFlashdata('errors') ?? [];
$action = $isEdit
    ? site_url('panel/pengingat/' . (int) ($s['id'] ?? 0) . '/update')
    : site_url('panel/pengingat/simpan');

$val = static function (string $key, mixed $default = '') use ($s): string {
    $oldVal = old($key);
    if ($oldVal !== null) {
        return esc((string) $oldVal, 'attr');
    }

    return esc((string) ($s[$key] ?? $default), 'attr');
};

$selectedAudience = [];
if (!$isEdit && old('audience_ids') !== null) {
    $selectedAudience = (array) old('audience_ids');
} elseif ($isEdit) {
    $decoded = json_decode((string) ($s['audience_ids'] ?? '[]'), true);
    $selectedAudience = is_array($decoded) ? array_map('intval', $decoded) : [];
}

$checkedWeekdays = [];
if (old('week_days') !== null) {
    $checkedWeekdays = array_map('intval', (array) old('week_days'));
} elseif ($isEdit) {
    $decoded = json_decode((string) ($s['week_days'] ?? '[]'), true);
    $checkedWeekdays = is_array($decoded) ? array_map('intval', $decoded) : [];
}

$checkedMonthDays = [];
if (old('month_days') !== null) {
    $checkedMonthDays = array_map('intval', (array) old('month_days'));
} elseif ($isEdit) {
    $decoded = json_decode((string) ($s['month_days'] ?? '[]'), true);
    $checkedMonthDays = is_array($decoded) ? array_map('intval', $decoded) : [];
}

$weekNames = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];
?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<?php if ($errors !== []): ?>
    <div class="alert alert-danger" role="alert">
        <ul style="margin: 0; padding-left: 1.2rem;">
            <?php foreach ($errors as $err): ?>
                <li><?= esc((string) $err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form method="post" action="<?= esc($action, 'attr') ?>" id="reminderForm">
    <?= csrf_field() ?>

    <section class="card" style="margin-bottom: 1.25rem;">
        <div class="flex-between wrap gap-2" style="margin-bottom: 1.25rem;">
            <h2 style="margin: 0; font-size: 1.1rem;"><?= $isEdit ? 'Ubah Jadwal Pengingat' : 'Tambah Jadwal Pengingat' ?></h2>
            <a class="btn btn-outline btn-sm" href="<?= $isEdit ? site_url('panel/pengingat/' . (int) $s['id']) : site_url('panel/pengingat') ?>">&larr; Kembali</a>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem;">
            <div class="form-group" style="grid-column: 1 / -1;">
                <label class="form-label" for="name">Nama Jadwal *</label>
                <input class="form-control" id="name" name="name" type="text" value="<?= $val('name') ?>" required placeholder="Misal: Pengingat Rapat Senin Pagi">
            </div>

            <div class="form-group">
                <label class="form-label" for="audience_type">Sasaran *</label>
                <select class="form-control" id="audience_type" name="audience_type" required>
                    <option value="all_pegawai" <?= $val('audience_type', 'all_pegawai') === 'all_pegawai' ? 'selected' : '' ?>>Semua Pegawai (seluruh pengguna aktif)</option>
                    <option value="selected_pegawai" <?= $val('audience_type') === 'selected_pegawai' ? 'selected' : '' ?>>Pegawai Terpilih</option>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label" for="repeat_type">Pola Pengulangan *</label>
                <select class="form-control" id="repeat_type" name="repeat_type" required>
                    <option value="none" <?= $val('repeat_type', 'none') === 'none' ? 'selected' : '' ?>>Sekali (tanggal mulai)</option>
                    <option value="daily" <?= $val('repeat_type') === 'daily' ? 'selected' : '' ?>>Harian</option>
                    <option value="weekly" <?= $val('repeat_type') === 'weekly' ? 'selected' : '' ?>>Mingguan</option>
                    <option value="monthly" <?= $val('repeat_type') === 'monthly' ? 'selected' : '' ?>>Bulanan</option>
                    <option value="custom_dates" <?= $val('repeat_type') === 'custom_dates' ? 'selected' : '' ?>>Tanggal Tertentu</option>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label" for="start_date">Tanggal Mulai</label>
                <input class="form-control" id="start_date" name="start_date" type="date" value="<?= $val('start_date') ?>">
            </div>

            <div class="form-group">
                <label class="form-label" for="end_date">Tanggal Selesai</label>
                <input class="form-control" id="end_date" name="end_date" type="date" value="<?= $val('end_date') ?>">
            </div>
        </div>

        <div class="form-group" id="audienceSelectedWrap" style="display: none;">
            <label class="form-label">Pegawai Sasaran *</label>
            <div style="max-height: 220px; overflow-y: auto; border: 1px solid var(--border, #e5e7eb); border-radius: 8px; padding: 0.5rem;">
                <?php foreach ($employees as $emp): ?>
                    <label style="display: flex; align-items: center; gap: 0.45rem; padding: 0.2rem 0; font-size: 0.88rem;">
                        <input type="checkbox" name="audience_ids[]" value="<?= (int) $emp['id'] ?>"
                            <?= in_array((int) $emp['id'], $selectedAudience, true) ? 'checked' : '' ?>>
                        <span><?= esc((string) $emp['full_name']) ?> <span style="color: var(--text-muted);">(<?= esc((string) $emp['system_role']) ?>)</span></span>
                    </label>
                <?php endforeach; ?>
                <?php if ($employees === []): ?>
                    <div style="color: var(--text-muted); font-size: 0.85rem;">Belum ada pegawai aktif dengan akun aktif.</div>
                <?php endif; ?>
            </div>
        </div>

        <div class="form-group" id="weekDaysWrap" style="display: none;">
            <label class="form-label">Hari Pengulangan Mingguan *</label>
            <div class="flex wrap gap-3">
                <?php foreach ($weekNames as $num => $label): ?>
                    <label style="display: inline-flex; align-items: center; gap: 0.4rem; font-weight: 600;">
                        <input type="checkbox" name="week_days[]" value="<?= $num ?>" <?= in_array($num, $checkedWeekdays, true) ? 'checked' : '' ?>>
                        <span><?= $label ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="form-group" id="monthDaysWrap" style="display: none;">
            <label class="form-label" for="month_days">Tanggal Pengulangan Bulanan * (1-31, pisahkan koma)</label>
            <input class="form-control" id="month_days" name="month_days" type="text" value="<?= esc((string) (old('month_days') ?? ($isEdit ? implode(', ', json_decode((string) ($s['month_days'] ?? '[]'), true) ?: []) : '')), 'attr') ?>" placeholder="Misal: 1, 15, akhir bulan → 28, 29, 30, 31">
        </div>

        <div class="form-group" id="specificDatesWrap" style="display: none;">
            <label class="form-label" for="specific_dates">Tanggal Tertentu * (YYYY-MM-DD, pisahkan koma)</label>
            <input class="form-control" id="specific_dates" name="specific_dates" type="text" value="<?= esc((string) (old('specific_dates') ?? ($isEdit ? implode(', ', json_decode((string) ($s['specific_dates'] ?? '[]'), true) ?: []) : '')), 'attr') ?>" placeholder="Misal: 2026-12-25, 2027-01-01">
        </div>

        <div class="flex wrap gap-3" style="margin-top: 0.5rem;">
            <label style="display: inline-flex; align-items: center; gap: 0.45rem; font-weight: 600; cursor: pointer;">
                <input type="checkbox" name="is_active" value="1" <?= ($isEdit && array_key_exists('is_active', $s) ? !empty($s['is_active']) : (old('is_active') !== null ? (bool) old('is_active') : true)) ? 'checked' : '' ?>>
                <span>Aktif</span>
            </label>
        </div>

        <?php
        // Nilai checkbox opsi lewati: saat validasi gagal pakai old(), selain itu
        // pakai data jadwal (edit) atau default tidak dicentang (buat baru).
        $skipChecked = static function (string $key) use ($s, $isEdit): bool {
            if (old('name') !== null) {
                return old($key) !== null && old($key) !== '' && old($key) !== '0';
            }
            return $isEdit ? !empty($s[$key]) : false;
        };
        ?>
        <div style="margin-top: 1.25rem; padding-top: 1rem; border-top: 1px solid var(--border, #e5e7eb);">
            <label class="form-label" style="margin-bottom: 0.35rem;">Lewati Pengiriman (opsional)</label>
            <p style="margin: 0 0 0.6rem; font-size: 0.82rem; color: var(--text-muted);">
                Tanpa centang: pengingat selalu dikirim sesuai jadwal. Centang bila pengingat tidak perlu dikirim pada kondisi tersebut.
            </p>
            <div class="flex wrap gap-3" style="flex-direction: column; gap: 0.45rem;">
                <label style="display: inline-flex; align-items: center; gap: 0.45rem; cursor: pointer;">
                    <input type="checkbox" name="skip_holidays" value="1" <?= $skipChecked('skip_holidays') ? 'checked' : '' ?>>
                    <span><strong>Hari libur</strong> — tidak dikirim bila tanggal jatuh pada hari libur / cuti bersama (data Hari Libur)</span>
                </label>
                <label style="display: inline-flex; align-items: center; gap: 0.45rem; cursor: pointer;">
                    <input type="checkbox" name="skip_leave" value="1" <?= $skipChecked('skip_leave') ? 'checked' : '' ?>>
                    <span><strong>Cuti</strong> — pegawai yang sedang cuti disetujui tidak menerima pengingat hari itu</span>
                </label>
                <label style="display: inline-flex; align-items: center; gap: 0.45rem; cursor: pointer;">
                    <input type="checkbox" name="skip_travel" value="1" <?= $skipChecked('skip_travel') ? 'checked' : '' ?>>
                    <span><strong>Dinas luar</strong> — pegawai yang sedang mengikuti Surat Tugas (masa tugas mencakup hari itu) tidak menerima pengingat</span>
                </label>
            </div>
        </div>
    </section>

    <?php if (!$isEdit): ?>
        <section class="card" style="margin-bottom: 1.25rem;">
            <div class="flex-between wrap gap-2" style="margin-bottom: 1rem;">
                <div>
                    <h3 style="margin: 0; font-size: 1rem;">Pesan Pengingat (opsional saat ini, bisa ditambah nanti)</h3>
                    <p style="margin: 0.2rem 0 0; font-size: 0.82rem; color: var(--text-muted);">
                        Setiap pesan punya judul, isi, target tautan/modul, dan waktu kirim sendiri (HH:MM).
                    </p>
                </div>
                <button class="btn btn-outline btn-sm" type="button" id="addMessageBtn">+ Tambah Baris Pesan</button>
            </div>
            <div id="messagesWrap"></div>
            <template id="messageRowTemplate">
                <div class="message-row" style="border: 1px solid var(--border, #e5e7eb); border-radius: 8px; padding: 0.75rem; margin-bottom: 0.75rem;">
                    <div class="flex-between wrap gap-2" style="margin-bottom: 0.5rem;">
                        <strong class="message-row-title">Pesan</strong>
                        <button class="btn btn-outline btn-sm remove-message" type="button" style="color: var(--danger); border-color: #fecaca;">Hapus Baris</button>
                    </div>
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 0.75rem;">
                        <div class="form-group">
                            <label class="form-label">Judul *</label>
                            <input class="form-control" name="messages[__IDX__][title]" type="text" maxlength="150" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Isi Pesan</label>
                            <textarea class="form-control" name="messages[__IDX__][body]" rows="2" maxlength="500"></textarea>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Jenis Target *</label>
                            <select class="form-control" name="messages[__IDX__][target_type]">
                                <option value="link">Tautan</option>
                                <option value="module">Modul Panel</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Target (URL /panel/... atau kode modul) *</label>
                            <input class="form-control" name="messages[__IDX__][target_value]" type="text" maxlength="500" placeholder="/panel/rapat atau kode modul">
                        </div>
                        <div class="form-group" style="grid-column: 1 / -1;">
                            <label class="form-label">Waktu Kirim * (HH:MM, pisahkan koma)</label>
                            <input class="form-control" name="messages[__IDX__][times]" type="text" placeholder="08:00, 13:30">
                        </div>
                    </div>
                </div>
            </template>
        </section>
    <?php endif; ?>

    <div class="flex gap-2">
        <button class="btn btn-primary" type="submit"><?= $isEdit ? 'Simpan Perubahan' : 'Simpan Jadwal' ?></button>
        <a class="btn btn-outline" href="<?= $isEdit ? site_url('panel/pengingat/' . (int) $s['id']) : site_url('panel/pengingat') ?>">Batal</a>
    </div>
</form>

<script>
(function () {
    var wrap = document.getElementById('messagesWrap');
    var template = document.getElementById('messageRowTemplate');
    var idx = 0;

    if (wrap && template) {

    function refreshTitles() {
        var rows = wrap.querySelectorAll('.message-row');
        rows.forEach(function (row, i) { row.querySelector('.message-row-title').textContent = 'Pesan ' + (i + 1); });
    }

    function addRow() {
        var html = template.innerHTML.split('__IDX__').join(idx);
        idx++;
        wrap.insertAdjacentHTML('beforeend', html);
        refreshTitles();
    }

    document.getElementById('addMessageBtn').addEventListener('click', addRow);
    wrap.addEventListener('click', function (e) {
        if (e.target.classList.contains('remove-message')) {
            e.target.closest('.message-row').remove();
            refreshTitles();
        }
    });
    }

    // Tampilkan bagian sesuai pola pengulangan & sasaran.
    var repeatSel = document.getElementById('repeat_type');
    var audienceSel = document.getElementById('audience_type');
    function syncVisibility() {
        var repeat = repeatSel.value;
        document.getElementById('weekDaysWrap').style.display = repeat === 'weekly' ? '' : 'none';
        document.getElementById('monthDaysWrap').style.display = repeat === 'monthly' ? '' : 'none';
        document.getElementById('specificDatesWrap').style.display = repeat === 'custom_dates' ? '' : 'none';
        document.getElementById('audienceSelectedWrap').style.display = audienceSel.value === 'selected_pegawai' ? '' : 'none';
    }
    repeatSel.addEventListener('change', syncVisibility);
    audienceSel.addEventListener('change', syncVisibility);
    syncVisibility();
})();
</script>

<?= $this->endSection() ?>
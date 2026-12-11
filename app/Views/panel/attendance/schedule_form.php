<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php
$isEdit   = ($mode ?? 'create') === 'edit';
$sch      = $schedule ?? [];
$errors   = session()->getFlashdata('errors') ?? [];
$action   = $isEdit ? site_url('panel/absensi/jadwal/' . (int) $sch['id'] . '/update') : site_url('panel/absensi/jadwal/simpan');

$val = static function (string $key, string $default = '') use ($sch): string {
    $oldVal = old($key);
    if ($oldVal !== null) {
        return esc((string) $oldVal, 'attr');
    }
    return esc((string) ($sch[$key] ?? $default), 'attr');
};
$checked = static function (string $key, string $value, string $default = '') use ($sch): string {
    $current = (string) (old($key) ?? ($sch[$key] ?? $default));
    return $current === $value ? 'checked' : '';
};
$selectedDays = [];
$rawDays = (string) (old('days_of_week') ?? ($sch['days_of_week'] ?? ''));
if ($rawDays !== '') {
    $selectedDays = array_map('intval', explode(',', $rawDays));
}
$scopeIds = [];
if (! empty($sch['scope_ids'])) {
    $decoded = json_decode((string) $sch['scope_ids'], true);
    if (is_array($decoded)) {
        $scopeIds = array_map('intval', $decoded);
    }
}
$oldScopeIds = old('scope_ids');
if (is_array($oldScopeIds)) {
    $scopeIds = array_map('intval', $oldScopeIds);
}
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

<form method="post" action="<?= esc($action, 'attr') ?>">
    <?= csrf_field() ?>

    <section class="card" style="margin-bottom: 1.25rem;">
        <div class="flex-between wrap gap-2" style="margin-bottom: 1.25rem;">
            <h2 style="margin: 0; font-size: 1.1rem;"><?= $isEdit ? 'Ubah Jadwal Absensi' : 'Buat Jadwal Absensi' ?></h2>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/absensi/jadwal') ?>">&larr; Kembali</a>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label" for="name">Nama Jadwal *</label>
                <input class="form-control" id="name" name="name" type="text" value="<?= $val('name') ?>" placeholder="Contoh: Apel Pagi Senin" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="kind">Jenis Absensi *</label>
                <select class="form-control" id="kind" name="kind" required>
                    <?php foreach ($kindLabels as $k => $label): ?>
                        <option value="<?= esc($k, 'attr') ?>" <?= $checked('kind', $k, 'apel_pagi') ?>><?= esc($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label">Pola Jadwal *</label>
                <label style="display:block; margin:.3rem 0;"><input type="radio" name="schedule_mode" value="weekly" <?= $checked('schedule_mode', 'weekly', 'weekly') ?>> Mingguan (hari ditentukan)</label>
                <label style="display:block;"><input type="radio" name="schedule_mode" value="once" <?= $checked('schedule_mode', 'once', 'weekly') ?>> Sekali (rapat / khusus)</label>
            </div>

            <div class="form-group" id="wrap-event-date">
                <label class="form-label" for="event_date">Tanggal Pelaksanaan (sekali)</label>
                <input class="form-control" id="event_date" name="event_date" type="date" value="<?= $val('event_date') ?>">
            </div>

            <div class="form-group" id="wrap-days" style="grid-column: 1 / -1;">
                <label class="form-label">Hari Berlaku (mingguan)</label>
                <div style="display: flex; flex-wrap: wrap; gap: .5rem 1rem;">
                    <?php foreach ($dayLabels as $num => $label): ?>
                        <label><input type="checkbox" name="days_of_week[]" value="<?= (int) $num ?>" <?= in_array((int) $num, $selectedDays, true) ? 'checked' : '' ?>> <?= esc($label) ?></label>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 1rem; margin-top: 1rem;">
            <div class="form-group">
                <label class="form-label" for="open_time">Jam Buka Sesi *</label>
                <input class="form-control" id="open_time" name="open_time" type="time" value="<?= $val('open_time', '07:00') ?>" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="close_time">Jam Tutup Sesi *</label>
                <input class="form-control" id="close_time" name="close_time" type="time" value="<?= $val('close_time', '08:00') ?>" required>
            </div>
            <div class="form-group" data-workday-only>
                <label class="form-label" for="expected_start">Jam Masuk Diharapkan</label>
                <input class="form-control" id="expected_start" name="expected_start" type="time" value="<?= $val('expected_start', '07:30') ?>">
            </div>
            <div class="form-group" data-workday-only>
                <label class="form-label" for="expected_end">Jam Pulang Diharapkan</label>
                <input class="form-control" id="expected_end" name="expected_end" type="time" value="<?= $val('expected_end', '15:30') ?>">
            </div>
            <div class="form-group" data-workday-only>
                <label class="form-label" for="late_after">Toleransi Terlambat (menit)</label>
                <input class="form-control" id="late_after" name="late_after" type="number" min="0" max="240" value="<?= $val('late_after', '0') ?>">
            </div>
            <div class="form-group" data-workday-only>
                <label class="form-label" for="checkin_from">Check-in Dari</label>
                <input class="form-control" id="checkin_from" name="checkin_from" type="time" value="<?= $val('checkin_from') ?>">
            </div>
            <div class="form-group" data-workday-only>
                <label class="form-label" for="checkin_until">Check-in Sampai</label>
                <input class="form-control" id="checkin_until" name="checkin_until" type="time" value="<?= $val('checkin_until') ?>">
            </div>
            <div class="form-group" data-workday-only>
                <label class="form-label" for="checkout_from">Check-out Dari</label>
                <input class="form-control" id="checkout_from" name="checkout_from" type="time" value="<?= $val('checkout_from') ?>">
            </div>
            <div class="form-group" data-workday-only>
                <label class="form-label" for="checkout_until">Check-out Sampai</label>
                <input class="form-control" id="checkout_until" name="checkout_until" type="time" value="<?= $val('checkout_until') ?>">
            </div>
        </div>
    </section>

    <section class="card" style="margin-bottom: 1.25rem;">
        <h3 style="margin: 0 0 1rem; font-size: 1rem;">Lokasi &amp; Metode</h3>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label" for="location_name">Nama Lokasi</label>
                <input class="form-control" id="location_name" name="location_name" type="text" value="<?= $val('location_name') ?>" placeholder="Contoh: Halaman Kantor / Ruang Rapat">
            </div>
            <div class="form-group">
                <label class="form-label" for="radius_m">Radius Izin (meter)</label>
                <input class="form-control" id="radius_m" name="radius_m" type="number" min="10" max="5000" value="<?= $val('radius_m', '100') ?>" required>
                <small style="color:var(--text-muted);">Default 100 meter. Bisa disesuaikan (custom).</small>
            </div>
            <div class="form-group">
                <label class="form-label" for="method">Metode Absen *</label>
                <select class="form-control" id="method" name="method" required>
                    <option value="qr" <?= $checked('method', 'qr', 'geo') ?>>Scan QR saja</option>
                    <option value="geo" <?= $checked('method', 'geo', 'geo') ?>>Geolokasi saja</option>
                    <option value="both" <?= $checked('method', 'both', 'geo') ?>>QR + Geolokasi (paling aman)</option>
                </select>
            </div>
            <div class="form-group" data-qr-field>
                <label class="form-label" for="qr_mode">Mode QR</label>
                <select class="form-control" id="qr_mode" name="qr_mode">
                    <option value="static" <?= $checked('qr_mode', 'static', 'static') ?>>Statis (tetap selama sesi)</option>
                    <option value="rotating" <?= $checked('qr_mode', 'rotating', 'static') ?>>Berubah tiap 60 detik</option>
                </select>
            </div>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label" for="latitude">Latitude *</label>
                <input class="form-control" id="latitude" name="latitude" type="text" inputmode="decimal" value="<?= $val('latitude') ?>" placeholder="-5.1234567">
            </div>
            <div class="form-group">
                <label class="form-label" for="longitude">Longitude *</label>
                <input class="form-control" id="longitude" name="longitude" type="text" inputmode="decimal" value="<?= $val('longitude') ?>" placeholder="119.1234567">
            </div>
        </div>

        <div class="flex gap-2 wrap" style="align-items: center;">
            <button type="button" class="btn btn-outline btn-sm" id="btn-use-my-location">Gunakan Lokasi Saya Sekarang</button>
            <span id="loc-status" style="font-size: .84rem; color: var(--text-muted);">Berada di lokasi absen, klik tombol ini untuk mengisi koordinat.</span>
        </div>
    </section>

    <section class="card" style="margin-bottom: 1.25rem;">
        <h3 style="margin: 0 0 1rem; font-size: 1rem;">Peserta &amp; Penanggung Jawab</h3>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label" for="scope_type">Peserta</label>
                <select class="form-control" id="scope_type" name="scope_type">
                    <option value="all" <?= $checked('scope_type', 'all', 'all') ?>>Semua pegawai aktif (default)</option>
                    <option value="work_units" <?= $checked('scope_type', 'work_units', 'all') ?>>Per unit kerja</option>
                    <option value="employees" <?= $checked('scope_type', 'employees', 'all') ?>>Pilihan pegawai manual</option>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label" for="pic_employee_id">Penanggung Jawab (PJ)</label>
                <select class="form-control" id="pic_employee_id" name="pic_employee_id">
                    <option value="">-- Belum ditentukan --</option>
                    <?php $selPic = (string) (old('pic_employee_id') ?? ($sch['pic_employee_id'] ?? '')); ?>
                    <?php foreach ($employees as $emp): ?>
                        <option value="<?= (int) $emp['id'] ?>" <?= $selPic === (string) $emp['id'] ? 'selected' : '' ?>>
                            <?= esc((string) $emp['display_name']) ?> (NIP: <?= esc((string) $emp['nip']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <label style="display:flex; gap:.5rem; align-items:center; padding-top:1.8rem;">
                <input type="checkbox" name="is_active" value="1" <?= ((string) (old('is_active') ?? ($sch['is_active'] ?? 1))) === '1' ? 'checked' : '' ?>>
                Jadwal aktif
            </label>
        </div>

        <div class="form-group" id="scope-work-units" hidden>
            <label class="form-label">Unit Kerja Peserta</label>
            <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap:.4rem 1rem; max-height: 220px; overflow:auto; border:1px solid var(--border); border-radius:10px; padding:.75rem;">
                <?php foreach ($workUnits as $wu): ?>
                    <label><input type="checkbox" name="scope_ids[]" value="<?= (int) $wu['id'] ?>" <?= in_array((int) $wu['id'], $scopeIds, true) ? 'checked' : '' ?>> <?= esc((string) $wu['name']) ?></label>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="form-group" id="scope-employees" hidden>
            <label class="form-label">Pegawai Peserta</label>
            <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap:.4rem 1rem; max-height: 260px; overflow:auto; border:1px solid var(--border); border-radius:10px; padding:.75rem;">
                <?php foreach ($employees as $emp): ?>
                    <label><input type="checkbox" name="scope_ids[]" value="<?= (int) $emp['id'] ?>" <?= in_array((int) $emp['id'], $scopeIds, true) ? 'checked' : '' ?>> <?= esc((string) $emp['display_name']) ?></label>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="form-group">
            <label class="form-label" for="description">Keterangan</label>
            <textarea class="form-control" id="description" name="description" rows="3"><?= esc((string) (old('description') ?? ($sch['description'] ?? '')), 'attr') ?></textarea>
        </div>
    </section>

    <div class="flex gap-2">
        <button class="btn btn-primary" type="submit"><?= $isEdit ? 'Simpan Perubahan' : 'Simpan Jadwal' ?></button>
        <a class="btn btn-outline" href="<?= site_url('panel/absensi/jadwal') ?>">Batal</a>
    </div>
</form>

<script>
(function () {
    var kind = document.getElementById('kind');
    var method = document.getElementById('method');
    var scope = document.getElementById('scope_type');
    var wrapWorkday = document.querySelectorAll('[data-workday-only]');
    var wrapQr = document.querySelectorAll('[data-qr-field]');
    var wrapWu = document.getElementById('scope-work-units');
    var wrapEmp = document.getElementById('scope-employees');

    function syncKind() {
        var isW = kind.value === 'masuk_keluar';
        wrapWorkday.forEach(function (el) { el.style.display = isW ? '' : 'none'; });
    }
    function syncMethod() {
        var needQr = method.value === 'qr' || method.value === 'both';
        wrapQr.forEach(function (el) { el.style.display = needQr ? '' : 'none'; });
    }
    function syncScope() {
        wrapWu.hidden = scope.value !== 'work_units';
        wrapEmp.hidden = scope.value !== 'employees';
    }
    function syncMode() {
        var once = document.querySelector('input[name="schedule_mode"][value="once"]').checked;
        document.getElementById('wrap-event-date').style.display = once ? '' : 'none';
        document.getElementById('wrap-days').style.display = once ? 'none' : '';
    }

    kind.addEventListener('change', syncKind);
    method.addEventListener('change', syncMethod);
    scope.addEventListener('change', syncScope);
    document.querySelectorAll('input[name="schedule_mode"]').forEach(function (r) { r.addEventListener('change', syncMode); });

    syncKind(); syncMethod(); syncScope(); syncMode();

    document.getElementById('btn-use-my-location').addEventListener('click', function () {
        var status = document.getElementById('loc-status');
        if (!navigator.geolocation) { status.textContent = 'Browser tidak mendukung geolokasi.'; return; }
        status.textContent = 'Mengambil lokasi...';
        navigator.geolocation.getCurrentPosition(function (pos) {
            document.getElementById('latitude').value = pos.coords.latitude.toFixed(7);
            document.getElementById('longitude').value = pos.coords.longitude.toFixed(7);
            status.textContent = 'Koordinat terisi. Akurasi ±' + Math.round(pos.coords.accuracy || 0) + ' m.';
        }, function () {
            status.textContent = 'Gagal mengambil lokasi. Izinkan akses lokasi pada browser.';
        }, { enableHighAccuracy: true, timeout: 15000 });
    });
})();
</script>

<?= $this->endSection() ?>

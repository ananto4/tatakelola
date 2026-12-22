<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php
$sch    = $setting ?? [];
$errors = session()->getFlashdata('errors') ?? [];

$val = static function (string $key, string $default = '') use ($sch): string {
    $oldVal = old($key);
    if ($oldVal !== null) {
        return esc((string) $oldVal, 'attr');
    }
    return esc((string) ($sch[$key] ?? $default), 'attr');
};
$selPpk = (string) (old('ppk_employee_id') ?? ($sch['ppk_employee_id'] ?? ''));
?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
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

<form method="post" action="<?= site_url('panel/pengaturan/simpan') ?>" enctype="multipart/form-data">
    <?= csrf_field() ?>

    <section class="card" style="margin-bottom: 1.25rem;">
        <h2 style="margin: 0 0 1rem; font-size: 1.1rem;">Identitas Aplikasi &amp; Satuan Kerja</h2>
        <p style="margin: 0 0 1rem; font-size: .86rem; color: var(--text-muted);">
            Hanya administrator yang dapat mengubah halaman ini. Perubahan nama aplikasi dan logo langsung tampil di sidebar, halaman login, dan beranda.
        </p>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label" for="institution_name">Nama Resmi Satuan Kerja *</label>
                <input class="form-control" id="institution_name" name="institution_name" type="text" value="<?= $val('institution_name') ?>" placeholder="Contoh: Pengadilan Agama Sengkang" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="parent_unit_n2_name">Unit Induk Eselon n+2 (dua tingkat di atas satker)</label>
                <input class="form-control" id="parent_unit_n2_name" name="parent_unit_n2_name" type="text" maxlength="255" value="<?= $val('parent_unit_n2_name') ?>" placeholder="Contoh: Mahkamah Agung Republik Indonesia">
                <small style="color: var(--text-muted);">Opsional. Teks bebas untuk kop dokumen — bukan relasi unit internal.</small>
            </div>
            <div class="form-group">
                <label class="form-label" for="parent_unit_n1_name">Unit Induk Eselon n+1 (satu tingkat di atas satker)</label>
                <input class="form-control" id="parent_unit_n1_name" name="parent_unit_n1_name" type="text" maxlength="255" value="<?= $val('parent_unit_n1_name') ?>" placeholder="Contoh: Pengadilan Tinggi Agama Makassar">
                <small style="color: var(--text-muted);">Opsional. Tampilkan pada kop dokumen di atas nama satker bila diisi.</small>
            </div>
            <div class="form-group">
                <label class="form-label" for="app_name">Nama Aplikasi *</label>
                <input class="form-control" id="app_name" name="app_name" type="text" value="<?= $val('app_name', 'Tata Kelola') ?>" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="app_short_name">Singkatan (monogram)</label>
                <input class="form-control" id="app_short_name" name="app_short_name" type="text" maxlength="10" value="<?= $val('app_short_name', 'TK') ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="app_tagline">Subjudul Aplikasi</label>
                <input class="form-control" id="app_tagline" name="app_tagline" type="text" value="<?= $val('app_tagline', 'Sistem Manajemen Kepegawaian') ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="city">Kota (kop Formulir Cuti)</label>
                <input class="form-control" id="city" name="city" type="text" value="<?= $val('city') ?>" placeholder="Contoh: Sengkang">
            </div>
            <?php // Telepon & email satker tidak dipakai dokumen/logika mana pun — disembunyikan (hidden), nilai lama tetap terkirim agar tidak hilang. ?>
            <input type="hidden" id="phone" name="phone" value="<?= $val('phone') ?>">
            <input type="hidden" id="email" name="email" value="<?= $val('email') ?>">
        </div>

        <div class="form-group">
            <label class="form-label" for="address">Alamat Satuan Kerja</label>
            <textarea class="form-control" id="address" name="address" rows="3"><?= esc((string) (old('address') ?? ($sch['address'] ?? '')), 'attr') ?></textarea>
        </div>
    </section>

    <section class="card" style="margin-bottom: 1.25rem;">
        <h3 style="margin: 0 0 1rem; font-size: 1rem;">Logo Satuan Kerja</h3>

        <div class="flex gap-2 wrap" style="align-items: flex-start;">
            <div style="min-width: 110px; min-height: 110px; border: 1px dashed var(--border-strong); border-radius: 12px; display:flex; align-items:center; justify-content:center; background: var(--bg-subtle); padding: .75rem;">
                <?php if (! empty($logoUrl)): ?>
                    <img src="<?= esc($logoUrl) ?>" alt="Logo satuan kerja" style="max-width: 120px; max-height: 120px; object-fit: contain;">
                <?php else: ?>
                    <span style="color: var(--text-muted); font-size: .84rem; text-align:center;">Belum ada logo<br>(monogram teks dipakai)</span>
                <?php endif; ?>
            </div>
            <div style="flex: 1 1 280px;">
                <div class="form-group">
                    <label class="form-label" for="logo">Unggah Logo Baru</label>
                    <input class="form-control" id="logo" name="logo" type="file" accept="image/png,image/jpeg,image/webp,image/svg+xml">
                    <small style="color: var(--text-muted);">PNG, JPG, WebP, atau SVG. Maksimal 2 MB. Logo disimpan privat dan tidak dapat dieksekusi sebagai kode.</small>
                </div>
                <?php if (! empty($sch['logo_path'])): ?>
                    <label style="display:flex; gap:.5rem; align-items:center; font-size:.9rem;">
                        <input type="checkbox" name="logo_remove" value="1"> Hapus logo saat ini
                    </label>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <section class="card" style="margin-bottom: 1.25rem;">
        <h3 style="margin: 0 0 1rem; font-size: 1rem;">Kop Dokumen (PDF)</h3>
        <p style="margin: 0 0 1rem; font-size: .86rem; color: var(--text-muted);">
            <strong>Teks (default)</strong> memakai nama resmi + alamat + logo di atas — dapat diubah/dicari teksnya dan selalu terbaca. <strong>Gambar kop</strong> memakai berkas kop grafis resmi satker (lebar penuh) pada seluruh PDF ber-kop; teks di dalam gambar tidak dapat dicari/diedit. Dokumen Word tetap memakai kop teks.
        </p>

        <div class="form-group">
            <label class="form-label" for="letterhead_mode">Mode Kop PDF</label>
            <select class="form-control" id="letterhead_mode" name="letterhead_mode">
                <option value="text" <?= (($sch['letterhead_mode'] ?? 'text') === 'text') ? 'selected' : '' ?>>Teks + Logo (disarankan)</option>
                <option value="image" <?= (($sch['letterhead_mode'] ?? 'text') === 'image') ? 'selected' : '' ?>>Gambar Kop Penuh (file)</option>
            </select>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label" for="letterhead">Unggah Gambar Kop Baru (opsional)</label>
                <input class="form-control" id="letterhead" name="letterhead" type="file" accept="image/png,image/jpeg,image/webp,image/svg+xml">
                <small style="color: var(--text-muted);">PNG, JPG, WebP, atau SVG. Maksimal 5 MB. Berkas disimpan privat dan tidak dapat dieksekusi sebagai kode. Mengunggah kop baru otomatis mengaktifkan mode Gambar.</small>
            </div>
            <div class="form-group">
                <label class="form-label">Pratinjau Kop Saat Ini</label>
                <?php if (! empty($letterheadUrl)): ?>
                    <img src="<?= esc($letterheadUrl) ?>" alt="Pratinjau kop satuan kerja" style="max-width:100%; max-height:150px; object-fit:contain; border:1px solid var(--border); border-radius:8px; background:#fff; padding:.5rem;">
                    <label style="display:flex; gap:.5rem; align-items:center; font-size:.9rem; margin-top:.5rem;">
                        <input type="checkbox" name="letterhead_remove" value="1"> Hapus gambar kop (kembali ke mode Teks)
                    </label>
                <?php else: ?>
                    <div style="border:1px dashed var(--border-strong); border-radius:8px; padding:.75rem; color: var(--text-muted); font-size:.86rem;">Belum ada gambar kop — mode Teks + Logo yang dipakai pada PDF.</div>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <section class="card" style="margin-bottom: 1.25rem;">
        <h3 style="margin: 0 0 1rem; font-size: 1rem;">API Data Pegawai (SIMTEPA)</h3>
        <p style="margin: 0 0 1rem; font-size: .86rem; color: var(--text-muted);">
            Isi tautan API/share data pegawai SIMTEPA satker Anda, contoh:
            <code>https://simtepa.mahkamahagung.go.id/share/data_pegawai/absen/{token}</code>.
            Bila terisi, tombol <strong>“Import dari API”</strong> pada menu <strong>Data Pegawai</strong> menjadi aktif untuk menarik data pegawai.
            Pegawai dengan <strong>NIP yang sudah ada tidak akan dibuat duplikat</strong> (dilewati, data lama tidak ditimpa).
            Kosongkan field ini untuk menonaktifkan tombol impor.
            Token pada URL bersifat rahasia — jangan bagikan ke pihak lain.
        </p>

        <div class="form-group">
            <label class="form-label" for="employee_api_url">URL API Data Pegawai</label>
            <input class="form-control" id="employee_api_url" name="employee_api_url" type="url" maxlength="500" value="<?= $val('employee_api_url') ?>" placeholder="https://simtepa.mahkamahagung.go.id/share/data_pegawai/absen/{token}">
            <small style="color: var(--text-muted);">Harus diawali http:// atau https://. Disimpan hanya untuk satker ini; tidak ditampilkan di halaman lain.</small>
        </div>
    </section>

    <section class="card" style="margin-bottom: 1.25rem;">
        <h3 style="margin: 0 0 1rem; font-size: 1rem;">Tahun Aktif</h3>
        <p style="margin: 0 0 1rem; font-size: .86rem; color: var(--text-muted);">
            Tahun berjalan satker yang menjadi <strong>nilai bawaan filter tahun</strong> di Dashboard, Hari Libur, Saldo Cuti Tahunan, dan SAKIP.
            Ini bukan pengunci — pada tiap halaman tahun tetap bisa dipilih lain bila perlu melihat data tahun sebelumnya.
            Kosongkan untuk mengikuti tahun kalender berjalan. Bila tahun aktif sudah tidak sama dengan tahun kalender, Dashboard menampilkan pengingat untuk memperbaruinya.
        </p>

        <div class="form-group">
            <label class="form-label" for="active_year">Tahun Aktif</label>
            <input class="form-control" id="active_year" name="active_year" type="number" min="2000" max="2099" step="1" maxlength="4" inputmode="numeric" value="<?= $val('active_year') ?>" placeholder="Contoh: <?= esc(date('Y')) ?> (kosong = tahun kalender)">
            <small style="color: var(--text-muted);">Antara 2000 dan 2099. Kosongkan bila mengikuti tahun kalender.</small>
        </div>
    </section>

    <section class="card" style="margin-bottom: 1.25rem;">
        <h3 style="margin: 0 0 1rem; font-size: 1rem;">Zona Waktu Aplikasi</h3>
        <p style="margin: 0 0 1rem; font-size: .86rem; color: var(--text-muted);">
            Zona waktu yang dipakai aplikasi untuk <strong>pencatatan waktu &amp; tampilan tanggal</strong>
            (audit log, capaian bulanan, pengingat, laporan) — berlaku untuk panel maupun cron/CLI.
            <strong>Perubahan tidak mengonversi data lama</strong>; hanya memengaruhi pencatatan &amp; tampilan baru,
            jadi disarankan disetel sebelum go-live. Efektif saat ini: <strong><?= esc(app_timezone()) ?></strong>.
        </p>
        <div class="form-group">
            <label class="form-label" for="timezone">Zona Waktu</label>
            <?php
            $tzNow   = (string) (old('timezone') ?? ($sch['timezone'] ?? ''));
            $tzKnown = in_array($tzNow, ['', 'Asia/Jakarta', 'Asia/Makassar', 'Asia/Jayapura'], true);
            ?>
            <select class="form-control" id="timezone" name="timezone">
                <option value="" <?= $tzNow === '' ? 'selected' : '' ?>>Default — Asia/Makassar (WITA, UTC+8)</option>
                <option value="Asia/Jakarta" <?= $tzNow === 'Asia/Jakarta' ? 'selected' : '' ?>>Asia/Jakarta (WIB, UTC+7)</option>
                <option value="Asia/Makassar" <?= $tzNow === 'Asia/Makassar' ? 'selected' : '' ?>>Asia/Makassar (WITA, UTC+8)</option>
                <option value="Asia/Jayapura" <?= $tzNow === 'Asia/Jayapura' ? 'selected' : '' ?>>Asia/Jayapura (WIT, UTC+9)</option>
                <?php if (! $tzKnown): ?>
                    <option value="<?= esc($tzNow, 'attr') ?>" selected><?= esc($tzNow) ?> (di luar daftar)</option>
                <?php endif; ?>
            </select>
            <small style="color: var(--text-muted);">Kosong = mengikuti default aplikasi (Asia/Makassar). Identifier IANA lain diterima bila satker butuh.</small>
        </div>
    </section>

    <section class="card" style="margin-bottom: 1.25rem;">
        <h3 style="margin: 0 0 1rem; font-size: 1rem;">Lokasi Kantor (Titik Absensi)</h3>
        <p style="margin: 0 0 1rem; font-size: .86rem; color: var(--text-muted);">
            Titik ini menjadi <strong>default lokasi Jadwal Absensi</strong> (latitude/longitude + radius dihitung dari titik ini).
            Jadwal tetap bisa memakai lokasi lain per jadwal. Kosongkan keduanya bila belum ditentukan.
        </p>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label" for="latitude">Latitude Kantor</label>
                <input class="form-control" id="latitude" name="latitude" type="text" inputmode="decimal" value="<?= $val('latitude') ?>" placeholder="Contoh: -4.1352000">
                <small style="color: var(--text-muted);">Antara -90 dan 90.</small>
            </div>
            <div class="form-group">
                <label class="form-label" for="longitude">Longitude Kantor</label>
                <input class="form-control" id="longitude" name="longitude" type="text" inputmode="decimal" value="<?= $val('longitude') ?>" placeholder="Contoh: 120.3201000">
                <small style="color: var(--text-muted);">Antara -180 dan 180.</small>
            </div>
            <div class="form-group">
                <label class="form-label" for="location_name">Nama Lokasi Kantor</label>
                <input class="form-control" id="location_name" name="location_name" type="text" maxlength="255" value="<?= $val('location_name') ?>" placeholder="Contoh: Kantor Pengadilan Agama Sengkang">
            </div>
        </div>

        <div class="flex gap-2 wrap" style="align-items: center; margin-top: .25rem;">
            <a class="btn btn-outline btn-sm" href="https://www.google.com/maps" target="_blank" rel="noopener">Buka Google Maps ↗</a>
            <button type="button" class="btn btn-outline btn-sm" id="btn-use-office-gps">Gunakan Lokasi Saya Sekarang (GPS)</button>
            <span id="office-loc-status" style="font-size: .84rem; color: var(--text-muted);"></span>
        </div>
        <div class="form-group" style="margin-top: .75rem;">
            <label class="form-label" for="maps_paste">Atau tempel tautan / koordinat dari Google Maps</label>
            <input class="form-control" id="maps_paste" type="text" placeholder="Contoh: https://www.google.com/maps/@-4.1352,120.3201,17z atau -4.1352, 120.3201">
            <small style="color: var(--text-muted);">Di Google Maps: klik kanan pada titik kantor → koordinat tersalin. Tempel di sini — latitude/longitude terisi otomatis.</small>
        </div>
        <div id="office-map-wrap" style="margin-top: .75rem; display: none;">
            <iframe id="office-map-frame" title="Peta lokasi kantor" width="100%" height="300" style="border: 1px solid var(--border); border-radius: 10px;" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe>
            <small style="color: var(--text-muted);">Pratinjau titik kantor (Google Maps embed tanpa API key).</small>
        </div>
    </section>

    <section class="card" style="margin-bottom: 1.25rem;">
        <h3 style="margin: 0 0 1rem; font-size: 1rem;">Pejabat Pembina Kepegawaian (PPK)</h3>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label" for="ppk_employee_id">PPK Aktif</label>
                <select class="form-control" id="ppk_employee_id" name="ppk_employee_id">
                    <option value="">-- Belum ditentukan --</option>
                    <?php foreach ($employees as $emp): ?>
                        <option value="<?= (int) $emp['id'] ?>" <?= $selPpk === (string) $emp['id'] ? 'selected' : '' ?>>
                            <?= esc((string) $emp['display_name']) ?> (<?= esc((string) $emp['nip']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="decree_number">Nomor SK PPK</label>
                <input class="form-control" id="decree_number" name="decree_number" type="text" value="<?= $val('decree_number') ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="effective_from">Berlaku Dari *</label>
                <input class="form-control" id="effective_from" name="effective_from" type="date" value="<?= $val('effective_from', date('Y-m-d')) ?>" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="effective_to">Berlaku Sampai</label>
                <input class="form-control" id="effective_to" name="effective_to" type="date" value="<?= $val('effective_to') ?>">
                <small style="color: var(--text-muted);">Kosongkan bila masih berlaku.</small>
            </div>
        </div>
    </section>

    <div class="flex gap-2">
        <button class="btn btn-primary" type="submit">Simpan Pengaturan</button>
        <a class="btn btn-outline" href="<?= site_url('panel') ?>">Kembali ke Dashboard</a>
    </div>
</form>

<script>
(function () {
    var latEl = document.getElementById('latitude');
    var lngEl = document.getElementById('longitude');
    var pasteEl = document.getElementById('maps_paste');
    var wrap = document.getElementById('office-map-wrap');
    var frame = document.getElementById('office-map-frame');
    var statusEl = document.getElementById('office-loc-status');
    var gpsBtn = document.getElementById('btn-use-office-gps');
    if (!latEl || !lngEl) { return; }

    function renderMap() {
        var lat = parseFloat(latEl.value), lng = parseFloat(lngEl.value);
        if (isFinite(lat) && isFinite(lng) && wrap && frame) {
            wrap.style.display = '';
            frame.src = 'https://www.google.com/maps?q=' + encodeURIComponent(lat + ',' + lng) + '&z=17&output=embed';
        } else if (wrap) {
            wrap.style.display = 'none';
            frame.removeAttribute('src');
        }
    }

    function fromPaste(text) {
        if (!text) { return false; }
        // Koordinat polos: -4.1352, 120.3201
        var m = String(text).match(/(-?\d{1,3}(?:\.\d+)?)\s*,\s*(-?\d{1,3}(?:\.\d+)?)/);
        if (m) {
            latEl.value = m[1];
            lngEl.value = m[2];
            renderMap();
            if (statusEl) { statusEl.textContent = 'Koordinat terisi dari tempelan.'; }
            return true;
        }
        return false;
    }

    if (pasteEl) {
        pasteEl.addEventListener('change', function () { fromPaste(pasteEl.value); });
        pasteEl.addEventListener('input', function () { fromPaste(pasteEl.value); });
    }

    latEl.addEventListener('input', renderMap);
    lngEl.addEventListener('input', renderMap);

    if (gpsBtn) {
        gpsBtn.addEventListener('click', function () {
            if (!navigator.geolocation) {
                if (statusEl) { statusEl.textContent = 'Browser tidak mendukung geolokasi.'; }
                return;
            }
            if (statusEl) { statusEl.textContent = 'Mengambil lokasi GPS...'; }
            navigator.geolocation.getCurrentPosition(function (pos) {
                latEl.value = pos.coords.latitude.toFixed(7);
                lngEl.value = pos.coords.longitude.toFixed(7);
                renderMap();
                if (statusEl) { statusEl.textContent = 'Lokasi GPS terisi. Periksa titiknya di peta sebelum menyimpan.'; }
            }, function () {
                if (statusEl) { statusEl.textContent = 'Gagal mengambil lokasi. Izinkan akses lokasi atau isi manual dari Google Maps.'; }
            }, { enableHighAccuracy: true, timeout: 15000 });
        });
    }

    renderMap();
})();
</script>

<?= $this->endSection() ?>

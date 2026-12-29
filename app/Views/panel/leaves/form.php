<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php $errors = session()->getFlashdata('errors') ?? []; ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert">
        <?= esc((string) session()->getFlashdata('error')) ?>
    </div>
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

<form method="post" action="<?= site_url('panel/cuti/simpan') ?>" enctype="multipart/form-data">
    <?= csrf_field() ?>

    <section class="card" style="margin-bottom: 1.25rem;">
        <div class="flex-between wrap gap-2" style="margin-bottom: 1.25rem;">
            <div>
                <h2 style="margin: 0; font-size: 1.1rem;">Data Pengajuan Cuti</h2>
                <p style="margin: 0.2rem 0 0; font-size: 0.85rem; color: var(--text-muted);">
                    Sisa kuota cuti tahunan tersedia: <strong><?= esc((string) ($balanceSummary['total_rem'] ?? 0)) ?> hari</strong>
                </p>
            </div>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/cuti') ?>">&larr; Kembali</a>
        </div>

        <?php if (! empty($canCreateAll)): ?>
            <div class="form-group" style="margin-bottom: 1rem;">
                <label class="form-label" for="employee_id">Pegawai yang Mengajukan *</label>
                <?php $selEmp = (string) old('employee_id', (string) ($targetEmployeeId ?? '')); ?>
                <select class="form-control" id="employee_id" name="employee_id">
                    <?php foreach (($employees ?? []) as $emp): ?>
                        <option value="<?= (int) $emp['id'] ?>" <?= $selEmp === (string) $emp['id'] ? 'selected' : '' ?>>
                            <?= esc((string) $emp['display_name']) ?><?= ! empty($emp['nip']) ? ' (' . esc((string) $emp['nip']) . ')' : '' ?> — <?= esc((string) ($emp['position_name'] ?? '-')) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p style="margin: 0.35rem 0 0; font-size: 0.82rem; color: var(--text-muted);">
                    Anda memiliki izin membuat cuti untuk pegawai lain. Pilih pegawai untuk memuat ulang halaman dengan sisa kuota cuti tahunan pegawai tersebut.
                </p>
            </div>
            <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
            <style>
                .select2-container--default .select2-selection--single { height: 38px; padding: 4px 8px; border: 1px solid #d1d5db; border-radius: 8px; }
                .select2-container--default .select2-selection--single .select2-selection__rendered { line-height: 28px; padding-left: 0; }
                .select2-container--default .select2-selection--single .select2-selection__arrow { height: 36px; }
            </style>
            <script src="https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js"></script>
            <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
            <script>
            (function () {
                if (!window.jQuery || !window.jQuery.fn.select2) { return; }
                var $ = window.jQuery;
                var $emp = $('#employee_id');
                if (!$emp.length) { return; }
                $emp.select2({
                    width: '100%',
                    placeholder: '-- Cari & pilih pegawai --',
                    allowClear: false,
                    language: {
                        noResults: function () { return 'Pegawai tidak ditemukan'; },
                        searching: function () { return 'Mencari...'; }
                    }
                });
                $emp.on('change', function () {
                    window.location = '<?= site_url('panel/cuti/ajukan') ?>?employee_id=' + encodeURIComponent(this.value);
                });
            })();
            </script>
        <?php endif; ?>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label" for="leave_type_id">Jenis Cuti *</label>
                <select class="form-control" id="leave_type_id" name="leave_type_id" required>
                    <option value="">-- Pilih Jenis Cuti --</option>
                    <?php foreach ($leaveTypes as $lt): ?>
                        <option value="<?= (int) $lt['id'] ?>" <?= (string) old('leave_type_id') === (string) $lt['id'] ? 'selected' : '' ?>>
                            <?= esc((string) $lt['name']) ?> (<?= esc((string) $lt['code']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label" for="start_date">Tanggal Mulai *</label>
                <input class="form-control" id="start_date" name="start_date" type="text" autocomplete="off" placeholder="YYYY-MM-DD" value="<?= esc((string) old('start_date', $startMinDate), 'attr') ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="end_date">Tanggal Selesai *</label>
                <input class="form-control" id="end_date" name="end_date" type="text" autocomplete="off" placeholder="YYYY-MM-DD" value="<?= esc((string) old('end_date', $startMinDate), 'attr') ?>" required>
            </div>
        </div>

        <div id="duration-info" class="form-group" style="font-size: .9rem; margin-top: -.25rem;"></div>

        <div class="form-group">
            <label class="form-label" for="reason">Alasan Cuti *</label>
            <textarea class="form-control" id="reason" name="reason" rows="3" required><?= esc((string) old('reason')) ?></textarea>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label" for="leave_address">Alamat Selama Menjalankan Cuti *</label>
                <input class="form-control" id="leave_address" name="leave_address" type="text" value="<?= esc((string) old('leave_address'), 'attr') ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="phone_number">Nomor Telepon / WA Aktif</label>
                <input class="form-control" id="phone_number" name="phone_number" type="text" value="<?= esc((string) old('phone_number'), 'attr') ?>">
            </div>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem;">
            <div class="form-group">
                            <label class="form-label" for="supervisor_emp_id">Atasan Langsung / Penilai (Opsional — otomatis dari struktur jika kosong)</label>
                            <select class="form-control" id="supervisor_emp_id" name="supervisor_emp_id">
                                <option value=""<?= ((string) old('supervisor_emp_id') === '' && ! empty($autoSupervisor)) ? ' selected' : '' ?>>
                                    <?php if (! empty($autoSupervisor)): ?>
                                        <?= esc((string) $autoSupervisor['display_name']) ?> - <?= esc((string) ($autoSupervisor['position_name'] ?? '-')) ?> (otomatis)
                                    <?php else: ?>
                                        -- Otomatis Sesuai Jabatan Atasan --
                                    <?php endif; ?>
                                </option>
                                <?php foreach ($pejabatList as $pj): ?>
                                    <option value="<?= (int) $pj['id'] ?>" 
                                        <?= (string) old('supervisor_emp_id') === (string) $pj['id'] ? 'selected' : '' ?>
                                    >
                                        <?= esc((string) $pj['display_name']) ?> — <?= esc((string) ($pj['position_name'] ?? '-')) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

            <div class="form-group">
                <label class="form-label" for="approver_emp_id">Pejabat Berwenang / PyB (Opsional)</label>
                <select class="form-control" id="approver_emp_id" name="approver_emp_id">
                    <option value=""<?= ((string) old('approver_emp_id') === '' && ! empty($autoApprover)) ? ' selected' : '' ?>>
                        <?php if (! empty($autoApprover)): ?>
                            <?= esc((string) $autoApprover['display_name']) ?> - <?= esc((string) ($autoApprover['position_name'] ?? '-')) ?> (otomatis)
                        <?php else: ?>
                            -- Pilih Pejabat Berwenang --
                        <?php endif; ?>
                    </option>
                    <?php foreach ($pejabatList as $pj): ?>
                        <option value="<?= (int) $pj['id'] ?>" <?= (string) old('approver_emp_id') === (string) $pj['id'] ? 'selected' : '' ?>>
                            <?= esc((string) $pj['display_name']) ?> — <?= esc((string) ($pj['position_name'] ?? '-')) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="form-group">
            <label class="form-label" for="attachments">Lampiran Pendukung (Opsional, maks 5 MB per berkas)</label>
            <input class="form-control" id="attachments" name="attachments[]" type="file" multiple>
        </div>
    </section>

    <div class="flex gap-2">
        <button class="btn btn-primary" type="submit" name="submit_action" value="submit">Kirim Pengajuan Cuti</button>
        <button class="btn btn-outline" type="submit" name="submit_action" value="draft">Simpan Draft</button>
        <a class="btn btn-outline" href="<?= site_url('panel/cuti') ?>">Batal</a>
    </div>
</form>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.css">
<script src="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.js"></script>
<script>
(function () {
    var types    = <?= json_encode($leaveTypeMeta ?? [], JSON_FORCE_OBJECT) ?>;
    var holidays = new Set(<?= json_encode(array_values($holidayDates ?? [])) ?>);
    var minDate  = <?= json_encode((string) ($startMinDate ?: date('Y-m-d'))) ?>;
    var balance  = <?= (int) ($balanceSummary['total_rem'] ?? 0) ?>;

    var typeEl  = document.getElementById('leave_type_id');
    var startEl = document.getElementById('start_date');
    var endEl   = document.getElementById('end_date');
    var info    = document.getElementById('duration-info');
    var fpStart, fpEnd;

    function pad(n) { return n < 10 ? '0' + n : '' + n; }
    function fmt(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
    function parse(s) { return new Date(s + 'T00:00:00'); }
    function isOff(d) { var w = d.getDay(); return w === 0 || w === 6 || holidays.has(fmt(d)); }
    function meta() { return types[typeEl.value] || { annual: false, workdays: true }; }
    function noQuota() { return meta().annual && balance <= 0; }
    // Cuti tahunan: Sabtu/Minggu/libur nasional ditutup; jika kuota habis semua tanggal ditutup
    function disableFn(d) { return meta().annual && (balance <= 0 || isOff(d)); }

    function nextWorking(str) {
        var d = parse(str);
        while (isOff(d)) { d.setDate(d.getDate() + 1); }
        return fmt(d);
    }

    // Tanggal selesai paling akhir yang masih muat dalam sisa kuota (hanya cuti tahunan)
    function maxEnd(startStr) {
        if (!meta().annual || balance <= 0 || !startStr) { return null; }
        var d = parse(startStr), cnt = 0, last = null;
        while (cnt < balance) {
            if (!isOff(d)) { cnt++; last = fmt(d); }
            d.setDate(d.getDate() + 1);
        }
        return last;
    }

    function applyLimits() {
        var max = maxEnd(startEl.value);
        fpEnd.set('maxDate', max);
        if (max && endEl.value > max) { fpEnd.setDate(max, true); }
    }

    function update() {
        if (noQuota()) {
            info.innerHTML = '<span style="color:#b91c1c;">Sisa kuota cuti tahunan Anda 0 hari, sehingga cuti tahunan tidak dapat diajukan.</span>';
            return;
        }
        if (!startEl.value || !endEl.value || endEl.value < startEl.value) { info.innerHTML = ''; return; }
        var m = meta(), count = 0, cur = parse(startEl.value), end = parse(endEl.value);
        while (cur <= end) {
            if (!m.workdays || !isOff(cur)) { count++; }
            cur.setDate(cur.getDate() + 1);
        }
        var label = m.workdays ? 'hari kerja' : 'hari kalender';
        var html = 'Jumlah cuti dipilih: <strong>' + count + ' ' + label + '</strong>';
        if (m.annual) {
            html += ' <span style="color:var(--text-muted);">(sisa kuota ' + balance + ' hari)</span>';
        }
        info.innerHTML = html;
    }

    fpEnd = flatpickr(endEl, {
        dateFormat: 'Y-m-d',
        minDate: startEl.value || minDate,
        disable: [disableFn],
        onChange: update
    });

    fpStart = flatpickr(startEl, {
        dateFormat: 'Y-m-d',
        minDate: minDate,
        disable: [disableFn],
        onChange: function (sel, str) {
            fpEnd.set('minDate', str);                 // selesai tidak boleh < mulai
            if (!endEl.value || endEl.value < str) { fpEnd.setDate(str, true); }
            applyLimits();                             // selesai tidak boleh melewati sisa kuota
            update();
        }
    });

    typeEl.addEventListener('change', function () {
        if (meta().annual && balance > 0) {            // geser tanggal yang kena weekend/libur
            if (startEl.value && isOff(parse(startEl.value))) { fpStart.setDate(nextWorking(startEl.value), true); }
            if (endEl.value && isOff(parse(endEl.value)))     { fpEnd.setDate(nextWorking(endEl.value), true); }
        }
        fpStart.redraw();
        fpEnd.redraw();
        applyLimits();
        update();
    });

    applyLimits();
    update();
})();
</script>

<?= $this->endSection() ?>
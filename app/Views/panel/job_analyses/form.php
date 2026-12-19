<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php
use App\Libraries\JobAnalysisService as S;

$ja     = $analysis;
$errors = session()->getFlashdata('errors') ?? [];
$e      = static fn(mixed $v): string => esc((string) $v, 'attr');

/* ----------------------------------------------------------------------
 * Baris dinamis. Setiap closure dipakai dua kali: untuk baris yang sudah
 * tersimpan dan untuk <template> JS (prefix/index diganti token @X_P@ / @X_I@).
 * -------------------------------------------------------------------- */

/** Kotak baris dinamis + tombol tambah. */
$dynBox = static function (string $id, string $prefix, string $tok, array $rows, callable $renderRow, string $addLabel): string {
    ob_start(); ?>
    <div id="<?= $id ?>" data-prefix="<?= $prefix ?>" data-tok="<?= $tok ?>" data-next="<?= count($rows) ?>">
        <?php foreach (array_values($rows) as $n => $r): ?>
            <?= $renderRow($prefix, (string) $n, (array) $r) ?>
        <?php endforeach; ?>
        <template><?= $renderRow('@' . $tok . '_P@', '@' . $tok . '_I@', []) ?></template>
    </div>
    <button type="button" class="btn btn-outline btn-sm" data-add="<?= $id ?>">+ <?= esc($addLabel) ?></button>
    <?php
    return (string) ob_get_clean();
};

$stepRow = static function (string $p, string $i, array $r) use ($e): string {
    ob_start(); ?>
    <div data-row class="dyn-row step">
        <input class="form-control" type="text" name="<?= $p ?>[<?= $i ?>][description]" value="<?= $e($r['description'] ?? '') ?>" placeholder="Tahapan penyelesaian tugas">
        <input class="form-control" type="number" min="0" step="0.01" name="<?= $p ?>[<?= $i ?>][duration_minutes]" value="<?= $e($r['duration_minutes'] ?? '') ?>" placeholder="Menit">
        <button type="button" class="btn btn-outline btn-sm" data-remove aria-label="Hapus tahapan">&times;</button>
    </div>
    <?php
    return (string) ob_get_clean();
};

$taskRow = static function (string $p, string $i, array $t) use ($e, $dynBox, $stepRow): string {
    ob_start(); ?>
    <div data-row class="task-card">
        <div class="flex-between" style="margin-bottom: .6rem;">
            <strong>Tugas</strong>
            <button type="button" class="btn btn-outline btn-sm" data-remove style="color: var(--danger); border-color: #fecaca;">Hapus Tugas</button>
        </div>

        <div class="form-group">
            <label class="form-label">Uraian Tugas</label>
            <textarea class="form-control" rows="2" name="<?= $p ?>[<?= $i ?>][description]" placeholder="Contoh: Menyusun rencana kerja tahunan unit"><?= esc((string) ($t['description'] ?? '')) ?></textarea>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label">Hasil Kerja</label>
                <input class="form-control" type="text" name="<?= $p ?>[<?= $i ?>][output_name]" value="<?= $e($t['output_name'] ?? '') ?>" placeholder="Contoh: Dokumen rencana kerja">
            </div>
            <div class="form-group">
                <label class="form-label">Satuan Hasil</label>
                <input class="form-control" type="text" name="<?= $p ?>[<?= $i ?>][output_unit]" value="<?= $e($t['output_unit'] ?? '') ?>" placeholder="dokumen, laporan, berkas">
            </div>
            <div class="form-group">
                <label class="form-label">Jumlah Hasil / Tahun</label>
                <input class="form-control" data-f="vol" type="number" min="0" step="0.01" name="<?= $p ?>[<?= $i ?>][annual_output_volume]" value="<?= $e($t['annual_output_volume'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Waktu Penyelesaian / Satuan (menit)</label>
                <input class="form-control" data-f="time" type="number" min="0" step="0.01" name="<?= $p ?>[<?= $i ?>][completion_time_minutes]" value="<?= $e($t['completion_time_minutes'] ?? '') ?>">
            </div>
        </div>

        <label style="display: inline-flex; align-items: center; gap: .5rem; font-size: .88rem; margin: .25rem 0 .75rem; cursor: pointer;">
            <input type="checkbox" name="<?= $p ?>[<?= $i ?>][is_main_task]" value="1" <?= (int) ($t['is_main_task'] ?? 1) === 1 ? 'checked' : '' ?>>
            <span>Tugas pokok (hilangkan centang untuk tugas tambahan)</span>
        </label>

        <div>
            <div class="form-label" style="margin-bottom: .4rem;">Tahapan Penyelesaian</div>
            <?= $dynBox('steps_' . $i, $p . '[' . $i . '][steps]', 'S', (array) ($t['steps'] ?? []), $stepRow, 'Tambah Tahapan') ?>
        </div>
    </div>
    <?php
    return (string) ob_get_clean();
};

/** Komponen: uraian + (opsional) keterangan. $purposeLabel kosong = tanpa kolom kedua. */
$componentRow = static function (string $purposeLabel) use ($e): callable {
    return static function (string $p, string $i, array $r) use ($e, $purposeLabel): string {
        ob_start(); ?>
        <div data-row class="dyn-row <?= $purposeLabel !== '' ? 'two' : 'one' ?>">
            <input class="form-control" type="text" name="<?= $p ?>[<?= $i ?>][description]" value="<?= $e($r['description'] ?? '') ?>" placeholder="Uraian">
            <?php if ($purposeLabel !== ''): ?>
                <input class="form-control" type="text" name="<?= $p ?>[<?= $i ?>][purpose]" value="<?= $e($r['purpose'] ?? '') ?>" placeholder="<?= $e($purposeLabel) ?>">
            <?php endif; ?>
            <button type="button" class="btn btn-outline btn-sm" data-remove aria-label="Hapus baris">&times;</button>
        </div>
        <?php
        return (string) ob_get_clean();
    };
};

$requirementRow = static function (string $p, string $i, array $r) use ($e): string {
    ob_start(); ?>
    <div data-row class="dyn-row one">
        <input class="form-control" type="text" name="<?= $p ?>[<?= $i ?>][description]" value="<?= $e($r['description'] ?? '') ?>" placeholder="Uraian persyaratan">
        <button type="button" class="btn btn-outline btn-sm" data-remove aria-label="Hapus baris">&times;</button>
    </div>
    <?php
    return (string) ob_get_clean();
};

$correlationRow = static function (string $p, string $i, array $r) use ($e, $positions): string {
    ob_start(); ?>
    <div data-row class="dyn-row three">
        <select class="form-control" name="<?= $p ?>[<?= $i ?>][related_position_id]">
            <option value="">-- Jabatan internal (opsional) --</option>
            <?php foreach ($positions as $pos): ?>
                <option value="<?= (int) $pos['id'] ?>" <?= (string) ($r['related_position_id'] ?? '') === (string) $pos['id'] ? 'selected' : '' ?>>
                    <?= esc((string) $pos['name']) ?> (<?= esc((string) ($pos['work_unit_name'] ?? '-')) ?>)
                </option>
            <?php endforeach; ?>
        </select>
        <input class="form-control" type="text" name="<?= $p ?>[<?= $i ?>][related_party]" value="<?= $e($r['related_party'] ?? '') ?>" placeholder="Instansi / pihak eksternal">
        <input class="form-control" type="text" name="<?= $p ?>[<?= $i ?>][regarding]" value="<?= $e($r['regarding'] ?? '') ?>" placeholder="Dalam hal">
        <button type="button" class="btn btn-outline btn-sm" data-remove aria-label="Hapus baris">&times;</button>
    </div>
    <?php
    return (string) ob_get_clean();
};

$environmentRow = static function (string $p, string $i, array $r) use ($e): string {
    ob_start(); ?>
    <div data-row class="dyn-row env">
        <input class="form-control" type="text" name="<?= $p ?>[<?= $i ?>][aspect]" value="<?= $e($r['aspect'] ?? '') ?>" placeholder="Aspek (mis. Suhu)">
        <input class="form-control" type="text" name="<?= $p ?>[<?= $i ?>][condition]" value="<?= $e($r['condition'] ?? '') ?>" placeholder="Kondisi (mis. Sejuk ber-AC)">
        <button type="button" class="btn btn-outline btn-sm" data-remove aria-label="Hapus baris">&times;</button>
    </div>
    <?php
    return (string) ob_get_clean();
};

/* Data awal: baris kosong agar form tidak terlihat hampa pada draft baru. */
$tasks = $ja['tasks'] !== [] ? $ja['tasks'] : [[]];

$environments = $ja['environments'];
if ($environments === []) {
    $environments = array_map(static fn(string $a): array => ['aspect' => $a, 'condition' => ''], S::DEFAULT_ENVIRONMENT_ASPECTS);
}

$correlations = $ja['correlations'] !== [] ? $ja['correlations'] : [[]];

$yearValue      = old('year') ?? $ja['year'];
$effectiveValue = old('effective_date') ?? ($ja['effective_date'] ?? '');
$summaryValue   = old('job_summary') ?? ($ja['job_summary'] ?? '');
?>

<style>
    .dyn-row { display: grid; gap: .6rem; align-items: start; margin-bottom: .5rem; }
    .dyn-row.one   { grid-template-columns: 1fr auto; }
    .dyn-row.two   { grid-template-columns: 2fr 1.4fr auto; }
    .dyn-row.three { grid-template-columns: 1.4fr 1fr 1.4fr auto; }
    .dyn-row.env   { grid-template-columns: 1fr 2fr auto; }
    .dyn-row.step  { grid-template-columns: 1fr 130px auto; }
    .task-card { border: 1px solid #e5e7eb; border-radius: .6rem; padding: 1rem; margin-bottom: .9rem; }
    .sub-block { margin-bottom: 1.1rem; }
    @media (max-width: 720px) { .dyn-row { grid-template-columns: 1fr !important; } }
</style>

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

<form method="post" action="<?= site_url('panel/anjab/' . (int) $ja['id'] . '/update') ?>">
    <?= csrf_field() ?>

    <section class="card" style="margin-bottom: 1.25rem;">
        <div class="flex-between wrap gap-2" style="margin-bottom: 1rem;">
            <div>
                <h2 style="margin: 0; font-size: 1.1rem;"><?= esc((string) $ja['position_name']) ?> <span style="color: var(--text-muted); font-weight: 400;">— versi <?= (int) $ja['version'] ?></span></h2>
                <p style="margin: .2rem 0 0; font-size: .86rem; color: var(--text-muted);">
                    <?= esc((string) ($ja['work_unit_name'] ?? '-')) ?> &bull; Atasan langsung: <?= esc((string) ($ja['parent_position_name'] ?? '-')) ?>
                </p>
            </div>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/anjab') ?>">&larr; Kembali</a>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label" for="year">Tahun Penyusunan *</label>
                <input class="form-control" id="year" name="year" type="number" min="2000" max="2100" value="<?= $e($yearValue) ?>" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="effective_date">Berlaku Sejak</label>
                <input class="form-control" id="effective_date" name="effective_date" type="date" value="<?= $e($effectiveValue) ?>">
            </div>
        </div>

        <div class="form-group">
            <label class="form-label" for="job_summary">Ikhtisar Jabatan *</label>
            <textarea class="form-control" id="job_summary" name="job_summary" rows="3" placeholder="Uraikan secara singkat tujuan jabatan ini dalam organisasi."><?= esc((string) $summaryValue) ?></textarea>
        </div>
    </section>

    <section class="card" style="margin-bottom: 1.25rem;">
        <div class="flex-between wrap gap-2" style="margin-bottom: .75rem;">
            <h2 style="margin: 0; font-size: 1.1rem;">Uraian Tugas</h2>
            <div style="font-size: .86rem; color: var(--text-muted);">Total beban awal: <strong id="totalLoad">0</strong></div>
        </div>
        <?= $dynBox('tasks', 'tasks', 'T', $tasks, $taskRow, 'Tambah Tugas') ?>
    </section>

    <section class="card" style="margin-bottom: 1.25rem;">
        <h2 style="margin: 0 0 .75rem; font-size: 1.1rem;">Komponen Jabatan</h2>
        <?php foreach (S::COMPONENT_TYPES as $type => $label): ?>
            <div class="sub-block">
                <div class="form-label" style="margin-bottom: .4rem;"><?= esc($label) ?></div>
                <?= $dynBox(
                    'cmp_' . $type,
                    'components[' . $type . ']',
                    'C',
                    $ja['components'][$type] ?? [[]],
                    $componentRow(S::COMPONENT_PURPOSE_LABELS[$type] ?? ''),
                    'Tambah ' . $label
                ) ?>
            </div>
        <?php endforeach; ?>
    </section>

    <section class="card" style="margin-bottom: 1.25rem;">
        <h2 style="margin: 0 0 .75rem; font-size: 1.1rem;">Korelasi Jabatan</h2>
        <?= $dynBox('correlations', 'correlations', 'K', $correlations, $correlationRow, 'Tambah Korelasi') ?>
    </section>

    <section class="card" style="margin-bottom: 1.25rem;">
        <h2 style="margin: 0 0 .75rem; font-size: 1.1rem;">Lingkungan Kerja</h2>
        <?= $dynBox('environments', 'environments', 'E', $environments, $environmentRow, 'Tambah Aspek') ?>
    </section>

    <section class="card" style="margin-bottom: 1.25rem;">
        <h2 style="margin: 0 0 .75rem; font-size: 1.1rem;">Syarat Jabatan</h2>
        <?php foreach (S::REQUIREMENT_CATEGORIES as $key => $label): ?>
            <?php
            $rows = $ja['requirements'][$key] ?? [];
            if ($rows === [] && in_array($key, ['formal_education', 'min_rank', 'experience'], true)) {
                $rows = [[]];
            }
            ?>
            <div class="sub-block">
                <div class="form-label" style="margin-bottom: .4rem;"><?= esc($label) ?><?= $key === 'formal_education' ? ' *' : '' ?></div>
                <?= $dynBox('req_' . $key, 'requirements[' . $key . ']', 'R', $rows, $requirementRow, 'Tambah') ?>
            </div>
        <?php endforeach; ?>
    </section>

    <div class="flex wrap gap-2">
        <button class="btn btn-outline" type="submit" name="action" value="save">Simpan Draft</button>
        <button class="btn btn-primary" type="submit" name="action" value="submit"
            onclick="return confirm('Simpan dan ajukan anjab ini untuk diverifikasi? Setelah diajukan, isi tidak dapat diubah kecuali dikembalikan ke Draft.');">
            Simpan &amp; Ajukan
        </button>
        <a class="btn btn-outline" href="<?= site_url('panel/anjab') ?>">Batal</a>
    </div>
</form>

<script>
(function () {
    function addRow(box) {
        var tpl = box.querySelector(':scope > template');
        if (!tpl) { return; }
        var tok = box.dataset.tok;
        var idx = parseInt(box.dataset.next || '0', 10);
        box.dataset.next = String(idx + 1);

        var html = tpl.innerHTML
            .split('@' + tok + '_P@').join(box.dataset.prefix)
            .split('@' + tok + '_I@').join(String(idx));
        tpl.insertAdjacentHTML('beforebegin', html);
    }

    function recalc() {
        var total = 0;
        document.querySelectorAll('#tasks > [data-row]').forEach(function (row) {
            var vol  = row.querySelector('[data-f="vol"]');
            var time = row.querySelector('[data-f="time"]');
            total += (parseFloat(vol && vol.value) || 0) * (parseFloat(time && time.value) || 0);
        });
        var el = document.getElementById('totalLoad');
        if (el) {
            el.textContent = total.toLocaleString('id-ID', { maximumFractionDigits: 2 }) + ' menit/tahun (± ' +
                (total / 60).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' jam)';
        }
    }

    document.addEventListener('click', function (ev) {
        var add = ev.target.closest('[data-add]');
        if (add) {
            var box = document.getElementById(add.dataset.add);
            if (box) { addRow(box); recalc(); }
            return;
        }

        var rm = ev.target.closest('[data-remove]');
        if (rm) {
            var row = rm.closest('[data-row]');
            if (row) { row.remove(); recalc(); }
        }
    });

    document.addEventListener('input', function (ev) {
        if (ev.target.matches('[data-f]')) { recalc(); }
    });

    recalc();
})();
</script>

<?= $this->endSection() ?>
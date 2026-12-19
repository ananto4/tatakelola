<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php use App\Libraries\JobWorkloadService as W; ?>

<?php
$fmt     = static fn(mixed $n, int $d = 0): string => number_format((float) $n, $d, ',', '.');
$e       = static fn(mixed $v): string => esc((string) $v, 'attr');
$periodId   = (int) $pos['workload_period_id'];
$isDraft    = $pos['period_status'] === 'draft';
$available  = (int) $pos['effective_minutes_per_year'] * (1 + (float) $pos['allowance_percent'] / 100);
$totalDetail = 0.0;
foreach ($pos['details'] as $d) {
    $totalDetail += (float) $d['workload_minutes'];
}
?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;"><?= esc((string) $pos['position_name']) ?></h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                <?= esc((string) ($pos['work_unit_name'] ?? '-')) ?>
                &bull; Periode <?= (int) $pos['year'] ?>
                &bull; Anjab v<?= (int) ($pos['anjab_version'] ?? 0) ?>
                &bull; <span class="<?= esc(W::STATUS_BADGES[(string) $pos['period_status']] ?? 'badge', 'attr') ?>"><?= esc(W::STATUS_LABELS[(string) $pos['period_status']] ?? $pos['period_status']) ?></span>
            </p>
        </div>
        <a class="btn btn-outline btn-sm" href="<?= site_url('panel/abk/' . $periodId) ?>">&larr; Kembali ke Periode</a>
    </div>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 .75rem; font-size: 1.05rem;">Hasil Perhitungan</h2>
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 1rem; font-size: 0.9rem;">
        <div>
            <div style="color: var(--text-muted); font-size: .8rem;">Total Beban Kerja</div>
            <strong id="ringkasBeban"><?= $fmt($pos['total_workload_minutes'], 2) ?></strong> menit/tahun
        </div>
        <div>
            <div style="color: var(--text-muted); font-size: .8rem;">Waktu Tersedia / Pegawai</div>
            <strong><?= $fmt($available) ?></strong> menit
        </div>
        <div>
            <div style="color: var(--text-muted); font-size: .8rem;">Kebutuhan (desimal)</div>
            <strong id="ringkasRequired"><?= $fmt($pos['required_headcount'], 2) ?></strong> orang
        </div>
        <div>
            <div style="color: var(--text-muted); font-size: .8rem;">Kebutuhan (dibulatkan)</div>
            <strong id="ringkasRounded"><?= (int) $pos['rounded_headcount'] ?></strong> orang
        </div>
        <div>
            <div style="color: var(--text-muted); font-size: .8rem;">Pegawai Eksisting</div>
            <strong id="ringkasExisting"><?= (int) $pos['existing_headcount'] ?></strong> orang
        </div>
        <div>
            <div style="color: var(--text-muted); font-size: .8rem;">Gap / Rekomendasi</div>
            <strong id="ringkasGap"><?= (int) $pos['gap'] > 0 ? '+' : '' ?><?= (int) $pos['gap'] ?></strong>
            <?php if ($pos['recommendation']): ?>
                <span class="<?= esc(W::RECOMMENDATION_BADGES[(string) $pos['recommendation']] ?? 'badge', 'attr') ?>" id="ringkasRec"><?= esc(W::RECOMMENDATION_LABELS[(string) $pos['recommendation']]) ?></span>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php if ($isDraft): ?>
<form method="post" action="<?= site_url('panel/abk/posisi/' . (int) $pos['id'] . '/update') ?>" id="formAbk">
    <?= csrf_field() ?>

    <section class="card" style="margin-bottom: 1.25rem;">
        <h2 style="margin: 0 0 .75rem; font-size: 1.05rem;">Detail Beban per Tugas</h2>
        <p style="margin: 0 0 1rem; font-size: .84rem; color: var(--text-muted);">
            Volume dan norma waktu awal berasal dari Anjab. Sesuaikan dengan hasil sampling / catatan harian bila diperlukan,
            lalu pilih sumber datanya. Beban = Volume &times; Norma Waktu.
        </p>

        <?php if ($pos['details'] === []): ?>
            <p style="margin: 0; color: var(--text-muted);">Anjab versi ini belum memiliki uraian tugas.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table" id="tblDetail">
                    <thead>
                        <tr>
                            <th style="width: 34px;">No</th>
                            <th>Uraian Tugas (dari Anjab)</th>
                            <th style="width: 130px;">Volume / Tahun</th>
                            <th style="width: 150px;">Norma Waktu (menit)</th>
                            <th style="width: 160px;">Sumber Data</th>
                            <th style="width: 140px; text-align: right;">Beban (menit)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach (array_values($pos['details']) as $n => $d): ?>
                            <tr>
                                <td><?= $n + 1 ?></td>
                                <td>
                                    <div><?= esc((string) $d['task_description']) ?></div>
                                    <?php if ((int) $d['is_main_task'] === 0): ?>
                                        <span class="badge" style="margin-top: .2rem;">Tugas tambahan</span>
                                    <?php endif; ?>
                                    <input type="hidden" name="details[<?= $n ?>][id]" value="<?= (int) $d['id'] ?>">
                                </td>
                                <td>
                                    <input class="form-control calc-vol" type="number" min="0" step="0.01"
                                        name="details[<?= $n ?>][volume]" value="<?= $e($d['volume']) ?>" data-row="<?= $n ?>">
                                </td>
                                <td>
                                    <input class="form-control calc-time" type="number" min="0" step="0.01"
                                        name="details[<?= $n ?>][time_norm_minutes]" value="<?= $e($d['time_norm_minutes']) ?>" data-row="<?= $n ?>">
                                </td>
                                <td>
                                    <select class="form-control" name="details[<?= $n ?>][data_source]">
                                        <?php foreach ($dataSources as $key => $label): ?>
                                            <option value="<?= esc($key, 'attr') ?>" <?= $d['data_source'] === $key ? 'selected' : '' ?>><?= esc($label) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td style="text-align: right; font-weight: 600;" class="calc-beban" data-row="<?= $n ?>"><?= $fmt($d['workload_minutes'], 2) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <tr>
                            <td colspan="5" style="text-align: right; font-weight: 700;">Total beban (live)</td>
                            <td style="text-align: right; font-weight: 700;" id="liveTotal"><?= $fmt($totalDetail, 2) ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="card" style="margin-bottom: 1.25rem;">
        <h2 style="margin: 0 0 .75rem; font-size: 1.05rem;">Data Eksisting &amp; Catatan</h2>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label" for="existing_headcount">Jumlah Pegawai Eksisting</label>
                <input class="form-control calc-exist" id="existing_headcount" name="existing_headcount" type="number" min="0" step="1" value="<?= (int) $pos['existing_headcount'] ?>">
                <div style="margin-top: .3rem; font-size: .8rem; color: var(--text-muted);">Default tersinkron dari data pegawai aktif pada jabatan ini; dapat disesuaikan.</div>
            </div>
            <div class="form-group" style="grid-column: 1 / -1;">
                <label class="form-label" for="notes">Catatan</label>
                <textarea class="form-control" id="notes" name="notes" rows="2" placeholder="Misal: hasil sampling periode tertentu, asumsi tambahan..."><?= esc((string) ($pos['notes'] ?? '')) ?></textarea>
            </div>
        </div>
    </section>

    <div class="flex wrap gap-2">
        <button class="btn btn-primary" type="submit">Simpan &amp; Hitung Ulang</button>
        <a class="btn btn-outline" href="<?= site_url('panel/abk/' . $periodId) ?>">Batal</a>
    </div>
</form>

<script>
(function () {
    var available = <?= json_encode((float) $available) ?>;

    function fmt(n, d) {
        return n.toLocaleString('id-ID', { minimumFractionDigits: d, maximumFractionDigits: d });
    }

    function recalc() {
        var rows = document.querySelectorAll('#tblDetail tbody tr[data-has-input], #tblDetail tbody tr');
        var total = 0;
        document.querySelectorAll('.calc-beban').forEach(function (cell) {
            var n = cell.dataset.row;
            var vol  = parseFloat(document.querySelector('.calc-vol[data-row="' + n + '"]').value) || 0;
            var time = parseFloat(document.querySelector('.calc-time[data-row="' + n + '"]').value) || 0;
            var beban = vol * time;
            cell.textContent = fmt(beban, 2);
            total += beban;
        });

        var live = document.getElementById('liveTotal');
        if (live) { live.textContent = fmt(total, 2); }

        // Ringkasan live
        var required = available > 0 ? total / available : 0;
        var rounded  = Math.ceil(required);
        var existing = parseInt((document.querySelector('.calc-exist') || {}).value || '0', 10) || 0;
        var gap      = rounded - existing;

        var elB = document.getElementById('ringkasBeban'); if (elB) elB.textContent = fmt(total, 2);
        var elR = document.getElementById('ringkasRequired'); if (elR) elR.textContent = fmt(required, 2);
        var elO = document.getElementById('ringkasRounded'); if (elO) elO.textContent = rounded;
        var elE = document.getElementById('ringkasExisting'); if (elE) elE.textContent = existing;
        var elG = document.getElementById('ringkasGap'); if (elG) elG.textContent = (gap > 0 ? '+' : '') + gap;
        var elRec = document.getElementById('ringkasRec');
        if (elRec) {
            elRec.textContent = gap > 0 ? 'Kurang' : (gap === 0 ? 'Cukup' : 'Lebih');
            elRec.className = gap > 0 ? 'badge badge-danger' : (gap === 0 ? 'badge badge-success' : 'badge badge-warning');
        }
    }

    document.addEventListener('input', function (ev) {
        if (ev.target.matches('.calc-vol, .calc-time, .calc-exist')) { recalc(); }
    });
})();
</script>
<?php else: ?>
<div class="alert alert-warning" role="alert">
    Periode sudah <strong><?= esc(W::STATUS_LABELS[(string) $pos['period_status']] ?? $pos['period_status']) ?></strong> — data tidak dapat diubah.
    Kembalikan periode ke Draft bila perlu revisi.
</div>
<?php endif; ?>

<?= $this->endSection() ?>

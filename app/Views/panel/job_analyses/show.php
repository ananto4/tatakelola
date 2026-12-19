<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php
use App\Libraries\JobAnalysisService as S;

$ja     = $analysis;
$status = (string) $ja['status'];
$errors = session()->getFlashdata('errors') ?? [];
$fmt    = static fn(mixed $n, int $d = 2): string => number_format((float) $n, $d, ',', '.');

$totalLoad = 0.0;
foreach ($ja['tasks'] as $t) {
    $totalLoad += (float) $t['annual_output_volume'] * (float) $t['completion_time_minutes'];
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
        <ul style="margin: 0; padding-left: 1.2rem;">
            <?php foreach ($errors as $err): ?>
                <li><?= esc((string) $err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2" style="margin-bottom: 1rem;">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;"><?= esc((string) $ja['position_name']) ?></h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                <?= esc((string) ($ja['work_unit_name'] ?? '-')) ?>
                <?php if (! empty($ja['echelon_level'])): ?> &bull; <?= esc((string) $ja['echelon_level']) ?><?php endif; ?>
                &bull; Kode <code><?= esc((string) $ja['position_code']) ?></code>
            </p>
        </div>
        <div class="flex gap-1" style="align-items: center;">
            <span class="<?= esc(S::STATUS_BADGES[$status] ?? 'badge', 'attr') ?>"><?= esc(S::STATUS_LABELS[$status] ?? $status) ?></span>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/anjab/' . (int) $ja['id'] . '/ekspor/excel') ?>" title="Ekspor ke Excel (.xlsx)">Ekspor Excel</a>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/anjab/' . (int) $ja['id'] . '/ekspor/paket') ?>" title="Ekspor paket JSON (clone lossless)">Ekspor JSON</a>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/anjab/' . (int) $ja['id'] . '/word') ?>" title="Cetak printout Word (.docx) formulir anjab ini">Cetak Word</a>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/anjab/' . (int) $ja['id'] . '/pdf') ?>" title="Cetak printout PDF formulir anjab ini">Cetak PDF</a>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/anjab') ?>">&larr; Kembali</a>
        </div>
    </div>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; font-size: 0.9rem;">
        <div><div style="color: var(--text-muted); font-size: .8rem;">Versi</div><strong>v<?= (int) $ja['version'] ?></strong></div>
        <div><div style="color: var(--text-muted); font-size: .8rem;">Tahun</div><strong><?= (int) $ja['year'] ?></strong></div>
        <div><div style="color: var(--text-muted); font-size: .8rem;">Berlaku Sejak</div><strong><?= esc((string) ($ja['effective_date'] ?: '-')) ?></strong></div>
        <div><div style="color: var(--text-muted); font-size: .8rem;">Atasan Langsung</div><strong><?= esc((string) ($ja['parent_position_name'] ?? '-')) ?></strong></div>
        <div><div style="color: var(--text-muted); font-size: .8rem;">Pemangku Jabatan Aktif</div><strong><?= (int) $ja['existing_headcount'] ?> pegawai</strong></div>
    </div>
</section>

<?php if ($status === 'draft' || $availableTransitions !== [] || $canNewVersion): ?>
    <section class="card" style="margin-bottom: 1.25rem;">
        <h2 style="margin: 0 0 .75rem; font-size: 1.05rem;">Tindakan</h2>

        <div class="flex wrap gap-2" style="align-items: center; margin-bottom: <?= $availableTransitions !== [] ? '1rem' : '0' ?>;">
            <?php if ($status === 'draft'): ?>
                <a class="btn btn-primary btn-sm" href="<?= site_url('panel/anjab/' . (int) $ja['id'] . '/edit') ?>">Isi / Edit Anjab</a>
            <?php endif; ?>

            <?php if ($canNewVersion): ?>
                <form action="<?= site_url('panel/anjab/' . (int) $ja['id'] . '/versi-baru') ?>" method="post" style="display: inline;" onsubmit="return confirm('Buat versi baru sebagai draft (salinan dari versi ini)?');">
                    <?= csrf_field() ?>
                    <button class="btn btn-primary btn-sm" type="submit">Buat Versi Baru</button>
                </form>
            <?php endif; ?>
        </div>

        <?php if ($availableTransitions !== []): ?>
            <form method="post" action="<?= site_url('panel/anjab/' . (int) $ja['id'] . '/status') ?>">
                <?= csrf_field() ?>
                <div class="form-group">
                    <label class="form-label" for="notes">Catatan (wajib bila mengembalikan ke Draft)</label>
                    <textarea class="form-control" id="notes" name="notes" rows="2" placeholder="Tuliskan alasan atau catatan..."></textarea>
                </div>
                <div class="flex wrap gap-1">
                    <?php foreach ($availableTransitions as $to): ?>
                        <?php if ($to === 'draft'): ?>
                            <button class="btn btn-outline btn-sm" type="submit" name="to" value="draft" style="color: var(--danger); border-color: #fecaca;"
                                onclick="return confirm('Kembalikan anjab ini ke Draft?');">
                                <?= esc(S::ACTION_LABELS[$to]) ?>
                            </button>
                        <?php else: ?>
                            <button class="btn btn-primary btn-sm" type="submit" name="to" value="<?= esc($to, 'attr') ?>"
                                onclick="return confirm('<?= esc(S::ACTION_LABELS[$to], 'js') ?> anjab ini?');">
                                <?= esc(S::ACTION_LABELS[$to]) ?>
                            </button>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </form>
        <?php endif; ?>
    </section>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 .5rem; font-size: 1.05rem;">Ikhtisar Jabatan</h2>
    <p style="margin: 0; white-space: pre-line;"><?= esc((string) ($ja['job_summary'] ?: '-')) ?></p>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 .75rem; font-size: 1.05rem;">Uraian Tugas</h2>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width: 40px;">No</th>
                    <th>Uraian Tugas &amp; Tahapan</th>
                    <th>Hasil Kerja</th>
                    <th style="text-align: right;">Volume / Tahun</th>
                    <th style="text-align: right;">Waktu / Satuan (menit)</th>
                    <th style="text-align: right;">Beban (menit / tahun)</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($ja['tasks'] === []): ?>
                    <tr><td colspan="6" style="text-align: center; padding: 1.25rem; color: var(--text-muted);">Belum ada uraian tugas.</td></tr>
                <?php else: ?>
                    <?php foreach ($ja['tasks'] as $n => $t): ?>
                        <tr>
                            <td><?= $n + 1 ?></td>
                            <td>
                                <div><?= esc((string) $t['description']) ?></div>
                                <?php if ((int) $t['is_main_task'] === 0): ?>
                                    <span class="badge" style="margin-top: .25rem;">Tugas tambahan</span>
                                <?php endif; ?>
                                <?php if ($t['steps'] !== []): ?>
                                    <ol style="margin: .4rem 0 0; padding-left: 1.2rem; font-size: .84rem; color: var(--text-muted);">
                                        <?php foreach ($t['steps'] as $s): ?>
                                            <li><?= esc((string) $s['description']) ?> (<?= $fmt($s['duration_minutes']) ?> mnt)</li>
                                        <?php endforeach; ?>
                                    </ol>
                                <?php endif; ?>
                            </td>
                            <td><?= esc((string) ($t['output_name'] ?: '-')) ?><?php if (! empty($t['output_unit'])): ?> <span style="color: var(--text-muted);">(<?= esc((string) $t['output_unit']) ?>)</span><?php endif; ?></td>
                            <td style="text-align: right;"><?= $fmt($t['annual_output_volume']) ?></td>
                            <td style="text-align: right;"><?= $fmt($t['completion_time_minutes']) ?></td>
                            <td style="text-align: right;"><?= $fmt((float) $t['annual_output_volume'] * (float) $t['completion_time_minutes']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr>
                        <td colspan="5" style="text-align: right; font-weight: 700;">Total beban kerja</td>
                        <td style="text-align: right; font-weight: 700;"><?= $fmt($totalLoad) ?></td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <p style="margin: .6rem 0 0; font-size: .82rem; color: var(--text-muted);">
        Nilai ini adalah nilai awal dari anjab. Volume dan norma waktu final untuk perhitungan kebutuhan pegawai ditetapkan pada modul ABK.
    </p>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 .75rem; font-size: 1.05rem;">Komponen Jabatan</h2>
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 1.25rem;">
        <?php foreach (S::COMPONENT_TYPES as $type => $label): ?>
            <div>
                <h3 style="margin: 0 0 .4rem; font-size: .95rem;"><?= esc($label) ?></h3>
                <?php if (empty($ja['components'][$type])): ?>
                    <p style="margin: 0; font-size: .86rem; color: var(--text-muted);">-</p>
                <?php else: ?>
                    <ol style="margin: 0; padding-left: 1.2rem; font-size: .88rem;">
                        <?php foreach ($ja['components'][$type] as $c): ?>
                            <li>
                                <?= esc((string) $c['description']) ?>
                                <?php if (! empty($c['purpose'])): ?>
                                    <span style="color: var(--text-muted);"> — <?= esc((string) $c['purpose']) ?></span>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 .75rem; font-size: 1.05rem;">Korelasi Jabatan</h2>
    <?php if ($ja['correlations'] === []): ?>
        <p style="margin: 0; font-size: .88rem; color: var(--text-muted);">Belum ada korelasi jabatan.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>Jabatan / Pihak Terkait</th><th>Dalam Hal</th></tr></thead>
                <tbody>
                    <?php foreach ($ja['correlations'] as $c): ?>
                        <tr>
                            <td><?= esc((string) ($c['related_position_name'] ?: ($c['related_party'] ?: '-'))) ?></td>
                            <td><?= esc((string) ($c['regarding'] ?: '-')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 .75rem; font-size: 1.05rem;">Lingkungan Kerja</h2>
    <?php if ($ja['environments'] === []): ?>
        <p style="margin: 0; font-size: .88rem; color: var(--text-muted);">Belum diisi.</p>
    <?php else: ?>
        <dl style="margin: 0; display: grid; grid-template-columns: max-content 1fr; gap: .35rem 1.25rem; font-size: .9rem;">
            <?php foreach ($ja['environments'] as $env): ?>
                <dt style="font-weight: 600;"><?= esc((string) $env['aspect']) ?></dt>
                <dd style="margin: 0;"><?= esc((string) $env['condition']) ?></dd>
            <?php endforeach; ?>
        </dl>
    <?php endif; ?>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 .75rem; font-size: 1.05rem;">Syarat Jabatan</h2>
    <dl style="margin: 0; display: grid; grid-template-columns: minmax(180px, max-content) 1fr; gap: .5rem 1.25rem; font-size: .9rem;">
        <?php foreach (S::REQUIREMENT_CATEGORIES as $key => $label): ?>
            <dt style="font-weight: 600;"><?= esc($label) ?></dt>
            <dd style="margin: 0;">
                <?php if (empty($ja['requirements'][$key])): ?>
                    <span style="color: var(--text-muted);">-</span>
                <?php else: ?>
                    <?= esc(implode('; ', array_column($ja['requirements'][$key], 'description'))) ?>
                <?php endif; ?>
            </dd>
        <?php endforeach; ?>
    </dl>
</section>

<section class="card">
    <h2 style="margin: 0 0 .75rem; font-size: 1.05rem;">Riwayat Status</h2>
    <div class="table-wrap">
        <table class="data-table">
            <thead><tr><th>Waktu</th><th>Perubahan</th><th>Oleh</th><th>Catatan</th></tr></thead>
            <tbody>
                <?php foreach ($history as $h): ?>
                    <tr>
                        <td style="white-space: nowrap;"><?= esc((string) $h['created_at']) ?></td>
                        <td>
                            <?= esc($h['old_status'] ? (S::STATUS_LABELS[$h['old_status']] ?? $h['old_status']) : '—') ?>
                            &rarr;
                            <strong><?= esc(S::STATUS_LABELS[$h['new_status']] ?? (string) $h['new_status']) ?></strong>
                        </td>
                        <td><?= esc((string) ($h['actor_name'] ?: '-')) ?></td>
                        <td><?= esc((string) ($h['notes'] ?: '-')) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?= $this->endSection() ?>
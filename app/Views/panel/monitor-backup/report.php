<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success no-print" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger no-print" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<style>
    /* Cetak browser: sembunyikan navigasi & toolbar, rapikan kartu jadi dokumen. */
    @media print {
        .panel-sidebar, .panel-topbar, .no-print { display: none !important; }
        .panel-main { margin: 0 !important; padding: 0 !important; }
        body { background: #fff !important; }
        .card { box-shadow: none !important; border: 1px solid #ccc !important; page-break-inside: avoid; }
        @page { margin: 1.2cm; }
    }
</style>

<?php
// Bar tren: skala relatif terhadap bulan terpadat dalam tahun terpilih.
$trendMax = 0;
foreach ($report['trend'] as $t) {
    $trendMax = max($trendMax, (int) $t['total']);
}
$pdfQuery = http_build_query([
    'type'     => (string) $p['type'],
    'tahun'    => (int) $p['year'],
    'bulan'    => (int) $p['month'],
    'triwulan' => (int) $p['quarter'],
    'job'      => $p['job'],
]);
?>

<section class="card no-print" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0; font-size: 1.15rem;">Laporan Monitor Backup</h2>
    <p style="color: var(--text-muted); margin: 0.25rem 0 0; font-size: 0.9rem;">
        Periode berbasis <strong>waktu terima laporan oleh server aplikasi</strong> (jam server pelapor tidak dipakai).
        Tingkat keberhasilan = run OK ÷ run non-SKIP — SKIP tunggal adalah overlap lock wajar, bukan kegagalan.
    </p>

    <form method="get" action="<?= site_url('panel/monitor-backup/laporan') ?>" class="flex wrap gap-2" style="align-items: end; margin-top: 0.9rem;">
        <div style="flex: 1 1 140px;">
            <label class="form-label" for="r-type" style="display:block; margin-bottom:.3rem;">Jenis Laporan</label>
            <select class="form-control" id="r-type" name="type" onchange="this.form.submit()">
                <?php foreach ($typeLabels as $tv => $tl): ?>
                    <option value="<?= esc((string) $tv) ?>" <?= $p['type'] === $tv ? 'selected' : '' ?>><?= esc($tl) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div style="flex: 0 1 100px;">
            <label class="form-label" for="r-tahun" style="display:block; margin-bottom:.3rem;">Tahun</label>
            <select class="form-control" id="r-tahun" name="tahun">
                <?php for ($y = (int) date('Y') + 1; $y >= (int) date('Y') - 4; $y--): ?>
                    <option value="<?= $y ?>" <?= $y === $p['year'] ? 'selected' : '' ?>><?= $y ?></option>
                <?php endfor; ?>
            </select>
        </div>
        <div style="flex: 0 1 130px;">
            <label class="form-label" for="r-bulan" style="display:block; margin-bottom:.3rem;">Bulan</label>
            <select class="form-control" id="r-bulan" name="bulan" <?= $p['type'] !== 'bulanan' ? 'disabled' : '' ?>>
                <?php foreach ($monthNames as $m => $mn): ?>
                    <option value="<?= $m ?>" <?= $m === $p['month'] ? 'selected' : '' ?>><?= esc($mn) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div style="flex: 0 1 100px;">
            <label class="form-label" for="r-triwulan" style="display:block; margin-bottom:.3rem;">Triwulan</label>
            <select class="form-control" id="r-triwulan" name="triwulan" <?= $p['type'] !== 'triwulan' ? 'disabled' : '' ?>>
                <option value="1" <?= $p['quarter'] === 1 ? 'selected' : '' ?>>I</option>
                <option value="2" <?= $p['quarter'] === 2 ? 'selected' : '' ?>>II</option>
                <option value="3" <?= $p['quarter'] === 3 ? 'selected' : '' ?>>III</option>
                <option value="4" <?= $p['quarter'] === 4 ? 'selected' : '' ?>>IV</option>
            </select>
        </div>
        <div style="flex: 1 1 170px;">
            <label class="form-label" for="r-job" style="display:block; margin-bottom:.3rem;">Cakupan Job</label>
            <select class="form-control" id="r-job" name="job">
                <option value="all" <?= $p['job_id'] === null ? 'selected' : '' ?>>Semua job</option>
                <?php foreach ($jobs as $j): ?>
                    <option value="<?= (int) $j['id'] ?>" <?= $p['job_id'] === (int) $j['id'] ? 'selected' : '' ?>><?= esc((string) $j['label']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button class="btn btn-primary" type="submit">Tampilkan</button>
    </form>

    <div style="display:flex; gap:.5rem; flex-wrap:wrap; margin-top:.8rem;">
        <button class="btn btn-outline" type="button" onclick="window.print()">🖨 Cetak (browser → PDF juga bisa)</button>
        <a class="btn btn-outline" href="<?= site_url('panel/monitor-backup/laporan/pdf') ?>?<?= esc($pdfQuery, 'attr') ?>">Unduh PDF</a>
        <a class="btn btn-outline btn-sm" href="<?= site_url('panel/monitor-backup') ?>">&larr; Kembali ke Monitor</a>
    </div>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <div style="text-align:center;">
        <div style="font-weight:bold; text-transform:uppercase; font-size:1.02rem;"><?= esc(institution('institution_name', app_name())) ?></div>
        <div style="color:var(--text-muted); font-size:.85rem;">Laporan Monitor Backup — cron sinkronisasi data eksternal</div>
    </div>
    <h2 style="margin: 0.8rem 0 0.2rem; font-size: 1.1rem; text-align: center;">
        LAPORAN MONITOR BACKUP <?= esc(mb_strtoupper((string) $typeLabels[$p['type']])) ?>
    </h2>
    <p style="margin: 0; text-align: center; color: var(--text-muted); font-size: 0.9rem;">
        Periode: <strong><?= esc((string) $p['label']) ?></strong>
        (<?= esc((string) $p['start']) ?> s/d <?= esc((string) $p['end']) ?>) · Cakupan: <strong><?= esc((string) $p['jobLabel']) ?></strong>
    </p>
    <p style="margin: 0.2rem 0 0; text-align: center; color: var(--text-muted); font-size: 0.78rem;">
        Dibuat <?= esc(date('d/m/Y H:i')) ?> (<?= esc((string) date_default_timezone_get()) ?>) · Retensi run <?= (int) $retentionDays ?> hari
    </p>

    <dl style="display:grid; grid-template-columns:repeat(auto-fit,minmax(160px,1fr)); gap:0.75rem 1.5rem; margin:1rem 0 0; font-size:0.92rem;">
        <div>
            <dt style="color:var(--text-muted); font-size:0.78rem; text-transform:uppercase; letter-spacing:.04em;">Total Run</dt>
            <dd style="margin:0.15rem 0 0;"><strong><?= (int) $report['totalRuns'] ?></strong></dd>
        </div>
        <div>
            <dt style="color:var(--text-muted); font-size:0.78rem; text-transform:uppercase; letter-spacing:.04em;">OK</dt>
            <dd style="margin:0.15rem 0 0;"><strong style="color:#1e7e34;"><?= (int) $report['counts']['ok'] ?></strong></dd>
        </div>
        <div>
            <dt style="color:var(--text-muted); font-size:0.78rem; text-transform:uppercase; letter-spacing:.04em;">GAGAL</dt>
            <dd style="margin:0.15rem 0 0;"><strong style="color:#c0392b;"><?= (int) $report['counts']['failed'] ?></strong></dd>
        </div>
        <div>
            <dt style="color:var(--text-muted); font-size:0.78rem; text-transform:uppercase; letter-spacing:.04em;">ERROR</dt>
            <dd style="margin:0.15rem 0 0;"><strong style="color:#c0392b;"><?= (int) $report['counts']['error'] ?></strong></dd>
        </div>
        <div>
            <dt style="color:var(--text-muted); font-size:0.78rem; text-transform:uppercase; letter-spacing:.04em;">SKIP (overlap)</dt>
            <dd style="margin:0.15rem 0 0;"><strong><?= (int) $report['counts']['skipped'] ?></strong></dd>
        </div>
        <div>
            <dt style="color:var(--text-muted); font-size:0.78rem; text-transform:uppercase; letter-spacing:.04em;">Tingkat Keberhasilan</dt>
            <dd style="margin:0.15rem 0 0;">
                <strong><?= $report['successRate'] !== null ? number_format((float) $report['successRate'], 1, ',', '.') . '%' : '—' ?></strong>
                <div style="font-size:0.78rem; color:var(--text-muted);">OK ÷ <?= (int) $report['nonSkip'] ?> run non-skip</div>
            </dd>
        </div>
        <div>
            <dt style="color:var(--text-muted); font-size:0.78rem; text-transform:uppercase; letter-spacing:.04em;">Target Disinkron</dt>
            <dd style="margin:0.15rem 0 0;"><strong><?= (int) $report['targetTotal'] ?></strong>
                <div style="font-size:0.78rem; color:var(--text-muted);"><?= (int) $report['targetFail'] ?> gagal</div>
            </dd>
        </div>
    </dl>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.75rem; font-size: 1.05rem;">Rekap per Job</h2>
    <section class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Job</th>
                    <th style="text-align:right;">Run</th>
                    <th style="text-align:right;">OK</th>
                    <th style="text-align:right;">GAGAL</th>
                    <th style="text-align:right;">ERROR</th>
                    <th style="text-align:right;">SKIP</th>
                    <th style="text-align:right;">% OK*</th>
                    <th>Run Terakhir</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($report['perJob'] === []): ?>
                <tr><td colspan="8" style="text-align:center; padding:1.25rem; color:var(--text-muted);">Tidak ada run pada periode ini.</td></tr>
            <?php else: ?>
                <?php foreach ($report['perJob'] as $row): ?>
                    <tr>
                        <td><strong><?= esc((string) $row['job_label']) ?></strong></td>
                        <td style="text-align:right;"><?= (int) $row['total'] ?></td>
                        <td style="text-align:right; color:#1e7e34;"><?= (int) $row['ok'] ?></td>
                        <td style="text-align:right; color:<?= (int) $row['failed'] > 0 ? '#c0392b;font-weight:bold;' : ''; ?>"><?= (int) $row['failed'] ?></td>
                        <td style="text-align:right; color:<?= (int) $row['errored'] > 0 ? '#c0392b;font-weight:bold;' : ''; ?>"><?= (int) $row['errored'] ?></td>
                        <td style="text-align:right;"><?= (int) $row['skipped'] ?></td>
                        <td style="text-align:right;"><?= $row['rate'] !== null ? number_format((float) $row['rate'], 1, ',', '.') : '—' ?></td>
                        <td style="white-space:nowrap; font-size:.85rem;"><?= esc((string) $row['last_run']) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </section>
    <p style="color:var(--text-muted); font-size:.78rem; margin:.5rem 0 0;">* % OK = OK ÷ (run − skip) per job.</p>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.75rem; font-size: 1.05rem;">Run Bermasalah (GAGAL/ERROR) — <?= count($report['problemRuns']) ?><?= count($report['problemRuns']) >= 100 ? '+' : '' ?></h2>
    <?php if ($report['problemRuns'] === []): ?>
        <p style="color:var(--text-muted); font-size:.9rem; margin:0;">Tidak ada run bermasalah pada periode ini.</p>
    <?php else: ?>
        <section class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Waktu Terima</th>
                        <th>Job</th>
                        <th>Status</th>
                        <th style="text-align:right;">Gagal/Total</th>
                        <th style="text-align:right;">Exit</th>
                        <th>Catatan</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($report['problemRuns'] as $row): ?>
                    <tr>
                        <td style="white-space:nowrap; font-size:.85rem;"><?= esc((string) $row['created_at']) ?></td>
                        <td><?= esc((string) $row['job_label']) ?></td>
                        <td><span class="badge badge-danger"><?= $row['status'] === 'error' ? 'ERROR' : 'GAGAL' ?></span></td>
                        <td style="text-align:right;"><?= (int) $row['fail_count'] ?>/<?= (int) $row['target_total'] ?></td>
                        <td style="text-align:right;"><?= $row['exit_code'] !== null ? (int) $row['exit_code'] : '—' ?></td>
                        <td style="font-size:.82rem; max-width:300px;" title="<?= esc((string) ($row['note'] ?? '')) ?>"><?= esc(mb_substr((string) ($row['note'] ?? ''), 0, 70)) ?></td>
                        <td><a class="btn btn-outline btn-sm" href="<?= site_url('panel/monitor-backup/' . (int) $row['id']) ?>">Detail</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </section>
        <?php if (count($report['problemRuns']) >= 100): ?>
            <p style="color:var(--text-muted); font-size:.78rem; margin:.5rem 0 0;">Ditampilkan 100 teratas — persempit periode/cakupan untuk sisa lainnya.</p>
        <?php endif; ?>
    <?php endif; ?>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.75rem; font-size: 1.05rem;">Target Paling Sering Gagal</h2>
    <?php if ($report['topFails'] === []): ?>
        <p style="color:var(--text-muted); font-size:.9rem; margin:0;">Tidak ada target gagal pada periode ini.</p>
    <?php else: ?>
        <section class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Path Sumber</th>
                        <th style="text-align:right;">Percobaan</th>
                        <th style="text-align:right;">Gagal</th>
                        <th style="text-align:right;">% Gagal</th>
                        <th>Gagal Terakhir</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($report['topFails'] as $g): $pct = (int) $g['appearances'] > 0 ? round((int) $g['fails'] / (int) $g['appearances'] * 100, 1) : 0.0; ?>
                    <tr>
                        <td><code style="font-size:.8rem;"><?= esc((string) $g['source_path']) ?></code></td>
                        <td style="text-align:right;"><?= (int) $g['appearances'] ?></td>
                        <td style="text-align:right; color:#c0392b; font-weight:bold;"><?= (int) $g['fails'] ?></td>
                        <td style="text-align:right;"><?= number_format((float) $pct, 1, ',', '.') ?>%</td>
                        <td style="font-size:.85rem; white-space:nowrap;"><?= esc((string) ($g['last_fail'] ?? '—')) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </section>
    <?php endif; ?>
</section>

<section class="card">
    <h2 style="margin: 0 0 0.75rem; font-size: 1.05rem;">Tren Bulanan <?= (int) $p['year'] ?></h2>
    <section class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Bulan</th>
                    <th style="width:40%;">Volume run</th>
                    <th style="text-align:right;">Run</th>
                    <th style="text-align:right;">OK</th>
                    <th style="text-align:right;">Bermasalah</th>
                    <th style="text-align:right;">SKIP</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($report['trend'] as $t): $w = $trendMax > 0 ? (int) round((int) $t['total'] / $trendMax * 100) : 0; ?>
                <tr>
                    <td><?= esc((string) $monthNames[$t['month']]) ?></td>
                    <td>
                        <?php if ($w > 0): ?>
                            <div style="background:#edf1f5; border-radius:3px; height:12px; overflow:hidden;" title="run=<?= (int) $t['total'] ?> bermasalah=<?= (int) $t['bad'] ?>">
                                <div style="width:<?= $w ?>%; height:100%; background:<?= (int) $t['bad'] > 0 ? '#e74c3c' : '#4a7ebb'; ?>"></div>
                            </div>
                        <?php else: ?>
                            <span style="color:var(--text-muted); font-size:.8rem;">—</span>
                        <?php endif; ?>
                    </td>
                    <td style="text-align:right;"><?= (int) $t['total'] ?></td>
                    <td style="text-align:right; color:#1e7e34;"><?= (int) $t['ok'] ?></td>
                    <td style="text-align:right; color:<?= (int) $t['bad'] > 0 ? '#c0392b;font-weight:bold;' : ''; ?>"><?= (int) $t['bad'] ?></td>
                    <td style="text-align:right;"><?= (int) $t['skipped'] ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </section>
    <p style="color:var(--text-muted); font-size:.78rem; margin:.5rem 0 0;">
        Batang merah = bulan dengan run bermasalah (GAGAL/ERROR). Skor unhealthy watchdog tidak tampil di sini —
        lihat badge STALE di halaman Monitor.
    </p>
</section>

<?= $this->endSection() ?>
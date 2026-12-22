<?php

namespace App\Controllers;

use App\Libraries\AuditLog;
use App\Libraries\BackupMonitorService;
use App\Libraries\DompdfRenderer;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;

/**
 * Panel Monitor Backup — log hasil cron sinkronisasi eksternal (read-only)
 * + laporan bulanan/triwulanan/tahunan (HTML siap-cetak & PDF), serta
 * pengelolaan job (label/ambang/toggle) khusus pemegang backup.manage.
 *
 * Pembagian peran mengikuti katalog permission:
 * - backup.view   : index, detail run, laporan layar/PDF.
 * - backup.manage : semua di atas + tambah/ubah job (saveJob).
 * Route memakai filter OR-comma; kontrol manage dicek ulang di saveJob
 * (pola HelpdeskController — filter route hanya gerbang kasar).
 *
 * Prinsip data (desain v3.1):
 * - job_key TERKUNCI setelah dibuat (kode master); tidak ada hapus job —
 *   riwayat run diurus prune retensi otomatis service.
 * - Periode laporan berbasis runs.created_at = waktu TERIMA oleh server
 *   (kebal jam/zona server pelapor).
 * - Tingkat keberhasilan = run OK ÷ run non-SKIP (SKIP tunggal = overlap
 *   lock wajar, dikeluarkan dari penyebut).
 */
class MonitorBackupController extends Controller
{
    private const TYPE_LABELS = [
        'bulanan'  => 'Bulanan',
        'triwulan' => 'Triwulanan',
        'tahunan'  => 'Tahunan',
    ];

    private const MONTH_NAMES = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    private const ROMAN = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV'];

    // ------------------------------------------------------------------ daftar

    public function index()
    {
        helper(['url', 'form']);

        $db        = Database::connect();
        $canManage = can('backup.manage');
        $overview  = BackupMonitorService::jobOverview();

        $history = $db->table('backup_runs r')
            ->select('r.id, r.job_id, r.status, r.fail_count, r.target_total, r.exit_code, r.note, r.source_host, r.started_at, r.finished_at, r.created_at, j.label AS job_label, j.job_key')
            ->join('backup_jobs j', 'j.id = r.job_id', 'left')
            ->orderBy('r.created_at', 'DESC')
            ->orderBy('r.id', 'DESC')
            ->limit(50)
            ->get()->getResultArray();

        $staleCount = 0;
        foreach ($overview as $job) {
            if ($job['is_stale']) {
                $staleCount++;
            }
        }

        return view('panel/monitor-backup/index', [
            'title'         => 'Monitor Backup — ' . app_name(),
            'activeMenu'    => 'monitor-backup',
            'jobs'          => $overview,
            'history'       => $history,
            'canManage'     => $canManage,
            'staleCount'    => $staleCount,
            'tokenSet'      => (string) env('backup.api.token') !== '',
            'retentionDays' => BackupMonitorService::retentionDays(),
            'endpointUrl'   => site_url('api/v1/backup/report'),
            'statusUrl'     => site_url('api/v1/backup/status'),
        ]);
    }

    // ------------------------------------------------------------- kelola job

    /**
     * POST job/simpan — tambah job baru (job_key wajib, unik, terkunci setelah
     * dibuat) atau perbarui label/ambang/toggle job existing. Hanya
     * backup.manage; audit backup.job.create/update.
     */
    public function saveJob()
    {
        helper(['url']);

        if (! can('backup.manage')) {
            return redirect()->to(site_url('panel'))
                ->with('error', 'Hanya pengelola Monitor Backup yang dapat menambah/mengubah job.');
        }

        $db     = Database::connect();
        $jobId  = (int) $this->request->getPost('job_id');
        $label  = mb_substr(trim((string) $this->request->getPost('label')), 0, 150);
        $stale  = (int) $this->request->getPost('stale_hours');
        $active = ((string) $this->request->getPost('is_active')) === '1' ? 1 : 0;
        $now    = date('Y-m-d H:i:s');

        if ($stale < 1 || $stale > 8760) {
            return redirect()->back()->withInput()
                ->with('error', 'Ambang stale harus antara 1 dan 8760 jam (1 tahun).');
        }

        if ($jobId > 0) {
            // ---- Edit: job_key TERKUNCi (kode master) — hanya label/ambang/toggle.
            $job = $db->table('backup_jobs')->where('id', $jobId)->get()->getRowArray();
            if ($job === null) {
                return redirect()->to(site_url('panel/monitor-backup'))
                    ->with('error', 'Job tidak ditemukan.');
            }
            if ($label === '') {
                $label = (string) $job['job_key'];
            }

            $db->table('backup_jobs')->where('id', $jobId)->update([
                'label'       => $label,
                'stale_hours' => $stale,
                'is_active'   => $active,
                'updated_at'  => $now,
            ]);

            AuditLog::record('backup.job.update', 'backup_job', $jobId, [
                'job_key'     => (string) $job['job_key'],
                'label'       => $label,
                'stale_hours' => $stale,
                'is_active'   => $active,
            ]);

            return redirect()->to(site_url('panel/monitor-backup'))
                ->with('success', 'Job "' . $label . '" diperbarui.');
        }

        // ---- Buat baru: job_key wajib, unik, pola sama dengan payload API.
        $jobKey = strtolower(trim((string) $this->request->getPost('job_key')));
        if (! preg_match('/^[a-z0-9][a-z0-9._-]{0,63}$/i', $jobKey)) {
            return redirect()->back()->withInput()
                ->with('error', 'Job key tidak valid — huruf/angka/titik/strip-underscore, maksimum 64 karakter.');
        }
        if ($db->table('backup_jobs')->where('job_key', $jobKey)->countAllResults() > 0) {
            return redirect()->back()->withInput()
                ->with('error', 'Job key "' . $jobKey . '" sudah dipakai — kunci unik dan terkunci setelah job dibuat.');
        }
        if ($label === '') {
            $label = $jobKey;
        }

        $db->table('backup_jobs')->insert([
            'job_key'     => $jobKey,
            'label'       => $label,
            'stale_hours' => $stale,
            'is_active'   => $active,
            'created_at'  => $now,
            'updated_at'  => $now,
        ]);
        $newId = (int) $db->insertID();

        AuditLog::record('backup.job.create', 'backup_job', $newId, [
            'job_key'     => $jobKey,
            'label'       => $label,
            'stale_hours' => $stale,
            'is_active'   => $active,
        ]);

        return redirect()->to(site_url('panel/monitor-backup'))
            ->with('success', 'Job "' . $jobKey . '" terdaftar. Watchdog memantaunya sejak registrasi meski belum ada report.');
    }

    // ------------------------------------------------------------------ detail

    public function show(int $id)
    {
        helper(['url']);

        $run = BackupMonitorService::findRun($id);
        if ($run === null) {
            throw PageNotFoundException::forPageNotFound('Run backup tidak ditemukan.');
        }

        $db      = Database::connect();
        $job     = $db->table('backup_jobs')->where('id', (int) $run['job_id'])->get()->getRowArray();
        $targets = BackupMonitorService::runTargets($id);

        return view('panel/monitor-backup/show', [
            'title'      => 'Run Backup #' . $id . ' — ' . app_name(),
            'activeMenu' => 'monitor-backup',
            'run'        => $run,
            'job'        => $job,
            'targets'    => $targets,
        ]);
    }

    // ----------------------------------------------------------------- laporan

    /** Laporan layar (HTML, siap dicetak browser). */
    public function report()
    {
        helper(['url']);

        $p      = $this->resolvePeriod();
        $report = $this->buildReportData($p);

        return view('panel/monitor-backup/report', [
            'title'      => 'Laporan Monitor Backup — ' . app_name(),
            'activeMenu' => 'monitor-backup',
            'p'          => $p,
            'report'     => $report,
            'typeLabels' => self::TYPE_LABELS,
            'monthNames' => self::MONTH_NAMES,
            'retentionDays' => BackupMonitorService::retentionDays(),
            'jobs'       => BackupMonitorService::jobOverview(),
        ]);
    }

    /**
     * Laporan PDF (DompdfRenderer A4 landscape; fallback halaman HTML bila
     * vendor dompdf tidak tersedia — tetap bisa dicetak via browser).
     * Audit backup.report.pdf.
     */
    public function reportPdf()
    {
        helper(['url']);

        $p      = $this->resolvePeriod();
        $report = $this->buildReportData($p);

        $instName = institution('institution_name', app_name());
        $title    = 'Laporan Monitor Backup ' . self::TYPE_LABELS[$p['type']] . ' — ' . $p['label'];
        $res      = DompdfRenderer::render(
            $this->buildReportHtml($p, $report, $instName),
            $title,
            $instName,
            $title,
            'a4 landscape'
        );

        AuditLog::record('backup.report.pdf', 'backup_monitor_report', null, [
            'type'     => $p['type'],
            'scope'    => $p['job_id'] === null ? 'all' : (string) $p['job_id'],
            'label'    => $p['label'],
            'fallback' => $res['fallback'] ? '1' : '0',
        ]);

        if ($res['isPdf']) {
            return $this->response
                ->setHeader('Content-Type', 'application/pdf')
                ->setHeader('Content-Disposition', 'attachment; filename="' . $this->reportSlug($p) . '.pdf"')
                ->setHeader('Content-Length', (string) strlen($res['output']))
                ->setHeader('Cache-Control', 'private, no-store')
                ->setBody($res['output']);
        }

        // Fallback: halaman HTML utuh (masih dapat dicetak via browser).
        return $this->response
            ->setHeader('Content-Type', 'text/html; charset=UTF-8')
            ->setHeader('Cache-Control', 'private, no-store')
            ->setBody($res['output']);
    }

    // ---------------------------------------------------------------- helper

    /**
     * Resolusi parameter periode dari query string (type/tahun/bulan/triwulan/
     * job) menjadi batas awal–akhir (berbasis waktu terima server) + label
     * manusia +.slug berkas.
     *
     * @return array<string,mixed>
     */
    private function resolvePeriod(): array
    {
        $r    = $this->request;
        $type = (string) ($r->getGet('type') ?? 'bulanan');
        if (! array_key_exists($type, self::TYPE_LABELS)) {
            $type = 'bulanan';
        }

        $nowYear = (int) date('Y');
        $year    = (int) ($r->getGet('tahun') ?? $nowYear);
        if ($year < 2000 || $year > $nowYear + 1) {
            $year = $nowYear;
        }

        $month = max(1, min(12, (int) ($r->getGet('bulan') ?? (int) date('n'))));

        $quarter = max(1, min(4, (int) ($r->getGet('triwulan') ?? (int) ceil((int) date('n') / 3))));

        // Cakupan job: 'all' (default) atau id job yang valid.
        $jobParam = trim((string) ($r->getGet('job') ?? 'all'));
        $jobId    = null;
        $jobKey   = '';
        $jobLabel = 'Semua job';
        if ($jobParam !== '' && $jobParam !== 'all' && ctype_digit($jobParam)) {
            $job = Database::connect()->table('backup_jobs')->where('id', (int) $jobParam)->get()->getRowArray();
            if ($job !== null) {
                $jobId    = (int) $job['id'];
                $jobKey   = (string) $job['job_key'];
                $jobLabel = (string) (($job['label'] ?? '') !== '' ? $job['label'] : $job['job_key']);
            }
        }

        // Batas periode + label manusia per jenis.
        if ($type === 'triwulan') {
            $mStart = ($quarter - 1) * 3 + 1;
            $mEnd   = $quarter * 3;
            $start  = sprintf('%04d-%02d-01 00:00:00', $year, $mStart);
            $end    = sprintf('%04d-%02d-%02d 23:59:59', $year, $mEnd, (int) date('t', mktime(0, 0, 0, $mEnd, 1, $year)));
            $label  = 'Triwulan ' . self::ROMAN[$quarter] . ' ' . $year . ' (' . self::MONTH_NAMES[$mStart] . '–' . self::MONTH_NAMES[$mEnd] . ')';
        } elseif ($type === 'tahunan') {
            $start = sprintf('%04d-01-01 00:00:00', $year);
            $end   = sprintf('%04d-12-31 23:59:59', $year);
            $label = 'Tahun ' . $year;
        } else {
            $start = sprintf('%04d-%02d-01 00:00:00', $year, $month);
            $end   = sprintf('%04d-%02d-%02d 23:59:59', $year, $month, (int) date('t', mktime(0, 0, 0, $month, 1, $year)));
            $label = self::MONTH_NAMES[$month] . ' ' . $year;
        }

        return [
            'type'     => $type,
            'year'     => $year,
            'month'    => $month,
            'quarter'  => $quarter,
            'job'      => $jobId === null ? 'all' : $jobId,
            'job_id'   => $jobId,
            'job_key'  => $jobKey,
            'jobLabel' => $jobLabel,
            'start'    => $start,
            'end'      => $end,
            'label'    => $label,
        ];
    }

    /**
     * Kumpulkan seluruh angka laporan untuk satu periode. Semua query berbasis
     * runs.created_at (waktu terima server); cakupan job opsional.
     *
     * @param array<string,mixed> $p
     *
     * @return array<string,mixed>
     */
    private function buildReportData(array $p): array
    {
        $db = Database::connect();

        // Closure cakupan periode(+job) pada builder alias 'r'.
        $scope = static function ($builder) use ($p) {
            $builder->where('r.created_at >=', $p['start'])->where('r.created_at <=', $p['end']);
            if ($p['job_id'] !== null) {
                $builder->where('r.job_id', $p['job_id']);
            }

            return $builder;
        };

        // ---- Hitungan status ----
        $counts = ['ok' => 0, 'failed' => 0, 'skipped' => 0, 'error' => 0];
        foreach ($scope($db->table('backup_runs r'))->select('r.status AS s, COUNT(*) AS c', false)->groupBy('r.status')->get()->getResultArray() as $row) {
            $counts[(string) $row['s']] = (int) $row['c'];
        }
        $totalRuns   = array_sum($counts);
        $nonSkip     = $totalRuns - $counts['skipped'];
        $successRate = $nonSkip > 0 ? round($counts['ok'] / $nonSkip * 100, 1) : null;

        // ---- Agregat target sinkronisasi ----
        $aggRow        = $scope($db->table('backup_runs r'))->select('COALESCE(SUM(r.target_total), 0) AS tt, COALESCE(SUM(r.fail_count), 0) AS tf', false)->get()->getRowArray();
        $targetTotal   = (int) ($aggRow['tt'] ?? 0);
        $targetFail    = (int) ($aggRow['tf'] ?? 0);

        // ---- Rekap per job ----
        $perJob = $scope($db->table('backup_runs r')->join('backup_jobs j', 'j.id = r.job_id', 'left'))
            ->select(
                "r.job_id AS job_id, COALESCE(NULLIF(j.label, ''), j.job_key) AS job_label,"
                . ' COUNT(*) AS total,'
                . " SUM(r.status = 'ok') AS ok, SUM(r.status = 'failed') AS failed,"
                . " SUM(r.status = 'skipped') AS skipped, SUM(r.status = 'error') AS errored,"
                . ' MAX(r.created_at) AS last_run',
                false
            )
            ->groupBy('r.job_id')
            ->orderBy('total', 'DESC')
            ->get()->getResultArray();
        foreach ($perJob as &$row) {
            $row['total'] = (int) $row['total'];
            $row['ok']    = (int) $row['ok'];
            $rate         = $row['total'] - (int) $row['skipped'];
            $row['rate']  = $rate > 0 ? round($row['ok'] / $rate * 100, 1) : null;
        }
        unset($row);

        // ---- Run bermasalah (failed/error), terbaru dulu, maks 100 ----
        $problemRuns = $scope($db->table('backup_runs r')->join('backup_jobs j', 'j.id = r.job_id', 'left'))
            ->select('r.id, r.created_at, r.status, r.fail_count, r.target_total, r.exit_code, r.note, r.source_host, COALESCE(NULLIF(j.label, \'\'), j.job_key) AS job_label', false)
            ->whereIn('r.status', ['failed', 'error'])
            ->orderBy('r.created_at', 'DESC')
            ->limit(100)
            ->get()->getResultArray();

        // ---- Peringkat target paling sering gagal (filter/urut/slice di PHP) ----
        $groups = $scope($db->table('backup_run_targets t')->join('backup_runs r', 'r.id = t.run_id', 'inner'))
            ->select(
                't.source_path AS source_path, COUNT(*) AS appearances,'
                . " SUM(t.status = 'fail') AS fails,"
                . " MAX(CASE WHEN t.status = 'fail' THEN r.created_at END) AS last_fail",
                false
            )
            ->groupBy('t.source_path')
            ->get()->getResultArray();
        $withFails = array_values(array_filter($groups, static fn (array $g): bool => (int) $g['fails'] > 0));
        usort($withFails, static function (array $a, array $b): int {
            return ((int) $b['fails'] <=> (int) $a['fails']) ?: ((int) $b['appearances'] <=> (int) $a['appearances']);
        });
        $topFails = array_slice($withFails, 0, 15);

        // ---- Tren 12 bulan tahun terpilih (khusus tampilan tahunan) ----
        $trendMap = [];
        foreach ($scope($db->table('backup_runs r'))
            ->select("DATE_FORMAT(r.created_at, '%Y-%m') AS m, COUNT(*) AS total, SUM(r.status = 'ok') AS ok, SUM(r.status IN ('failed', 'error')) AS bad, SUM(r.status = 'skipped') AS skipped", false)
            ->groupBy('m')
            ->get()->getResultArray() as $row) {
            $trendMap[(string) $row['m']] = $row;
        }
        $trend = [];
        for ($m = 1; $m <= 12; $m++) {
            $row      = $trendMap[sprintf('%04d-%02d', $p['year'], $m)] ?? null;
            $trend[]  = [
                'month'   => $m,
                'total'   => (int) ($row['total'] ?? 0),
                'ok'      => (int) ($row['ok'] ?? 0),
                'bad'     => (int) ($row['bad'] ?? 0),
                'skipped' => (int) ($row['skipped'] ?? 0),
            ];
        }

        return [
            'counts'      => $counts,
            'totalRuns'   => $totalRuns,
            'nonSkip'     => $nonSkip,
            'successRate' => $successRate,
            'targetTotal' => $targetTotal,
            'targetFail'  => $targetFail,
            'perJob'      => $perJob,
            'problemRuns' => $problemRuns,
            'topFails'    => $topFails,
            'trend'       => $trend,
        ];
    }

    /** Nama berkas PDF tanpa ekstensi (aman ASCII/hostname). */
    private function reportSlug(array $p): string
    {
        $base = 'Laporan-Backup-' . self::TYPE_LABELS[$p['type']];
        if ($p['type'] === 'bulanan') {
            $base .= '-' . $p['year'] . '-' . sprintf('%02d', $p['month']);
        } elseif ($p['type'] === 'triwulan') {
            $base .= '-' . $p['year'] . '-Q' . $p['quarter'];
        } else {
            $base .= '-' . $p['year'];
        }
        if ($p['job_id'] !== null) {
            $base .= '-' . preg_replace('/[^A-Za-z0-9._-]/', '-', $p['job_key'] !== '' ? $p['job_key'] : 'job' . $p['job_id']);
        }

        return $base;
    }

    /**
     * HTML mandiri untuk Dompdf (inline CSS, tabel sederhana — andal dirender
     * dompdf maupun dicetak browser saat fallback).
     *
     * @param array<string,mixed> $p
     * @param array<string,mixed> $report
     */
    private function buildReportHtml(array $p, array $report, string $instName): string
    {
        $e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

        $generated = date('d/m/Y H:i');
        $tz        = date_default_timezone_get();
        $c         = $report['counts'];

        $css = 'body{font-family:DejaVu Sans,sans-serif;font-size:10pt;color:#111;margin:24px}'
            . 'h1{font-size:15pt;text-align:center;margin:0 0 2px}h2{font-size:12pt;text-align:center;margin:0 0 10px}'
            . '.kop{text-align:center;margin-bottom:14px}.kop .inst{font-size:13pt;font-weight:bold;text-transform:uppercase}'
            . '.kop .sub{font-size:9pt;color:#444}'
            . 'table{border-collapse:collapse;width:100%;margin:8px 0 16px}th,td{border:1px solid #999;padding:4px 7px;font-size:9pt;text-align:left;vertical-align:top}'
            . 'th{background:#eee}td.n,th.n{text-align:right;white-space:nowrap}'
            . 'h3{font-size:11pt;margin:16px 0 4px;border-bottom:1px solid #999;padding-bottom:2px}'
            . '.foot{font-size:8pt;color:#555;margin-top:14px;border-top:1px solid #bbb;padding-top:6px}'
            . '.muted{color:#555}';

        $html = '<!doctype html><html lang="id"><head><meta charset="utf-8"><title>' . $e($p['label']) . '</title><style>' . $css . '</style></head><body>';

        // ---- Kop + judul ----
        $html .= '<div class="kop"><div class="inst">' . $e($instName) . '</div>'
            . '<div class="sub">Laporan Monitor Backup — cron sinkronisasi data eksternal</div></div>'
            . '<h1>LAPORAN MONITOR BACKUP ' . $e(mb_strtoupper(self::TYPE_LABELS[$p['type']])) . '</h1>'
            . '<h2>Periode: ' . $e($p['label']) . ' &nbsp;·&nbsp; Cakupan: ' . $e($p['jobLabel']) . '</h2>';

        // ---- Ringkasan ----
        $rateTxt = $report['successRate'] !== null ? number_format((float) $report['successRate'], 1, ',', '.') . '%' : '—';
        $html   .= '<h3>Ringkasan</h3><table>'
            . '<tr><th>Item</th><th class="n">Nilai</th></tr>'
            . '<tr><td>Total run diterima</td><td class="n">' . (int) $report['totalRuns'] . '</td></tr>'
            . '<tr><td>Run OK</td><td class="n">' . $c['ok'] . '</td></tr>'
            . '<tr><td>Run GAGAL (target gagal)</td><td class="n">' . $c['failed'] . '</td></tr>'
            . '<tr><td>Run ERROR (berhenti dengan galat)</td><td class="n">' . $c['error'] . '</td></tr>'
            . '<tr><td>Run SKIP (overlap lock, bukan kegagalan)</td><td class="n">' . $c['skipped'] . '</td></tr>'
            . '<tr><td>Tingkat keberhasilan (OK ÷ run non-skip)</td><td class="n">' . $rateTxt . '</td></tr>'
            . '<tr><td>Target sinkronisasi (jumlah percobaan)</td><td class="n">' . (int) $report['targetTotal'] . '</td></tr>'
            . '<tr><td>Target gagal</td><td class="n">' . (int) $report['targetFail'] . '</td></tr>'
            . '</table>';

        // ---- Rekap per job ----
        $html .= '<h3>Rekap per Job</h3>';
        if ($report['perJob'] === []) {
            $html .= '<p class="muted">Tidak ada run pada periode ini.</p>';
        } else {
            $html .= '<table><tr><th>Job</th><th class="n">Run</th><th class="n">OK</th><th class="n">GAGAL</th><th class="n">ERROR</th><th class="n">SKIP</th><th class="n">% OK*</th><th>Run terakhir</th></tr>';
            foreach ($report['perJob'] as $row) {
                $html .= '<tr><td>' . $e($row['job_label']) . '</td><td class="n">' . $row['total'] . '</td><td class="n">' . $row['ok'] . '</td><td class="n">' . $row['failed'] . '</td><td class="n">' . $row['errored'] . '</td><td class="n">' . $row['skipped'] . '</td><td class="n">' . ($row['rate'] !== null ? number_format((float) $row['rate'], 1, ',', '.') : '—') . '</td><td>' . $e($row['last_run']) . '</td></tr>';
            }
            $html .= '</table><p class="muted">* OK ÷ (run − skip).</p>';
        }

        // ---- Run bermasalah ----
        $html .= '<h3>Run Bermasalah (GAGAL/ERROR)</h3>';
        $problems = $report['problemRuns'];
        if ($problems === []) {
            $html .= '<p class="muted">Tidak ada run bermasalah pada periode ini.</p>';
        } else {
            $shown = array_slice($problems, 0, 40);
            $html .= '<table><tr><th>Waktu terima</th><th>Job</th><th>Status</th><th class="n">Gagal/Total</th><th class="n">Exit</th><th>Catatan</th></tr>';
            foreach ($shown as $row) {
                $html .= '<tr><td>' . $e($row['created_at']) . '</td><td>' . $e($row['job_label']) . '</td><td>' . $e($row['status'] === 'error' ? 'ERROR' : 'GAGAL') . '</td><td class="n">' . (int) $row['fail_count'] . '/' . (int) $row['target_total'] . '</td><td class="n">' . ($row['exit_code'] !== null ? (int) $row['exit_code'] : '—') . '</td><td>' . $e(mb_substr((string) $row['note'], 0, 90)) . '</td></tr>';
            }
            $html .= '</table>';
            if (count($problems) > count($shown)) {
                $html .= '<p class="muted">Ditampilkan ' . count($shown) . ' teratas dari ' . count($problems) . ' run bermasalah — buka panel untuk lengkapnya.</p>';
            }
        }

        // ---- Peringkat target gagal ----
        $html .= '<h3>Target Paling Sering Gagal</h3>';
        if ($report['topFails'] === []) {
            $html .= '<p class="muted">Tidak ada target gagal pada periode ini.</p>';
        } else {
            $html .= '<table><tr><th>Path sumber</th><th class="n">Percobaan</th><th class="n">Gagal</th><th class="n">% Gagal</th><th>Gagal terakhir</th></tr>';
            foreach ($report['topFails'] as $g) {
                $pct = (int) $g['appearances'] > 0 ? round((int) $g['fails'] / (int) $g['appearances'] * 100, 1) : 0.0;
                $html .= '<tr><td>' . $e($g['source_path']) . '</td><td class="n">' . (int) $g['appearances'] . '</td><td class="n">' . (int) $g['fails'] . '</td><td class="n">' . number_format((float) $pct, 1, ',', '.') . '</td><td>' . $e($g['last_fail'] ?? '—') . '</td></tr>';
            }
            $html .= '</table>';
        }

        // ---- Tren bulanan ----
        $html .= '<h3>Tren Bulanan ' . (int) $p['year'] . '</h3>'
            . '<table><tr><th>Bulan</th><th class="n">Run</th><th class="n">OK</th><th class="n">Bermasalah</th><th class="n">SKIP</th></tr>';
        foreach ($report['trend'] as $t) {
            $html .= '<tr><td>' . $e(self::MONTH_NAMES[$t['month']]) . '</td><td class="n">' . $t['total'] . '</td><td class="n">' . $t['ok'] . '</td><td class="n">' . $t['bad'] . '</td><td class="n">' . $t['skipped'] . '</td></tr>';
        }
        $html .= '</table>';

        // ---- Kakinya ----
        $html .= '<div class="foot">Periode berbasis waktu terima laporan oleh server aplikasi (' . $e($tz)
            . '); jam server pelapor tidak dipakai. Retensi run: ' . BackupMonitorService::retentionDays()
            . ' hari. Dibuat ' . $e($generated) . ' oleh ' . $e(app_name()) . ' — Monitor Backup.</div>';

        return $html . '</body></html>';
    }
}
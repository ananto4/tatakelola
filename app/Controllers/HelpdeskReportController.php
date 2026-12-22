<?php

namespace App\Controllers;

use App\Models\HelpdeskTicketModel;
use CodeIgniter\Controller;
use Config\Database;

/**
 * Laporan Helpdesk / Insiden TI — khusus Pengelola (helpdesk.manage).
 *
 * Agregasi tiket untuk periode bulanan, triwulanan, dan tahunan:
 * - Kartu ringkasan: tiket masuk (dibuat pada periode), selesai pada
 *   periode (resolved_at pada periode), backlog saat ini, dibatalkan, dan
 *   rata-rata waktu penyelesaian.
 * - Tabel dimensi (cohort tiket yang DIBUAT pada periode): kategori,
 *   prioritas, status akhir, PIC, dan 10 pemohon terbanyak.
 * - Tren: per bulan (12 bulan / bulan dalam triwulan) atau per tahun
 *   (5 tahun terakhir untuk laporan tahunan).
 *
 * Waktu penyelesaian memakai kolom resolved_at (migrasi 000089; backfill
 * dari updated_at untuk tiket lama). Tanpa approval — laporan baca-saja.
 */
class HelpdeskReportController extends Controller
{
    private const TYPES = ['bulanan', 'triwulan', 'tahunan'];

    private const MONTH_NAMES = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    private const QUARTER_ROMAN = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV'];

    public function index()
    {
        helper(['url']);

        $deny = $this->requireManage();
        if ($deny !== null) {
            return $deny;
        }

        [$type, $year, $month, $quarter] = $this->resolvePeriod();
        [$start, $end]                    = $this->periodRange($type, $year, $month, $quarter);

        $report = $this->buildReport($type, $year, $month, $quarter, $start, $end);

        return view('panel/helpdesk/report', [
            'title'         => 'Laporan Helpdesk — Tata Kelola',
            'pageHeading'   => 'Laporan Helpdesk / Insiden TI',
            'activeMenu'    => 'helpdesk_report',
            'type'          => $type,
            'year'          => $year,
            'month'         => $month,
            'quarter'       => $quarter,
            'periodLabel'   => $this->periodLabel($type, $year, $month, $quarter),
            'monthNames'    => self::MONTH_NAMES,
            'summary'       => $report['summary'],
            'trend'         => $report['trend'],
            'categories'    => $report['categories'],
            'priorities'    => $report['priorities'],
            'statuses'      => $report['statuses'],
            'pics'          => $report['pics'],
            'topRequesters' => $report['topRequesters'],
        ]);
    }

    // ==================================================================
    // Periode
    // ==================================================================

    /** @return array{0:string,1:int,2:int,3:int} type, tahun, bulan, triwulan (tervalidasi). */
    private function resolvePeriod(): array
    {
        $type = strtolower(trim((string) ($this->request->getGet('type') ?? 'bulanan')));
        if (! in_array($type, self::TYPES, true)) {
            $type = 'bulanan';
        }

        $year = (int) ($this->request->getGet('tahun') ?? date('Y'));
        if ($year < 2000 || $year > 2100) {
            $year = (int) date('Y');
        }

        $month = (int) ($this->request->getGet('bulan') ?? date('n'));
        if ($month < 1 || $month > 12) {
            $month = (int) date('n');
        }

        $quarter = (int) ($this->request->getGet('triwulan') ?? (int) ceil((int) date('n') / 3));
        if ($quarter < 1 || $quarter > 4) {
            $quarter = (int) ceil((int) date('n') / 3);
        }

        return [$type, $year, $month, $quarter];
    }

    /** @return array{0:string,1:string} batas periode inklusif (Y-m-d H:i:s). */
    private function periodRange(string $type, int $year, int $month, int $quarter): array
    {
        if ($type === 'tahunan') {
            return [$year . '-01-01 00:00:00', $year . '-12-31 23:59:59'];
        }

        $startMonth = $type === 'triwulan' ? ($quarter - 1) * 3 + 1 : $month;
        $endMonth   = $startMonth + ($type === 'triwulan' ? 2 : 0);

        $start = date('Y-m-d', mktime(0, 0, 0, $startMonth, 1, $year));
        $end   = date('Y-m-d', mktime(0, 0, 0, $endMonth, (int) date('t', mktime(0, 0, 0, $endMonth, 1, $year)), $year));

        return [$start . ' 00:00:00', $end . ' 23:59:59'];
    }

    private function periodLabel(string $type, int $year, int $month, int $quarter): string
    {
        if ($type === 'tahunan') {
            return 'Tahun ' . $year;
        }
        if ($type === 'triwulan') {
            $first = ($quarter - 1) * 3 + 1;

            return 'Triwulan ' . self::QUARTER_ROMAN[$quarter] . ' ' . $year
                . ' (' . self::MONTH_NAMES[$first] . '–' . self::MONTH_NAMES[$first + 2] . ')';
        }

        return self::MONTH_NAMES[$month] . ' ' . $year;
    }

    // ==================================================================
    // Agregasi
    // ==================================================================

    /**
     * Susun seluruh data laporan.
     *
     * @return array<string,mixed>
     */
    private function buildReport(string $type, int $year, int $month, int $quarter, string $start, string $end): array
    {
        $db = Database::connect();

        // ---- Kartu ringkasan ----
        $masuk = (int) $db->table('helpdesk_tickets')
            ->where('created_at >=', $start)->where('created_at <=', $end)
            ->countAllResults();

        $done = $db->table('helpdesk_tickets')
            ->select('COUNT(*) AS jml, AVG(TIMESTAMPDIFF(MINUTE, created_at, resolved_at)) AS avg_min', false)
            ->whereIn('status', [HelpdeskTicketModel::STATUS_SELESAI, HelpdeskTicketModel::STATUS_DITUTUP])
            ->where('resolved_at >=', $start)->where('resolved_at <=', $end)
            ->get()->getRowArray();
        $resolved = (int) ($done['jml'] ?? 0);
        $avgMin   = isset($done['avg_min']) && $done['avg_min'] !== null ? (float) $done['avg_min'] : null;

        $backlog = (int) $db->table('helpdesk_tickets')
            ->whereIn('status', HelpdeskTicketModel::OPEN_STATUSES)
            ->countAllResults();

        $cancelled = (int) $db->table('helpdesk_tickets')
            ->where('status', HelpdeskTicketModel::STATUS_DIBATALKAN)
            ->where('created_at >=', $start)->where('created_at <=', $end)
            ->countAllResults();

        $summary = [
            'masuk'     => $masuk,
            'resolved'  => $resolved,
            'backlog'   => $backlog,
            'cancelled' => $cancelled,
            'avgLabel'  => $this->formatDuration($avgMin),
        ];

        // ---- Tabel dimensi (cohort tiket dibuat pada periode) ----
        $categories    = $this->dimensionRows($db, 'category', $start, $end, HelpdeskTicketModel::KATEGORI);
        $priorities    = $this->dimensionRows($db, 'priority', $start, $end, HelpdeskTicketModel::PRIORITIES);
        $statuses      = $this->dimensionRows($db, 'status', $start, $end, HelpdeskTicketModel::STATUS_LABELS);
        $pics          = $this->picRows($db, $start, $end);
        $topRequesters = $this->topRequesterRows($db, $start, $end);

        // ---- Tren ----
        $trend = $type === 'tahunan'
            ? $this->yearTrend($db, $year)
            : $this->monthTrend($db, $type, $year, $quarter, $start, $end);

        return [
            'summary'       => $summary,
            'categories'    => $categories,
            'priorities'    => $priorities,
            'statuses'      => $statuses,
            'pics'          => $pics,
            'topRequesters' => $topRequesters,
            'trend'         => $trend,
        ];
    }

    /**
     * Agregasi cohort per satu dimensi: jumlah, selesai (resolved_at terisi),
     * belum, persen selesai, dan rata-rata waktu penyelesaian.
     *
     * @param array<string,string> $labels
     * @return list<array<string,mixed>>
     */
    private function dimensionRows($db, string $col, string $start, string $end, array $labels): array
    {
        $rows = $db->table('helpdesk_tickets')
            ->select(
                $col . ' AS k, COUNT(*) AS jml, '
                . 'SUM(resolved_at IS NOT NULL) AS selesai, '
                . 'AVG(CASE WHEN resolved_at IS NOT NULL THEN TIMESTAMPDIFF(MINUTE, created_at, resolved_at) END) AS avg_min',
                false
            )
            ->where('created_at >=', $start)->where('created_at <=', $end)
            ->groupBy($col)
            ->orderBy('jml', 'DESC', false)
            ->get()->getResultArray();

        $out = [];
        foreach ($rows as $r) {
            $jml     = (int) $r['jml'];
            $selesai = (int) $r['selesai'];
            $avg     = $r['avg_min'] !== null ? (float) $r['avg_min'] : null;
            $out[]   = [
                'label'    => $labels[(string) $r['k']] ?? (string) $r['k'],
                'jml'      => $jml,
                'selesai'  => $selesai,
                'belum'    => $jml - $selesai,
                'pct'      => $jml > 0 ? round($selesai / $jml * 100, 1) : 0.0,
                'avgLabel' => $this->formatDuration($avg),
            ];
        }

        return $out;
    }

    /** Rekap per PIC penanganan (assigned_employee_id; NULL = belum ditugaskan). */
    private function picRows($db, string $start, string $end): array
    {
        $rows = $db->table('helpdesk_tickets t')
            ->select(
                't.assigned_employee_id AS pic_id, COUNT(*) AS jml, '
                . 'SUM(t.resolved_at IS NOT NULL) AS selesai, '
                . 'AVG(CASE WHEN t.resolved_at IS NOT NULL THEN TIMESTAMPDIFF(MINUTE, t.created_at, t.resolved_at) END) AS avg_min, '
                . 'e.full_name AS nama',
                false
            )
            ->join('employees e', 'e.id = t.assigned_employee_id', 'left')
            ->where('t.created_at >=', $start)->where('t.created_at <=', $end)
            ->groupBy('t.assigned_employee_id, e.full_name')
            ->orderBy('jml', 'DESC', false)
            ->get()->getResultArray();

        $out = [];
        foreach ($rows as $r) {
            $jml     = (int) $r['jml'];
            $selesai = (int) $r['selesai'];
            $avg     = $r['avg_min'] !== null ? (float) $r['avg_min'] : null;
            $nama    = trim((string) ($r['nama'] ?? ''));
            $out[]   = [
                'label'    => $nama !== '' ? $nama : 'Belum ditugaskan',
                'jml'      => $jml,
                'selesai'  => $selesai,
                'belum'    => $jml - $selesai,
                'pct'      => $jml > 0 ? round($selesai / $jml * 100, 1) : 0.0,
                'avgLabel' => $this->formatDuration($avg),
            ];
        }

        return $out;
    }

    /** 10 pemohon tiket terbanyak pada periode (nama pegawai/username). */
    private function topRequesterRows($db, string $start, string $end): array
    {
        $rows = $db->table('helpdesk_tickets t')
            ->select('t.created_by, COUNT(*) AS jml, COALESCE(NULLIF(e.full_name, \'\'), u.username) AS nama', false)
            ->join('users u', 'u.id = t.created_by', 'left')
            ->join('employees e', 'e.id = u.employee_id', 'left')
            ->where('t.created_at >=', $start)->where('t.created_at <=', $end)
            ->groupBy('t.created_by, e.full_name, u.username')
            ->orderBy('jml', 'DESC', false)
            ->limit(10)
            ->get()->getResultArray();

        $out = [];
        foreach ($rows as $r) {
            $nama = trim((string) ($r['nama'] ?? ''));
            $out[] = [
                'label' => $nama !== '' ? $nama : ('Pengguna #' . (int) $r['created_by']),
                'jml'   => (int) $r['jml'],
            ];
        }

        return $out;
    }

    /** Tren per bulan (bulanan: 12 bulan; triwulan: 3 bulan triwulan). */
    private function monthTrend($db, string $type, int $year, int $quarter, string $start, string $end): array
    {
        $months = $type === 'triwulan'
            ? range(($quarter - 1) * 3 + 1, ($quarter - 1) * 3 + 3)
            : range(1, 12);

        $masuk      = $this->monthlyCounts($db, 'created_at', $start, $end, false);
        $selesaiMap = $this->monthlyCounts($db, 'resolved_at', $start, $end, true);

        $out = [];
        foreach ($months as $m) {
            $key     = sprintf('%04d-%02d', $year, $m);
            $selesai = $selesaiMap[$key] ?? ['jml' => 0, 'avg_min' => null];
            $avg     = $selesai['avg_min'] !== null ? (float) $selesai['avg_min'] : null;
            $out[]   = [
                'label'    => self::MONTH_NAMES[$m],
                'masuk'    => $masuk[$key]['jml'] ?? 0,
                'selesai'  => $selesai['jml'],
                'avgLabel' => $this->formatDuration($avg),
            ];
        }

        return $out;
    }

    /** @return array<string,array{jml:int,avg_min:mixed}> key 'YYYY-MM'. */
    private function monthlyCounts($db, string $col, string $start, string $end, bool $withAvg): array
    {
        $select = "DATE_FORMAT({$col}, '%Y-%m') AS m, COUNT(*) AS jml"
            . ($withAvg ? ', AVG(TIMESTAMPDIFF(MINUTE, created_at, resolved_at)) AS avg_min' : '');

        $builder = $db->table('helpdesk_tickets')
            ->select($select, false)
            ->where($col . ' >=', $start)
            ->where($col . ' <=', $end);
        if ($withAvg) {
            $builder->whereIn('status', [HelpdeskTicketModel::STATUS_SELESAI, HelpdeskTicketModel::STATUS_DITUTUP]);
        }

        $out = [];
        foreach ($builder->groupBy('m')->get()->getResultArray() as $r) {
            $out[(string) $r['m']] = ['jml' => (int) $r['jml'], 'avg_min' => $r['avg_min'] ?? null];
        }

        return $out;
    }

    /** Tren 5 tahun terakhir (tahun terpilih + 4 tahun sebelumnya). */
    private function yearTrend($db, int $year): array
    {
        $start = ($year - 4) . '-01-01 00:00:00';
        $end   = $year . '-12-31 23:59:59';

        $masukMap = [];
        foreach ($db->table('helpdesk_tickets')
            ->select('YEAR(created_at) AS y, COUNT(*) AS jml', false)
            ->where('created_at >=', $start)->where('created_at <=', $end)
            ->groupBy('y')->get()->getResultArray() as $r) {
            $masukMap[(int) $r['y']] = (int) $r['jml'];
        }

        $selesaiMap = [];
        foreach ($db->table('helpdesk_tickets')
            ->select('YEAR(resolved_at) AS y, COUNT(*) AS jml, AVG(TIMESTAMPDIFF(MINUTE, created_at, resolved_at)) AS avg_min', false)
            ->whereIn('status', [HelpdeskTicketModel::STATUS_SELESAI, HelpdeskTicketModel::STATUS_DITUTUP])
            ->where('resolved_at >=', $start)->where('resolved_at <=', $end)
            ->groupBy('y')->get()->getResultArray() as $r) {
            $selesaiMap[(int) $r['y']] = ['jml' => (int) $r['jml'], 'avg_min' => $r['avg_min'] ?? null];
        }

        $out = [];
        for ($y = $year - 4; $y <= $year; $y++) {
            $s       = $selesaiMap[$y] ?? ['jml' => 0, 'avg_min' => null];
            $avg     = $s['avg_min'] !== null ? (float) $s['avg_min'] : null;
            $out[]   = [
                'label'    => (string) $y,
                'masuk'    => $masukMap[$y] ?? 0,
                'selesai'  => $s['jml'],
                'avgLabel' => $this->formatDuration($avg),
            ];
        }

        return $out;
    }

    // ==================================================================
    // Helper
    // ==================================================================

    /** Format durasi menit → teks Indonesia ("2 jam 30 menit", "3 hari", ...). */
    private function formatDuration(?float $minutes): string
    {
        if ($minutes === null || $minutes < 0) {
            return '—';
        }
        $m = (int) round($minutes);
        if ($m < 60) {
            return $m . ' menit';
        }
        $h = intdiv($m, 60);
        if ($h < 24) {
            return $h . ' jam' . ($m % 60 > 0 ? ' ' . ($m % 60) . ' menit' : '');
        }
        $d = intdiv($h, 24);

        return $d . ' hari' . ($h % 24 > 0 ? ' ' . ($h % 24) . ' jam' : '');
    }

    /** Menolak non-Pengelola: kembalikan respons redirect (null bila berhak). */
    private function requireManage(): ?\CodeIgniter\HTTP\RedirectResponse
    {
        if (can('helpdesk.manage')) {
            return null;
        }

        return redirect()->to(site_url('panel'))->with('error', 'Anda tidak berhak membuka laporan helpdesk.');
    }
}
<?php

namespace App\Libraries;

use App\Models\EmployeeModel;
use Config\Database;

/**
 * Layanan SAKIP: snapshot pegawai, target bulanan, agregasi otomatis,
 * dan rekap. Semua logika pengisian/verifikasi dipakai SakipController.
 *
 * Aturan agregasi (per metode IKU):
 *   sum     — realisasi periode = jumlah realisasi bulanan terverifikasi
 *   average — rata-rata realisasi bulanan terverifikasi
 *   latest  — realisasi bulan terakhir yang terverifikasi (posisi akhir)
 * Persentase capaian = realisasi / target periode × 100, dihitung
 * saat tampil (tidak disimpan). Bulan tanpa laporan = "Belum lapor"
 * dan tidak ikut agregasi (tidak diperlakukan sebagai 0).
 */
class SakipService
{
    public const AGGREGATIONS = ['sum', 'average', 'latest', 'ratio'];

    public const AGGREGATION_LABELS = [
        'sum'     => 'Jumlah (sum)',
        'average' => 'Rata-rata (average)',
        'latest'  => 'Nilai terakhir (latest)',
        'ratio'   => 'Rasio dua komponen (Σ komponen / Σ nilai × 100%)',
    ];

    public const MONTH_NAMES = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    /**
     * Snapshot satu pegawai untuk PIC/verifikator.
     *
     * @return array{id:?int,name:?string,nip:?string}
     */
    public function employeeSnapshot(?int $employeeId): array
    {
        if (! $employeeId) {
            return ['id' => null, 'name' => null, 'nip' => null];
        }

        $row = Database::connect()->table('employees')
            ->select('id, nip, full_name, front_title, back_title')
            ->where('id', $employeeId)
            ->get()->getRowArray();

        if (! $row) {
            return ['id' => null, 'name' => null, 'nip' => null];
        }

        return [
            'id'   => (int) $row['id'],
            'name' => (new EmployeeModel())->formatDisplayName($row),
            'nip'  => (string) ($row['nip'] ?? ''),
        ];
    }

    /** Daftar pegawai aktif untuk dropdown PIC/verifikator. */
    public function activeEmployees(): array
    {
        $model = new EmployeeModel();
        $rows  = Database::connect()->table('employees e')
            ->select('e.id, e.nip, e.full_name, e.front_title, e.back_title, p.name AS position_name')
            ->join('positions p', 'p.id = e.position_id', 'left')
            ->where('e.is_active', 1)
            ->orderBy('e.full_name', 'ASC')
            ->get()->getResultArray();

        foreach ($rows as &$r) {
            $r['display_name'] = $model->formatDisplayName($r);
        }
        unset($r);

        return $rows;
    }

    /**
     * Target bulan tertentu untuk satu baris target PK:
     * bulanan eksplisit bila ada, selain itu target_year/12.
     */
    public function monthTarget(int $targetId, float $targetYear, int $month): float
    {
        $row = Database::connect()->table('sakip_indicator_monthly_targets')
            ->where('target_id', $targetId)
            ->where('month', $month)
            ->get()->getRowArray();

        if ($row) {
            return (float) $row['target_value'];
        }

        return $targetYear / 12;
    }

    /** Daftar bulan 1..12 beserta target (untuk display form PK). */
    public function monthlyTargets(int $targetId): array
    {
        $db   = Database::connect();
        $rows = $db->table('sakip_indicator_monthly_targets')
            ->where('target_id', $targetId)
            ->get()->getResultArray();

        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['month']] = (float) $r['target_value'];
        }

        return $out;
    }

    /**
     * Periode pengumpulan untuk (tahun,bulan); null bila belum dibuat.
     */
    public function collectionPeriod(int $year, int $month): ?array
    {
        $row = Database::connect()->table('sakip_collection_periods')
            ->where('period_year', $year)
            ->where('period_month', $month)
            ->get()->getRowArray();

        return $row ?: null;
    }

    /** Apakah bulan ini boleh diisi PIC sekarang? */
    public function isPeriodOpen(int $year, int $month): bool
    {
        $period = $this->collectionPeriod($year, $month);
        if ($period === null || (string) $period['status'] !== 'open') {
            return false;
        }
        $today = date('Y-m-d');
        if (! empty($period['opens_on']) && $today < (string) $period['opens_on']) {
            return false;
        }
        if (! empty($period['deadline']) && $today > (string) $period['deadline']) {
            return false;
        }

        return true;
    }

    /**
     * Agregasi realisasi bulanan TERVERIFIKASI untuk satu target
     * dalam rentang bulan (untuk triwulan/tahunan).
     *
     * @return array{value:?float,count:int,months:list<int>}
     */
    public function aggregate(int $targetId, string $method, int $year, array $months): array
    {
        $rows = Database::connect()->table('sakip_achievements')
            ->select('period_month, realization_value, component_value')
            ->where('target_id', $targetId)
            ->where('period_year', $year)
            ->whereIn('period_month', $months)
            ->where('status', 'verified')
            ->orderBy('period_month', 'ASC')
            ->get()->getResultArray();

        $values = [];
        $components = [];
        $seen   = [];
        foreach ($rows as $r) {
            if ($r['realization_value'] === null) {
                continue;
            }
            $values[] = (float) $r['realization_value'];
            $components[] = $r['component_value'] !== null ? (float) $r['component_value'] : 0.0;
            $seen[]   = (int) $r['period_month'];
        }

        if ($values === []) {
            return ['value' => null, 'count' => 0, 'months' => [], 'numerator' => null, 'denominator' => null];
        }

        // Rasio: Σ komponen / Σ nilai × 100 (re-agregasi berbobot; bukan
        // rata-rata persentase bulanan). Penyebut total 0 → null.
        if ($method === 'ratio') {
            $denominator = array_sum($values);
            $numerator   = array_sum($components);
            if ($denominator <= 0.0) {
                return ['value' => null, 'count' => count($values), 'months' => $seen, 'numerator' => $numerator, 'denominator' => $denominator];
            }
            return ['value' => $numerator / $denominator * 100, 'count' => count($values), 'months' => $seen, 'numerator' => $numerator, 'denominator' => $denominator];
        }

        $value = match ($method) {
            'average' => array_sum($values) / count($values),
            'latest'  => $values[count($values) - 1],
            default   => array_sum($values), // sum
        };

        return ['value' => $value, 'count' => count($values), 'months' => $seen, 'numerator' => null, 'denominator' => null];
    }

    /**
     * Target agregat untuk rentang bulan: jumlah target bulanan
     * (untuk average/latest target tetap tahunan pada rekap tahunan;
     * untuk rekap triwulanan pemanggil memakai proporsi).
     *
     * @param list<int> $months
     */
    public function periodTarget(int $targetId, float $targetYear, array $months): float
    {
        $sum = 0.0;
        foreach ($months as $m) {
            $sum += $this->monthTarget($targetId, $targetYear, (int) $m);
        }

        return $sum;
    }

    /** Persentase capaian (null bila target 0/tidak ada). */
    public function percentage(?float $realization, ?float $target): ?float
    {
        if ($realization === null || $target === null || $target == 0.0) {
            return null;
        }

        return $realization / $target * 100;
    }

    /** Format angka untuk tampilan (tanpa ribuan berlebihan). */
    public function fmt(?float $value): string
    {
        if ($value === null) {
            return '-';
        }

        // Bilangan bulat ditampilkan tanpa desimal; selain itu 2 desimal
        // dengan pemisah ribuan Bahasa Indonesia.
        if (abs($value - round($value)) < 0.00005) {
            return number_format($value, 0, ',', '.');
        }

        return number_format($value, 2, ',', '.');
    }

    /** Nama bulan untuk tampilan form periode. */
    public function monthLabel(int $month): string
    {
        return self::MONTH_NAMES[$month] ?? (string) $month;
    }

    /**
     * Rekap satu Perjanjian Kinerja untuk satu rentang bulan
     * (mis. [1,2,3] triwulanan atau [1..12] tahunan).
     *
     * @param list<int> $months
     * @return list<array<string,mixed>> baris rekap per target
     */
    public function recapRows(int $agreementId, array $months): array
    {
        $db = Database::connect();

        $targets = $db->table('sakip_indicator_targets t')
            ->select('t.*, g.code AS goal_code_current, g.title AS goal_title_current')
            ->join('sakip_strategic_goals g', 'g.id = t.strategic_goal_id', 'left')
            ->where('t.agreement_id', $agreementId)
            ->orderBy('t.code_snapshot', 'ASC')
            ->get()->getResultArray();

        $rows = [];
        foreach ($targets as $t) {
            $method   = (string) ($t['aggregation_snapshot'] ?? 'sum');
            $agg      = $this->aggregate((int) $t['id'], $method, (int) ($this->agreementYear($agreementId) ?? date('Y')), $months);
            $targetYr = (float) ($t['target_year'] ?? 0);
            $isAnnual = count($months) === 12;

            // Target periode: tahunan penuh bila 12 bulan; selain itu
            // jumlah target bulanan pada rentang tersebut. Untuk
            // average/latest pada rentang parsial target tetap jumlah
            // bulanan agar % sebanding.
            $periodTarget = $isAnnual
                ? $targetYr
                : $this->periodTarget((int) $t['id'], $targetYr, $months);

            // Rasio: nilai agregat sudah persentase (Σkb/Σny×100) — tidak
            // dibagi target lagi; target tahunannya berperan sebagai ambang
            // pembanding (mis. target 95% vs capaian 97,3%).
            $pct = $method === 'ratio'
                ? $agg['value']
                : $this->percentage($agg['value'], $periodTarget);

            $rows[] = [
                'target'        => $t,
                'goal_code'     => (string) ($t['goal_code_snapshot'] ?? $t['goal_code_current'] ?? ''),
                'goal_title'    => (string) ($t['goal_title_snapshot'] ?? $t['goal_title_current'] ?? ''),
                'code'          => (string) ($t['code_snapshot'] ?? ''),
                'name'          => (string) ($t['name_snapshot'] ?? ''),
                'unit'          => (string) ($t['unit_snapshot'] ?? ''),
                'aggregation'   => $method,
                'pic_name'      => (string) ($t['pic_name_snapshot'] ?? ''),
                'verifier_name' => (string) ($t['verifier_name_snapshot'] ?? ''),
                'target_year'   => $targetYr,
                'target_period' => $periodTarget,
                'realization'   => $agg['value'],
                'numerator'     => $agg['numerator'] ?? null,
                'denominator'   => $agg['denominator'] ?? null,
                'reported'      => $agg['count'],
                'months'        => $agg['months'],
                'percentage'    => $pct,
            ];
        }

        return $rows;
    }

    private function agreementYear(int $agreementId): ?int
    {
        $row = Database::connect()->table('sakip_performance_agreements')
            ->select('year')
            ->where('id', $agreementId)
            ->get()->getRowArray();

        return $row ? (int) $row['year'] : null;
    }

    /** Rentang bulan triwulan 1..4 (untuk filter rekap). */
    public static function quarterMonths(int $quarter): array
    {
        return match ($quarter) {
            1       => [1, 2, 3],
            2       => [4, 5, 6],
            3       => [7, 8, 9],
            4       => [10, 11, 12],
            default => [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12],
        };
    }
}

<?php

namespace App\Models;

use CodeIgniter\Model;

class WorkloadPositionModel extends Model
{
    /**
     * Pecahan desimal pada kebutuhan pegawai yang dibulatkan ke atas.
     * 0.5 = pembulatan biasa. Sesuaikan dengan ketentuan instansi Anda.
     */
    public const ROUND_UP_FRACTION = 0.5;

    protected $table            = 'workload_positions';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $protectFields    = true;
    protected $allowedFields    = [
        'workload_period_id',
        'position_id',
        'job_analysis_id',
        'total_workload_minutes',
        'required_headcount',
        'rounded_headcount',
        'existing_headcount',
        'gap',
        'recommendation',
        'notes',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'workload_period_id' => 'required|is_natural_no_zero',
        'position_id'        => 'required|is_natural_no_zero',
        'job_analysis_id'    => 'required|is_natural_no_zero',
        'recommendation'     => 'permit_empty|in_list[kurang,cukup,lebih]',
    ];
    protected $skipValidation = false;

    /** @return list<array<string,mixed>> */
    public function forPeriod(int $workloadPeriodId): array
    {
        return $this->select('workload_positions.*, p.name AS position_name, p.code AS position_code, '
                . 'p.echelon_level, ja.version AS analysis_version')
            ->join('positions p', 'p.id = workload_positions.position_id')
            ->join('job_analyses ja', 'ja.id = workload_positions.job_analysis_id')
            ->where('workload_positions.workload_period_id', $workloadPeriodId)
            ->orderBy('p.display_order', 'ASC')
            ->orderBy('p.name', 'ASC')
            ->findAll();
    }

    /**
     * Satu-satunya tempat rumus kebutuhan pegawai.
     *
     *   kebutuhan = total beban × (1 + kelonggaran%) ÷ waktu kerja efektif
     *   selisih   = kebutuhan dibulatkan − pegawai eksisting (positif = kurang)
     *
     * @return array{required_headcount:float,rounded_headcount:int,existing_headcount:int,gap:int,recommendation:string}
     */
    public static function computeRequirement(
        float $totalWorkloadMinutes,
        float $effectiveMinutesPerYear,
        float $allowancePercent,
        int $existingHeadcount
    ): array {
        $required = $effectiveMinutesPerYear > 0
            ? $totalWorkloadMinutes * (1 + $allowancePercent / 100) / $effectiveMinutesPerYear
            : 0.0;

        $whole    = (int) floor($required);
        $fraction = $required - $whole;
        $rounded  = $whole + ($fraction >= self::ROUND_UP_FRACTION ? 1 : 0);
        $gap      = $rounded - $existingHeadcount;

        return [
            'required_headcount' => round($required, 2),
            'rounded_headcount'  => $rounded,
            'existing_headcount' => $existingHeadcount,
            'gap'                => $gap,
            'recommendation'     => $gap > 0 ? 'kurang' : ($gap < 0 ? 'lebih' : 'cukup'),
        ];
    }
}

<?php

namespace App\Models;

use CodeIgniter\Model;

class WorkloadPeriodModel extends Model
{
    /** Waktu kerja efektif standar: 1.250 jam per tahun. */
    public const DEFAULT_EFFECTIVE_MINUTES = 75000;

    protected $table            = 'workload_periods';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $protectFields    = true;
    protected $allowedFields    = [
        'work_unit_id',
        'year',
        'effective_minutes_per_year',
        'allowance_percent',
        'status',
        'created_by',
        'approved_by',
        'approved_at',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'work_unit_id'               => 'required|is_natural_no_zero',
        'year'                       => 'required|is_natural_no_zero|greater_than_equal_to[2000]|less_than_equal_to[2100]',
        'effective_minutes_per_year' => 'required|is_natural_no_zero',
        'allowance_percent'          => 'permit_empty|decimal|greater_than_equal_to[0]|less_than_equal_to[100]',
        'status'                     => 'permit_empty|in_list[draft,submitted,verified,approved,archived]',
    ];
    protected $skipValidation = false;

    public function withUnit(): static
    {
        return $this->select('workload_periods.*, wu.name AS work_unit_name, wu.code AS work_unit_code')
            ->join('work_units wu', 'wu.id = workload_periods.work_unit_id');
    }

    public function forUnitYear(int $workUnitId, int $year): ?array
    {
        return $this->where('work_unit_id', $workUnitId)->where('year', $year)->first();
    }
}

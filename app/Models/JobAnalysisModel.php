<?php

namespace App\Models;

use CodeIgniter\Model;

class JobAnalysisModel extends Model
{
    protected $table            = 'job_analyses';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'position_id',
        'version',
        'year',
        'job_summary',
        'status',
        'effective_date',
        'created_by',
        'approved_by',
        'approved_at',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'position_id'    => 'required|is_natural_no_zero',
        'version'        => 'required|is_natural_no_zero',
        'year'           => 'required|is_natural_no_zero|greater_than_equal_to[2000]|less_than_equal_to[2100]',
        'status'         => 'required|in_list[draft,submitted,verified,approved,archived]',
        'effective_date' => 'permit_empty|valid_date[Y-m-d]',
    ];
    protected $skipValidation = false;

    /**
     * Gabungkan data jabatan, unit kerja, dan atasan struktural.
     * Pemakaian: (new JobAnalysisModel())->withPosition()->where('job_analyses.status', 'approved')->findAll();
     */
    public function withPosition(): static
    {
        return $this->select('job_analyses.*, p.name AS position_name, p.code AS position_code, p.echelon_level, '
                . 'p.work_unit_id, wu.name AS work_unit_name, pp.name AS parent_position_name')
            ->join('positions p', 'p.id = job_analyses.position_id')
            ->join('work_units wu', 'wu.id = p.work_unit_id', 'left')
            ->join('positions pp', 'pp.id = p.parent_position_id', 'left');
    }

    /** Anjab berstatus Disahkan terbaru untuk satu jabatan (dasar generate ABK). */
    public function latestApproved(int $positionId): ?array
    {
        return $this->where('position_id', $positionId)
            ->where('status', 'approved')
            ->orderBy('version', 'DESC')
            ->first();
    }

    /** Anjab yang sedang diproses (Draft/Diajukan/Terverifikasi), bila ada. */
    public function workingVersion(int $positionId): ?array
    {
        return $this->where('position_id', $positionId)
            ->whereIn('status', ['draft', 'submitted', 'verified'])
            ->first();
    }

    /** @return list<array<string,mixed>> */
    public function versionsOfPosition(int $positionId): array
    {
        return $this->where('position_id', $positionId)
            ->orderBy('version', 'DESC')
            ->findAll();
    }
}

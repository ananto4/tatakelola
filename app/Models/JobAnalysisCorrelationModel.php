<?php

namespace App\Models;

use CodeIgniter\Model;

class JobAnalysisCorrelationModel extends Model
{
    protected $table            = 'job_analysis_correlations';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $protectFields    = true;
    protected $allowedFields    = [
        'job_analysis_id',
        'related_position_id',
        'related_party',
        'regarding',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'job_analysis_id'     => 'required|is_natural_no_zero',
        'related_position_id' => 'permit_empty|is_natural_no_zero',
        'related_party'       => 'permit_empty|max_length[255]',
    ];
    protected $skipValidation = false;

    /** @return list<array<string,mixed>> */
    public function forAnalysis(int $jobAnalysisId): array
    {
        return $this->select('job_analysis_correlations.*, rp.name AS related_position_name')
            ->join('positions rp', 'rp.id = job_analysis_correlations.related_position_id', 'left')
            ->where('job_analysis_correlations.job_analysis_id', $jobAnalysisId)
            ->orderBy('job_analysis_correlations.id', 'ASC')
            ->findAll();
    }
}

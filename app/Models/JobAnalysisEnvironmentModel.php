<?php

namespace App\Models;

use CodeIgniter\Model;

class JobAnalysisEnvironmentModel extends Model
{
    protected $table            = 'job_analysis_environments';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $protectFields    = true;
    protected $allowedFields    = [
        'job_analysis_id',
        'aspect',
        'condition',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'job_analysis_id' => 'required|is_natural_no_zero',
        'aspect'          => 'required|max_length[100]',
        'condition'       => 'required|max_length[255]',
    ];
    protected $skipValidation = false;

    /** @return list<array<string,mixed>> */
    public function forAnalysis(int $jobAnalysisId): array
    {
        return $this->where('job_analysis_id', $jobAnalysisId)->orderBy('id', 'ASC')->findAll();
    }
}

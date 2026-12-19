<?php

namespace App\Models;

use CodeIgniter\Model;

class JobAnalysisTaskModel extends Model
{
    protected $table            = 'job_analysis_tasks';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $protectFields    = true;
    protected $allowedFields    = [
        'job_analysis_id',
        'sort_order',
        'description',
        'output_name',
        'output_unit',
        'annual_output_volume',
        'completion_time_minutes',
        'is_main_task',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'job_analysis_id'         => 'required|is_natural_no_zero',
        'description'             => 'required',
        'output_name'             => 'permit_empty|max_length[255]',
        'output_unit'             => 'permit_empty|max_length[100]',
        'annual_output_volume'    => 'permit_empty|decimal|greater_than_equal_to[0]',
        'completion_time_minutes' => 'permit_empty|decimal|greater_than_equal_to[0]',
        'is_main_task'            => 'permit_empty|in_list[0,1]',
    ];
    protected $skipValidation = false;

    /** @return list<array<string,mixed>> */
    public function forAnalysis(int $jobAnalysisId): array
    {
        return $this->where('job_analysis_id', $jobAnalysisId)
            ->orderBy('sort_order', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();
    }

    /** Σ (volume per tahun × waktu per satuan), dalam menit. */
    public function totalLoadMinutes(int $jobAnalysisId): float
    {
        $row = $this->selectSum('annual_output_volume * completion_time_minutes', 'total')
            ->where('job_analysis_id', $jobAnalysisId)
            ->first();

        return (float) ($row['total'] ?? 0);
    }
}

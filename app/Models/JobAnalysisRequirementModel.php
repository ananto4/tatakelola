<?php

namespace App\Models;

use CodeIgniter\Model;

class JobAnalysisRequirementModel extends Model
{
    protected $table            = 'job_analysis_requirements';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $protectFields    = true;
    protected $allowedFields    = [
        'job_analysis_id',
        'category',
        'description',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'job_analysis_id' => 'required|is_natural_no_zero',
        'category'        => 'required|in_list[formal_education,min_rank,experience,leadership_training,technical_training,knowledge,skill,aptitude,temperament,interest,physical_effort,physical_condition,job_function]',
        'description'     => 'required',
    ];
    protected $skipValidation = false;

    /** @return array<string,list<array<string,mixed>>> dikelompokkan per kategori */
    public function groupedByCategory(int $jobAnalysisId): array
    {
        $grouped = [];

        foreach ($this->where('job_analysis_id', $jobAnalysisId)->orderBy('id', 'ASC')->findAll() as $row) {
            $grouped[(string) $row['category']][] = $row;
        }

        return $grouped;
    }
}

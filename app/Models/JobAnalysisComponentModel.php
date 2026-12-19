<?php

namespace App\Models;

use CodeIgniter\Model;

class JobAnalysisComponentModel extends Model
{
    protected $table            = 'job_analysis_components';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $protectFields    = true;
    protected $allowedFields    = [
        'job_analysis_id',
        'type',
        'description',
        'purpose',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'job_analysis_id' => 'required|is_natural_no_zero',
        'type'            => 'required|in_list[work_material,work_tool,responsibility,authority,hazard]',
        'description'     => 'required',
        'purpose'         => 'permit_empty|max_length[255]',
    ];
    protected $skipValidation = false;

    /** @return array<string,list<array<string,mixed>>> dikelompokkan per tipe */
    public function groupedByType(int $jobAnalysisId): array
    {
        $grouped = [];

        foreach ($this->where('job_analysis_id', $jobAnalysisId)->orderBy('id', 'ASC')->findAll() as $row) {
            $grouped[(string) $row['type']][] = $row;
        }

        return $grouped;
    }
}

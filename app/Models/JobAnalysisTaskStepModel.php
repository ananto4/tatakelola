<?php

namespace App\Models;

use CodeIgniter\Model;

class JobAnalysisTaskStepModel extends Model
{
    protected $table            = 'job_analysis_task_steps';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $protectFields    = true;
    protected $allowedFields    = [
        'job_analysis_task_id',
        'sort_order',
        'description',
        'duration_minutes',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'job_analysis_task_id' => 'required|is_natural_no_zero',
        'description'          => 'required',
        'duration_minutes'     => 'permit_empty|decimal|greater_than_equal_to[0]',
    ];
    protected $skipValidation = false;

    /**
     * Tahapan untuk banyak tugas sekaligus, dikelompokkan per task id.
     *
     * @param list<int> $taskIds
     * @return array<int,list<array<string,mixed>>>
     */
    public function groupedByTask(array $taskIds): array
    {
        if ($taskIds === []) {
            return [];
        }

        $grouped = [];
        $rows    = $this->whereIn('job_analysis_task_id', $taskIds)
            ->orderBy('sort_order', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();

        foreach ($rows as $row) {
            $grouped[(int) $row['job_analysis_task_id']][] = $row;
        }

        return $grouped;
    }
}

<?php

namespace App\Models;

use CodeIgniter\Model;

class WorkloadDetailModel extends Model
{
    protected $table            = 'workload_details';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $protectFields    = true;
    protected $allowedFields    = [
        'workload_position_id',
        'job_analysis_task_id',
        'volume',
        'time_norm_minutes',
        'workload_minutes',
        'data_source',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'workload_position_id' => 'required|is_natural_no_zero',
        'job_analysis_task_id' => 'required|is_natural_no_zero',
        'volume'               => 'permit_empty|decimal|greater_than_equal_to[0]',
        'time_norm_minutes'    => 'permit_empty|decimal|greater_than_equal_to[0]',
        'data_source'          => 'permit_empty|in_list[sampling,daily_log,estimate,historical]',
    ];
    protected $skipValidation = false;

    protected $beforeInsert = ['computeWorkload'];
    protected $beforeUpdate = ['computeWorkload'];

    /**
     * workload_minutes = volume × time_norm_minutes.
     * Dihitung otomatis bila kedua nilai ada pada data yang disimpan. Pada update
     * parsial (hanya salah satu), sertakan keduanya agar hasilnya ikut diperbarui.
     * Catatan: insertBatch()/updateBatch() tidak memicu callback ini.
     */
    protected function computeWorkload(array $eventData): array
    {
        $data = $eventData['data'] ?? [];

        if (isset($data['volume'], $data['time_norm_minutes'])) {
            $data['workload_minutes'] = round((float) $data['volume'] * (float) $data['time_norm_minutes'], 2);
            $eventData['data']        = $data;
        }

        return $eventData;
    }

    /** @return list<array<string,mixed>> */
    public function forWorkloadPosition(int $workloadPositionId): array
    {
        return $this->select('workload_details.*, t.description AS task_description, t.output_name, t.output_unit, t.is_main_task')
            ->join('job_analysis_tasks t', 't.id = workload_details.job_analysis_task_id')
            ->where('workload_details.workload_position_id', $workloadPositionId)
            ->orderBy('t.sort_order', 'ASC')
            ->findAll();
    }

    public function totalMinutes(int $workloadPositionId): float
    {
        $row = $this->selectSum('workload_minutes', 'total')
            ->where('workload_position_id', $workloadPositionId)
            ->first();

        return (float) ($row['total'] ?? 0);
    }
}

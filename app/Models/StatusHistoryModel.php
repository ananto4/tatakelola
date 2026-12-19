<?php

namespace App\Models;

use CodeIgniter\Model;

class StatusHistoryModel extends Model
{
    public const ENTITY_JOB_ANALYSIS    = 'job_analysis';
    public const ENTITY_WORKLOAD_PERIOD = 'workload_period';

    protected $table            = 'status_histories';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $protectFields    = true;
    protected $allowedFields    = [
        'entity_type',
        'entity_id',
        'old_status',
        'new_status',
        'changed_by',
        'notes',
    ];

    // Tabel ini hanya punya created_at (riwayat tidak pernah diubah).
    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = '';

    protected $validationRules = [
        'entity_type' => 'required|in_list[job_analysis,workload_period]',
        'entity_id'   => 'required|is_natural_no_zero',
        'new_status'  => 'required|max_length[20]',
        'old_status'  => 'permit_empty|max_length[20]',
        'changed_by'  => 'permit_empty|is_natural_no_zero',
    ];
    protected $skipValidation = false;

    /** Catat satu perubahan status. */
    public function record(string $entityType, int $entityId, ?string $oldStatus, string $newStatus, ?int $actorId, ?string $notes = null): bool
    {
        return (bool) $this->insert([
            'entity_type' => $entityType,
            'entity_id'   => $entityId,
            'old_status'  => $oldStatus,
            'new_status'  => $newStatus,
            'changed_by'  => $actorId,
            'notes'       => $notes,
        ]);
    }

    /** @return list<array<string,mixed>> terbaru di atas */
    public function forEntity(string $entityType, int $entityId): array
    {
        return $this->select('status_histories.*, e.full_name AS actor_name')
            ->join('employees e', 'e.id = status_histories.changed_by', 'left')
            ->where('status_histories.entity_type', $entityType)
            ->where('status_histories.entity_id', $entityId)
            ->orderBy('status_histories.id', 'DESC')
            ->findAll();
    }
}

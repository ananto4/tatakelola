<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Model daftar tugas personal + delegasi (tabel `todos`).
 */
class TodoModel extends Model
{
    public const PRIORITY_LOW    = 'low';
    public const PRIORITY_MEDIUM = 'medium';
    public const PRIORITY_HIGH   = 'high';

    public const PRIORITIES = [self::PRIORITY_LOW, self::PRIORITY_MEDIUM, self::PRIORITY_HIGH];

    public const PRIORITY_LABELS = [
        self::PRIORITY_LOW    => 'Rendah',
        self::PRIORITY_MEDIUM => 'Sedang',
        self::PRIORITY_HIGH   => 'Tinggi',
    ];

    protected $table         = 'todos';
    protected $primaryKey    = 'id';
    protected $useAutoIncrement = true;
    protected $returnType    = 'array';
    protected $useTimestamps = false;

    protected $allowedFields = [
        'title', 'notes', 'due_date', 'due_time', 'priority',
        'assigned_to_employee_id', 'created_by', 'is_done', 'done_at',
        'created_at', 'updated_at',
    ];

    protected array $casts = [
        'is_done' => '?integer',
    ];
}

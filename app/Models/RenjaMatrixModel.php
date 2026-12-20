<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Matriks Rencana Kerja/RKA per tahun anggaran (modul Renja).
 */
class RenjaMatrixModel extends Model
{
    protected $table            = 'renja_matrices';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'fiscal_year', 'unit_kerja', 'assigned_employee_id', 'status',
        'number_text', 'issued_date', 'notes', 'created_by', 'updated_by',
    ];

    public const STATUS_DRAFT    = 'draft';
    public const STATUS_APPROVED = 'approved';

    public const STATUSES = [self::STATUS_DRAFT, self::STATUS_APPROVED];

    public const STATUS_LABELS = [
        self::STATUS_DRAFT    => 'Draf',
        self::STATUS_APPROVED => 'Disetujui',
    ];

    protected array $casts = [
        'id'                   => '?integer',
        'fiscal_year'          => '?integer',
        'assigned_employee_id' => '?integer',
        'created_by'           => '?integer',
        'updated_by'           => '?integer',
    ];
}

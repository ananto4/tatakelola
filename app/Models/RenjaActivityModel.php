<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Baris kegiatan pada matriks Renja/RKA (indikator, target, volume,
 * pagu indikatif & realisasi rupiah, sumber dana).
 */
class RenjaActivityModel extends Model
{
    protected $table            = 'renja_activities';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'matrix_id', 'name', 'indicator', 'target', 'unit_name', 'volume',
        'budget_estimated', 'budget_realized', 'funding_source', 'sequence',
    ];

    protected array $casts = [
        'id'               => '?integer',
        'matrix_id'        => '?integer',
        'volume'           => '?float',
        'budget_estimated' => '?float',
        'budget_realized'  => '?float',
        'sequence'         => '?integer',
    ];
}

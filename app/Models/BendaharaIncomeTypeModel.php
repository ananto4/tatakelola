<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Katalog sumber penghasilan custom bendahara (gaji, uang makan,
 * tunjangan kinerja, + tambahan bebas). Tanpa seeder bawaan — bendahara
 * yang membuat sendiri lewat panel.
 */
class BendaharaIncomeTypeModel extends Model
{
    protected $table            = 'bendahara_income_types';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'name', 'is_active', 'sort_order', 'notes',
    ];

    protected array $casts = [
        'id'         => 'integer',
        'is_active'  => 'integer',
        'sort_order' => 'integer',
    ];
}
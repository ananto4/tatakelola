<?php

namespace App\Models;

use CodeIgniter\Model;

/** Master kategori proses SOP (generik, didefinisikan satker). */
class SopCategoryModel extends Model
{
    protected $table            = 'sop_categories';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'code', 'name', 'description', 'is_active',
    ];

    protected array $casts = [
        'is_active' => 'boolean',
    ];
}
<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Jenis template DOCX cetakan Renja/RKA (satu baris per jenis dokumen;
 * saat ini hanya 'rka'). current_version_id NULL = layout bawaan kode.
 */
class RenjaDocTemplateModel extends Model
{
    protected $table            = 'renja_doc_templates';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'doc_type', 'current_version_id', 'updated_by_employee_id', 'updated_by_name',
    ];

    protected array $casts = [
        'id'                     => 'integer',
        'current_version_id'     => '?integer',
        'updated_by_employee_id' => '?integer',
    ];
}

<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Jenis template DOCX cetakan Surat Tugas & SPPD (satu baris per jenis).
 * current_version_id NULL = pakai layout bawaan dari kode.
 */
class TravelDocTemplateModel extends Model
{
    protected $table            = 'travel_doc_templates';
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

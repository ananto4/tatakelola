<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Versi immutable template DOCX cetakan Surat Tugas & SPPD
 * (satu unggahan = satu baris).
 */
class TravelDocTemplateVersionModel extends Model
{
    protected $table            = 'travel_doc_template_versions';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'template_id', 'file_name_asli', 'file_path', 'file_size_bytes', 'sha256',
        'detected_variables_json', 'uploaded_by_employee_id', 'uploaded_by_name',
    ];

    protected array $casts = [
        'id'                      => 'integer',
        'template_id'             => 'integer',
        'file_size_bytes'         => 'integer',
        'uploaded_by_employee_id' => '?integer',
    ];
}

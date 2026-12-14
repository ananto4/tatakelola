<?php

namespace App\Models;

use CodeIgniter\Model;

class DocumentTemplateModel extends Model
{
    protected $table            = 'document_templates';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'code', 'name', 'document_kind', 'number_pattern_id', 'current_template_version_id',
        'default_signatory_employee_id', 'default_signatory_position_text',
        'default_validity_months', 'structure_text', 'notes', 'is_active',
    ];

    protected array $casts = [
        'id'                            => 'integer',
        'number_pattern_id'             => '?integer',
        'current_template_version_id'   => '?integer',
        'default_signatory_employee_id' => '?integer',
        'default_validity_months'       => 'integer',
        'is_active'                     => 'boolean',
    ];
}

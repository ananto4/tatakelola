<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * SK Pengguna BMN — dokumen induk (1 SK banyak aset).
 * Nomor SK unik dan terkunci setelah disimpan; aset terkait ada di
 * bmn_assignments (kolom sk_id).
 */
class BmnSkModel extends Model
{
    protected $table            = 'bmn_sk';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'sk_number',
        'sk_date',
        'user_employee_id',
        'user_full_name',
        'user_nip',
        'user_position_name',
        'user_work_unit_name',
        'sk_signatory_employee_id',
        'sk_signatory_name',
        'sk_signatory_nip',
        'sk_signatory_position_name',
        'notes',
    ];

    protected array $casts = [
        'id'                       => 'integer',
        'user_employee_id'         => '?integer',
        'sk_signatory_employee_id' => '?integer',
    ];
}

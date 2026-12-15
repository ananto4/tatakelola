<?php

namespace App\Models;

use CodeIgniter\Model;

class GuestPurposeModel extends Model
{
    protected $table            = 'guest_purposes';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'name',
        'is_active',
        'sort_order',
    ];

    protected array $casts = [
        'is_active'  => 'boolean',
        'sort_order' => 'integer',
    ];
}

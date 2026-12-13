<?php

namespace App\Models;

use CodeIgniter\Model;

class BmnMaintenanceModel extends Model
{
    protected $table            = 'bmn_maintenances';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'asset_id',
        'maintained_date',
        'type',
        'description',
        'technician',
        'cost',
        'next_due_date',
        'notes',
    ];

    protected array $casts = [
        'id'       => 'integer',
        'asset_id' => 'integer',
    ];

    public static function typeLabel(?string $type): string
    {
        return match ($type) {
            'repair'     => 'Perbaikan',
            'inspection' => 'Pemeriksaan',
            'cleaning'   => 'Pembersihan',
            'other'      => 'Lainnya',
            default      => 'Perawatan Berkala',
        };
    }
}

<?php

namespace App\Models;

use CodeIgniter\Model;

class GuestbookSettingModel extends Model
{
    protected $table            = 'guestbook_settings';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = false;

    protected $allowedFields = [
        'latitude',
        'longitude',
        'radius_m',
        'location_name',
        'updated_by',
        'updated_at',
    ];

    protected array $casts = [
        'radius_m' => 'integer',
    ];

    /** Baris setting tunggal (id terkecil); null bila belum ada. */
    public function settingRow(): ?array
    {
        return $this->orderBy('id', 'ASC')->first();
    }
}

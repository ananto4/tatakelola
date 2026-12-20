<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Inventaris aplikasi & infrastruktur TI (modul Daftar Aplikasi/Infrastruktur TI).
 * Satu baris = satu perangkat lunak atau perangkat TI non-BMN.
 */
class TikItemModel extends Model
{
    protected $table            = 'tik_items';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'name', 'kind', 'vendor', 'assigned_employee_id', 'status',
        'license_type', 'valid_until', 'user_count', 'specifications',
        'notes', 'created_by', 'updated_by',
    ];

    // Daftar kurasi dropdown (teks tersimpan apa adanya; master generik
    // mengikuti pola kategori laporan — bukan tabel master terpisah).
    public const KINDS = [
        'aplikasi'  => 'Aplikasi / Perangkat Lunak',
        'server'    => 'Server',
        'jaringan'  => 'Perangkat Jaringan',
        'pendukung' => 'Perangkat Pendukung (UPS, printer, dll.)',
        'lainnya'   => 'Lainnya',
    ];

    public const LICENSE_TYPES = [
        'berbayar'    => 'Berbayar (lisensi/kontrak)',
        'open_source' => 'Open Source',
        'gratis'      => 'Gratis',
        'lainnya'     => 'Lainnya',
    ];

    public const STATUS_AKTIF    = 'aktif';
    public const STATUS_NONAKTIF = 'nonaktif';

    public const STATUSES = [self::STATUS_AKTIF, self::STATUS_NONAKTIF];

    public const STATUS_LABELS = [
        self::STATUS_AKTIF    => 'Aktif',
        self::STATUS_NONAKTIF => 'Nonaktif',
    ];

    /** Ambang badge jatuh tempo lisensi/kontrak (hari), pola register laporan. */
    public const EXPIRY_WARN_DAYS = 30;

    protected array $casts = [
        'id'                   => '?integer',
        'assigned_employee_id' => '?integer',
        'user_count'           => '?integer',
        'created_by'           => '?integer',
        'updated_by'           => '?integer',
    ];

    /**
     * Kategori jatuh tempo masa berlaku: NULL bila tanpabatas; 'lampau' bila
     * sudah lewat; 'dekat' bila ≤ EXPIRY_WARN_DAYS hari ke depan.
     */
    public static function expiryCategory(?string $validUntil): ?string
    {
        if ($validUntil === null || trim($validUntil) === '') {
            return null;
        }
        $ts = strtotime($validUntil . ' 23:59:59');
        if ($ts === false) {
            return null;
        }
        $now = time();
        if ($ts < $now) {
            return 'lampau';
        }

        return ($ts - $now) <= self::EXPIRY_WARN_DAYS * 86400 ? 'dekat' : 'aman';
    }
}
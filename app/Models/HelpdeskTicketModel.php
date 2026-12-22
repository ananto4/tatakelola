<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Tiket Helpdesk / Insiden TI (modul Helpdesk).
 * Satu baris = satu aduan/permintaan TIK dari pegawai; status & PIC dikelola
 * Pengelola TI. Nomor tiket HK-{tahun}-{urut} unik dan terkunci.
 */
class HelpdeskTicketModel extends Model
{
    protected $table            = 'helpdesk_tickets';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'ticket_number', 'category', 'title', 'description', 'priority',
        'status', 'assigned_employee_id', 'resolution', 'created_by', 'updated_by',
        'resolved_at',
    ];

    // Dropdown kurasi (pola master generik seperti kategori laporan/TIK).
    public const KATEGORI = [
        'perangkat_lunak' => 'Perangkat Lunak / Aplikasi',
        'perangkat_keras' => 'Perangkat Keras',
        'jaringan'        => 'Jaringan & Konektivitas',
        'akses'           => 'Akses & Hak Pakai',
        'data'            => 'Data & Laporan',
        'lainnya'         => 'Lainnya',
    ];

    public const PRIORITIES = [
        'rendah' => 'Rendah',
        'sedang' => 'Sedang',
        'tinggi' => 'Tinggi',
    ];

    public const STATUS_TERBUKA     = 'terbuka';
    public const STATUS_DIPROSES    = 'diproses';
    public const STATUS_SELESAI     = 'selesai';
    public const STATUS_DITUTUP     = 'ditutup';
    public const STATUS_DIBATALKAN  = 'dibatalkan';

    public const STATUSES = [
        self::STATUS_TERBUKA,
        self::STATUS_DIPROSES,
        self::STATUS_SELESAI,
        self::STATUS_DITUTUP,
        self::STATUS_DIBATALKAN,
    ];

    public const STATUS_LABELS = [
        self::STATUS_TERBUKA    => 'Terbuka',
        self::STATUS_DIPROSES   => 'Diproses',
        self::STATUS_SELESAI    => 'Selesai',
        self::STATUS_DITUTUP    => 'Ditutup',
        self::STATUS_DIBATALKAN => 'Dibatalkan',
    ];

    /** Status yang masih menunggu penanganan (feed antrean Pengelola). */
    public const OPEN_STATUSES = [self::STATUS_TERBUKA, self::STATUS_DIPROSES];

    public static function isOpen(string $status): bool
    {
        return in_array($status, self::OPEN_STATUSES, true);
    }

    protected array $casts = [
        'id'                   => '?integer',
        'assigned_employee_id' => '?integer',
        'created_by'           => '?integer',
        'updated_by'           => '?integer',
    ];
}
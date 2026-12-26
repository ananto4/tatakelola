<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Menu kustom WhatsApp (tabel wa_menu_items) — nomor 5+.
 * Menu sistem 1-4 tetap hardcoded di WaApiController.
 */
class WaMenuItemModel extends Model
{
    protected $table            = 'wa_menu_items';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'menu_number',
        'label',
        'action_type',
        'action_value',
        'is_active',
        'sort_order',
    ];

    protected array $casts = [
        'id'          => 'integer',
        'menu_number' => 'integer',
        'is_active'   => 'integer',
        'sort_order'  => 'integer',
    ];

    /** Semua item aktif, urut berdasarkan sort_order lalu menu_number. */
    public function getActiveItems(): array
    {
        return $this->where('is_active', 1)
            ->orderBy('sort_order', 'ASC')
            ->orderBy('menu_number', 'ASC')
            ->findAll();
    }

    /** Cari item berdasarkan nomor menu. */
    public function findByNumber(int $number): ?array
    {
        $row = $this->where('menu_number', $number)
            ->where('is_active', 1)
            ->first();

        return $row ?: null;
    }

    /** Cek apakah nomor sudah dipakai (kecuali id tertentu saat edit). */
    public function isNumberTaken(int $number, int $excludeId = 0): bool
    {
        $query = $this->where('menu_number', $number);
        if ($excludeId > 0) {
            $query->where('id !=', $excludeId);
        }

        return $query->countAllResults() > 0;
    }

    /** Nomor tertinggi yang sedang dipakai (untuk suggestion nomor berikutnya). */
    public function getMaxNumber(): int
    {
        // Gunakan query builder langsung untuk menghindari cast model
        // (SELECT MAX pada tabel kosong mengembalikan NULL yang tidak bisa di-cast)
        $row = \Config\Database::connect()
            ->table($this->table)
            ->selectMax('menu_number')
            ->get()
            ->getRowArray();

        return (int) ($row['menu_number'] ?? 4);
    }
}

<?php

namespace App\Models;

use CodeIgniter\Model;

class BmnAssetModel extends Model
{
    protected $table            = 'bmn_assets';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'asset_code',
        'name',
        'category',
        'brand',
        'model_type',
        'serial_number',
        'vehicle_plate',
        'vehicle_year',
        'engine_number',
        'chassis_number',
        'year_acquired',
        'condition',
        'value',
        'room_id',
        'photo_path',
        'verify_token',
        'notes',
        'is_active',
    ];

    protected array $casts = [
        'id'           => 'integer',
        'vehicle_year' => '?integer',
        'year_acquired'=> '?integer',
        'room_id'      => '?integer',
        'is_active'    => 'boolean',
    ];

    /**
     * Nama PIC dari hasil join beralias pic_*.
     * formatDisplayName() membaca full_name/front_title/back_title,
     * sedangkan query BMN mengalias kolom PIC menjadi pic_* — petakan
     * dulu agar gelar depan/belakang PIC ikut tampil benar.
     *
     * @param array<string,mixed> $row joined asset/room row
     */
    public static function picDisplayName(array $row): string
    {
        $name = trim((string) ($row['pic_full_name'] ?? ''));
        if ($name === '') {
            return '';
        }

        return (new EmployeeModel())->formatDisplayName([
            'full_name'   => $name,
            'front_title' => (string) ($row['pic_front_title'] ?? ''),
            'back_title'  => (string) ($row['pic_back_title'] ?? ''),
        ]);
    }

    /** Label kategori (Bahasa Indonesia) untuk tampilan/dokumen. */
    public static function categoryLabel(?string $category): string
    {
        return match ($category) {
            'laptop'  => 'Laptop',
            'vehicle' => 'Kendaraan',
            default   => 'Lainnya',
        };
    }

    /** Label kondisi (Bahasa Indonesia). */
    public static function conditionLabel(?string $condition): string
    {
        return match ($condition) {
            'minor_damage' => 'Rusak Ringan',
            'major_damage' => 'Rusak Berat',
            default        => 'Baik',
        };
    }

    /** Detail ringkas satu baris untuk dokumen (serial untuk laptop, nopol untuk kendaraan). */
    public function detailLine(array $asset): string
    {
        $parts = [];

        $brand = trim((string) ($asset['brand'] ?? ''));
        $model = trim((string) ($asset['model_type'] ?? ''));
        $brandModel = trim($brand . ' ' . $model);
        if ($brandModel !== '') {
            $parts[] = $brandModel;
        }

        if (($asset['category'] ?? '') === 'vehicle') {
            $plate = trim((string) ($asset['vehicle_plate'] ?? ''));
            if ($plate !== '') {
                $parts[] = 'Nopol ' . $plate;
            }
            $year = trim((string) ($asset['vehicle_year'] ?? ''));
            if ($year !== '' && $year !== '0') {
                $parts[] = 'Tahun ' . $year;
            }
        } else {
            $serial = trim((string) ($asset['serial_number'] ?? ''));
            if ($serial !== '') {
                $parts[] = 'S/N ' . $serial;
            }
        }

        return trim(implode(' • ', $parts));
    }
}

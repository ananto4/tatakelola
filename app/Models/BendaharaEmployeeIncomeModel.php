<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Isian penghasilan per pegawai per bulan (satu baris unik
 * employee+type+tahun+bulan). Kosong saat simpan massal tidak menghapus
 * baris lama (upsert non-kosong saja).
 */
class BendaharaEmployeeIncomeModel extends Model
{
    protected $table            = 'bendahara_employee_incomes';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'employee_id', 'income_type_id', 'period_year', 'period_month',
        'amount', 'note',
    ];

    protected array $casts = [
        'id'             => 'integer',
        'employee_id'    => 'integer',
        'income_type_id' => 'integer',
        'period_year'    => 'integer',
        'period_month'   => 'integer',
        'amount'         => 'float',
    ];
}
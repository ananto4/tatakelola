<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Pinjaman/kredit per pegawai (koperasi/bank/lainnya — kreditur teks bebas).
 * Nomor CK-{tahun}-{urut4} internal per tahun pembuatan, unik & terkunci
 * setelah dibuat. Jumlah cicilan custom; angsuran per baris = pokok/jumlah
 * (sisa pembulatan di cicilan awal). Status aktif → lunas (bisa lewat
 * pelunasan lebih awal / pelunasan sisa).
 */
class BendaharaLoanModel extends Model
{
    protected $table            = 'bendahara_loans';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'loan_number', 'employee_id', 'creditor_type', 'creditor_name',
        'purpose', 'principal', 'installment_count', 'installment_amount',
        'start_year', 'start_month', 'status', 'paid_off_at', 'notes',
        'created_by',
    ];

    protected array $casts = [
        'id'                 => 'integer',
        'employee_id'        => 'integer',
        'principal'          => 'float',
        'installment_count'  => 'integer',
        'installment_amount' => 'float',
        'start_year'         => 'integer',
        'start_month'        => 'integer',
        'created_by'         => '?integer',
    ];

    public const CREDITOR_TYPES = ['koperasi', 'bank', 'lainnya'];

    public const CREDITOR_LABELS = [
        'koperasi' => 'Koperasi',
        'bank'     => 'Bank',
        'lainnya'  => 'Lainnya',
    ];

    public const STATUSES = ['aktif', 'lunas'];

    public const STATUS_LABELS = [
        'aktif' => 'Aktif',
        'lunas' => 'Lunas',
    ];
}
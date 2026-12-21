<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Jadwal angsuran per pinjaman (N baris dibuat saat pinjaman dibuat;
 * jatuh tempo = bulan mulai + i - 1). Status:
 * - jatuh_tempo : belum terpotong bulan itu;
 * - terpotong   : sudah dipotong gaji bulan deducted_year/month;
 * - ditangguh   : ditunda dengan alasan (postpone_reason wajib), jatuh
 *                 tempo digeser ke due_year/due_month baru;
 * - dilunasi    : ikut pelunasan pinjaman (paid_off_at di induknya).
 */
class BendaharaLoanInstallmentModel extends Model
{
    protected $table            = 'bendahara_loan_installments';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'loan_id', 'installment_number', 'due_year', 'due_month', 'amount',
        'status', 'postpone_reason', 'postponed_at',
        'deducted_year', 'deducted_month', 'deducted_at',
    ];

    protected array $casts = [
        'id'                 => 'integer',
        'loan_id'            => 'integer',
        'installment_number' => 'integer',
        'due_year'           => 'integer',
        'due_month'          => 'integer',
        'amount'             => 'float',
        'deducted_year'      => '?integer',
        'deducted_month'     => '?integer',
    ];

    public const STATUSES = ['jatuh_tempo', 'terpotong', 'ditangguh', 'dilunasi'];

    public const STATUS_LABELS = [
        'jatuh_tempo' => 'Jatuh Tempo',
        'terpotong'   => 'Terpotong',
        'ditangguh'   => 'Ditangguh',
        'dilunasi'    => 'Dilunasi',
    ];

    /** Status yang masih membebani pegawai (belum dibayar). */
    public const UNPAID_STATUSES = ['jatuh_tempo', 'ditangguh'];
}
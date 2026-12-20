<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Register laporan wajib satker dengan pelacakan status penyusunan.
 * Status: belum_disusun → disusun → diserahkan; saat penyerahan dapat
 * dimajukan ke periode berikutnya (due_date maju sesuai periodisitas,
 * status kembali ke belum_disusun).
 */
class ReportRegisterModel extends Model
{
    public const STATUS_PENDING  = 'belum_disusun';
    public const STATUS_DRAFTED  = 'disusun';
    public const STATUS_DELIVERED = 'diserahkan';

    public const STATUSES = [self::STATUS_PENDING, self::STATUS_DRAFTED, self::STATUS_DELIVERED];

    public const STATUS_LABELS = [
        self::STATUS_PENDING   => 'Belum Disusun',
        self::STATUS_DRAFTED   => 'Disusun',
        self::STATUS_DELIVERED => 'Diserahkan',
    ];

    public const PERIODICITIES = ['insidental', 'harian', 'mingguan', 'bulanan', 'triwulaan', 'semesteran', 'tahunan'];

    public const PERIODICITY_LABELS = [
        'insidental'  => 'Insidental',
        'harian'      => 'Harian',
        'mingguan'    => 'Mingguan',
        'bulanan'     => 'Bulanan',
        'triwulaan'   => 'Triwulaan',
        'semesteran'  => 'Semesteran',
        'tahunan'     => 'Tahunan',
    ];

    /**
     * Langkah maju tenggat per periodisitas (strtotime modifier).
     * Insidental tidak punya periode berulang → tidak dimajukan.
     */
    public const ADVANCE_STEPS = [
        'harian'     => '+1 day',
        'mingguan'   => '+1 week',
        'bulanan'    => '+1 month',
        'triwulaan'  => '+3 months',
        'semesteran' => '+6 months',
        'tahunan'    => '+1 year',
    ];

    protected $table            = 'report_registers';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'title', 'category', 'periodicity', 'due_date',
        'assigned_employee_id', 'status', 'last_delivered_at',
        'notes', 'created_by', 'updated_by',
    ];

    protected array $casts = [
        'assigned_employee_id' => '?integer',
    ];

    /**
     * Tenggat periode berikutnya setelah penyerahan periode ini.
     * Null bila periodisitas insidental / tanpa langkamaju.
     */
    public static function advanceDue(string $periodicity, ?string $currentDue): ?string
    {
        $step = self::ADVANCE_STEPS[$periodicity] ?? null;
        if ($step === null) {
            return null;
        }
        $base = $currentDue !== null && $currentDue !== '' ? $currentDue : date('Y-m-d');
        $next = strtotime($base . ' ' . $step);

        return $next === false ? null : date('Y-m-d', $next);
    }
}

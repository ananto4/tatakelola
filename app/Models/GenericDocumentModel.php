<?php

namespace App\Models;

use CodeIgniter\Model;

class GenericDocumentModel extends Model
{
    protected $table            = 'documents';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'template_id', 'template_version_id', 'template_name_snapshot', 'title', 'document_date',
        'number_mode', 'number_text', 'number_pattern_id', 'number_year',
        'number_sequence_no', 'number_issue_id', 'segments_snapshot', 'status',
        'valid_from', 'valid_until', 'legal_basis', 'content_text',
        'considerations_text', 'attachment_note', 'notes',
        'signature_employee_id', 'signature_name', 'signature_nip', 'signature_position',
        'created_by_employee_id', 'created_by_name',
        'issued_at', 'issued_by_user_id', 'issued_by_name',
    ];

    protected array $casts = [
        'id'                       => 'integer',
        'template_id'              => 'integer',
        'template_version_id'      => '?integer',
        'number_pattern_id'        => '?integer',
        'number_year'              => '?integer',
        'number_sequence_no'       => '?integer',
        'number_issue_id'          => '?integer',
        'signature_employee_id'    => '?integer',
        'created_by_employee_id'   => '?integer',
        'issued_by_user_id'        => '?integer',
    ];

    /** Ambang peringatan "segera berakhir" dalam hari. */
    public const EXPIRY_WARN_DAYS = 30;

    /**
     * Status masa berlaku terhitung (hari ini = tanggal server).
     *
     * @return array{state:string,label:string,days_left:?int}
     *         state: none|valid|expiring|expired
     */
    public static function validityState(?string $validUntil, ?string $today = null): array
    {
        $today ??= date('Y-m-d');
        if ($validUntil === null || trim($validUntil) === '') {
            return ['state' => 'none', 'label' => 'Tanpa masa berlaku', 'days_left' => null];
        }

        $untilTs = strtotime($validUntil);
        $todayTs = strtotime($today);
        if ($untilTs === false || $todayTs === false) {
            return ['state' => 'none', 'label' => 'Tanpa masa berlaku', 'days_left' => null];
        }

        $days = (int) floor(($untilTs - $todayTs) / 86400);

        if ($days < 0) {
            return ['state' => 'expired', 'label' => 'Kedaluwarsa', 'days_left' => $days];
        }
        if ($days <= self::EXPIRY_WARN_DAYS) {
            $label = $days === 0 ? 'Berakhir hari ini' : 'Berakhir dalam ' . $days . ' hari';
            return ['state' => 'expiring', 'label' => $label, 'days_left' => $days];
        }

        return ['state' => 'valid', 'label' => 'Berlaku', 'days_left' => $days];
    }
}

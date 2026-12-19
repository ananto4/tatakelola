<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Header SOP per versi. Nomor milik rantai SOP: hanya row root
 * (parent_id NULL) yang menyimpan number_text.
 */
class SopModel extends Model
{
    public const STATUS_DRAFT     = 'draft';
    public const STATUS_ISSUED    = 'issued';
    public const STATUS_SUPERSEDED = 'superseded';
    public const STATUS_ARCHIVED  = 'archived';

    /** Status yang boleh dilihat pemegang sop.view (tanpa kelola). */
    public const VIEWABLE_STATUSES = [self::STATUS_ISSUED, self::STATUS_SUPERSEDED];

    public const STATUS_LABELS = [
        self::STATUS_DRAFT      => 'Draft',
        self::STATUS_ISSUED     => 'Terbit',
        self::STATUS_SUPERSEDED => 'Digantikan',
        self::STATUS_ARCHIVED   => 'Arsip',
    ];

    protected $table            = 'sops';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'category_id', 'title', 'work_unit_id', 'purpose',
        'number_text', 'number_mode', 'pattern_id', 'number_year',
        'sequence_no', 'number_issue_id', 'segments_snapshot',
        'version', 'parent_id', 'status',
        'effective_date', 'review_date',
        'signatory_position', 'signatory_name', 'signatory_nip',
        'issued_at', 'issued_by_user_id', 'issued_by_name',
        'created_by', 'updated_by',
    ];

    protected array $casts = [
        'version'      => 'integer',
        'number_year'  => '?integer',
        'sequence_no'  => '?integer',
    ];
}
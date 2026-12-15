<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Log cadangan modul Backup Database. Manifest .json di
 * writable/backups/ adalah sumber kebenaran daftar cadangan;
 * baris di sini hanya jejak yang ikut ter-dump/restore.
 */
class DatabaseBackupModel extends Model
{
    protected $table            = 'database_backups';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'filename',
        'files_filename',
        'label',
        'type',
        'app_build',
        'target_build',
        'database_name',
        'table_count',
        'row_count',
        'size_bytes',
        'files_size_bytes',
        'sha256',
        'files_sha256',
        'code_snapshot',
        'created_by',
        'status',
        'notes',
    ];

    protected array $casts = [
        'id'               => 'integer',
        'app_build'        => '?integer',
        'target_build'     => '?integer',
        'table_count'      => '?integer',
        'row_count'        => '?integer',
        'size_bytes'       => '?integer',
        'files_size_bytes' => '?integer',
        'code_snapshot'    => 'integer',
    ];
}

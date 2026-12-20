<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Berkas pendukung privat per register laporan (draf laporan, bukti
 * serah terima) — pola SopAttachmentModel. File tersimpan relatif
 * terhadap WRITEPATH: uploads/reports/{report_id}/{random}.
 */
class ReportFileModel extends Model
{
    protected $table            = 'report_files';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'report_id', 'label', 'file_name_asli', 'file_path',
        'mime_type', 'file_size_bytes', 'uploaded_by_user_id', 'uploaded_by_name',
    ];

    protected array $casts = [
        'report_id'           => 'integer',
        'file_size_bytes'     => 'integer',
        'uploaded_by_user_id' => '?integer',
    ];
}

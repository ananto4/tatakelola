<?php

namespace App\Libraries;

use App\Models\RenjaActivityModel;
use App\Models\RenjaMatrixModel;
use Throwable;

/**
 * Template DOCX custom untuk cetakan Word modul Renja/RKA (matriks
 * rencana kerja tahunan).
 *
 * Satu template aktif per satker (doc_type 'rka'). Render memakai
 * DocumentTemplateDocxRenderer dengan nilai scalar matriks + baris
 * kegiatan berulang (prefix 'kegiatan'), sehingga daftar kegiatan dapat
 * diatur bebas di berkas template.
 *
 * Fallback selalu aman: tanpa template aktif, berkas hilang, atau render
 * gagal — metode mengembalikan null dan pemanggil memakai layout bawaan
 * kode. Kegagalan dicatat ke log_message, bukan dilempar.
 */
class RenjaTemplateService
{
    public const TYPE_RKA = 'rka';

    /** Direktori privat versi template (relatif terhadap WRITEPATH). */
    public const TEMPLATE_DIR = 'uploads/renja-doc-templates';

    /** Prefix baris berulang pada template {{kegiatan.*}}. */
    public const ROW_PREFIX = 'kegiatan';

    public const TYPE_LABELS = [
        self::TYPE_RKA => 'Matriks Renja/RKA',
    ];

    /** Jenis -> whitelist variabel renderer. */
    public const TYPE_MODULES = [
        self::TYPE_RKA => 'renja_rka',
    ];

    /**
     * Versi template aktif lengkap dengan verifikasi berkas terbaca.
     * Null = pakai layout bawaan dari kode.
     *
     * @return array<string,mixed>|null baris renja_doc_template_versions
     */
    public function activeVersion(string $docType): ?array
    {
        if (! isset(self::TYPE_LABELS[$docType])) {
            return null;
        }

        $tpl       = (new \App\Models\RenjaDocTemplateModel())->where('doc_type', $docType)->first();
        $versionId = (int) ($tpl['current_version_id'] ?? 0);
        if ($tpl === null || $versionId <= 0) {
            return null;
        }

        $version = (new \App\Models\RenjaDocTemplateVersionModel())->find($versionId);
        if ($version === null || (int) $version['template_id'] !== (int) $tpl['id']) {
            log_message('error', 'Template Renja [' . $docType . ']: versi aktif #' . $versionId . ' tidak ditemukan/tidak milik jenis ini; fallback layout bawaan.');

            return null;
        }

        $full = WRITEPATH . ltrim((string) $version['file_path'], '/');
        if (! is_file($full) || ! is_readable($full)) {
            log_message('error', 'Template Renja [' . $docType . ']: berkas versi aktif tidak dapat dibaca (' . $version['file_path'] . '); fallback layout bawaan.');

            return null;
        }

        return $version;
    }

    /**
     * Render DOCX matriks dengan template aktif. Mengembalikan null bila
     * tidak ada template / gagal render — pemanggil jatuh ke layout bawaan.
     *
     * @param array<string,mixed>                              $matrix baris renja_matrices (+ assignee join)
     * @param list<array<string,mixed>>                        $activities baris renja_activities
     * @param array{name:string,address:string,city:string}    $institution
     */
    public function renderOrNull(array $matrix, array $activities, array $institution): ?string
    {
        try {
            $version = $this->activeVersion(self::TYPE_RKA);
            if ($version === null) {
                return null;
            }

            $bytes = (new DocumentTemplateDocxRenderer())->renderWithValues(
                WRITEPATH . ltrim((string) $version['file_path'], '/'),
                $this->valuesFor($matrix, $activities, $institution),
                self::ROW_PREFIX,
                $this->activityRows($activities),
            );

            return $bytes !== '' ? $bytes : null;
        } catch (Throwable $e) {
            log_message('error', 'Template Renja [rka] gagal dirender, fallback layout bawaan: ' . $e->getMessage());

            return null;
        }
    }

    /**
     * Peta nilai scalar matriks (tanggal terformat, uang "Rp x.xxx",
     * capaian persentase; semua sudah teks jadi).
     *
     * @param array<string,mixed>                           $matrix
     * @param list<array<string,mixed>>                     $activities
     * @param array{name:string,address:string,city:string} $institution
     *
     * @return array<string,string>
     */
    public function valuesFor(array $matrix, array $activities, array $institution): array
    {
        $totalEstimated = 0.0;
        $totalRealized  = 0.0;
        foreach ($activities as $act) {
            $totalEstimated += (float) ($act['budget_estimated'] ?? 0);
            $totalRealized  += (float) ($act['budget_realized'] ?? 0);
        }
        $pct = $totalEstimated > 0 ? ($totalRealized / $totalEstimated) * 100 : 0.0;

        $f = static fn (string $k): string => trim((string) ($matrix[$k] ?? ''));

        return [
            'nomor_rka'     => $f('number_text') !== '' ? $f('number_text') : '—',
            'tanggal_rka'   => TravelDocumentDocx::formatDate($f('issued_date') ?: null),
            'tahun_anggaran' => (string) ((int) ($matrix['fiscal_year'] ?? 0)),
            'unit_kerja'    => $f('unit_kerja') !== '' ? $f('unit_kerja') : '—',
            'penanggung_jawab' => trim((string) ($matrix['assigned_name'] ?? '')) !== '' ? trim((string) $matrix['assigned_name']) : '—',
            'total_pagu'    => TravelDocumentDocx::formatMoney($totalEstimated),
            'total_realisasi' => TravelDocumentDocx::formatMoney($totalRealized),
            'persentase_capaian' => number_format($pct, 1, ',', '.') . '%',
            'ringkasan'     => '',
            'catatan'       => $f('notes') ?? '',
            'nama_penandatangan'    => trim((string) ($matrix['signatory_name'] ?? '')),
            'nip_penandatangan'     => trim((string) ($matrix['signatory_nip'] ?? '')),
            'jabatan_penandatangan' => trim((string) ($matrix['signatory_position'] ?? '')),
        ] + $this->satkerValues($institution);
    }

    /**
     * Baris tabel kegiatan untuk expandRepeatRows (satu peta per baris;
     * kunci 'kegiatan.no'/'kegiatan.nama' wajib ada di template).
     *
     * @param list<array<string,mixed>> $activities
     *
     * @return list<array<string,string>>
     */
    public function activityRows(array $activities): array
    {
        $rows = [];
        $no   = 1;
        foreach ($activities as $act) {
            if (! is_array($act)) {
                continue;
            }
            $rows[] = [
                'kegiatan.no'    => (string) $no,
                'kegiatan.nama'  => trim((string) ($act['name'] ?? '')),
                'indikator'      => trim((string) ($act['indicator'] ?? '')) !== '' ? trim((string) $act['indicator']) : '—',
                'target'         => trim((string) ($act['target'] ?? '')) !== '' ? trim((string) $act['target']) : '—',
                'satuan'         => trim((string) ($act['unit_name'] ?? '')) !== '' ? trim((string) $act['unit_name']) : '—',
                'volume'         => isset($act['volume']) && $act['volume'] !== null ? (string) (float) rtrim(rtrim(number_format((float) $act['volume'], 2, '.', ''), '0'), '.') : '—',
                'pagu_indikatif' => TravelDocumentDocx::formatMoney($act['budget_estimated'] ?? null),
                'realisasi'      => TravelDocumentDocx::formatMoney($act['budget_realized'] ?? null),
                'sumber_dana'    => trim((string) ($act['funding_source'] ?? '')) !== '' ? trim((string) $act['funding_source']) : '—',
            ];
            $no++;
        }

        return $rows;
    }

    private function satkerValues(array $institution): array
    {
        return [
            'nama_satker'    => trim((string) ($institution['name'] ?? '')),
            'unit_n1_satker' => trim((string) ($institution['parent_n1'] ?? '')),
            'unit_n2_satker' => trim((string) ($institution['parent_n2'] ?? '')),
            'alamat_satker'  => trim((string) ($institution['address'] ?? '')),
            'kota_satker'    => trim((string) ($institution['city'] ?? '')),
        ];
    }

    /**
     * Dokumentasi variabel untuk panduan unggah di panel.
     *
     * @return array<string,array<string,string>>
     */
    public static function variableDocs(): array
    {
        $satkerDocs = [
            'nama_satker'   => 'Nama satuan kerja',
            'unit_n1_satker' => 'Unit induk N+1',
            'unit_n2_satker' => 'Unit induk N+2',
            'alamat_satker' => 'Alamat satuan kerja',
            'kota_satker'   => 'Kota satuan kerja',
        ];

        return [
            self::TYPE_RKA => [
                'nomor_rka'      => 'Nomor SK/RKA penetapan',
                'tanggal_rka'    => 'Tanggal penetapan (terformat)',
                'tahun_anggaran' => 'Tahun anggaran',
                'unit_kerja'     => 'Unit kerja penyusun',
                'penanggung_jawab' => 'Nama penanggung jawab matriks',
                'total_pagu'     => 'Total pagu indikatif (Rupiah)',
                'total_realisasi' => 'Total realisasi (Rupiah)',
                'persentase_capaian' => 'Persentase capaian total',
                'ringkasan'      => 'Ringkasan naratif (opsional)',
                'catatan'        => 'Catatan matriks',
                'kegiatan.no'    => 'Nomor urut kegiatan (baris berulang)',
                'kegiatan.nama'  => 'Nama kegiatan (baris berulang)',
                'indikator'      => 'Indikator kinerja kegiatan',
                'target'         => 'Target/sasaran output',
                'satuan'         => 'Satuan volume (unit, dokumen, dsb.)',
                'volume'         => 'Volume target',
                'pagu_indikatif' => 'Pagu indikatif per kegiatan',
                'realisasi'      => 'Realisasi per kegiatan',
                'sumber_dana'    => 'Sumber dana (APBD/APBN/etc.)',
                'nama_penandatangan'    => 'Nama penandatangan (PPK)',
                'nip_penandatangan'     => 'NIP penandatangan (PPK)',
                'jabatan_penandatangan' => 'Jabatan penandatangan (PPK)',
            ] + $satkerDocs,
        ];
    }
}

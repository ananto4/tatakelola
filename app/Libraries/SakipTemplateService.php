<?php

namespace App\Libraries;

use Throwable;

/**
 * Template DOCX custom untuk cetakan dokumen SAKIP (daftar IKU + target
 * Perjanjian Kinerja) — Word langsung atau bahan PDF.
 *
 * Satu template aktif per satker (doc_type 'iku_pk'). Render memakai
 * DocumentTemplateDocxRenderer dengan nilai scalar dokumen + baris IKU
 * berulang (prefix 'iku'), sehingga daftar IKU dapat diatur bebas di
 * berkas template.
 *
 * Fallback selalu aman: tanpa template aktif, berkas hilang, atau render
 * gagal — metode mengembalikan null dan pemanggil memakai layout bawaan
 * kode. Kegagalan dicatat ke log_message, bukan dilempar.
 */
class SakipTemplateService
{
    public const TYPE_IKU_PK = 'iku_pk';

    /** Direktori privat versi template (relatif terhadap WRITEPATH). */
    public const TEMPLATE_DIR = 'uploads/sakip-doc-templates';

    /** Prefix baris berulang pada template {{iku.*}}. */
    public const ROW_PREFIX = 'iku';

    public const TYPE_LABELS = [
        self::TYPE_IKU_PK => 'Daftar IKU + Target PK',
    ];

    /** Jenis -> whitelist variabel renderer. */
    public const TYPE_MODULES = [
        self::TYPE_IKU_PK => 'sakip_iku',
    ];

    /**
     * Versi template aktif lengkap dengan verifikasi berkas terbaca.
     * Null = pakai layout bawaan dari kode.
     *
     * @return array<string,mixed>|null baris sakip_doc_template_versions
     */
    public function activeVersion(string $docType): ?array
    {
        if (! isset(self::TYPE_LABELS[$docType])) {
            return null;
        }

        $tpl       = (new \App\Models\SakipDocTemplateModel())->where('doc_type', $docType)->first();
        $versionId = (int) ($tpl['current_version_id'] ?? 0);
        if ($tpl === null || $versionId <= 0) {
            return null;
        }

        $version = (new \App\Models\SakipDocTemplateVersionModel())->find($versionId);
        if ($version === null || (int) $version['template_id'] !== (int) $tpl['id']) {
            log_message('error', 'Template SAKIP [' . $docType . ']: versi aktif #' . $versionId . ' tidak ditemukan/tidak milik jenis ini; fallback layout bawaan.');

            return null;
        }

        $full = WRITEPATH . ltrim((string) $version['file_path'], '/');
        if (! is_file($full) || ! is_readable($full)) {
            log_message('error', 'Template SAKIP [' . $docType . ']: berkas versi aktif tidak dapat dibaca (' . $version['file_path'] . '); fallback layout bawaan.');

            return null;
        }

        return $version;
    }

    /**
     * Render DOCX daftar IKU dengan template aktif. Mengembalikan null
     * bila tidak ada template / gagal render — pemanggil jatuh ke layout
     * bawaan.
     *
     * @param array<string,mixed>                          $agreement baris sakip_performance_agreements
     * @param list<array<string,mixed>>                    $targets baris target (+ join IKU/sasaran/PIC)
     * @param array{name:string,parent_n1:string,parent_n2:string,address:string,city:string} $institution
     */
    public function renderOrNull(array $agreement, array $targets, array $institution, array $signatories = []): ?string
    {
        try {
            $version = $this->activeVersion(self::TYPE_IKU_PK);
            if ($version === null) {
                return null;
            }

            $bytes = (new DocumentTemplateDocxRenderer())->renderWithValues(
                WRITEPATH . ltrim((string) $version['file_path'], '/'),
                $this->valuesFor($agreement, $institution, $signatories),
                self::ROW_PREFIX,
                $this->ikuRows($targets),
            );

            return $bytes !== '' ? $bytes : null;
        } catch (Throwable $e) {
            log_message('error', 'Template SAKIP [iku_pk] gagal dirender, fallback layout bawaan: ' . $e->getMessage());

            return null;
        }
    }

    /**
     * Peta nilai scalar dokumen (semua sudah teks jadi).
     *
     * @param array<string,mixed> $agreement
     * @param array{name:string,parent_n1:string,parent_n2:string,address:string,city:string} $institution
     * @param array{pegawai_name?:string,pegawai_nip?:string,pegawai_jabatan?:string,atasan_name?:string,atasan_nip?:string,atasan_jabatan?:string} $signatories
     *
     * @return array<string,string>
     */
    public function valuesFor(array $agreement, array $institution, array $signatories = []): array
    {
        $t = static fn (string $k): string => trim((string) ($signatories[$k] ?? ''));

        return [
            'judul_dokumen'   => 'DAFTAR INDIKATOR KINERA (IKU) DAN TARGET',
            'tahun_pk'        => (string) ((int) ($agreement['year'] ?? 0)),
            'revisi_pk'       => (int) ($agreement['revision'] ?? 1) > 1 ? 'Revisi ' . (int) $agreement['revision'] : '—',
            'status_pk'       => strtoupper((string) ($agreement['status'] ?? '')),
            'tanggal_cetak'   => date('d/m/Y'),
            'penandatangan_pegawai' => $t('pegawai_name'),
            'nip_pegawai'     => $t('pegawai_nip'),
            'jabatan_pegawai' => $t('pegawai_jabatan'),
            'penandatangan_atasan' => $t('atasan_name'),
            'nip_atasan'      => $t('atasan_nip'),
            'jabatan_atasan'  => $t('atasan_jabatan'),
        ] + $this->satkerValues($institution);
    }

    /**
     * Baris tabel IKU untuk expandRepeatRows (satu peta per baris; kunci
     * 'iku.no'/'iku.kode'/'iku.nama' wajib ada di template).
     *
     * @param list<array<string,mixed>> $targets baris sakip_indicator_targets (+ join)
     *
     * @return list<array<string,string>>
     */
    public function ikuRows(array $targets): array
    {
        $rows = [];
        $no   = 1;
        $svc  = new SakipService();
        foreach ($targets as $t) {
            if (! is_array($t)) {
                continue;
            }
            $rows[] = [
                'iku.no'             => (string) $no,
                'iku.kode'           => trim((string) ($t['code_snapshot'] ?? '')),
                'iku.nama'           => trim((string) ($t['name_snapshot'] ?? '')),
                'iku.satuan'         => trim((string) ($t['unit_snapshot'] ?? '')) !== '' ? trim((string) $t['unit_snapshot']) : '—',
                'iku.metode'         => trim((string) (SakipService::AGGREGATION_LABELS[(string) ($t['aggregation_snapshot'] ?? 'sum')] ?? (string) ($t['aggregation_snapshot'] ?? '—'))),
                'iku.target_tahunan' => $svc->fmt((float) ($t['target_year'] ?? 0)),
                'iku.pic'            => trim((string) ($t['pic_name_snapshot'] ?? '')) !== '' ? trim((string) $t['pic_name_snapshot']) : '—',
                'iku.verifikator'    => trim((string) ($t['verifier_name_snapshot'] ?? '')) !== '' ? trim((string) $t['verifier_name_snapshot']) : '—',
                'iku.sasaran'        => trim((string) ($t['goal_code_snapshot'] ?? '')) . ' ' . trim((string) ($t['goal_title_snapshot'] ?? '')),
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
            'nama_satker'    => 'Nama satuan kerja',
            'unit_n1_satker' => 'Unit induk N+1',
            'unit_n2_satker' => 'Unit induk N+2',
            'alamat_satker'  => 'Alamat satuan kerja',
            'kota_satker'    => 'Kota satuan kerja',
        ];

        return [
            self::TYPE_IKU_PK => [
                'judul_dokumen'   => 'Judul dokumen (mis. DAFTAR IKU DAN TARGET)',
                'tahun_pk'        => 'Tahun Perjanjian Kinerja',
                'revisi_pk'       => 'Label revisi (mis. Revisi 2; "—" bila rev 1)',
                'status_pk'       => 'Status PK (DRAFT/ACTIVE/CLOSED)',
                'tanggal_cetak'   => 'Tanggal cetak (terformat)',
                'penandatangan_pegawai' => 'Nama pegawai yang terikat PK',
                'nip_pegawai'     => 'NIP pegawai',
                'jabatan_pegawai' => 'Jabatan pegawai',
                'penandatangan_atasan' => 'Nama atasan langsung',
                'nip_atasan'      => 'NIP atasan',
                'jabatan_atasan'  => 'Jabatan atasan',
                'iku.no'          => 'Nomor urut IKU (baris berulang)',
                'iku.kode'        => 'Kode IKU (baris berulang)',
                'iku.nama'        => 'Nama indikator (baris berulang)',
                'iku.satuan'      => 'Satuan IKU',
                'iku.metode'      => 'Metode agregasi (terjemahan)',
                'iku.target_tahunan' => 'Target tahunan (terformat)',
                'iku.pic'         => 'Nama PIC per IKU',
                'iku.verifikator' => 'Nama verifikator per IKU',
                'iku.sasaran'     => 'Kode + judul sasaran strategis',
            ] + $satkerDocs,
        ];
    }
}
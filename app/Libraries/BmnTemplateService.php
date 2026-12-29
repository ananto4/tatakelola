<?php

namespace App\Libraries;

use App\Models\BmnDocTemplateModel;
use App\Models\BmnDocTemplateVersionModel;
use Throwable;

/**
 * Template DOCX custom untuk cetakan Word modul BMN.
 *
 * Satu template aktif per jenis dokumen (SK Pengguna, BAST Penyerahan,
 * BAST Pengembalian). Render memakai DocumentTemplateDocxRenderer dengan
 * nilai yang sudah dipetakan dari snapshot penugasan (bmn_assignments),
 * sehingga isi dokumen tetap benar walau data induk berubah.
 *
 * Fallback selalu aman: bila tidak ada template aktif, berkas hilang,
 * atau render gagal — metode menerima null dan pemanggil memakai
 * layout bawaan BmnDocumentDocx. Kegagalan dicatat ke log (log_message),
 * bukan dilempar.
 */
class BmnTemplateService
{
    public const TYPE_SK       = 'sk';
    public const TYPE_HANDOVER = 'handover';
    public const TYPE_RETURN   = 'return';

    /** Direktori privat versi template (relatif terhadap WRITEPATH). */
    public const TEMPLATE_DIR = 'uploads/bmn-doc-templates';

    public const TYPE_LABELS = [
        self::TYPE_SK       => 'SK Pengguna',
        self::TYPE_HANDOVER => 'BAST Penyerahan',
        self::TYPE_RETURN   => 'BAST Pengembalian',
    ];

    /**
     * Jenis -> modul whitelist variabel di DocumentTemplateDocxRenderer.
     */
    public const TYPE_MODULES = [
        self::TYPE_SK       => 'bmn_sk',
        self::TYPE_HANDOVER => 'bmn_handover',
        self::TYPE_RETURN   => 'bmn_return',
    ];

    /**
     * Versi template aktif untuk sebuah jenis, lengkap dengan verifikasi
     * berkas terbaca. Null = pakai layout bawaan dari kode.
     *
     * @return array<string,mixed>|null baris bmn_doc_template_versions
     */
    public function activeVersion(string $docType): ?array
    {
        if (! isset(self::TYPE_LABELS[$docType])) {
            return null;
        }

        $tpl = (new BmnDocTemplateModel())->where('doc_type', $docType)->first();
        $versionId = (int) ($tpl['current_version_id'] ?? 0);
        if ($tpl === null || $versionId <= 0) {
            return null;
        }

        $version = (new BmnDocTemplateVersionModel())->find($versionId);
        if ($version === null || (int) $version['template_id'] !== (int) $tpl['id']) {
            log_message('error', 'Template BMN [' . $docType . ']: versi aktif #' . $versionId . ' tidak ditemukan/tidak milik jenis ini; fallback layout bawaan.');

            return null;
        }

        $full = WRITEPATH . ltrim((string) $version['file_path'], '/');
        if (! is_file($full) || ! is_readable($full)) {
            log_message('error', 'Template BMN [' . $docType . ']: berkas versi aktif tidak dapat dibaca (' . $version['file_path'] . '); fallback layout bawaan.');

            return null;
        }

        return $version;
    }

    /**
     * Render DOCX dengan template aktif. Mengembalikan null bila tidak
     * ada template / gagal render — pemilihnya jatuh ke layout bawaan.
     *
     * @param array<string,mixed>                    $assignment baris bmn_assignments (snapshot)
     * @param array{name:string,address:string,city:string} $institution
     */
    public function renderOrNull(string $docType, array $data, array $institution, array $assignments = []): ?string
    {
        try {
            $version = $this->activeVersion($docType);
            if ($version === null) {
                return null;
            }

            $values = $this->valuesFor($docType, $data, $institution);
            $prefix = '';
            $rows   = [];
            if ($docType === self::TYPE_SK) {
                $values['jumlah_aset'] = (string) count($assignments);
                if ($assignments === [] && (isset($data['asset_code_snapshot']) || isset($data['asset_name_snapshot']))) {
                    $assignments = [$data];
                }
                $prefix = 'aset';
                $no = 1;
                foreach ($assignments as $a) {
                    $rows[] = [
                        'aset.no'            => (string) $no,
                        'aset.kode_bmn'      => trim((string) ($a['asset_code_snapshot'] ?? '')),
                        'aset.nama_barang'   => trim((string) ($a['asset_name_snapshot'] ?? '')),
                        'aset.detail_barang' => trim((string) ($a['asset_detail_snapshot'] ?? '')),
                        'aset.ruangan'       => trim((string) ($a['room_name_snapshot'] ?? '')),
                    ];
                    $no++;
                }
            }
            $bytes = (new DocumentTemplateDocxRenderer())
                ->renderWithValues(WRITEPATH . ltrim((string) $version['file_path'], '/'), $values, $prefix, $rows);

            return $bytes !== '' ? $bytes : null;
        } catch (Throwable $e) {
            log_message('error', 'Template BMN [' . $docType . '] gagal dirender, fallback layout bawaan: ' . $e->getMessage());

            return null;
        }
    }

    /**
     * Peta nilai variabel per jenis dokumen (semua sudah teks jadi;
     * tanggal diformat seperti layout bawaan).
     *
     * @param array<string,mixed> $a
     * @param array{name:string,address:string,city:string} $institution
     *
     * @return array<string,string>
     */
    public function valuesFor(string $docType, array $a, array $institution): array
    {
        $f = static fn(string $k): string => trim((string) ($a[$k] ?? ''));
        $date = static fn(string $k): string => BmnDocumentDocx::formatDate($f($k));
        $satker = [
            'nama_satker'   => trim((string) ($institution['name'] ?? '')),
            'unit_n1_satker' => trim((string) ($institution['parent_n1'] ?? '')),
            'unit_n2_satker' => trim((string) ($institution['parent_n2'] ?? '')),
            'alamat_satker' => trim((string) ($institution['address'] ?? '')),
            'kota_satker'   => trim((string) ($institution['city'] ?? '')),
        ];

        // Fields bersama semua jenis.
        $common = [
            'kode_bmn'     => $f('asset_code_snapshot'),
            'nama_barang'  => $f('asset_name_snapshot'),
            'detail_barang' => $f('asset_detail_snapshot'),
            'nama_pengguna' => $f('user_full_name'),
            'nip_pengguna' => $f('user_nip'),
            'nomor_sk'     => $f('sk_number'),
            'tanggal_sk'   => $date('sk_date'),
        ];

        return match ($docType) {
            self::TYPE_HANDOVER => $common + $satker + [
                'nomor_berita_acara'   => $f('handover_number'),
                'tanggal_serah_terima' => $date('handover_date'),
                'nama_petugas_penyerah' => $f('handover_by_name'),
                'ruangan_barang'       => $f('room_name_snapshot'),
                'kondisi_barang'       => $f('handover_condition'),
                'catatan'              => $f('handover_notes'),
            ],
            self::TYPE_RETURN => $common + $satker + [
                'nomor_berita_acara'   => $f('return_number'),
                'tanggal_pengembalian' => $date('return_date'),
                'nama_petugas_penerima' => $f('returned_by_name'),
                'kondisi_barang'       => $f('return_condition'),
                'catatan'              => $f('return_notes'),
            ],
            default => $common + $satker + [
                'jabatan_pengguna'      => $f('user_position_name'),
                'unit_kerja_pengguna'   => $f('user_work_unit_name'),
                'ruangan_barang'        => $f('room_name_snapshot'),
                'nama_penandatangan'    => $f('sk_signatory_name'),
                'nip_penandatangan'    => $f('sk_signatory_nip'),
                'jabatan_penandatangan' => $f('sk_signatory_position_name'),
            ],
        };
    }

    /**
     * Dokumentasi variabel per jenis untuk panduan unggah di panel.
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
        $barangDocs = [
            'kode_bmn'      => 'Kode barang BMN',
            'nama_barang'   => 'Nama barang',
            'detail_barang' => 'Serial/nopol ringkas',
        ];

        return [
            self::TYPE_SK => [
                'nomor_sk'              => 'Nomor SK pengguna',
                'tanggal_sk'            => 'Tanggal SK (terformat)',
                'nama_pengguna'         => 'Nama pegawai pengguna',
                'nip_pengguna'          => 'NIP pengguna',
                'jabatan_pengguna'      => 'Jabatan pengguna',
                'unit_kerja_pengguna'   => 'Unit kerja pengguna',
                'ruangan_barang'        => 'Nama ruangan penempatan (aset pertama)',
                'jumlah_aset'           => 'Jumlah aset pada SK',
                'aset.no'               => 'Baris tabel: nomor urut aset',
                'aset.kode_bmn'         => 'Baris tabel: kode BMN aset',
                'aset.nama_barang'      => 'Baris tabel: nama barang aset',
                'aset.detail_barang'    => 'Baris tabel: serial/nopol ringkas',
                'aset.ruangan'          => 'Baris tabel: ruangan penempatan',
                'nama_penandatangan'    => 'Nama penandatangan (PPK)',
                'nip_penandatangan'    => 'NIP penandatangan (PPK)',
                'jabatan_penandatangan' => 'Jabatan penandatangan (PPK)',
            ] + $barangDocs + $satkerDocs,
            self::TYPE_HANDOVER => [
                'nomor_berita_acara'    => 'Nomor BAST penyerahan',
                'tanggal_serah_terima'  => 'Tanggal serah terima (terformat)',
                'nama_petugas_penyerah' => 'Nama petugas penyerah',
                'ruangan_barang'        => 'Nama ruangan penempatan',
                'kondisi_barang'        => 'Kondisi/kelengkapan saat serah',
                'catatan'               => 'Catatan tambahan (bila ada)',
            ] + $barangDocs + $satkerDocs,
            self::TYPE_RETURN => [
                'nomor_berita_acara'    => 'Nomor BAST pengembalian',
                'tanggal_pengembalian'  => 'Tanggal pengembalian (terformat)',
                'nama_petugas_penerima' => 'Nama petugas penerima',
                'kondisi_barang'        => 'Kondisi/kelengkapan saat kembali',
                'catatan'               => 'Catatan tambahan (bila ada)',
            ] + $barangDocs + $satkerDocs,
        ];
    }
}

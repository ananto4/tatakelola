<?php

namespace App\Libraries;

use App\Models\TravelDocTemplateModel;
use App\Models\TravelDocTemplateVersionModel;
use Throwable;

/**
 * Template DOCX custom untuk cetakan Word modul Surat Tugas & SPPD.
 *
 * Satu template aktif per jenis dokumen (Surat Tugas, SPPD). Render
 * memakai DocumentTemplateDocxRenderer dengan nilai yang sudah
 * dipetakan dari snapshot dokumen (travel_orders/sppds +
 * travel_participants), sehingga isi dokumen tetap benar walau data
 * induk berubah kemudian. Daftar peserta ST dirender sebagai baris
 * tabel berulang berprefix {{peserta.*}}.
 *
 * Fallback selalu aman: bila tidak ada template aktif, berkas hilang,
 * atau render gagal — metode menerima null dan pemanggil memakai
 * layout bawaan TravelDocumentDocx. Kegagalan dicatat ke log
 * (log_message), bukan dilempar.
 *
 * Cetakan gabungan banyak SPPD dalam satu berkas TIDAK memakai
 * template (tetap layout bawaan) — merge multi-render tidak didukung.
 */
class TravelTemplateService
{
    public const TYPE_ST   = 'st';
    public const TYPE_SPPD = 'sppd';

    /** Direktori privat versi template (relatif terhadap WRITEPATH). */
    public const TEMPLATE_DIR = 'uploads/travel-doc-templates';

    public const TYPE_LABELS = [
        self::TYPE_ST   => 'Surat Tugas',
        self::TYPE_SPPD => 'SPPD',
    ];

    /** Prefix baris tabel peserta pada template Surat Tugas. */
    public const ROW_PREFIX_PESERTA = 'peserta';

    /**
     * Jenis -> modul whitelist variabel di DocumentTemplateDocxRenderer.
     */
    public const TYPE_MODULES = [
        self::TYPE_ST   => 'travel_st',
        self::TYPE_SPPD => 'travel_sppd',
    ];

    /**
     * Versi template aktif untuk sebuah jenis, lengkap dengan verifikasi
     * berkas terbaca. Null = pakai layout bawaan dari kode.
     *
     * @return array<string,mixed>|null baris travel_doc_template_versions
     */
    public function activeVersion(string $docType): ?array
    {
        if (! isset(self::TYPE_LABELS[$docType])) {
            return null;
        }

        $tpl = (new TravelDocTemplateModel())->where('doc_type', $docType)->first();
        $versionId = (int) ($tpl['current_version_id'] ?? 0);
        if ($tpl === null || $versionId <= 0) {
            return null;
        }

        $version = (new TravelDocTemplateVersionModel())->find($versionId);
        if ($version === null || (int) $version['template_id'] !== (int) $tpl['id']) {
            log_message('error', 'Template Travel [' . $docType . ']: versi aktif #' . $versionId . ' tidak ditemukan/tidak milik jenis ini; fallback layout bawaan.');

            return null;
        }

        $full = WRITEPATH . ltrim((string) $version['file_path'], '/');
        if (! is_file($full) || ! is_readable($full)) {
            log_message('error', 'Template Travel [' . $docType . ']: berkas versi aktif tidak dapat dibaca (' . $version['file_path'] . '); fallback layout bawaan.');

            return null;
        }

        return $version;
    }

    /**
     * Render Surat Tugas dengan template aktif (termasuk baris peserta).
     * Mengembalikan null bila tidak ada template / gagal render —
     * pemanggil jatuh ke layout bawaan.
     *
     * @param array<string,mixed>                    $order        baris travel_orders (snapshot)
     * @param array<int,array<string,mixed>>         $participants baris travel_participants urut sequence_no
     * @param array{name:string,address:string,city:string} $institution
     */
    public function renderStOrNull(array $order, array $participants, array $institution): ?string
    {
        try {
            $version = $this->activeVersion(self::TYPE_ST);
            if ($version === null) {
                return null;
            }

            $bytes = (new DocumentTemplateDocxRenderer())->renderWithValues(
                WRITEPATH . ltrim((string) $version['file_path'], '/'),
                $this->valuesForSt($order, $institution),
                self::ROW_PREFIX_PESERTA,
                $this->participantRows($participants),
            );

            return $bytes !== '' ? $bytes : null;
        } catch (Throwable $e) {
            log_message('error', 'Template Travel [st] gagal dirender, fallback layout bawaan: ' . $e->getMessage());

            return null;
        }
    }

    /**
     * Render satu lembar SPPD dengan template aktif. Mengembalikan
     * null bila tidak ada template / gagal render.
     *
     * @param array<string,mixed>                    $sppd  baris sppds + snapshot pegawai (join participant) + kunci 'order'
     * @param array{name:string,address:string,city:string} $institution
     */
    public function renderSppdOrNull(array $sppd, array $institution): ?string
    {
        try {
            $version = $this->activeVersion(self::TYPE_SPPD);
            if ($version === null) {
                return null;
            }

            $bytes = (new DocumentTemplateDocxRenderer())->renderWithValues(
                WRITEPATH . ltrim((string) $version['file_path'], '/'),
                $this->valuesForSppd($sppd, $institution),
            );

            return $bytes !== '' ? $bytes : null;
        } catch (Throwable $e) {
            log_message('error', 'Template Travel [sppd] gagal dirender, fallback layout bawaan: ' . $e->getMessage());

            return null;
        }
    }

    /**
     * Peta nilai variabel scalar Surat Tugas (semua sudah teks jadi;
     * tanggal diformat seperti layout bawaan).
     *
     * @param array<string,mixed> $o
     * @param array{name:string,address:string,city:string} $institution
     *
     * @return array<string,string>
     */
    public function valuesForSt(array $o, array $institution): array
    {
        $f = static fn (string $k): string => trim((string) ($o[$k] ?? ''));

        return [
            'nomor_st'              => $f('st_number'),
            'tanggal_st'            => TravelDocumentDocx::formatDate($f('st_date') ?: null),
            'dasar_penugasan'       => $f('legal_basis'),
            'maksud_tugas'          => $f('purpose'),
            'tempat_brangkat'       => $f('origin_text'),
            'tempat_tujuan'         => $f('destination_text'),
            'tanggal_brangkat'      => TravelDocumentDocx::formatDate($f('departure_date') ?: null),
            'tanggal_kembali'       => TravelDocumentDocx::formatDate($f('return_date') ?: null),
            'alat_angkut'           => $f('transport_text'),
            'kendaraan_detail'      => $f('vehicle_detail_snapshot'),
            'catatan'               => $f('notes'),
            'nama_penandatangan'    => $f('st_signature_name'),
            'nip_penandatangan'     => $f('st_signature_nip'),
            'jabatan_penandatangan' => $f('st_signature_position'),
        ] + $this->satkerValues($institution);
    }

    /**
     * Baris tabel peserta: peta 'peserta.kunci' => teks per peserta
     * (urut sequence_no sesuai pemanggil). Semua kolom snapshot
     * identitas pegawai diekspos agar template bebas memilih.
     *
     * @param array<int,array<string,mixed>> $participants
     *
     * @return list<array<string,string>>
     */
    public function participantRows(array $participants): array
    {
        $rows = [];
        $no   = 1;
        foreach ($participants as $p) {
            if (! is_array($p)) {
                continue;
            }
            $rows[] = [
                'peserta.no'      => (string) $no,
                'peserta.nama'    => trim((string) ($p['employee_full_name'] ?? '')),
                'peserta.nip'     => trim((string) ($p['employee_nip'] ?? '')),
                'peserta.pangkat' => trim((string) ($p['employee_rank_grade'] ?? '')),
                'peserta.jabatan' => trim((string) ($p['employee_position_name'] ?? '')),
                'peserta.unit'    => trim((string) ($p['employee_work_unit_name'] ?? '')),
            ];
            $no++;
        }

        return $rows;
    }

    /**
     * Peta nilai variabel SPPD (satu lembar; snapshot perjalanan +
     * biaya manual petugas format Rupiah seperti layout bawaan).
     *
     * @param array<string,mixed> $sppd
     * @param array{name:string,address:string,city:string} $institution
     *
     * @return array<string,string>
     */
    public function valuesForSppd(array $sppd, array $institution = []): array
    {
        $f = static fn (string $k): string => trim((string) ($sppd[$k] ?? ''));
        $order = is_array($sppd['order'] ?? null) ? $sppd['order'] : [];
        $of    = static fn (string $k): string => trim((string) ($order[$k] ?? ''));

        $money = static function (?string $k) use ($sppd): string {
            $v = $sppd[$k] ?? null;

            return is_numeric($v) || ($v !== null && trim((string) $v) !== '')
                ? TravelDocumentDocx::formatMoney($v)
                : '—';
        };

        $total = 0.0;
        foreach (['cost_daily', 'cost_lodging', 'cost_transport', 'cost_other'] as $k) {
            $v = $sppd[$k] ?? null;
            if (is_numeric($v)) {
                $total += (float) $v;
            }
        }

        return [
            'nomor_sppd'            => $f('sppd_number'),
            'tanggal_sppd'          => TravelDocumentDocx::formatDate($f('sppd_date') ?: null),
            'nomor_st'              => $of('st_number'),
            'tanggal_st'            => TravelDocumentDocx::formatDate($of('st_date') ?: null),
            'nama_pejalan'          => $f('employee_full_name'),
            'nip_pejalan'           => $f('employee_nip'),
            'pangkat_pejalan'       => $f('employee_rank_grade'),
            'jabatan_pejalan'       => $f('employee_position_name'),
            'unit_kerja_pejalan'    => $f('employee_work_unit_name'),
            'tempat_brangkat'       => $f('origin_text'),
            'tempat_tujuan'         => $f('destination_text'),
            'tanggal_brangkat'      => TravelDocumentDocx::formatDate($f('departure_date') ?: null),
            'tanggal_kembali'       => TravelDocumentDocx::formatDate($f('return_date') ?: null),
            'alat_angkut'           => $f('transport_text'),
            'maksud_perjalanan'     => $f('purpose'),
            'tingkat_biaya'         => $f('allowance_level'),
            'pengikut'              => $f('companion_text'),
            'uang_harian'           => $money('cost_daily'),
            'uang_penginapan'       => $money('cost_lodging'),
            'uang_transport'        => $money('cost_transport'),
            'uang_lain'             => $money('cost_other'),
            'jumlah_biaya'          => TravelDocumentDocx::formatMoney($total),
            'catatan_biaya'         => $f('cost_notes'),
            'catatan'               => $f('notes'),
            'nama_penandatangan'    => $f('sppd_signature_name'),
            'nip_penandatangan'     => $f('sppd_signature_nip'),
            'jabatan_penandatangan' => $f('sppd_signature_position'),
        ] + $this->satkerValues($institution);
    }

    /**
     * Nilai kop satuan kerja (bersama semua jenis).
     *
     * @param array<string,mixed> $institution
     *
     * @return array<string,string>
     */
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
     * Dokumentasi variabel per jenis untuk panduan unggah di panel.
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
        $ttdDocs = [
            'nama_penandatangan'    => 'Nama penandatangan',
            'nip_penandatangan'     => 'NIP penandatangan',
            'jabatan_penandatangan' => 'Jabatan penandatangan',
        ];

        return [
            self::TYPE_ST => [
                'nomor_st'          => 'Nomor Surat Tugas',
                'tanggal_st'        => 'Tanggal ST (terformat)',
                'dasar_penugasan'   => 'Dasar penugasan (SE/undangan/disposisi)',
                'maksud_tugas'      => 'Maksud/uraian tugas',
                'tempat_brangkat'   => 'Tempat berangkat',
                'tempat_tujuan'     => 'Tempat tujuan',
                'tanggal_brangkat'  => 'Tanggal berangkat (terformat)',
                'tanggal_kembali'   => 'Tanggal kembali (terformat)',
                'alat_angkut'       => 'Alat angkut yang digunakan',
                'kendaraan_detail'  => 'Nama + nopol kendaraan (snapshot)',
                'catatan'           => 'Catatan tambahan (bila ada)',
                'peserta.no'        => 'Peserta: nomor urut (baris tabel berulang)',
                'peserta.nama'      => 'Peserta: nama lengkap',
                'peserta.nip'       => 'Peserta: NIP',
                'peserta.pangkat'   => 'Peserta: pangkat/golongan',
                'peserta.jabatan'   => 'Peserta: jabatan',
                'peserta.unit'      => 'Peserta: unit kerja',
            ] + $ttdDocs + $satkerDocs,
            self::TYPE_SPPD => [
                'nomor_sppd'            => 'Nomor SPPD',
                'tanggal_sppd'          => 'Tanggal SPPD (terformat)',
                'nomor_st'              => 'Nomor Surat Tugas terkait',
                'tanggal_st'            => 'Tanggal ST (terformat)',
                'nama_pejalan'          => 'Nama pegawai bepergian',
                'nip_pejalan'           => 'NIP pegawai',
                'pangkat_pejalan'       => 'Pangkat/golongan ruang',
                'jabatan_pejalan'       => 'Jabatan',
                'unit_kerja_pejalan'    => 'Unit kerja',
                'tempat_brangkat'       => 'Tempat berangkat',
                'tempat_tujuan'         => 'Tempat tujuan',
                'tanggal_brangkat'      => 'Tanggal berangkat (terformat)',
                'tanggal_kembali'       => 'Tanggal kembali (terformat)',
                'alat_angkut'           => 'Alat angkut yang digunakan',
                'maksud_perjalanan'     => 'Maksud perjalanan dinas',
                'tingkat_biaya'         => 'Tingkat biaya perjalanan dinas',
                'pengikut'              => 'Pengikut yang diperkenankan (bila ada)',
                'uang_harian'           => 'Uang harian per hari (Rupiah)',
                'uang_penginapan'       => 'Biaya penginapan (Rupiah)',
                'uang_transport'        => 'Biaya transportasi (Rupiah)',
                'uang_lain'             => 'Biaya lain-lain (Rupiah)',
                'jumlah_biaya'          => 'Jumlah seluruh komponen biaya (Rupiah)',
                'catatan_biaya'         => 'Catatan komponen biaya (bila ada)',
                'catatan'               => 'Catatan tambahan (bila ada)',
            ] + $ttdDocs + $satkerDocs,
        ];
    }
}

<?php

namespace App\Libraries;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Renderer template DOCX custom untuk Dokumen & SK.
 *
 * DOCX adalah ZIP berisi XML. Renderer membuka paket sebagai ZIP,
 * mem-parsing word/document.xml dengan DOM (non-network, tanpa
 * external entity), mengganti variabel {{...}} dari snapshot dokumen
 * + anggota, lalu menulis DOCX baru. Bagian paket lain (styles,
 * numbering, gambar, relasi) disalin apa adanya.
 *
 * Variabel yang dikenali (unknown dibiarkan apa adanya agar
 * kesalahan ketik terlihat pada pratinjau petugas):
 *   {{jenis_dokumen}} {{nomor_dokumen}} {{tanggal_dokumen}} {{judul}}
 *   {{menimbang}} {{dasar}} {{isi_dokumen}}
 *   {{nama_penandatangan}} {{nip_penandatangan}} {{jabatan_penandatangan}}
 *   {{nama_satker}} {{alamat_satker}} {{kota_satker}}
 *   {{berlaku_dari}} {{berlaku_sampai}} {{keterangan_lampiran}}
 * Baris anggota (hanya baris tabel level atas yang memuat variabel
 * anggota.*): {{anggota.no}} {{anggota.nama}} {{anggota.nip}}
 *   {{anggota.jabatan}} {{anggota.pangkat}} {{anggota.unit}} {{anggota.peran}}
 *
 * Word sering membagi satu variabel ke beberapa run. Penggantian
 * dilakukan per paragraf: teks semua run digabung, hasil render
 * ditulis ke run pertama, run berikutnya dikosongkan. Teks
 * multi-baris dirender dengan <w:br/> Word.
 *
 * Scope MVP yang disengaja: hanya body (word/document.xml). Header/
 * footer, text box, SmartArt, footnote, content control, tracked
 * changes, dan tabel bersarang tidak diparsing.
 */
class DocumentTemplateDocxRenderer
{
    public const MAX_UPLOAD_BYTES = 10 * 1024 * 1024;
    public const MAX_ZIP_ENTRIES  = 1000;
    public const MAX_UNCOMPRESSED_BYTES = 64 * 1024 * 1024;

    private const DOC_NS = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    private const VAR_PATTERN = '/\{\{([a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*)?)\}\}/';

    /** @var list<string> variabel dokumen yang dikenal */
    public const KNOWN_VARIABLES = [
        'jenis_dokumen', 'nomor_dokumen', 'tanggal_dokumen', 'judul',
        'menimbang', 'dasar', 'isi_dokumen',
        'nama_penandatangan', 'nip_penandatangan', 'jabatan_penandatangan',
        'nama_satker', 'alamat_satker', 'kota_satker',
        'berlaku_dari', 'berlaku_sampai', 'keterangan_lampiran',
    ];

    /** @var list<string> variabel anggota pada baris tabel */
    public const MEMBER_VARIABLES = [
        'anggota.no', 'anggota.nama', 'anggota.nip',
        'anggota.jabatan', 'anggota.pangkat', 'anggota.unit', 'anggota.peran',
        'anggota.tugas',
    ];

    /** @var list<string> variabel modul BMN — SK Pengguna */
    public const BMN_SK_VARIABLES = [
        'nomor_sk', 'tanggal_sk',
        'nama_pengguna', 'nip_pengguna', 'jabatan_pengguna', 'unit_kerja_pengguna',
        'kode_bmn', 'nama_barang', 'detail_barang', 'ruangan_barang',
        'jumlah_aset',
        'aset.no', 'aset.kode_bmn', 'aset.nama_barang', 'aset.detail_barang', 'aset.ruangan',
        'nama_penandatangan', 'nip_penandatangan', 'jabatan_penandatangan',
        'nama_satker', 'unit_n1_satker', 'unit_n2_satker', 'alamat_satker', 'kota_satker',
    ];

    /** @var list<string> variabel modul BMN — BAST Penyerahan */
    public const BMN_HANDOVER_VARIABLES = [
        'nomor_berita_acara', 'tanggal_serah_terima', 'nama_petugas_penyerah',
        'nama_pengguna', 'nip_pengguna',
        'kode_bmn', 'nama_barang', 'detail_barang', 'ruangan_barang',
        'nomor_sk', 'tanggal_sk', 'kondisi_barang', 'catatan',
        'nama_satker', 'unit_n1_satker', 'unit_n2_satker', 'alamat_satker', 'kota_satker',
    ];

    /** @var list<string> variabel modul BMN — BAST Pengembalian */
    public const BMN_RETURN_VARIABLES = [
        'nomor_berita_acara', 'tanggal_pengembalian', 'nama_petugas_penerima',
        'nama_pengguna', 'nip_pengguna',
        'kode_bmn', 'nama_barang', 'detail_barang',
        'nomor_sk', 'tanggal_sk', 'kondisi_barang', 'catatan',
        'nama_satker', 'unit_n1_satker', 'unit_n2_satker', 'alamat_satker', 'kota_satker',
    ];

    /** @var list<string> variabel modul Travel — Surat Tugas */
    public const TRAVEL_ST_VARIABLES = [
        'nomor_st', 'tanggal_st', 'dasar_penugasan', 'maksud_tugas',
        'tempat_brangkat', 'tempat_tujuan',
        'tanggal_brangkat', 'tanggal_kembali',
        'alat_angkut', 'kendaraan_detail', 'catatan',
        'nama_penandatangan', 'nip_penandatangan', 'jabatan_penandatangan',
        'peserta.no', 'peserta.nama', 'peserta.nip',
        'peserta.pangkat', 'peserta.jabatan', 'peserta.unit',
        'nama_satker', 'unit_n1_satker', 'unit_n2_satker', 'alamat_satker', 'kota_satker',
    ];

    /** @var list<string> variabel modul Travel — SPPD */
    public const TRAVEL_SPPD_VARIABLES = [
        'nomor_sppd', 'tanggal_sppd',
        'nomor_st', 'tanggal_st',
        'nama_pejalan', 'nip_pejalan', 'pangkat_pejalan',
        'jabatan_pejalan', 'unit_kerja_pejalan',
        'tempat_brangkat', 'tempat_tujuan',
        'tanggal_brangkat', 'tanggal_kembali',
        'alat_angkut', 'maksud_perjalanan',
        'tingkat_biaya', 'pengikut',
        'uang_harian', 'uang_penginapan', 'uang_transport', 'uang_lain', 'jumlah_biaya',
        'catatan_biaya', 'catatan',
        'nama_penandatangan', 'nip_penandatangan', 'jabatan_penandatangan',
        'nama_satker', 'unit_n1_satker', 'unit_n2_satker', 'alamat_satker', 'kota_satker',
    ];

    /** @var list<string> variabel modul Renja/RKA — matriks rencana kerja */
    public const RENJA_RKA_VARIABLES = [
        'nomor_rka', 'tanggal_rka', 'tahun_anggaran',
        'unit_kerja', 'penanggung_jawab',
        'total_pagu', 'total_realisasi', 'persentase_capaian',
        'ringkasan', 'catatan',
        'kegiatan.no', 'kegiatan.nama', 'indikator', 'target',
        'satuan', 'volume', 'pagu_indikatif', 'realisasi', 'sumber_dana',
        'nama_satker', 'unit_n1_satker', 'unit_n2_satker', 'alamat_satker', 'kota_satker',
        'nama_penandatangan', 'nip_penandatangan', 'jabatan_penandatangan',
    ];

    /**
     * Variabel template dokumen SAKIP (daftar IKU + target Perjanjian
     * Kinerja): scalar dokumen + baris IKU berulang (prefix 'iku').
     */
    public const SAKIP_IKU_VARIABLES = [
        'judul_dokumen', 'tahun_pk', 'revisi_pk', 'status_pk',
        'nama_satker', 'unit_n1_satker', 'unit_n2_satker', 'alamat_satker', 'kota_satker',
        'tanggal_cetak', 'penandatangan_pegawai', 'nip_pegawai', 'jabatan_pegawai',
        'penandatangan_atasan', 'nip_atasan', 'jabatan_atasan',
        'iku.no', 'iku.kode', 'iku.nama', 'iku.satuan', 'iku.metode',
        'iku.target_tahunan', 'iku.pic', 'iku.verifikator', 'iku.sasaran',
    ];

    /**
     * Whitelist variabel per modul template. 'dokumen' memakai gabung
     * KNOWN_VARIABLES + MEMBER_VARIABLES (perilaku lama).
     */
    public const MODULES = ['dokumen', 'bmn_sk', 'bmn_handover', 'bmn_return', 'travel_st', 'travel_sppd', 'renja_rka', 'sakip_iku'];

    /**
     * Daftar variabel yang dikenal untuk sebuah modul (validasi template).
     *
     * @return list<string>
     */
    public static function knownVariables(string $module): array
    {
        return match ($module) {
            'bmn_sk'       => self::BMN_SK_VARIABLES,
            'bmn_handover' => self::BMN_HANDOVER_VARIABLES,
            'bmn_return'   => self::BMN_RETURN_VARIABLES,
            'travel_st'    => self::TRAVEL_ST_VARIABLES,
            'travel_sppd'  => self::TRAVEL_SPPD_VARIABLES,
            'renja_rka'    => self::RENJA_RKA_VARIABLES,
            'sakip_iku'    => self::SAKIP_IKU_VARIABLES,
            'dokumen'      => array_merge(self::KNOWN_VARIABLES, self::MEMBER_VARIABLES),
            default        => throw new InvalidArgumentException('Modul template tidak dikenal: ' . $module),
        };
    }

    /** Apakah ekstensi zip tersedia (upload custom wajib ZipArchive). */
    public static function zipAvailable(): bool
    {
        return class_exists(ZipArchive::class);
    }

    /**
     * Validasi berkas DOCX template dan kembalikan daftar variabel
     * terdeteksi (urut kemunculan, tanpa kurung). Melempar
     * InvalidArgumentException dengan pesan Bahasa Indonesia bila
     * berkas tidak memenuhi syarat.
     *
     * $module memilih whitelist variabel 'unknown' (lihat MODULES);
     * default 'dokumen' agar pemanggil lama tetap kompatibel.
     *
     * @return array{variables:list<string>,unknown_variables:list<string>,size_bytes:int,sha256:string}
     */
    public function validateTemplateFile(string $path, string $module = 'dokumen'): array
    {
        $known = self::knownVariables($module); // melempar bila modul tak dikenal
        if (! self::zipAvailable()) {
            throw new InvalidArgumentException('Ekstensi PHP zip tidak tersedia di server sehingga template DOCX custom tidak dapat dipakai. Layout standar tetap berjalan.');
        }
        if (! is_file($path) || ! is_readable($path)) {
            throw new InvalidArgumentException('Berkas template tidak ditemukan atau tidak dapat dibaca.');
        }
        $size = (int) filesize($path);
        if ($size <= 0) {
            throw new InvalidArgumentException('Berkas template kosong.');
        }
        if ($size > self::MAX_UPLOAD_BYTES) {
            throw new InvalidArgumentException('Ukuran berkas template melebihi 10 MB.');
        }

        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new InvalidArgumentException('Berkas bukan dokumen DOCX/ZIP yang valid.');
        }

        try {
            $names = [];
            $totalUncompressed = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if ($stat === false) {
                    continue;
                }
                $name = (string) ($stat['name'] ?? '');
                $names[] = $name;
                $totalUncompressed += (int) ($stat['size'] ?? 0);
                if ($totalUncompressed > self::MAX_UNCOMPRESSED_BYTES) {
                    throw new InvalidArgumentException('Isi template setelah dibuka melebihi batas aman (64 MB). Kemungkinan zip bomb.');
                }
            }
            if ($zip->numFiles > self::MAX_ZIP_ENTRIES) {
                throw new InvalidArgumentException('Jumlah berkas dalam DOCX melebihi batas aman.');
            }
            if (! in_array('[Content_Types].xml', $names, true)) {
                throw new InvalidArgumentException('Berkas bukan dokumen DOCX yang valid (tidak ada [Content_Types].xml).');
            }
            foreach ($names as $name) {
                $lower = strtolower($name);
                if (str_contains($lower, 'vbaproject.bin')
                    || str_contains($lower, 'activex')
                    || str_contains($lower, '/embeddings/')
                    || str_ends_with($lower, '.docm')) {
                    throw new InvalidArgumentException('Template mengandung makro atau objek aktif (VBA/ActiveX/OLE) sehingga ditolak demi keamanan. Simpan ulang sebagai .docx biasa tanpa makro.');
                }
            }
            $documentXml = $zip->getFromName('word/document.xml');
            if ($documentXml === false || trim($documentXml) === '') {
                throw new InvalidArgumentException('Template tidak memiliki word/document.xml yang valid.');
            }
        } finally {
            $zip->close();
        }

        $dom = $this->loadXml($documentXml);
        $vars = $this->detectVariables($dom);
        $unknown = array_values(array_diff($vars, $known));

        return [
            'variables' => $vars,
            'unknown_variables' => $unknown,
            'size_bytes' => $size,
            'sha256' => hash_file('sha256', $path) ?: '',
        ];
    }

    /**
     * Render DOCX dari berkas template terhadap data dokumen.
     *
     * @param array<string,mixed> $doc       baris documents (snapshot)
     * @param list<array<string,mixed>> $members baris document_members urut sequence_no
     * @param array{name:string,address:string,city:string} $institution
     */
    public function render(string $templatePath, array $doc, array $members, array $institution): string
    {
        if (! self::zipAvailable()) {
            throw new RuntimeException('Ekstensi PHP zip tidak tersedia sehingga template DOCX custom tidak dapat dirender.');
        }
        if (! is_file($templatePath) || ! is_readable($templatePath)) {
            throw new RuntimeException('Berkas template DOCX snapshot tidak ditemukan. Dokumen yang sudah terbit tidak dapat dicetak dengan template yang hilang.');
        }

        $zip = new ZipArchive();
        if ($zip->open($templatePath) !== true) {
            throw new RuntimeException('Berkas template DOCX snapshot tidak valid.');
        }

        try {
            $documentXml = $zip->getFromName('word/document.xml');
            if ($documentXml === false || trim($documentXml) === '') {
                throw new RuntimeException('Template DOCX snapshot tidak memiliki word/document.xml.');
            }

            $dom = $this->loadXml($documentXml);
            $values = $this->docValues($doc, $institution);
            $this->expandMemberRows($dom, $members);
            $this->replaceInParagraphs($dom, $values);

            return $this->writeRenderedPackage($zip, $dom);
        } finally {
            $zip->close();
        }
    }

    /**
     * Render DOCX dari berkas template dengan nilai yang sudah jadi
     * (peta key => isi teks). Dipakai modul lain (mis. BMN/Travel) yang
     * punya sumber data sendiri — tanpa baris anggota/tabel pengulangan.
     *
     * Opsional $rowPrefix + $rows: tabel level atas yang memuat
     * {{prefix.kunci}} digandakan per baris $rows (tiap baris = peta
     * 'prefix.kunci' => teks); bila $rows kosong baris pola dihapus.
     * Dipakai Surat Tugas untuk daftar peserta ({{peserta.*}}).
     *
     * Variabel di template yang tidak ada di $values dibiarkan apa
     * adanya (konsisten dengan render()); kunci yang tidak valid
     * (bukan huruf kecil/angka/underscore) disaring diam-diam.
     *
     * @param array<string,mixed>              $values
     * @param list<array<string,string>>       $rows
     */
    public function renderWithValues(string $templatePath, array $values, string $rowPrefix = '', array $rows = []): string
    {
        if (! self::zipAvailable()) {
            throw new RuntimeException('Ekstensi PHP zip tidak tersedia sehingga template DOCX custom tidak dapat dirender.');
        }
        if (! is_file($templatePath) || ! is_readable($templatePath)) {
            throw new RuntimeException('Berkas template DOCX tidak ditemukan atau tidak dapat dibaca.');
        }

        $zip = new ZipArchive();
        if ($zip->open($templatePath) !== true) {
            throw new RuntimeException('Berkas template DOCX tidak valid.');
        }

        try {
            $documentXml = $zip->getFromName('word/document.xml');
            if ($documentXml === false || trim($documentXml) === '') {
                throw new RuntimeException('Template DOCX tidak memiliki word/document.xml.');
            }

            $dom = $this->loadXml($documentXml);
            if ($rowPrefix !== '' && preg_match('/^[a-z][a-z0-9_]*$/', $rowPrefix) === 1) {
                $this->expandRepeatRows($dom, $rowPrefix, $rows);
            }
            $clean = [];
            foreach ($values as $key => $val) {
                $k = strtolower(trim((string) $key));
                if (preg_match('/^[a-z][a-z0-9_]*$/', $k) === 1) {
                    $clean[$k] = (string) $val;
                }
            }
            $this->replaceInParagraphs($dom, $clean);

            return $this->writeRenderedPackage($zip, $dom);
        } finally {
            $zip->close();
        }
    }

    /**
     * Tulis paket DOCX baru: salin seluruh entri template, ganti
     * word/document.xml dengan hasil render DOM. Berbagi oleh render()
     * dan renderWithValues().
     */
    private function writeRenderedPackage(ZipArchive $zip, DOMDocument $dom): string
    {
        $renderedXml = $dom->saveXML();
        if ($renderedXml === false || $renderedXml === '') {
            throw new RuntimeException('Gagal merender template DOCX.');
        }

        $outPath = tempnam(sys_get_temp_dir(), 'docx_tpl_');
        if ($outPath === false) {
            throw new RuntimeException('Direktori sementara tidak tersedia untuk merender DOCX.');
        }
        $out = new ZipArchive();
        if ($out->open($outPath, ZipArchive::OVERWRITE) !== true) {
            @unlink($outPath);
            throw new RuntimeException('Gagal membuat berkas DOCX hasil render.');
        }
        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if ($stat === false) {
                    continue;
                }
                $name = (string) ($stat['name'] ?? '');
                if ($name === '' || str_ends_with($name, '/')) {
                    continue;
                }
                if ($name === 'word/document.xml') {
                    $out->addFromString($name, $renderedXml);
                } else {
                    $data = $zip->getFromIndex($i);
                    if ($data !== false) {
                        $out->addFromString($name, $data);
                    }
                }
            }
            if (! $out->close()) {
                throw new RuntimeException('Gagal menyelesaikan berkas DOCX hasil render.');
            }
        } catch (Throwable $e) {
            $out->close();
            @unlink($outPath);
            throw $e;
        }

        $bytes = file_get_contents($outPath);
        @unlink($outPath);
        if ($bytes === false || $bytes === '') {
            throw new RuntimeException('Gagal membaca berkas DOCX hasil render.');
        }

        return $bytes;
    }

    // ------------------------------------------------------------------ nilai

    /**
     * @param array<string,mixed> $doc
     * @param array{name?:string,address?:string,city?:string} $institution
     *
     * @return array<string,string>
     */
    private function docValues(array $doc, array $institution): array
    {
        $f = static fn(string $k): string => trim((string) ($doc[$k] ?? ''));
        $date = static fn(string $ymd): string => $ymd !== '' ? GenericDocumentDocx::formatDate($ymd) : '';

        return [
            'jenis_dokumen'        => $f('template_name_snapshot'),
            'nomor_dokumen'        => $f('number_text'),
            'tanggal_dokumen'      => $date($f('document_date')),
            'judul'                => $f('title'),
            'menimbang'            => $f('considerations_text'),
            'dasar'                => $f('legal_basis'),
            'isi_dokumen'          => $f('content_text'),
            'nama_penandatangan'   => $f('signature_name'),
            'nip_penandatangan'    => $f('signature_nip'),
            'jabatan_penandatangan' => $f('signature_position'),
            'nama_satker'          => trim((string) ($institution['name'] ?? '')),
            'unit_n1_satker'       => trim((string) ($institution['parent_n1'] ?? '')),
            'unit_n2_satker'       => trim((string) ($institution['parent_n2'] ?? '')),
            'alamat_satker'        => trim((string) ($institution['address'] ?? '')),
            'kota_satker'          => trim((string) ($institution['city'] ?? '')),
            'berlaku_dari'         => $date($f('valid_from')),
            'berlaku_sampai'       => $date($f('valid_until')),
            'keterangan_lampiran'  => $f('attachment_note'),
        ];
    }

    /**
     * @param array<string,mixed> $m document_members
     */
    private function memberValues(array $m, int $no): array
    {
        $pos = trim((string) ($m['member_position_name'] ?? ''));
        $unit = trim((string) ($m['member_work_unit_name'] ?? ''));
        $jabatan = $pos !== '' ? ($unit !== '' ? $pos . ' — ' . $unit : $pos) : $unit;

        return [
            'anggota.no'      => (string) $no,
            'anggota.nama'    => trim((string) ($m['member_name'] ?? '')),
            'anggota.nip'     => trim((string) ($m['member_nip'] ?? '')),
            'anggota.jabatan' => $jabatan,
            'anggota.pangkat' => trim((string) ($m['member_rank_grade'] ?? '')),
            'anggota.unit'    => $unit,
            'anggota.peran'   => trim((string) ($m['role_text'] ?? '')),
            'anggota.tugas'   => trim((string) ($m['tugas'] ?? '')),
            ];
    }

    // ------------------------------------------------------------------ parsing

    private function loadXml(string $xml): DOMDocument
    {
        $prev = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $dom = new DOMDocument();
        // NONET + tanpa DTD eksternal: template tidak tepercaya.
        $ok = $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $errors = libxml_get_errors();
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        if (! $ok || $dom->documentElement === null) {
            throw new InvalidArgumentException('word/document.xml pada template tidak dapat diparsing sebagai XML yang valid.');
        }
        foreach ($errors as $e) {
            if ($e->level >= LIBXML_ERR_FATAL) {
                throw new InvalidArgumentException('word/document.xml pada template tidak valid.');
            }
        }
        if (stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            throw new InvalidArgumentException('Template mengandung deklarasi DTD/entity yang tidak diizinkan demi keamanan.');
        }

        return $dom;
    }

    /**
     * Deteksi variabel pada seluruh teks w:t (termasuk header tabel).
     *
     * @return list<string>
     */
    private function detectVariables(DOMDocument $dom): array
    {
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', self::DOC_NS);
        $found = [];
        $nodes = $xpath->query('//w:t');
        if ($nodes !== false) {
            foreach ($nodes as $node) {
                if (preg_match_all(self::VAR_PATTERN, (string) $node->textContent, $m)) {
                    foreach ($m[1] as $v) {
                        if (! in_array($v, $found, true)) {
                            $found[] = $v;
                        }
                    }
                }
            }
        }

        return $found;
    }

    /**
     * Gandakan/hapus baris anggota pada tabel level atas.
     *
     * Baris yang memuat variabel anggota.* diangggap baris pola:
     * digandakan per anggota (variabel diganti per baris), atau
     * dihapus bila tidak ada anggota.
     *
     * @param list<array<string,mixed>> $members
     */
    private function expandMemberRows(DOMDocument $dom, array $members): void
    {
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', self::DOC_NS);

        $tables = $xpath->query('/w:document/w:body/w:tbl');
        if ($tables === false) {
            return;
        }

        foreach ($tables as $tbl) {
            if (! $tbl instanceof DOMElement) {
                continue;
            }
            $rows = [];
            foreach ($tbl->childNodes as $child) {
                if ($child instanceof DOMElement && $child->localName === 'tr') {
                    $rows[] = $child;
                }
            }
            foreach ($rows as $tr) {
                $text = $this->elementText($tr);
                if (! preg_match('/\{\{anggota\.[a-z_]+\}\}/', $text)) {
                    continue;
                }
                if ($members === []) {
                    $tbl->removeChild($tr);
                    continue;
                }
                $no = 1;
                foreach ($members as $m) {
                    $clone = $tr->cloneNode(true);
                    $this->replaceInParagraphsOf($clone, $this->memberValues(is_array($m) ? $m : [], $no));
                    $tbl->insertBefore($clone, $tr);
                    $no++;
                }
                $tbl->removeChild($tr);
            }
        }
    }

    /**
     * Gandakan/hapus baris tabel pengulangan dengan prefix variabel
     * bebas (mis. 'peserta' untuk {{peserta.no}}). Versi generik dari
     * expandMemberRows(): pemanggil menyusun sendiri nilai per baris
     * sebagai peta 'prefix.kunci' => teks. Baris pola = baris tabel
     * level atas yang memuat minimal satu {{prefix.xxx}}; digandakan
     * per baris $rows atau dihapus bila $rows kosong.
     *
     * @param list<array<string,string>> $rows
     */
    private function expandRepeatRows(DOMDocument $dom, string $prefix, array $rows): void
    {
        $pattern = '/\{\{' . preg_quote($prefix, '/') . '\.[a-z_]+\}\}/';

        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', self::DOC_NS);

        $tables = $xpath->query('/w:document/w:body/w:tbl');
        if ($tables === false) {
            return;
        }

        foreach ($tables as $tbl) {
            if (! $tbl instanceof DOMElement) {
                continue;
            }
            $rowsTbl = [];
            foreach ($tbl->childNodes as $child) {
                if ($child instanceof DOMElement && $child->localName === 'tr') {
                    $rowsTbl[] = $child;
                }
            }
            foreach ($rowsTbl as $tr) {
                $text = $this->elementText($tr);
                if (preg_match($pattern, $text) !== 1) {
                    continue;
                }
                if ($rows === []) {
                    $tbl->removeChild($tr);
                    continue;
                }
                foreach ($rows as $rowValues) {
                    $clone = $tr->cloneNode(true);
                    $flat = [];
                    foreach (is_array($rowValues) ? $rowValues : [] as $key => $val) {
                        $k = strtolower(trim((string) $key));
                        if (str_starts_with($k, $prefix . '.')) {
                            $flat[$k] = (string) $val;
                        }
                    }
                    $this->replaceInParagraphsOf($clone, $flat);
                    $tbl->insertBefore($clone, $tr);
                }
                $tbl->removeChild($tr);
            }
        }
    }

    /**
     * Ganti variabel dokumen pada semua paragraf di body.
     *
     * @param array<string,string> $values
     */
    private function replaceInParagraphs(DOMDocument $dom, array $values): void
    {
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', self::DOC_NS);
        $paras = $xpath->query('//w:p');
        if ($paras === false) {
            return;
        }
        foreach ($paras as $p) {
            if ($p instanceof DOMElement) {
                $this->replaceParagraph($dom, $p, $values);
            }
        }
    }

    /**
     * Ganti variabel (dokumen/anggota) pada semua paragraf dalam subtree.
     *
     * @param array<string,string> $values
     */
    private function replaceInParagraphsOf(DOMNode $root, array $values): void
    {
        $dom = $root instanceof DOMDocument ? $root : $root->ownerDocument;
        if ($dom === null) {
            return;
        }
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', self::DOC_NS);
        $paras = $xpath->query('.//w:p', $root);
        if ($paras === false) {
            return;
        }
        foreach ($paras as $p) {
            if ($p instanceof DOMElement) {
                $this->replaceParagraph($dom, $p, $values);
            }
        }
    }

    /**
     * Render satu paragraf: gabung teks semua run, substitusi, tulis
     * hasil ke run pertama dengan memecah nilai multi-baris menjadi
     * segmen teks + <w:br/>, kosongkan run-space lainnya.
     *
     * @param array<string,string> $values
     */
    private function replaceParagraph(DOMDocument $dom, DOMElement $p, array $values): void
    {
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', self::DOC_NS);
        $textNodes = $xpath->query('.//w:t', $p);
        if ($textNodes === false || $textNodes->length === 0) {
            return;
        }

        $plain = '';
        foreach ($textNodes as $tn) {
            $plain .= (string) $tn->textContent;
        }
        if (! str_contains($plain, '{{')) {
            return;
        }

        // Variabel bisa terpecah antar-run, termasuk di dalam token
        // ("{{tanggal" + "_dokumen}}") dan bisa diberi spasi
        // ("{{ judul }}"). Normalisasi: (1) hapus spasi di tepi token,
        // (2) hapus spasi yang terlanjur terpecah di tengah token di
        // dalam kurung variabel.
        $normalized = preg_replace("/\{\{\s*([a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*)?)\s*\}\}/", '{{$1}}', $plain) ?? $plain;
        $normalized = preg_replace_callback("/\{\{\s*([a-z][a-z0-9_ .]*?)\s*\}\}/", static function (array $m): string {
            $key = preg_replace('/\s+/', '', trim($m[1])) ?? '';

            return '{{' . $key . '}}';
        }, $normalized) ?? $normalized;
        $rendered = preg_replace_callback(self::VAR_PATTERN, static function (array $m) use ($values): string {
            return array_key_exists($m[1], $values) ? $values[$m[1]] : $m[0];
        }, $normalized ?? $plain);
        if ($rendered === null) {
            return;
        }

        $first = $textNodes->item(0);
        if ($first === null) {
            return;
        }
        $run = $this->ancestorRun($first);
        if ($run === null) {
            // Teks di luar run (jarang): tulis langsung ke w:t pertama.
            $first->textContent = $rendered;
            for ($i = 1; $i < $textNodes->length; $i++) {
                $n = $textNodes->item($i);
                if ($n !== null) {
                    $n->textContent = '';
                }
            }

            return;
        }

        // Bersihkan isi run pertama dari semua w:t/w:br/w:tab lama,
        // sisakan rPr bila ada, lalu tulis hasil render per baris.
        foreach (iterator_to_array($run->childNodes) as $child) {
            if ($child instanceof DOMElement && in_array($child->localName, ['t', 'br', 'tab', 'cr'], true)) {
                $run->removeChild($child);
            }
        }

        $lines = preg_split('/\R/u', $rendered) ?: [$rendered];
        foreach ($lines as $idx => $line) {
            if ($idx > 0) {
                $run->appendChild($dom->createElementNS(self::DOC_NS, 'w:br'));
            }
            if ($line !== '') {
                $t = $dom->createElementNS(self::DOC_NS, 'w:t');
                $t->setAttribute('xml:space', 'preserve');
                $t->textContent = $line;
                $run->appendChild($t);
            }
        }

        for ($i = 1; $i < $textNodes->length; $i++) {
            $n = $textNodes->item($i);
            if ($n !== null) {
                $n->textContent = '';
            }
        }
    }

    private function ancestorRun(DOMNode $node): ?DOMElement
    {
        $cur = $node;
        while ($cur !== null) {
            if ($cur instanceof DOMElement && $cur->localName === 'r' && $cur->namespaceURI === self::DOC_NS) {
                return $cur;
            }
            $cur = $cur->parentNode;
        }

        return null;
    }

    private function elementText(DOMNode $node): string
    {
        $out = '';
        $walk = static function (DOMNode $n) use (&$walk, &$out): void {
            if ($n instanceof DOMElement && $n->localName === 't') {
                $out .= (string) $n->textContent;
            }
            foreach ($n->childNodes as $c) {
                $walk($c);
            }
        };
        $walk($node);

        return $out;
    }
}

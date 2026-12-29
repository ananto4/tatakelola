<?php

namespace App\Libraries;

/**
 * Dokumen Word (.docx) BMN: SK Pengguna dan BAST Penyerahan/Pengembalian.
 *
 * Tanpa dependensi (pola sama dengan LeaveFormDocx): WordprocessingML +
 * ZIP ditulis langsung. Seluruh isi diambil dari snapshot penugasan
 * (bmn_assignments.*_snapshot) agar dokumen tetap benar walau data
 * induk berubah kemudian. Penandatangan SK: PPK dari Pengaturan
 * Satker (snapshot kolom penandatangan di bmn_assignments). BAST hanya
 * untuk laptop/kendaraan
 * (controller yang menegakkan); di sini generik.
 *
 * Tidak ada approval: nomor SK/BAST diinput petugas dan terkunci
 * sesudah disimpan (controller menolak perubahan kedua).
 */
class BmnDocumentDocx
{
    private const PAPER_A4 = [11906, 16838]; // twip

    public static function formatDate(?string $ymd): string
    {
        return LeaveFormDocx::formatDate($ymd);
    }

    /**
     * @param array<string,mixed> $a bmn_assignments bergabung
     * @param array{name:string,address:string,city:string,logo_path:string} $institution
     */
    /**
     * SK Pengguna BMN — 1 SK dapat memuat banyak aset (lampiran daftar aset).
     *
     * @param array<string,mixed>                $a  baris bmn_sk (header SK)
     * @param array{name:string,address:string,city:string} $institution
     * @param list<array<string,mixed>>          $assignments baris bmn_assignments milik SK ini
     */
    public function buildSk(array $a, array $institution, array $assignments = []): string
    {
        $assets = $assignments !== []
            ? $assignments
            : ((isset($a['asset_code_snapshot']) || isset($a['asset_name_snapshot'])) ? [$a] : []);

        $lines = [];
        $lines[] = $this->p([$this->r('KEPUTUSAN SATUAN KERJA', ['b' => true, 'sz' => 24])], ['jc' => 'center', 'after' => 60]);
        $lines[] = $this->p([$this->r('TENTANG PENGGUNAAN BARANG MILIK NEGARA', ['b' => true, 'sz' => 24])], ['jc' => 'center', 'after' => 1400]);

        $lines[] = $this->p([$this->r('Nomor: ' . $this->dash((string) ($a['sk_number'] ?? '')))], ['after' => 200]);
        $lines[] = $this->p([$this->r('Tanggal: ' . $this->dash(self::formatDate((string) ($a['sk_date'] ?? ''))))], ['after' => 200]);

        $lines[] = $this->h('Menimbang');
        $lines[] = $this->p([$this->r('Bahwa untuk kelancaran pelaksanaan tugas diperlukan penggunaan Barang Milik Negara sebagaimana dimaksud di bawah ini oleh pegawai yang ditunjuk; bahwa berdasarkan pertimbangan tersebut perlu menetapkan keputusan tentang pengguna BMN.')], ['ind' => 720, 'after' => 200]);

        $lines[] = $this->h('Mengingat');
        $lines[] = $this->p([$this->r('1. Peraturan perundang-undangan di bidang pengelolaan Barang Milik Negara;')]);
        $lines[] = $this->p([$this->r('2. Ketentuan mengenai penggunaan dan pemanfaatan BMN pada Satuan Kerja.')]);

        $lines[] = $this->h('Memutuskan');
        $lines[] = $this->p([$this->r('Menetapkan penggunaan BMN kepada:')], ['after' => 120]);
        $lines[] = $this->kv('Nama Pengguna', (string) ($a['user_full_name'] ?? ''));
        $lines[] = $this->kv('NIP', (string) ($a['user_nip'] ?? ''));
        $lines[] = $this->kv('Jabatan', (string) ($a['user_position_name'] ?? ''));
        $lines[] = $this->kv('Unit Kerja', (string) ($a['user_work_unit_name'] ?? ''));
        $lines[] = $this->spacer();
        $lines[] = $this->p([$this->r('Untuk menggunakan BMN berikut:')], ['after' => 120]);

        if ($assets === []) {
            $lines[] = $this->p([$this->r('—')], ['after' => 60, 'ind' => 360]);
        } else {
            $no = 1;
            foreach ($assets as $asset) {
                $kode   = trim((string) ($asset['asset_code_snapshot'] ?? ''));
                $nama   = trim((string) ($asset['asset_name_snapshot'] ?? ''));
                $detail = trim((string) ($asset['asset_detail_snapshot'] ?? ''));
                $ruang  = trim((string) ($asset['room_name_snapshot'] ?? ''));

                $line = $no . '. ' . ($kode !== '' ? $kode : '—') . ' — ' . ($nama !== '' ? $nama : '—');
                if ($detail !== '') {
                    $line .= ' (' . $detail . ')';
                }
                if ($ruang !== '') {
                    $line .= ' — ' . $ruang;
                }
                $lines[] = $this->p([$this->r($line)], ['after' => 60, 'ind' => 360]);
                $no++;
            }
        }

        $lines[] = $this->spacer();
        $lines[] = $this->p([$this->r('Pengguna wajib menjaga, menggunakan sesuai ketentuan, dan mengembalikan BMN dimaksud beserta kelengkapannya pada saat penugasan berakhir atau diminta sewaktu-waktu.')]);

        $lines[] = $this->signatureBlock(
            (string) ($institution['city'] ?? ''),
            (string) ($a['sk_date'] ?? date('Y-m-d')),
            (string) ($a['sk_signatory_position_name'] ?? ''),
            (string) ($a['sk_signatory_name'] ?? ''),
            (string) ($a['sk_signatory_nip'] ?? '')
        );

        return $this->buildDoc($this->kopBlock($institution) . implode('', $lines));
    }

    /**
     * @param array<string,mixed> $a bmn_assignments bergabung (handover_* terisi)
     * @param array{name:string,address:string,city:string,logo_path:string} $institution
     */
    public function buildBastHandover(array $a, array $institution): string
    {
        $body = '';
        $body .= $this->p([$this->r('BERITA ACARA SERAH TERIMA', ['b' => true, 'sz' => 26])], ['jc' => 'center', 'after' => 60]);
        $body .= $this->p([$this->r('PENYERAHAN BARANG MILIK NEGARA', ['b' => true, 'sz' => 26])], ['jc' => 'center', 'after' => 1400]);
        $body .= $this->p([$this->r('Nomor: ' . $this->dash((string) ($a['handover_number'] ?? '')))], ['after' => 200]);
        $body .= $this->p([$this->r('Tanggal: ' . $this->dash(self::formatDate((string) ($a['handover_date'] ?? ''))))], ['after' => 200]);
        $body .= $this->bastIntro($a);
        $body .= $this->p([$this->r('Pada hari ini telah dilaksanakan serah terima BMN dari Petugas Penyerah kepada Pengguna sebagai berikut:')], ['after' => 120]);
        $body .= $this->kv('Petugas Penyerah', (string) ($a['handover_by_name'] ?? ''));
        $body .= $this->kv('Pengguna (Penerima)', (string) ($a['user_full_name'] ?? ''));
        $body .= $this->kv('NIP Pengguna', (string) ($a['user_nip'] ?? ''));
        $body .= $this->spacer();
        $body .= $this->p([$this->r('BMN yang diserahkan:')], ['after' => 120]);
        $body .= $this->kv('Kode BMN', (string) ($a['asset_code_snapshot'] ?? ''));
        $body .= $this->kv('Nama Barang', (string) ($a['asset_name_snapshot'] ?? ''));
        $body .= $this->kv('Detail', (string) ($a['asset_detail_snapshot'] ?? ''));
        $body .= $this->kv('Ruangan', (string) ($a['room_name_snapshot'] ?? ''));
        $body .= $this->kv('SK Pengguna', trim((string) ($a['sk_number'] ?? '') . ' tanggal ' . self::formatDate((string) ($a['sk_date'] ?? ''))));
        $body .= $this->spacer();
        $body .= $this->h('Kondisi dan Kelengkapan Saat Serah Terima');
        $body .= $this->multiline((string) ($a['handover_condition'] ?? ''));
        if (trim((string) ($a['handover_notes'] ?? '')) !== '') {
            $body .= $this->h('Catatan');
            $body .= $this->multiline((string) $a['handover_notes']);
        }
        $body .= $this->p([$this->r('Demikian berita acara ini dibuat untuk dipergunakan sebagaimana mestinya. Sejak ditandatangani, BMN berada dalam penguasaan dan tanggung jawab Pengguna.')], ['before' => 200]);
        $body .= $this->bastSignatures(
            (string) ($institution['city'] ?? ''),
            (string) ($a['handover_date'] ?? date('Y-m-d')),
            'Petugas Penyerah',
            (string) ($a['handover_by_name'] ?? ''),
            '',
            'Pengguna (Penerima)',
            (string) ($a['user_full_name'] ?? ''),
            (string) ($a['user_nip'] ?? '')
        );

        return $this->buildDoc($this->kopBlock($institution) . $body);
    }

    /**
     * @param array<string,mixed> $a bmn_assignments bergabung (return_* terisi)
     * @param array{name:string,address:string,city:string,logo_path:string} $institution
     */
    public function buildBastReturn(array $a, array $institution): string
    {
        $body = '';
        $body .= $this->p([$this->r('BERITA ACARA SERAH TERIMA', ['b' => true, 'sz' => 26])], ['jc' => 'center', 'after' => 60]);
        $body .= $this->p([$this->r('PENGEMBALIAN BARANG MILIK NEGARA', ['b' => true, 'sz' => 26])], ['jc' => 'center', 'after' => 1400]);
        $body .= $this->p([$this->r('Nomor: ' . $this->dash((string) ($a['return_number'] ?? '')))], ['after' => 200]);
        $body .= $this->p([$this->r('Tanggal: ' . $this->dash(self::formatDate((string) ($a['return_date'] ?? ''))))], ['after' => 200]);
        $body .= $this->bastIntro($a);
        $body .= $this->p([$this->r('Pada hari ini telah dilaksanakan pengembalian BMN dari Pengguna kepada Petugas Penerima sebagai berikut:')], ['after' => 120]);
        $body .= $this->kv('Pengguna (Pengembali)', (string) ($a['user_full_name'] ?? ''));
        $body .= $this->kv('NIP Pengguna', (string) ($a['user_nip'] ?? ''));
        $body .= $this->kv('Petugas Penerima', (string) ($a['returned_by_name'] ?? ''));
        $body .= $this->spacer();
        $body .= $this->p([$this->r('BMN yang dikembalikan:')], ['after' => 120]);
        $body .= $this->kv('Kode BMN', (string) ($a['asset_code_snapshot'] ?? ''));
        $body .= $this->kv('Nama Barang', (string) ($a['asset_name_snapshot'] ?? ''));
        $body .= $this->kv('Detail', (string) ($a['asset_detail_snapshot'] ?? ''));
        $body .= $this->kv('SK Pengguna', trim((string) ($a['sk_number'] ?? '') . ' tanggal ' . self::formatDate((string) ($a['sk_date'] ?? ''))));
        $body .= $this->spacer();
        $body .= $this->h('Kondisi dan Kelengkapan Saat Pengembalian');
        $body .= $this->multiline((string) ($a['return_condition'] ?? ''));
        if (trim((string) ($a['return_notes'] ?? '')) !== '') {
            $body .= $this->h('Catatan');
            $body .= $this->multiline((string) $a['return_notes']);
        }
        $body .= $this->p([$this->r('Demikian berita acara ini dibuat untuk dipergunakan sebagaimana mestinya. Penugasan pengguna untuk BMN dimaksud dinyatakan berakhir sejak tanggal pengembalian ini.')], ['before' => 200]);
        $body .= $this->bastSignatures(
            (string) ($institution['city'] ?? ''),
            (string) ($a['return_date'] ?? date('Y-m-d')),
            'Pengguna (Pengembali)',
            (string) ($a['user_full_name'] ?? ''),
            (string) ($a['user_nip'] ?? ''),
            'Petugas Penerima',
            (string) ($a['returned_by_name'] ?? ''),
            ''
        );

        return $this->buildDoc($this->kopBlock($institution) . $body);
    }

    // ------------------------------------------------------------------ blok

    /**
     * @param array{name:string,address:string,city:string,logo_path:string} $institution
     */
    private function kopBlock(array $institution): string
    {
        $name = trim((string) ($institution['name'] ?? ''));
        $parentN2 = trim((string) ($institution['parent_n2'] ?? ''));
        $parentN1 = trim((string) ($institution['parent_n1'] ?? ''));
        $addr = trim((string) ($institution['address'] ?? ''));

        $o = '';
        if ($parentN2 !== '') {
            $o .= $this->p([$this->r(mb_strtoupper($parentN2), ['b' => true, 'sz' => 28])], ['jc' => 'center', 'after' => 40]);
        }
        if ($parentN1 !== '') {
            $o .= $this->p([$this->r(mb_strtoupper($parentN1), ['b' => true, 'sz' => 28])], ['jc' => 'center', 'after' => 40]);
        }
        if ($name !== '') {
            $o .= $this->p([$this->r(mb_strtoupper($name), ['b' => true, 'sz' => 28])], ['jc' => 'center', 'after' => 40]);
        }
        if ($addr !== '') {
            $o .= $this->p([$this->r($addr, ['sz' => 20])], ['jc' => 'center', 'after' => 200]);
        }
        $o .= $this->p([$this->r('— — —', ['sz' => 20])], ['jc' => 'center', 'after' => 300]);

        return $o;
    }

    /**
     * @param array<string,mixed> $a
     */
    private function bastIntro(array $a): string
    {
        $city = '';
        // Kota diambil dari konteks dokumen pemanggil lewat signature block; di intro cukup tanggal.
        $date = self::formatDate((string) ($a['handover_date'] ?? $a['return_date'] ?? ''));

        return $this->p([
            $this->r('Pada hari ini, ' . ($date !== '' ? $date : '…………………………') . ', bertempat di Satuan Kerja, kami yang bertanda tangan di bawah ini:'),
        ], ['after' => 200]);
    }

    private function h(string $text): string
    {
        return $this->p([$this->r($text, ['b' => true, 'sz' => 22])], ['before' => 260, 'after' => 120]);
    }

    private function kv(string $label, string $value): string
    {
        $value = trim($value);

        return $this->p([
            $this->r(str_pad($label, 26) . ': ', ['b' => true]),
            $this->r($value !== '' ? $value : '—'),
        ], ['after' => 60, 'indent' => 360]);
    }

    private function multiline(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            return $this->p([$this->r('—')], ['after' => 120]);
        }

        $out = '';
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $out .= $this->p([$this->r($line)], ['after' => 60]);
        }

        return $out;
    }

    private function spacer(): string
    {
        return $this->p([$this->r('')], ['after' => 120]);
    }

    private function signatureBlock(string $city, string $dateYmd, string $position, string $name, string $nip): string
    {
        $place = trim($city) !== '' ? trim($city) : '…………………………';
        $date  = self::formatDate($dateYmd);

        $o = $this->p([$this->r($place . ($date !== '' ? ', ' . $date : ''))], ['ind' => 6000, 'before' => 400, 'after' => 60]);
        $o .= $this->p([$this->r(trim($position) !== '' ? $position : 'Pejabat yang Berwenang', ['b' => true])], ['ind' => 6000, 'after' => 1200]);
        $o .= $this->p([$this->r(trim($name) !== '' ? $name : '…………………………', ['b' => true])], ['ind' => 6000, 'after' => 40]);
        if (trim($nip) !== '') {
            $o .= $this->p([$this->r('NIP. ' . trim($nip))], ['ind' => 6000]);
        }

        return $o;
    }

    private function bastSignatures(string $city, string $dateYmd, string $leftTitle, string $leftName, string $leftNip, string $rightTitle, string $rightName, string $rightNip): string
    {
        $place = trim($city) !== '' ? trim($city) : '…………………………';
        $date  = self::formatDate($dateYmd);

        // Dua kolom tanda tangan memakai tabel 2 kolom (grid sederhana).
        $cell = function (string $title, string $name, string $nip) {
            $inner = $this->p([$this->r($title, ['b' => true])], ['after' => 1200]);
            $inner .= $this->p([$this->r(trim($name) !== '' ? $name : '…………………………', ['b' => true])], ['after' => 40]);
            if (trim($nip) !== '') {
                $inner .= $this->p([$this->r('NIP. ' . trim($nip))]);
            }

            return '<w:tc><w:tcPr><w:tcBorders><w:top w:val="nil" w:sz="0" w:space="0" w:color="auto"/><w:left w:val="nil" w:sz="0" w:space="0" w:color="auto"/><w:bottom w:val="nil" w:sz="0" w:space="0" w:color="auto"/><w:right w:val="nil" w:sz="0" w:space="0" w:color="auto"/></w:tcBorders></w:tcPr>' . $inner . '</w:tc>';
        };

        $tbl = '<w:tbl><w:tblPr><w:tblW w:w="9638" w:type="dxa"/><w:tblBorders><w:top w:val="nil" w:sz="0" w:space="0" w:color="auto"/><w:left w:val="nil" w:sz="0" w:space="0" w:color="auto"/><w:bottom w:val="nil" w:sz="0" w:space="0" w:color="auto"/><w:right w:val="nil" w:sz="0" w:space="0" w:color="auto"/><w:insideH w:val="nil" w:sz="0" w:space="0" w:color="auto"/><w:insideV w:val="nil" w:sz="0" w:space="0" w:color="auto"/></w:tblBorders></w:tblPr>'
            . '<w:tblGrid><w:gridCol w:w="4819"/><w:gridCol w:w="4819"/></w:tblGrid>'
            . '<w:tr>' . $cell($leftTitle, $leftName, $leftNip) . $cell($rightTitle, $rightName, $rightNip) . '</w:tr></w:tbl>';

        return $this->p([$this->r($place . ($date !== '' ? ', ' . $date : ''))], ['ind' => 6000, 'before' => 400, 'after' => 200]) . $tbl;
    }

    private function dash(string $value): string
    {
        $value = trim($value);

        return $value !== '' ? $value : '…………………………';
    }

    // ------------------------------------------------------------------ WordprocessingML (pola LeaveFormDocx)

    private function buildDoc(string $body): string
    {
        [$pw, $ph] = [11906, 16838];

        $sect = '<w:sectPr><w:pgSz w:w="' . $pw . '" w:h="' . $ph . '"/>'
            . '<w:pgMar w:top="737" w:right="1134" w:bottom="680" w:left="1134" w:header="360" w:footer="360" w:gutter="0"/></w:sectPr>';

        $document = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
            . $body . $sect . '</w:body></w:document>';

        $files = [
            '[Content_Types].xml'          => $this->contentTypes(),
            '_rels/.rels'                  => $this->rootRels(),
            'word/_rels/document.xml.rels' => $this->documentRels(),
            'word/styles.xml'              => $this->styles(),
            'word/document.xml'            => $document,
        ];

        return $this->zip($files);
    }

    /**
     * @param array<int,array<string,mixed>> $runs
     * @param array<string,mixed> $opts before/after (twip), ind (left indent twip), jc, tabs
     */
    private function p(array $runs, array $opts = []): string
    {
        $pr = '';

        $spacing = '';
        if (isset($opts['before'])) {
            $spacing .= ' w:before="' . (int) $opts['before'] . '"';
        }
        if (isset($opts['after'])) {
            $spacing .= ' w:after="' . (int) $opts['after'] . '"';
        }
        if ($spacing !== '') {
            $pr .= '<w:spacing' . $spacing . ' w:line="240" w:lineRule="auto"/>';
        }

        if (isset($opts['jc'])) {
            $pr .= '<w:jc w:val="' . htmlspecialchars((string) $opts['jc'], ENT_QUOTES, 'UTF-8') . '"/>';
        }

        if (isset($opts['ind'])) {
            $pr .= '<w:ind w:left="' . (int) $opts['ind'] . '"/>';
        }

        if (isset($opts['tabs']) && is_array($opts['tabs'])) {
            $tabs = '';
            foreach ($opts['tabs'] as $tab) {
                $tabs .= '<w:tab w:val="left" w:pos="' . (int) $tab . '"/>';
            }
            if ($tabs !== '') {
                $pr .= '<w:tabs>' . $tabs . '</w:tabs>';
            }
        }

        $inner = '';
        foreach ($runs as $run) {
            $inner .= $run;
        }

        return '<w:p>' . ($pr !== '' ? '<w:pPr>' . $pr . '</w:pPr>' : '') . $inner . '</w:p>';
    }

    /**
     * @param array{b?:bool,i?:bool,sz?:int} $o sz dalam setengah poin (20 = 10pt)
     */
    private function r(string $text, array $o = []): string
    {
        $pr = '';
        if (! empty($o['b'])) {
            $pr .= '<w:b/>';
        }
        if (! empty($o['i'])) {
            $pr .= '<w:i/>';
        }
        if (! empty($o['sz'])) {
            $pr .= '<w:sz w:val="' . (int) $o['sz'] . '"/><w:szCs w:val="' . (int) $o['sz'] . '"/>';
        }

        $inner = '';
        foreach (preg_split('/(\t)/u', $this->clean($text), -1, PREG_SPLIT_DELIM_CAPTURE) as $part) {
            if ($part === "\t") {
                $inner .= '<w:tab/>';
            } elseif ($part !== '') {
                $inner .= '<w:t xml:space="preserve">' . htmlspecialchars($part, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</w:t>';
            }
        }

        return '<w:r>' . ($pr !== '' ? '<w:rPr>' . $pr . '</w:rPr>' : '') . $inner . '</w:r>';
    }

    private function clean(string $s): string
    {
        return (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $s);
    }

    private function contentTypes(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
            . '<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
            . '</Types>';
    }

    private function rootRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
            . '</Relationships>';
    }

    private function documentRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
    }

    private function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            . '<w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial" w:cs="Arial" w:eastAsia="Arial"/>'
            . '<w:sz w:val="22"/><w:szCs w:val="22"/><w:lang w:val="id-ID"/></w:rPr></w:rPrDefault>'
            . '<w:pPrDefault><w:pPr><w:spacing w:before="0" w:after="0" w:line="240" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults>'
            . '<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:qFormat/></w:style>'
            . '<w:style w:type="table" w:default="1" w:styleId="TableNormal"><w:name w:val="Normal Table"/><w:uiPriority w:val="99"/><w:semiHidden/>'
            . '<w:tblPr><w:tblInd w:w="0" w:type="dxa"/><w:tblCellMar><w:top w:w="0" w:type="dxa"/><w:left w:w="108" w:type="dxa"/><w:bottom w:w="0" w:type="dxa"/><w:right w:w="108" w:type="dxa"/></w:tblCellMar></w:tblPr></w:style>'
            . '</w:styles>';
    }

    /**
     * ZIP minimal (tanpa ext-zip), pola LeaveFormDocx.
     *
     * @param array<string,string> $files nama => isi
     */
    private function zip(array $files): string
    {
        $out     = '';
        $central = '';
        $count   = 0;
        $dosTime = 0;
        $dosDate = ((2024 - 1980) << 9) | (1 << 5) | 1;
        $deflate = function_exists('gzdeflate');

        foreach ($files as $name => $data) {
            $crc  = crc32($data) & 0xFFFFFFFF;
            $size = strlen($data);
            $comp = $data;
            $meth = 0;

            if ($deflate && $size > 0) {
                $try = gzdeflate($data, 6);
                if ($try !== false && strlen($try) < $size) {
                    $comp = $try;
                    $meth = 8;
                }
            }

            $csize  = strlen($comp);
            $offset = strlen($out);

            $out .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0x0800, $meth, $dosTime, $dosDate, $crc, $csize, $size, strlen($name), 0)
                . $name . $comp;

            $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0x0800, $meth, $dosTime, $dosDate, $crc, $csize, $size, strlen($name), 0, 0, 0, 0, 0, $offset)
                . $name;
            $count++;
        }

        $out .= $central;
        $out .= pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, strlen($central), strlen($out) - strlen($central), 0);

        return $out;
    }
}

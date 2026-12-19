<?php

namespace App\Libraries;

/**
 * Word (DOCX) Dokumen Analisis Beban Kerja (ABK) per periode — A4 landscape.
 * OOXML mentah + ZIP minimal, mengikuti pola MeetingDocumentDocx/GenericDocumentDocx
 * (tanpa dependensi PHPWord).
 */
class WorkloadReportDocx
{
    /**
     * @param array<string,mixed>            $period hasil JobWorkloadService::loadPeriod()
     * @param array<int,array<string,mixed>> $rows   $period['positions']
     * @param array<string,string>           $institution name, parent_n1, parent_n2, address, city
     * @param array<string,string>           $meta generatedAt, statusLabel, availableMinutes, printedDate
     */
    public function buildReport(array $period, array $rows, array $institution, array $meta): string
    {
        $body = '';
        $body .= $this->kopBlock($institution);
        $body .= $this->p([$this->r('DOKUMEN ANALISIS BEBAN KERJA', ['b' => true, 'sz' => 28])], ['jc' => 'center', 'after' => 60]);
        $body .= $this->p([
            $this->r('Unit Kerja: ' . (string) ($period['work_unit_name'] ?? '-') . '  —  Tahun ' . (int) ($period['year'] ?? 0), ['b' => true]),
        ], ['jc' => 'center', 'after' => 240]);

        // Meta dokumen
        $body .= $this->kv('Status dokumen', (string) ($meta['statusLabel'] ?? '-'));
        $body .= $this->kv('Menit efektif / tahun', $this->num((float) ($period['effective_minutes_per_year'] ?? 0)) . ' menit');
        $body .= $this->kv('Faktor kelonggaran', $this->num((float) ($period['allowance_percent'] ?? 0)) . '%');
        $body .= $this->kv('Waktu tersedia / pegawai', $this->num((float) ($meta['availableMinutes'] ?? 0)) . ' menit');
        $body .= $this->kv('Jumlah jabatan', (string) count($rows));
        $body .= $this->kv('Dicetak pada', (string) ($meta['generatedAt'] ?? ''));

        // Tabel hasil
        $tableRows = [];
        $totBeban = 0.0;
        $totExisting = 0;
        $no = 1;
        $recLabels = ['kurang' => 'Kurang', 'cukup' => 'Cukup', 'lebih' => 'Lebih'];
        foreach ($rows as $p) {
            $rec = (string) ($p['recommendation'] ?? '');
            $gap = (int) $p['gap'];
            $tableRows[] = [
                (string) $no++,
                trim((string) ($p['position_name'] ?? '-')) . ($p['position_code'] ? ' (' . $p['position_code'] . ')' : ''),
                'v' . (int) ($p['anjab_version'] ?? 0),
                $this->num((float) ($p['total_workload_minutes'] ?? 0)),
                $this->num((float) ($p['required_headcount'] ?? 0)),
                (string) (int) ($p['rounded_headcount'] ?? 0),
                (string) (int) ($p['existing_headcount'] ?? 0),
                ($gap > 0 ? '+' : '') . $gap,
                $recLabels[$rec] ?? ($rec !== '' ? $rec : '-'),
            ];
            $totBeban    += (float) $p['total_workload_minutes'];
            $totExisting += (int) $p['existing_headcount'];
        }
        $tableRows[] = ['', 'TOTAL', '', $this->num($totBeban), '', '', (string) $totExisting, '', ''];

        $body .= $this->table(
            ['No', 'Jabatan', 'Anjab', 'Beban Kerja (mnt/thn)', 'Kebutuhan', 'Dibulatkan', 'Eksisting', 'Gap', 'Rekomendasi'],
            $tableRows,
            [550, 3600, 900, 1900, 1300, 1200, 1200, 1000, 2850]
        );

        // Catatan rumus
        $body .= $this->p([$this->r('Catatan perhitungan:', ['b' => true])], ['before' => 160, 'after' => 60]);
        $body .= $this->p([$this->r(
            'Kebutuhan pegawai = Total beban kerja dibagi waktu tersedia per pegawai, dengan waktu tersedia = '
            . 'menit efektif dikali (1 + kelonggaran/100). Kebutuhan dibulatkan ke atas. '
            . 'Gap = kebutuhan dibulatkan dikurangi pegawai eksisting (positif = kurang, nol = cukup, negatif = lebih).'
        )], ['after' => 120, 'jc' => 'both']);

        // Blok tanda tangan (kanan)
        $city = trim((string) ($institution['city'] ?? ''));
        $body .= $this->p([
            $this->r(($city !== '' ? $city : '…………………………') . ', ' . (string) ($meta['printedDate'] ?? date('d-m-Y'))),
        ], ['ind' => 10000, 'before' => 400, 'after' => 60]);
        $body .= $this->p([$this->r('Pejabat yang Berwenang', ['b' => true])], ['ind' => 10000, 'after' => 1200]);
        $body .= $this->p([$this->r('……………………………………', ['b' => true])], ['ind' => 10000, 'after' => 40]);
        $body .= $this->p([$this->r('NIP. ………………………………')], ['ind' => 10000]);

        return $this->buildDoc($body);
    }

    // ------------------------------------------------------------------ blok

    /** @param array<string,string> $institution */
    private function kopBlock(array $institution): string
    {
        $name     = trim((string) ($institution['name'] ?? ''));
        $parentN2 = trim((string) ($institution['parent_n2'] ?? ''));
        $parentN1 = trim((string) ($institution['parent_n1'] ?? ''));
        $addr     = trim((string) ($institution['address'] ?? ''));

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
        $o .= $this->p([$this->r('— — —', ['sz' => 20])], ['jc' => 'center', 'after' => 240]);

        return $o;
    }

    private function kv(string $label, string $value): string
    {
        $value = trim($value);

        return $this->p([
            $this->r(str_pad($label, 28) . ': ', ['b' => true]),
            $this->r($value !== '' ? $value : '—'),
        ], ['after' => 40, 'indent' => 360]);
    }

    /**
     * @param array<int,string>  $headers
     * @param array<int,array<int,string>> $rows
     * @param array<int,int>     $widths twip
     */
    private function table(array $headers, array $rows, array $widths): string
    {
        $cell = static function (string $text, int $w, bool $bold = false, bool $shade = false): string {
            $shadeXml = $shade ? '<w:shd w:val="clear" w:color="auto" w:fill="D9D9D9"/>' : '';
            $pr       = '<w:tcPr><w:tcW w:w="' . $w . '" w:type="dxa"/>' . $shadeXml . '</w:tcPr>';
            $run      = '<w:r>' . ($bold ? '<w:rPr><w:b/></w:rPr>' : '') . '</w:r>';
            if ($text !== '') {
                $run = '<w:r>' . ($bold ? '<w:rPr><w:b/></w:rPr>' : '') . '<w:t xml:space="preserve">' . htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</w:t></w:r>';
            }

            return '<w:tc>' . $pr . '<w:p>' . $run . '</w:p></w:tc>';
        };

        $total = array_sum($widths);
        $grid  = '';
        foreach ($widths as $w) {
            $grid .= '<w:gridCol w:w="' . $w . '"/>';
        }

        $tbl = '<w:tbl><w:tblPr><w:tblW w:w="' . $total . '" w:type="dxa"/>'
            . '<w:tblBorders><w:top w:val="single" w:sz="6" w:space="0" w:color="548235"/>'
            . '<w:left w:val="single" w:sz="6" w:space="0" w:color="548235"/>'
            . '<w:bottom w:val="single" w:sz="6" w:space="0" w:color="548235"/>'
            . '<w:right w:val="single" w:sz="6" w:space="0" w:color="548235"/>'
            . '<w:insideH w:val="single" w:sz="6" w:space="0" w:color="548235"/>'
            . '<w:insideV w:val="single" w:sz="6" w:space="0" w:color="548235"/></w:tblBorders></w:tblPr>'
            . '<w:tblGrid>' . $grid . '</w:tblGrid>';

        $headRow = '<w:tr>';
        foreach ($headers as $i => $h) {
            $headRow .= $cell($h, $widths[$i], true, true);
        }
        $headRow .= '</w:tr>';
        $tbl .= $headRow;

        foreach ($rows as $row) {
            $tr = '<w:tr>';
            foreach ($row as $i => $val) {
                $tr .= $cell((string) $val, $widths[$i] ?? 1000);
            }
            $tr .= '</w:tr>';
            $tbl .= $tr;
        }

        $tbl .= '</w:tbl>';

        return $tbl . $this->p([$this->r('')], ['after' => 120]);
    }

    // ------------------------------------------------------------------ WordprocessingML

    private function buildDoc(string $body): string
    {
        // A4 landscape: 16838 × 11906 twip
        $pw = 16838;
        $ph = 11906;

        $sect = '<w:sectPr><w:pgSz w:w="' . $pw . '" w:h="' . $ph . '" w:orient="landscape"/>'
            . '<w:pgMar w:top="737" w:right="851" w:bottom="680" w:left="851" w:header="360" w:footer="360" w:gutter="0"/></w:sectPr>';

        $document = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
            . $body . $sect . '</w:body></w:document>';

        $files = [
            '[Content_Types].xml'           => $this->contentTypes(),
            '_rels/.rels'                   => $this->rootRels(),
            'word/_rels/document.xml.rels'  => $this->documentRels(),
            'word/styles.xml'               => $this->styles(),
            'word/document.xml'             => $document,
        ];

        return $this->zip($files);
    }

    /**
     * @param array<int,array<string,mixed>> $runs
     * @param array<string,mixed>            $opts before/after (twip), indent (twip), jc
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
        if (isset($opts['indent'])) {
            $pr .= '<w:ind w:left="' . (int) $opts['indent'] . '"/>';
        }

        $inner = '';
        foreach ($runs as $run) {
            $inner .= $run;
        }

        return '<w:p>' . ($pr !== '' ? '<w:pPr>' . $pr . '</w:pPr>' : '') . $inner . '</w:p>';
    }

    /** @param array{b?:bool,i?:bool,sz?:int} $o sz dalam setengah poin (20 = 10pt) */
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
        foreach (preg_split('/(\\t)/u', $this->clean($text), -1, PREG_SPLIT_DELIM_CAPTURE) as $part) {
            if ($part === "\\t") {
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
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>';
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
            . '<w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial" w:cs="Arial" w:eastAsia="Arial"/></w:rPr></w:rPrDefault>'
            . '<w:pPrDefault><w:pPr><w:spacing w:before="0" w:after="0" w:line="240" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults>'
            . '<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:qFormat/></w:style>'
            . '<w:style w:type="table" w:default="1" w:styleId="TableNormal"><w:name w:val="Normal Table"/><w:uiPriority w:val="99"/><w:semiHidden/></w:style>'
            . '<w:tblPr><w:tblInd w:w="0" w:type="dxa"/><w:tblCellMar>'
            . '<w:top w:w="0" w:type="dxa"/><w:bottom w:w="0" w:type="dxa"/><w:left w:w="108" w:type="dxa"/><w:right w:w="108" w:type="dxa"/>'
            . '</w:tblCellMar></w:tblPr>'
            . '</w:styles>';
    }

    /** ZIP minimal (tanpa ext-zip), pola library DOCX lain di proyek ini.
     *  @param array<string,string> $files nama => isi */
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

    private function num(float $v): string
    {
        return number_format($v, 2, ',', '.');
    }
}

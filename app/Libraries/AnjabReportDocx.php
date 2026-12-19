<?php

namespace App\Libraries;

use App\Libraries\JobAnalysisService;

/**
 * Word (DOCX) printout Formulir Analisis Jabatan (Anjab) per anjab — A4 portrait.
 * OOXML mentah + ZIP minimal, mengikuti pola WorkloadReportDocx/MeetingDocumentDocx
 * (tanpa dependensi PHPWord).
 */
class AnjabReportDocx
{
    /**
     * @param array<string,mixed> $ja hasil JobAnalysisService::load()
     * @param array<string,string> $institution name, parent_n1, parent_n2, address, city
     * @param array<string,string> $meta statusLabel, generatedAt, printedDate
     */
    public function buildReport(array $ja, array $institution, array $meta): string
    {
        $body = '';
        $body .= $this->kopBlock($institution);
        $body .= $this->p([$this->r('FORMULIR ANALISIS JABATAN', ['b' => true, 'sz' => 28])], ['jc' => 'center', 'after' => 60]);
        $body .= $this->p([$this->r((string) ($ja['position_name'] ?? '-'))], ['jc' => 'center', 'after' => 240]);

        $body .= $this->identitas($ja);
        $body .= $this->section('Ikhtisar Jabatan', $this->r((string) ($ja['job_summary'] ?: '-')));
        $body .= $this->uraianTugas($ja);
        $body .= $this->komponen($ja);
        $body .= $this->korelasi($ja);
        $body .= $this->lingkungan($ja);
        $body .= $this->syarat($ja);
        $body .= $this->tandaTangan($institution, $meta);

        $footer = 'Dokumen Analisis Jabatan — ' . trim((string) ($ja['position_name'] ?? '-'))
            . ' v' . (int) ($ja['version'] ?? 0)
            . ' | Dicetak ' . (string) ($meta['printedDate'] ?? date('d-m-Y'));
        $body .= $this->p([$this->r($footer, ['sz' => 16])], ['jc' => 'center', 'after' => 0]);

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
            $o .= $this->p([$this->r(mb_strtoupper($parentN2), ['b' => true, 'sz' => 26])], ['jc' => 'center', 'after' => 40]);
        }
        if ($parentN1 !== '') {
            $o .= $this->p([$this->r(mb_strtoupper($parentN1), ['b' => true, 'sz' => 26])], ['jc' => 'center', 'after' => 40]);
        }
        if ($name !== '') {
            $o .= $this->p([$this->r(mb_strtoupper($name), ['b' => true, 'sz' => 26])], ['jc' => 'center', 'after' => 40]);
        }
        if ($addr !== '') {
            $o .= $this->p([$this->r($addr, ['sz' => 18])], ['jc' => 'center', 'after' => 160]);
        }
        $o .= $this->p([$this->r('— — —', ['sz' => 18])], ['jc' => 'center', 'after' => 200]);

        return $o;
    }

    /** @param array<string,mixed> $ja */
    private function identitas(array $ja): string
    {
        $labels = JobAnalysisService::STATUS_LABELS;
        $status = (string) ($ja['status'] ?? 'draft');
        $kv = [
            'Nama Jabatan'      => (string) ($ja['position_name'] ?? '-'),
            'Kode Jabatan'      => (string) ($ja['position_code'] ?? '-'),
            'Unit Kerja'        => (string) ($ja['work_unit_name'] ?? '-'),
            'Eselon'            => (string) ($ja['echelon_level'] ?? '-'),
            'Jenis Jabatan'     => (string) ($ja['job_type'] ?? '-'),
            'Versi / Tahun'     => 'v' . (int) ($ja['version'] ?? 1) . ' / ' . (int) ($ja['year'] ?? 0),
            'Berlaku Sejak'     => (string) ($ja['effective_date'] ?: '-'),
            'Atasan Langsung'   => (string) ($ja['parent_position_name'] ?? '-'),
            'Pemangku Jabatan'  => (int) ($ja['existing_headcount'] ?? 0) . ' pegawai aktif',
            'Status Dokumen'    => (string) ($labels[$status] ?? $status),
        ];

        $o = $this->p([$this->r('Identitas Jabatan', ['b' => true])], ['after' => 120]);
        foreach ($kv as $label => $value) {
            $o .= $this->kv($label, $value);
        }

        return $o;
    }

    private function section(string $title, string $content): string
    {
        $o  = $this->p([$this->r($title, ['b' => true])], ['before' => 160, 'after' => 80]);
        $o .= $this->p([$this->r($content)], ['after' => 120]);

        return $o;
    }

    /** @param array<string,mixed> $ja */
    private function uraianTugas(array $ja): string
    {
        $o = $this->p([$this->r('Uraian Tugas', ['b' => true])], ['before' => 160, 'after' => 80]);

        $tasks = (array) ($ja['tasks'] ?? []);
        if ($tasks === []) {
            return $o . $this->p([$this->r('Belum ada uraian tugas.')], ['after' => 120]);
        }

        $rows = [];
        $totalLoad = 0.0;
        $no = 1;
        foreach ($tasks as $t) {
            $lines = [trim((string) ($t['description'] ?? ''))];
            foreach ((array) ($t['steps'] ?? []) as $i => $s) {
                $lines[] = '  ' . ($i + 1) . '. ' . trim((string) ($s['description'] ?? ''))
                    . ' (' . $this->num((float) ($s['duration_minutes'] ?? 0)) . ' mnt)';
            }
            if ((int) ($t['is_main_task'] ?? 1) === 0) {
                $lines[] = 'Tugas tambahan';
            }
            $beban = (float) ($t['annual_output_volume'] ?? 0) * (float) ($t['completion_time_minutes'] ?? 0);
            $totalLoad += $beban;
            $rows[] = [
                (string) $no,
                $lines,
                trim((string) ($t['output_name'] ?: '-')) . ((string) ($t['output_unit'] ?? '') !== '' ? ' (' . trim((string) $t['output_unit']) . ')' : ''),
                $this->num((float) ($t['annual_output_volume'] ?? 0)),
                $this->num((float) ($t['completion_time_minutes'] ?? 0)),
                $this->num($beban),
            ];
            $no++;
        }

        $headers = ['No', 'Uraian Tugas & Tahapan', 'Hasil Kerja', 'Volume / Tahun', 'Waktu / Satuan (menit)', 'Beban (menit / tahun)'];
        $widths = [500, 4200, 1800, 1100, 1200, 1200];
        $o .= $this->tableMulti($headers, $rows, $widths, $tasks, $totalLoad);

        return $o;
    }

    /** @param array<string,mixed> $ja */
    private function komponen(array $ja): string
    {
        $types = JobAnalysisService::COMPONENT_TYPES;
        $purposes = JobAnalysisService::COMPONENT_PURPOSE_LABELS;
        $o = $this->p([$this->r('Komponen Jabatan', ['b' => true])], ['before' => 160, 'after' => 80]);

        foreach ($types as $type => $label) {
            $items = (array) (($ja['components'] ?? [])[$type] ?? []);
            $o .= $this->p([$this->r($label, ['b' => true])], ['indent' => 360, 'after' => 40]);
            if ($items === []) {
                $o .= $this->p([$this->r('-')], ['indent' => 720, 'after' => 40]);
                continue;
            }
            foreach ($items as $c) {
                $txt = trim((string) ($c['description'] ?? ''));
                if (! empty($c['purpose'])) {
                    $txt .= ' — ' . trim((string) $c['purpose']);
                }
                $o .= $this->p([$this->r($txt)], ['indent' => 720, 'after' => 40]);
            }
        }

        return $o;
    }

    /** @param array<string,mixed> $ja */
    private function korelasi(array $ja): string
    {
        $o = $this->p([$this->r('Korelasi Jabatan', ['b' => true])], ['before' => 160, 'after' => 80]);

        $rows = [];
        foreach ((array) ($ja['correlations'] ?? []) as $c) {
            $rows[] = [
                (string) ($c['related_position_name'] ?: ($c['related_party'] ?: '-')),
                (string) ($c['regarding'] ?: '-'),
            ];
        }
        if ($rows === []) {
            return $o . $this->p([$this->r('Belum ada korelasi jabatan.')], ['after' => 120]);
        }

        return $o . $this->table(['Jabatan / Pihak Terkait', 'Dalam Hal'], $rows, [4500, 5500]);
    }

    /** @param array<string,mixed> $ja */
    private function lingkungan(array $ja): string
    {
        $o = $this->p([$this->r('Lingkungan Kerja', ['b' => true])], ['before' => 160, 'after' => 80]);

        $envs = (array) ($ja['environments'] ?? []);
        if ($envs === []) {
            return $o . $this->p([$this->r('Belum diisi.')], ['after' => 120]);
        }
        foreach ($envs as $env) {
            $o .= $this->kv((string) ($env['aspect'] ?? '-'), (string) ($env['condition'] ?: '-'));
        }

        return $o;
    }

    /** @param array<string,mixed> $ja */
    private function syarat(array $ja): string
    {
        $cats = JobAnalysisService::REQUIREMENT_CATEGORIES;
        $o = $this->p([$this->r('Syarat Jabatan', ['b' => true])], ['before' => 160, 'after' => 80]);

        foreach ($cats as $key => $label) {
            $items = (array) (($ja['requirements'] ?? [])[$key] ?? []);
            $value = $items === [] ? '-' : implode('; ', array_map(
                static fn ($r) => trim((string) ($r['description'] ?? '')),
                $items
            ));
            $o .= $this->kv($label, $value);
        }

        return $o;
    }

    /** @param array<string,string> $institution */
    private function tandaTangan(array $institution, array $meta): string
    {
        $city = trim((string) ($institution['city'] ?? ''));
        $o = $this->p([
            $this->r(($city !== '' ? $city : '…………………………') . ', ' . (string) ($meta['printedDate'] ?? date('d-m-Y'))),
        ], ['ind' => 8000, 'before' => 400, 'after' => 60]);
        $o .= $this->p([$this->r('Pejabat yang Berwenang', ['b' => true])], ['ind' => 8000, 'after' => 1000]);
        $o .= $this->p([$this->r('……………………………………', ['b' => true])], ['ind' => 8000, 'after' => 40]);
        $o .= $this->p([$this->r('NIP. ………………………………')], ['ind' => 8000, 'after' => 200]);

        return $o;
    }

    // ------------------------------------------------------------------ WordprocessingML

    private function kv(string $label, string $value): string
    {
        $value = trim($value);

        return $this->p([
            $this->r(str_pad(mb_substr($label, 0, 26), 26) . ' : ', ['b' => true]),
            $this->r($value !== '' ? $value : '—'),
        ], ['after' => 40, 'indent' => 360]);
    }

    /**
     * @param array<int,string>        $headers
     * @param array<int,array<int,string>> $rows
     * @param array<int,int>           $widths twip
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
            . '<w:tblBorders><w:top w:val="single" w:sz="4" w:space="0" w:color="555555"/>'
            . '<w:left w:val="single" w:sz="4" w:space="0" w:color="555555"/>'
            . '<w:bottom w:val="single" w:sz="4" w:space="0" w:color="555555"/>'
            . '<w:right w:val="single" w:sz="4" w:space="0" w:color="555555"/>'
            . '<w:insideH w:val="single" w:sz="4" w:space="0" w:color="555555"/>'
            . '<w:insideV w:val="single" w:sz="4" w:space="0" w:color="555555"/></w:tblBorders></w:tblPr>'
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

    /**
     * Tabel uraian tugas: kolom pertama multi-baris (tahapan), kolom beban
     * dijumlah dengan baris Total.
     *
     * @param array<int,string>                   $headers
     * @param array<int,array<int,array<int,string>|string>> $rows sel[0]=list baris, sel[1..4]=string
     * @param array<int,int>                      $widths
     * @param array<int,array<string,mixed>>      $tasks
     */
    private function tableMulti(array $headers, array $rows, array $widths, array $tasks, float $totalLoad): string
    {
        $cellLines = static function (array $lines, int $w, bool $shade = false, bool $bold = false): string {
            $shadeXml = $shade ? '<w:shd w:val="clear" w:color="auto" w:fill="D9D9D9"/>' : '';
            $pr       = '<w:tcPr><w:tcW w:w="' . $w . '" w:type="dxa"/>' . $shadeXml . '</w:tcPr>';
            $rPr      = $bold ? '<w:rPr><w:b/></w:rPr>' : '';
            $inner    = '';
            foreach ($lines as $line) {
                $inner .= '<w:p><w:r>' . $rPr . '<w:t xml:space="preserve">' . htmlspecialchars((string) $line, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</w:t></w:r></w:p>';
            }

            return '<w:tc>' . $pr . $inner . '</w:tc>';
        };
        $cellStr = static function (string $text, int $w, bool $center = false): string {
            $pr  = '<w:tcPr><w:tcW w:w="' . $w . '" w:type="dxa"/></w:tcPr>';
            $pPr = $center ? '<w:pPr><w:jc w:val="center"/></w:pPr>' : '';
            $run = $text !== '' ? '<w:r><w:t xml:space="preserve">' . htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</w:t></w:r>' : '';

            return '<w:tc>' . $pr . '<w:p>' . $pPr . $run . '</w:p></w:tc>';
        };

        $total = array_sum($widths);
        $grid  = '';
        foreach ($widths as $w) {
            $grid .= '<w:gridCol w:w="' . $w . '"/>';
        }

        $tbl = '<w:tbl><w:tblPr><w:tblW w:w="' . $total . '" w:type="dxa"/>'
            . '<w:tblBorders><w:top w:val="single" w:sz="4" w:space="0" w:color="555555"/>'
            . '<w:left w:val="single" w:sz="4" w:space="0" w:color="555555"/>'
            . '<w:bottom w:val="single" w:sz="4" w:space="0" w:color="555555"/>'
            . '<w:right w:val="single" w:sz="4" w:space="0" w:color="555555"/>'
            . '<w:insideH w:val="single" w:sz="4" w:space="0" w:color="555555"/>'
            . '<w:insideV w:val="single" w:sz="4" w:space="0" w:color="555555"/></w:tblBorders></w:tblPr>'
            . '<w:tblGrid>' . $grid . '</w:tblGrid>';

        $headRow = '<w:tr>';
        foreach ($headers as $i => $h) {
            $headRow .= $cellLines([$h], $widths[$i], true, true);
        }
        $headRow .= '</w:tr>';
        $tbl .= $headRow;

        foreach ($rows as $row) {
            $tr  = '<w:tr>';
            $tr .= $cellStr((string) $row[0], $widths[0], true);
            $tr .= $cellLines((array) $row[1], $widths[1]);
            $tr .= $cellStr((string) $row[2], $widths[2]);
            $tr .= $cellStr((string) $row[3], $widths[3], true);
            $tr .= $cellStr((string) $row[4], $widths[4], true);
            $tr .= $cellStr((string) $row[5], $widths[5], true);
            $tr .= '</w:tr>';
            $tbl .= $tr;
        }

        // Baris total: gabung kolom 1-5 (gridSpan) + nilai total
        $tr  = '<w:tr>';
        $tr .= '<w:tc><w:tcPr><w:tcW w:w="' . ($widths[0] + $widths[1] + $widths[2] + $widths[3] + $widths[4]) . '" w:type="dxa"/><w:gridSpan w:val="5"/></w:tcPr>'
            . '<w:p><w:pPr><w:jc w:val="right"/></w:pPr><w:r><w:rPr><w:b/></w:rPr><w:t xml:space="preserve">Total beban kerja</w:t></w:r></w:p></w:tc>';
        $tr .= '<w:tc><w:tcPr><w:tcW w:w="' . $widths[5] . '" w:type="dxa"/></w:tcPr>'
            . '<w:p><w:pPr><w:jc w:val="center"/></w:pPr><w:r><w:rPr><w:b/></w:rPr><w:t xml:space="preserve">' . htmlspecialchars($this->num($totalLoad), ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</w:t></w:r></w:p></w:tc>';
        $tr .= '</w:tr>';
        $tbl .= $tr;

        $tbl .= '</w:tbl>';

        return $tbl . $this->p([$this->r('')], ['after' => 120]);
    }

    private function buildDoc(string $body): string
    {
        // A4 portrait: 11906 × 16838 twip
        $pw = 11906;
        $ph = 16838;

        $sect = '<w:sectPr><w:pgSz w:w="' . $pw . '" w:h="' . $ph . '"/>'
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
     * @param list<string>              $runs
     * @param array<string,mixed>       $opts before/after (twip), indent (twip), jc, ind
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
        if (isset($opts['ind'])) {
            $pr .= '<w:ind w:left="' . (int) $opts['ind'] . '" w:right="' . (int) $opts['ind'] . '"/>';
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
        $first = true;
        foreach (explode("\n", $this->clean($text)) as $line) {
            if (! $first) {
                $inner .= '<w:br/>';
            }
            $first = false;
            foreach (preg_split('/(\\t)/u', $line, -1, PREG_SPLIT_DELIM_CAPTURE) as $part) {
                if ($part === "\t") {
                    $inner .= '<w:tab/>';
                } elseif ($part !== '') {
                    $inner .= '<w:t xml:space="preserve">' . htmlspecialchars($part, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</w:t>';
                }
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

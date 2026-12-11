<?php

namespace App\Libraries;

/**
 * Membuat berkas Word (.docx) "Formulir Permintaan dan Pemberian Cuti" (Lampiran BKN).
 *
 * Tanpa dependensi: WordprocessingML dan ZIP ditulis langsung (tidak butuh ext-zip / PhpWord).
 */
class LeaveFormDocx
{
    /** Lebar kolom dasar tabel (twip, total 9638 = A4 dengan margin 2 cm). Semua seksi memakai grid ini. */
    private const GRID = [1300, 1100, 900, 800, 700, 1300, 800, 500, 1538, 700];

    private const PAPERS = [
        'A4' => [11906, 16838],
        'F4' => [12191, 18709],
    ];

    private const MONTHS = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
        7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    /** Kode jenis cuti → nomor baris pada formulir. */
    private const TYPE_NO = ['CT' => 1, 'CB' => 2, 'CS' => 3, 'CM' => 4, 'CAP' => 5, 'CLTN' => 6];

    private string $paper = 'A4';

    public function __construct(string $paper = 'A4')
    {
        $this->paper = isset(self::PAPERS[strtoupper($paper)]) ? strtoupper($paper) : 'A4';
    }

    public static function formatDate(?string $ymd): string
    {
        if (! $ymd || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $ymd, $m)) {
            return '';
        }

        return (int) $m[3] . ' ' . self::MONTHS[(int) $m[2]] . ' ' . $m[1];
    }

    /**
     * @param array<string,mixed> $d lihat LeaveController::wordForm() untuk daftar kunci
     */
    public function build(array $d): string
    {
        $files = [
            '[Content_Types].xml'          => $this->contentTypes(),
            '_rels/.rels'                  => $this->rootRels(),
            'word/_rels/document.xml.rels' => $this->documentRels(),
            'word/styles.xml'              => $this->styles(),
            'word/document.xml'            => $this->document($d),
        ];

        return $this->zip($files);
    }

    // ------------------------------------------------------------------ isi dokumen

    private function document(array $d): string
    {
        [$pw, $ph] = self::PAPERS[$this->paper];

        $body  = $this->headerBlock($d);
        $body .= $this->p([$this->r('FORMULIR PERMINTAAN DAN PEMBERIAN CUTI', ['b' => true, 'sz' => 24])], ['jc' => 'center', 'before' => 140, 'after' => 140]);
        $body .= $this->mainTable($d);
        $body .= $this->notes();

        $sect = '<w:sectPr><w:pgSz w:w="' . $pw . '" w:h="' . $ph . '"/>'
            . '<w:pgMar w:top="737" w:right="1134" w:bottom="680" w:left="1134" w:header="360" w:footer="360" w:gutter="0"/></w:sectPr>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
            . $body . $sect . '</w:body></w:document>';
    }

    private function headerBlock(array $d): string
    {
        $indent = 6000;
        $place  = trim((string) ($d['city'] ?? '')) !== '' ? $d['city'] : '………………………';
        $date   = trim((string) ($d['date_text'] ?? '')) !== '' ? $d['date_text'] : '………………………';
        $to     = trim((string) ($d['to_title'] ?? '')) !== '' ? $d['to_title'] : '………………………';

        $o  = $this->p([$this->r($place . ', ' . $date)], ['ind' => $indent]);
        $o .= $this->p([$this->r('Kepada')], ['ind' => $indent]);
        $o .= $this->p([$this->r('Yth. ' . $to)], ['ind' => $indent]);
        $o .= $this->p([$this->r('di')], ['ind' => $indent]);
        $o .= $this->p([$this->r((string) (($d['to_place'] ?? '') !== '' ? $d['to_place'] : 'Tempat'))], ['ind' => $indent + 500]);

        return $o;
    }

    private function mainTable(array $d): string
    {
        $rows = '';

        // I. DATA PEGAWAI
        $rows .= $this->sectionHeader('I.', 'DATA  PEGAWAI');
        $rows .= $this->row([
            $this->c(0, 0, $this->txt('Nama')),
            $this->c(1, 4, $this->txt($d['name'] ?? '')),
            $this->c(5, 5, $this->txt('NIP')),
            $this->c(6, 9, $this->txt($d['nip'] ?? '')),
        ]);
        $rows .= $this->row([
            $this->c(0, 0, $this->txt('Jabatan')),
            $this->c(1, 4, $this->txt($d['position'] ?? '')),
            $this->c(5, 5, $this->txt('Masa Kerja')),
            $this->c(6, 9, $this->txt($d['tenure'] ?? '')),
        ]);
        $rows .= $this->row([
            $this->c(0, 0, $this->txt('Unit Kerja')),
            $this->c(1, 9, $this->txt($d['unit'] ?? '')),
        ]);

        // II. JENIS CUTI
        $sel = self::TYPE_NO[strtoupper((string) ($d['leave_type_code'] ?? ''))] ?? 0;
        $rows .= $this->sectionHeader('II.', 'JENIS CUTI YANG DIAMBIL **');
        $labels = [
            1 => 'Cuti Tahunan', 2 => 'Cuti Besar', 3 => 'Cuti Sakit',
            4 => 'Cuti Melahirkan', 5 => 'Cuti Karena Alasan Penting', 6 => 'Cuti di Luar Tanggungan Negara',
        ];
        foreach ([[1, 2], [3, 4], [5, 6]] as [$l, $r]) {
            $rows .= $this->row([
                $this->c(0, 3, $this->p([$this->r($l . ".\t" . $labels[$l])], ['tabs' => [360]])),
                $this->c(4, 4, $this->checkPara($sel === $l), ['valign' => 'center']),
                $this->c(5, 8, $this->p([$this->r($r . ".\t" . $labels[$r])], ['tabs' => [360]])),
                $this->c(9, 9, $this->checkPara($sel === $r), ['valign' => 'center']),
            ]);
        }

        // III. ALASAN CUTI
        $rows .= $this->sectionHeader('III.', 'ALASAN CUTI');
        $rows .= $this->row([$this->c(0, 9, $this->multiline((string) ($d['reason'] ?? '')))], 620);

        // IV. LAMANYA CUTI
        $rows .= $this->sectionHeader('IV.', 'LAMANYA CUTI');
        $days = (string) ($d['duration_days'] ?? '');
        $small = ['sz' => 17];
        $rows .= $this->row([
            $this->c(0, 0, $this->txt('Selama', $small)),
            $this->c(1, 2, $this->p([
                $this->r($days . ' (hari/', $small),
                $this->r('bulan', $small + ['strike' => true]),
                $this->r('/', $small),
                $this->r('tahun', $small + ['strike' => true]),
                $this->r(')*', $small),
            ])),
            $this->c(3, 4, $this->txt('Mulai Tanggal', $small)),
            $this->c(5, 6, $this->txt($d['start_text'] ?? '', $small)),
            $this->c(7, 7, $this->p([$this->r('s/d', $small)], ['jc' => 'center'])),
            $this->c(8, 9, $this->txt($d['end_text'] ?? '', $small)),
        ]);

        // V. CATATAN CUTI
        $rows .= $this->sectionHeader('V.', 'CATATAN  CUTI ***');
        $bal = $d['balances'] ?? [];
        $rightLabels = [
            ['2.', 'CUTI BESAR'], ['3.', 'CUTI SAKIT'], ['4.', 'CUTI MELAHIRKAN'],
            ['5.', 'CUTI  KARENA ALASAN PENTING'], ['6.', 'CUTI DI LUAR TANGGUNGAN NEGARA'],
        ];
        $rows .= $this->row([
            $this->c(0, 4, $this->p([$this->r("1.\tCUTI TAHUNAN")], ['tabs' => [360]])),
            $this->c(5, 8, $this->p([$this->r($rightLabels[0][0] . "\t" . $rightLabels[0][1], ['sz' => 17])], ['tabs' => [360]])),
            $this->c(9, 9, $this->p([$this->r('')])),
        ]);
        $rows .= $this->row([
            $this->c(0, 0, $this->txt('Tahun')),
            $this->c(1, 1, $this->txt('Sisa')),
            $this->c(2, 4, $this->txt('Keterangan')),
            $this->c(5, 8, $this->p([$this->r($rightLabels[1][0] . "\t" . $rightLabels[1][1], ['sz' => 17])], ['tabs' => [360]])),
            $this->c(9, 9, $this->p([$this->r('')])),
        ]);
        foreach ([0, 1, 2] as $i) {
            $b = $bal[$i] ?? ['label' => ['N-2', 'N-1', 'N'][$i], 'sisa' => '', 'ket' => ''];
            $rl = $rightLabels[$i + 2];
            $rows .= $this->row([
                $this->c(0, 0, $this->txt((string) $b['label'])),
                $this->c(1, 1, $this->txt((string) $b['sisa'])),
                $this->c(2, 4, $this->txt((string) $b['ket'], ['sz' => 17])),
                $this->c(5, 8, $this->p([$this->r($rl[0] . "\t" . $rl[1], ['sz' => 17])], ['tabs' => [360]])),
                $this->c(9, 9, $this->p([$this->r('')])),
            ]);
        }

        // VI. ALAMAT SELAMA CUTI + tanda tangan pemohon
        $rows .= $this->sectionHeader('VI.', 'ALAMAT SELAMA MENJALANKAN CUTI');
        $rows .= $this->row([
            $this->c(0, 4, $this->multiline((string) ($d['address'] ?? '')), ['vmerge' => 'restart']),
            $this->c(5, 5, $this->txt('TELP')),
            $this->c(6, 9, $this->txt($d['phone'] ?? '')),
        ], 380);
        $rows .= $this->row([
            $this->c(0, 4, $this->p([$this->r('')]), ['vmerge' => 'continue']),
            $this->c(5, 9, $this->signature('Hormat Saya,', (string) ($d['applicant_name'] ?? ''), (string) ($d['applicant_nip'] ?? ''))),
        ]);

        // VII & VIII
        $rows .= $this->decisionSection('VII.', 'PERTIMBANGAN ATASAN LANGSUNG **', $d['supervisor'] ?? []);
        $rows .= $this->decisionSection('VIII.', 'KEPUTUSAN PEJABAT YANG BERWENANG MEMBERIKAN CUTI **', $d['approver'] ?? []);

        $grid = '';
        foreach (self::GRID as $w) {
            $grid .= '<w:gridCol w:w="' . $w . '"/>';
        }

        $b = '<w:top w:val="single" w:sz="4" w:space="0" w:color="000000"/><w:left w:val="single" w:sz="4" w:space="0" w:color="000000"/>'
           . '<w:bottom w:val="single" w:sz="4" w:space="0" w:color="000000"/><w:right w:val="single" w:sz="4" w:space="0" w:color="000000"/>'
           . '<w:insideH w:val="single" w:sz="4" w:space="0" w:color="000000"/><w:insideV w:val="single" w:sz="4" w:space="0" w:color="000000"/>';

        return '<w:tbl><w:tblPr><w:tblW w:w="' . array_sum(self::GRID) . '" w:type="dxa"/><w:tblLayout w:type="fixed"/>'
            . '<w:tblBorders>' . $b . '</w:tblBorders>'
            . '<w:tblCellMar><w:top w:w="15" w:type="dxa"/><w:left w:w="80" w:type="dxa"/><w:bottom w:w="15" w:type="dxa"/><w:right w:w="80" w:type="dxa"/></w:tblCellMar>'
            . '</w:tblPr><w:tblGrid>' . $grid . '</w:tblGrid>' . $rows . '</w:tbl>';
    }

    /**
     * @param array{decision?:string,notes?:string,name?:string,nip?:string} $s
     */
    private function decisionSection(string $no, string $title, array $s): string
    {
        $decision = (string) ($s['decision'] ?? '');
        $opts = [
            ['approved', 'DISETUJUI', [0, 1]],
            ['change', 'PERUBAHAN ****', [2, 4]],
            ['postponed', 'DITANGGUHKAN ****', [5, 7]],
            ['rejected', 'TIDAK DISETUJUI ****', [8, 9]],
        ];

        $rows = $this->sectionHeader($no, $title);

        $cells = [];
        foreach ($opts as [$key, $label, [$f, $t]]) {
            $cells[] = $this->c($f, $t, $this->p([$this->r($label, ['b' => true, 'sz' => 17])], ['jc' => 'center']), ['valign' => 'center']);
        }
        $rows .= $this->row($cells);

        $cells = [];
        foreach ($opts as [$key, $label, [$f, $t]]) {
            $cells[] = $this->c($f, $t, $this->checkPara($decision === $key), ['valign' => 'center']);
        }
        $rows .= $this->row($cells, 300);

        $notes = trim((string) ($s['notes'] ?? ''));
        $alasan = $this->p([$this->r('Alasan / catatan:', ['i' => true, 'sz' => 17])]);
        $alasan .= $this->multiline($notes);

        $rows .= $this->row([
            $this->c(0, 4, $alasan),
            $this->c(5, 9, $this->signature('', (string) ($s['name'] ?? ''), (string) ($s['nip'] ?? ''))),
        ]);

        return $rows;
    }

    private function signature(string $greeting, string $name, string $nip): string
    {
        $o = '';
        if ($greeting !== '') {
            $o .= $this->p([$this->r($greeting)], ['jc' => 'center']);
        }
        $o .= $this->p([$this->r('')], ['before' => 0, 'after' => 0, 'line' => 600]);
        $o .= $this->p([$this->r('(' . ($name !== '' ? $name : '………………………………..……………….') . ')')], ['jc' => 'center']);
        $o .= $this->p([$this->r('NIP ' . ($nip !== '' ? $nip : '……………………………..'))], ['jc' => 'center']);

        return $o;
    }

    private function notes(): string
    {
        $s = ['sz' => 15];
        $o  = $this->p([$this->r('Catatan :', $s)], ['before' => 60]);
        $rows = [
            ['*', 'Coret yang tidak perlu'],
            ['**', 'Pilih salah satu dengan memberi tanda centang (✓)'],
            ['***', 'diisi oleh pejabat yang menangani bidang kepegawaian sebelum PNS mengajukan Cuti'],
            ['****', 'diberi tanda centang dan alasannya.'],
        ];
        foreach ($rows as [$k, $v]) {
            $o .= $this->p([$this->r($k . "\t" . $v, $s)], ['ind' => 700, 'hanging' => 700, 'tabs' => [700]]);
        }
        foreach ([['N', 'Cuti tahun berjalan'], ['N-1', 'Sisa cuti 1 tahun sebelumnya'], ['N-2', 'Sisa cuti 2 tahun sebelumnya']] as [$k, $v]) {
            $o .= $this->p([$this->r($k . "\t=\t" . $v, $s)], ['tabs' => [700, 1000]]);
        }

        return $o;
    }

    // ------------------------------------------------------------------ elemen dasar

    private function sectionHeader(string $no, string $title): string
    {
        return $this->row([
            $this->c(0, 9, $this->p([$this->r($no . "\t" . $title, ['b' => true])], ['ind' => 560, 'hanging' => 560, 'tabs' => [560]])),
        ]);
    }

    private function checkPara(bool $checked): string
    {
        if (! $checked) {
            return $this->p([$this->r('')], ['jc' => 'center']);
        }

        return '<w:p><w:pPr><w:jc w:val="center"/></w:pPr><w:r><w:rPr><w:rFonts w:ascii="Wingdings" w:hAnsi="Wingdings" w:cs="Wingdings"/>'
            . '<w:sz w:val="22"/></w:rPr><w:sym w:font="Wingdings" w:char="F0FC"/></w:r></w:p>';
    }

    private function txt(mixed $text, array $o = []): string
    {
        return $this->p([$this->r((string) $text, $o)]);
    }

    /** Paragraf per baris untuk teks panjang (alasan, alamat). */
    private function multiline(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            return $this->p([$this->r('')]);
        }

        $out = '';
        foreach (preg_split('/\R/u', $text) as $line) {
            $out .= $this->p([$this->r($line)]);
        }

        return $out;
    }

    /**
     * @param list<string> $cells
     */
    private function row(array $cells, int $height = 300): string
    {
        $pr = '<w:trPr><w:cantSplit/>' . ($height > 0 ? '<w:trHeight w:val="' . $height . '" w:hRule="atLeast"/>' : '') . '</w:trPr>';

        return '<w:tr>' . $pr . implode('', $cells) . '</w:tr>';
    }

    /**
     * Sel yang menempati kolom grid $from..$to.
     *
     * @param array{valign?:string,vmerge?:string} $o
     */
    private function c(int $from, int $to, string $content, array $o = []): string
    {
        $w = array_sum(array_slice(self::GRID, $from, $to - $from + 1));
        $pr = '<w:tcW w:w="' . $w . '" w:type="dxa"/>';
        if ($to > $from) {
            $pr .= '<w:gridSpan w:val="' . ($to - $from + 1) . '"/>';
        }
        if (($o['vmerge'] ?? '') === 'restart') {
            $pr .= '<w:vMerge w:val="restart"/>';
        } elseif (($o['vmerge'] ?? '') === 'continue') {
            $pr .= '<w:vMerge/>';
        }
        if (! empty($o['valign'])) {
            $pr .= '<w:vAlign w:val="' . $o['valign'] . '"/>';
        }

        return '<w:tc><w:tcPr>' . $pr . '</w:tcPr>' . $content . '</w:tc>';
    }

    /**
     * @param list<string> $runs
     * @param array{jc?:string,before?:int,after?:int,line?:int,ind?:int,hanging?:int,tabs?:list<int>} $o
     */
    private function p(array $runs, array $o = []): string
    {
        $pr = '';
        if (! empty($o['tabs'])) {
            $pr .= '<w:tabs>';
            foreach ($o['tabs'] as $t) {
                $pr .= '<w:tab w:val="left" w:pos="' . (int) $t . '"/>';
            }
            $pr .= '</w:tabs>';
        }
        $sp = '';
        if (isset($o['before'])) {
            $sp .= ' w:before="' . (int) $o['before'] . '"';
        }
        if (isset($o['after'])) {
            $sp .= ' w:after="' . (int) $o['after'] . '"';
        }
        if (isset($o['line'])) {
            $sp .= ' w:line="' . (int) $o['line'] . '" w:lineRule="atLeast"';
        }
        if ($sp !== '') {
            $pr .= '<w:spacing' . $sp . '/>';
        }
        if (isset($o['ind'])) {
            $pr .= '<w:ind w:left="' . (int) $o['ind'] . '"' . (isset($o['hanging']) ? ' w:hanging="' . (int) $o['hanging'] . '"' : '') . '/>';
        }
        if (! empty($o['jc'])) {
            $pr .= '<w:jc w:val="' . $o['jc'] . '"/>';
        }

        return '<w:p>' . ($pr !== '' ? '<w:pPr>' . $pr . '</w:pPr>' : '') . implode('', $runs) . '</w:p>';
    }

    /**
     * @param array{b?:bool,i?:bool,strike?:bool,sz?:int} $o sz dalam setengah poin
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
        if (! empty($o['strike'])) {
            $pr .= '<w:strike/>';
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

    /** Buang karakter yang tidak sah di XML 1.0. */
    private function clean(string $s): string
    {
        return (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $s);
    }

    // ------------------------------------------------------------------ bagian paket OOXML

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
            . '<w:sz w:val="20"/><w:szCs w:val="20"/><w:lang w:val="id-ID"/></w:rPr></w:rPrDefault>'
            . '<w:pPrDefault><w:pPr><w:spacing w:before="0" w:after="0" w:line="240" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults>'
            . '<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:qFormat/></w:style>'
            . '<w:style w:type="table" w:default="1" w:styleId="TableNormal"><w:name w:val="Normal Table"/><w:uiPriority w:val="99"/><w:semiHidden/>'
            . '<w:tblPr><w:tblInd w:w="0" w:type="dxa"/><w:tblCellMar><w:top w:w="0" w:type="dxa"/><w:left w:w="108" w:type="dxa"/>'
            . '<w:bottom w:w="0" w:type="dxa"/><w:right w:w="108" w:type="dxa"/></w:tblCellMar></w:tblPr></w:style>'
            . '</w:styles>';
    }

    // ------------------------------------------------------------------ ZIP minimal (tanpa ext-zip)

    /**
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

        $end = pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, strlen($central), strlen($out), 0);

        return $out . $central . $end;
    }
}

<?php

namespace App\Libraries;

use App\Models\SopModel;

/**
 * Cover Word (.docx) SOP — 1 halaman, kop teks (pola MeetingDocumentDocx:
 * WordprocessingML + ZIP ditulis langsung tanpa dependensi).
 *
 * Kertas mengikuti parameter $paper: 'F4' (folio 21.5×33 cm) atau 'A4'.
 * Isi sama dengan cover PDF: identitas SOP, maksud/scope, blok tanda tangan.
 */
class SopDocumentDocx
{
    /** Lebar×tinggi halaman dalam twips per kertas. */
    private const PAPER_TWIPS = [
        'F4' => [12189, 18709],
        'A4' => [11906, 16838],
    ];

    public static function formatDate(?string $ymd): string
    {
        return LeaveFormDocx::formatDate($ymd);
    }

    /**
     * @param array<string,mixed> $sop
     * @param array{name:string,address:string,city:string} $institution
     */
    public function buildCover(array $sop, array $institution, string $chainNumber, string $paper): string
    {
        $labels = SopModel::STATUS_LABELS;
        $status = (string) ($sop['status'] ?? '');
        $number = trim($chainNumber);

        $body = '';
        $body .= $this->kopBlock($institution);
        $body .= $this->p([$this->r('STANDAR PROSEDUR OPERASIONAL', ['b' => true, 'sz' => 26])], ['jc' => 'center', 'before' => 240, 'after' => 60]);
        $body .= $this->p([$this->r((string) ($sop['title'] ?? ''), ['b' => true, 'sz' => 24])], ['jc' => 'center', 'after' => 120]);
        $body .= $this->p([$this->r('Nomor: ' . ($number !== '' ? $number : '…………………………'))], ['jc' => 'center', 'after' => 240]);

        $body .= $this->kv('Kategori', (string) ($sop['category_name'] ?? '') !== '' ? (string) $sop['category_name'] : '—');
        $body .= $this->kv('Unit Kerja', (string) ($sop['work_unit_name'] ?? '') !== '' ? (string) $sop['work_unit_name'] : '—');
        $body .= $this->kv('Versi', (string) (int) ($sop['version'] ?? 1));
        $body .= $this->kv('Status', (string) ($labels[$status] ?? $status));
        $body .= $this->kv('Tanggal Berlaku', self::dash(self::formatDate((string) ($sop['effective_date'] ?? ''))));
        $body .= $this->kv('Tinjau Ulang', self::dash(self::formatDate((string) ($sop['review_date'] ?? ''))));

        $purpose = trim((string) ($sop['purpose'] ?? ''));
        if ($purpose !== '') {
            $body .= $this->h('Maksud & Scope');
            $body .= $this->multiline($purpose);
        }

        // Blok tanda tangan penandatangan manual.
        $city  = trim((string) ($institution['city'] ?? ''));
        $place = $city !== '' ? $city . ', ' . date('d-m-Y') : date('d-m-Y');
        $body .= $this->p([$this->r($place)], ['jc' => 'right', 'before' => 360, 'after' => 60]);
        $body .= $this->p([$this->r((string) ($sop['signatory_position'] ?? '') !== '' ? (string) $sop['signatory_position'] : 'Penandatangan')], ['jc' => 'right', 'after' => 0]);
        $body .= $this->p([$this->r('')], ['after' => 1300]);
        $body .= $this->p([$this->r((string) ($sop['signatory_name'] ?? '') !== '' ? (string) $sop['signatory_name'] : '…………………………', ['b' => true, 'u' => true])], ['jc' => 'right', 'after' => 0]);
        if (trim((string) ($sop['signatory_nip'] ?? '')) !== '') {
            $body .= $this->p([$this->r('NIP. ' . (string) $sop['signatory_nip'])], ['jc' => 'right', 'after' => 0]);
        }

        return $this->buildDoc($body, $paper);
    }

    /**
     * @param array{name:string,address:string,city:string} $institution
     */
    private function kopBlock(array $institution): string
    {
        $name = trim((string) ($institution['name'] ?? '')) !== '' ? (string) $institution['name'] : 'Tata Kelola';
        $body = $this->p([$this->r(strtoupper($name), ['b' => true, 'sz' => 28])], ['jc' => 'center', 'after' => 0]);
        $address = trim((string) ($institution['address'] ?? ''));
        if ($address !== '') {
            $body .= $this->p([$this->r($address, ['sz' => 20])], ['jc' => 'center', 'after' => 0]);
        }
        $city = trim((string) ($institution['city'] ?? ''));
        if ($city !== '') {
            $body .= $this->p([$this->r($city, ['sz' => 20])], ['jc' => 'center', 'after' => 120]);
        }

        return $body . $this->p([$this->r('')], ['after' => 60]);
    }

    // ------------------------------------------------------------------ WordprocessingML (pola MeetingDocumentDocx)

    private function buildDoc(string $body, string $paper): string
    {
        [$pw, $ph] = self::PAPER_TWIPS[strtoupper(trim($paper)) === 'F4' ? 'F4' : 'A4'];

        $sect = '<w:sectPr><w:pgSz w:w="' . $pw . '" w:h="' . $ph . '"/>'
            . '<w:pgMar w:top="737" w:right="1134" w:bottom="680" w:left="1134" w:header="360" w:footer="360" w:gutter="0"/></w:sectPr>';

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
     * @param array<string,mixed> $opts before/after (twip), jc, ind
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

        $inner = '';
        foreach ($runs as $run) {
            $inner .= $run;
        }

        return '<w:p>' . ($pr !== '' ? '<w:pPr>' . $pr . '</w:pPr>' : '') . $inner . '</w:p>';
    }

    /**
     * @param array{b?:bool,i?:bool,u?:bool,sz?:int} $o sz dalam setengah poin (20 = 10pt)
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
        if (! empty($o['u'])) {
            $pr .= '<w:u w:val="single"/>';
        }
        if (! empty($o['sz'])) {
            $pr .= '<w:sz w:val="' . (int) $o['sz'] . '"/><w:szCs w:val="' . (int) $o['sz'] . '"/>';
        }

        $inner = '';
        foreach (preg_split('/(\\t)/u', $this->clean($text), -1, PREG_SPLIT_DELIM_CAPTURE) as $part) {
            if ($part === "\t") {
                $inner .= '<w:tab/>';
            } elseif ($part !== '') {
                $inner .= '<w:t xml:space="preserve">' . htmlspecialchars($part, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</w:t>';
            }
        }

        return '<w:r>' . ($pr !== '' ? '<w:rPr>' . $pr . '</w:rPr>' : '') . $inner . '</w:r>';
    }

    private function kv(string $label, string $value): string
    {
        return $this->p([
            $this->r($label . ': ', ['b' => true]),
            $this->r($value !== '' ? $value : '—'),
        ], ['after' => 40]);
    }

    private function h(string $text): string
    {
        return $this->p([$this->r($text, ['b' => true, 'sz' => 22])], ['before' => 200, 'after' => 60]);
    }

    /** Teks multi-baris menjadi paragraf-paragraf. */
    private function multiline(string $text): string
    {
        $out = '';
        foreach (preg_split('/\r\n|\r|\n/', $text) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $out .= $this->p([$this->r($line)], ['after' => 40]);
        }

        return $out;
    }

    private function dash(string $value): string
    {
        return $value !== '' ? $value : '…………………………';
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
            . '</w:styles>';
    }

    /**
     * ZIP minimal (tanpa ext-zip), pola MeetingDocumentDocx.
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
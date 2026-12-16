<?php

namespace App\Libraries;

use App\Models\OfficeExitPermitModel;

/**
 * Dokumen Word (.docx): Surat Izin Keluar Kantor.
 *
 * Pola sama StockBonDocx/GenericDocumentDocx: WordprocessingML + ZIP
 * ditulis langsung tanpa dependensi. Seluruh isi dari snapshot
 * office_exit_permits agar dokumen benar walau master berubah kemudian.
 */
class ExitPermitDocx
{
    /**
     * @param array<string,mixed> $permit baris office_exit_permits
     * @param array{name:string,address:string,city:string} $institution
     */
    public function build(array $permit, array $institution): string
    {
        $body = '';
        $body .= $this->kopBlock($institution);

        $typeLbl = OfficeExitPermitModel::typeLabels()[(string) ($permit['type'] ?? '')] ?? (string) ($permit['type'] ?? '-');
        $catLbl  = OfficeExitPermitModel::categoryLabels()[(string) ($permit['category'] ?? '')] ?? (string) ($permit['category'] ?? '-');
        $status  = (string) ($permit['status'] ?? '');
        $statusLbl = OfficeExitPermitModel::statusLabels()[$status] ?? $status;

        $exitTime   = substr((string) ($permit['exit_time'] ?? ''), 0, 5);
        $returnTime = substr((string) ($permit['expected_return_time'] ?? ''), 0, 5);
        $window = $exitTime !== '' ? $exitTime : '-';
        if (($permit['type'] ?? '') === 'sementara' && $returnTime !== '') {
            $window .= ' s/d ' . $returnTime;
        } elseif (($permit['type'] ?? '') === 'pulang_awal') {
            $window .= ' (pulang)';
        }

        $body .= $this->p([$this->r('SURAT IZIN KELUAR KANTOR', ['b' => true, 'sz' => 28])], ['jc' => 'center', 'after' => 240]);

        $body .= $this->kv('Tanggal Izin', LeaveFormDocx::formatDate((string) ($permit['exit_date'] ?? '')));
        $body .= $this->kv('Jam Keluar', $window . ' WITA');

        $employee = trim((string) ($permit['snapshot_employee_name'] ?? ''));
        if (! empty($permit['snapshot_position_name'])) {
            $employee .= ' — ' . trim((string) $permit['snapshot_position_name']);
        }
        if (! empty($permit['snapshot_work_unit_name'])) {
            $employee .= ' (' . trim((string) $permit['snapshot_work_unit_name']) . ')';
        }
        if (! empty($permit['snapshot_employee_nip'])) {
            $employee .= ' • NIP. ' . trim((string) $permit['snapshot_employee_nip']);
        }
        $body .= $this->kv('Pegawai', $employee !== '' ? $employee : '—');
        $body .= $this->kv('Jenis / Keperluan', $typeLbl . ' • ' . $catLbl);
        $body .= $this->kv('Tujuan', trim((string) ($permit['destination'] ?? '')) !== '' ? (string) $permit['destination'] : '—');
        $body .= $this->kv('Alasan', trim((string) ($permit['reason'] ?? '')) !== '' ? (string) $permit['reason'] : '—');
        $body .= $this->kv('Status', $statusLbl !== '' ? $statusLbl : '—');

        $body .= $this->p(
            [$this->r('Surat ini diterbitkan berdasarkan persetujuan atasan langsung dan berlaku hanya pada tanggal dan jam sebagaimana tercantum di atas. Pegawai wajib kembali ke kantor sesuai waktu yang disetujui (untuk izin sementara).', ['sz' => 20])],
            ['after' => 200]
        );

        $body .= $this->signPair(
            'Pegawai yang Bersangkutan',
            (string) ($permit['snapshot_employee_name'] ?? ''),
            (string) ($permit['snapshot_employee_nip'] ?? ''),
            'Menyetujui, Atasan Langsung',
            (string) ($permit['snapshot_supervisor_name'] ?? ''),
            (string) ($permit['snapshot_supervisor_nip'] ?? '')
        );

        return $this->buildDoc($body);
    }

    /** @param array{name:string,address:string,city:string} $institution */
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

    private function kv(string $label, string $value): string
    {
        $value = trim($value);
        return $this->p([
            $this->r(str_pad($label, 30) . ': ', ['b' => true]),
            $this->r($value !== '' ? $value : '—'),
        ], ['after' => 60, 'indent' => 360]);
    }

    private function signPair(string $leftTitle, string $leftName, string $leftNip, string $rightTitle, string $rightName, string $rightNip): string
    {
        $o = $this->p([
            $this->r($leftTitle . ','),
            $this->r("\t" . $rightTitle . ','),
        ], ['tabs' => [4800], 'before' => 400, 'after' => 1400]);
        $o .= $this->p([
            $this->r(trim($leftName) !== '' ? trim($leftName) : '…………………………', ['b' => true]),
            $this->r("\t" . (trim($rightName) !== '' ? trim($rightName) : '…………………………'), ['b' => true]),
        ], ['tabs' => [4800], 'after' => 40]);
        if (trim($leftNip) !== '' || trim($rightNip) !== '') {
            $o .= $this->p([
                $this->r(trim($leftNip) !== '' ? 'NIP. ' . trim($leftNip) : ''),
                $this->r("\t" . (trim($rightNip) !== '' ? 'NIP. ' . trim($rightNip) : '')),
            ], ['tabs' => [4800]]);
        }
        return $o;
    }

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

    /** @param array<int,array<string,mixed>> $runs */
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

    /** @param array{b?:bool,i?:bool,sz?:int} $o */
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
            . '<Default Extension="xml" ContentType="application/xml"/>' . "\n"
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
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships" Target="styles.xml"/>'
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

    /** ZIP minimal (pola StockBonDocx). @param array<string,string> $files */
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

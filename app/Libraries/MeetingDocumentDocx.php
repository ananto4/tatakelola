<?php

namespace App\Libraries;

/**
 * Dokumen Word (.docx): Undangan & Notulen Rapat.
 *
 * Tanpa dependensi (pola GenericDocumentDocx/OutgoingLetterDocx):
 * WordprocessingML + ZIP ditulis langsung. Seluruh isi diambil dari
 * snapshot meetings + minutes/items agar dokumen tetap benar walau
 * data induk berubah kemudian. Draft yang belum bernomor mencetak
 * "Nomor: —" dan hanya boleh dicetak petugas untuk draf.
 */
class MeetingDocumentDocx
{
    public static function formatDate(?string $ymd): string
    {
        return LeaveFormDocx::formatDate($ymd);
    }

    /**
     * @param array<string,mixed> $meeting meetings
     * @param list<array<string,mixed>> $participants meeting_participants urut sequence_no
     * @param list<array<string,mixed>> $agendas meeting_agendas urut sequence_no
     * @param array{name:string,address:string,city:string} $institution
     */
    public function buildInvitation(array $meeting, array $participants, array $agendas, array $institution): string
    {
        $number = trim((string) ($meeting['invitation_number_text'] ?? ''));

        $body = '';
        $body .= $this->kopBlock($institution);
        $body .= $this->p([$this->r('UNDANGAN RAPAT', ['b' => true, 'sz' => 26])], ['jc' => 'center', 'after' => 120]);
        $body .= $this->p([$this->r('Nomor: ' . ($number !== '' ? $number : '…………………………'))], ['jc' => 'center', 'after' => 120]);
        $body .= $this->p([$this->r('Tanggal: ' . $this->dash(self::formatDate((string) ($meeting['meeting_date'] ?? ''))))], ['jc' => 'center', 'after' => 300]);

        $body .= $this->kv('Perihal', (string) ($meeting['title'] ?? ''));

        $agendaText = trim((string) ($meeting['agenda_text'] ?? ''));
        if ($agendaText !== '') {
            $body .= $this->h('Agenda');
            $body .= $this->multiline($agendaText);
        }

        $body .= $this->h('Waktu dan Tempat');
        $body .= $this->kv('Hari/Tanggal', self::formatDate((string) ($meeting['meeting_date'] ?? '')));
        $start = trim((string) ($meeting['start_time'] ?? ''));
        $end   = trim((string) ($meeting['end_time'] ?? ''));
        $time  = $start !== '' ? substr($start, 0, 5) : '—';
        if ($end !== '') {
            $time .= ' s.d. ' . substr($end, 0, 5);
        }
        $body .= $this->kv('Pukul', $time . ' WITA');
        $body .= $this->kv('Tempat', (string) ($meeting['place_name'] ?? ''));

        $chair = trim((string) ($meeting['chair_name'] ?? ''));
        if ($chair !== '') {
            $body .= $this->kv('Pimpinan Rapat', $chair . (trim((string) ($meeting['chair_position'] ?? '')) !== '' ? ' (' . trim((string) $meeting['chair_position']) . ')' : ''));
        }
        $notetaker = trim((string) ($meeting['note_taker_name'] ?? ''));
        if ($notetaker !== '') {
            $body .= $this->kv('Notulis', $notetaker . (trim((string) ($meeting['note_taker_position'] ?? '')) !== '' ? ' (' . trim((string) $meeting['note_taker_position']) . ')' : ''));
        }

        if ($agendas !== []) {
            $body .= $this->h('Susunan Agenda');
            $rows = [];
            $i = 1;
            foreach ($agendas as $a) {
                $presenter = trim((string) ($a['presenter_name'] ?? ''));
                $rows[] = [
                    (string) $i,
                    (string) ($a['title'] ?? ''),
                    $presenter !== '' ? $presenter : '—',
                    ! empty($a['duration_minutes']) ? (int) $a['duration_minutes'] . ' menit' : '—',
                ];
                $i++;
            }
            $body .= $this->table(['No', 'Bahasan', 'Penyaji', 'Waktu'], $rows, [480, 4200, 2800, 2158]);
        }

        if ($participants !== []) {
            $body .= $this->h('Daftar Undangan');
            $rows = [];
            $i = 1;
            foreach ($participants as $p) {
                $pos = trim((string) ($p['participant_position_name'] ?? ''));
                $unit = trim((string) ($p['participant_work_unit_name'] ?? ''));
                $posText = $pos !== '' ? ($unit !== '' ? $pos . ' — ' . $unit : $pos) : $unit;
                $rows[] = [
                    (string) $i,
                    (string) ($p['participant_name'] ?? ''),
                    (string) ($p['participant_nip'] ?? ''),
                    $posText !== '' ? $posText : '—',
                    (string) ($p['role_text'] ?? 'Peserta'),
                ];
                $i++;
            }
            $body .= $this->table(['No', 'Nama', 'NIP', 'Jabatan', 'Peran'], $rows, [480, 2600, 1900, 2400, 2258]);
        }

        $body .= $this->p([$this->r('Demikian undangan ini disampaikan. Kehadiran Saudara sangat diharapkan tepat waktu.')], ['before' => 200]);

        $body .= $this->signatureBlock(
            (string) ($institution['city'] ?? ''),
            (string) ($meeting['meeting_date'] ?? date('Y-m-d')),
            (string) ($meeting['signature_position'] ?? ''),
            (string) ($meeting['signature_name'] ?? ''),
            (string) ($meeting['signature_nip'] ?? '')
        );

        return $this->buildDoc($body);
    }

    /**
     * @param array<string,mixed> $meeting meetings
     * @param array<string,mixed> $minutes meeting_minutes
     * @param list<array<string,mixed>> $items meeting_minute_items urut sequence_no (dengan agenda_title bila ada)
     * @param list<array<string,mixed>> $participants meeting_participants urut sequence_no
     * @param array{name:string,address:string,city:string} $institution
     */
    public function buildMinutes(array $meeting, array $minutes, array $items, array $participants, array $institution): string
    {
        $number = trim((string) ($minutes['number_text'] ?? ''));

        $body = '';
        $body .= $this->kopBlock($institution);
        $body .= $this->p([$this->r('NOTULEN RAPAT', ['b' => true, 'sz' => 26])], ['jc' => 'center', 'after' => 120]);
        $body .= $this->p([$this->r('Nomor: ' . ($number !== '' ? $number : '…………………………'))], ['jc' => 'center', 'after' => 120]);
        $body .= $this->p([$this->r('Tanggal: ' . $this->dash(self::formatDate((string) ($meeting['meeting_date'] ?? ''))))], ['jc' => 'center', 'after' => 300]);

        $body .= $this->kv('Perihal', (string) ($meeting['title'] ?? ''));
        $start = trim((string) ($meeting['start_time'] ?? ''));
        $end   = trim((string) ($meeting['end_time'] ?? ''));
        $time  = $start !== '' ? substr($start, 0, 5) : '—';
        if ($end !== '') {
            $time .= ' s.d. ' . substr($end, 0, 5);
        }
        $body .= $this->kv('Waktu', self::formatDate((string) ($meeting['meeting_date'] ?? '')) . ', pukul ' . $time . ' WITA');
        $body .= $this->kv('Tempat', (string) ($meeting['place_name'] ?? ''));

        $chair = trim((string) ($meeting['chair_name'] ?? ''));
        if ($chair !== '') {
            $body .= $this->kv('Pimpinan Rapat', $chair . (trim((string) ($meeting['chair_position'] ?? '')) !== '' ? ' (' . trim((string) $meeting['chair_position']) . ')' : ''));
        }
        $notetaker = trim((string) ($meeting['note_taker_name'] ?? ''));
        if ($notetaker !== '') {
            $body .= $this->kv('Notulis', $notetaker . (trim((string) ($meeting['note_taker_position'] ?? '')) !== '' ? ' (' . trim((string) $meeting['note_taker_position']) . ')' : ''));
        }

        $summary = trim((string) ($minutes['summary_text'] ?? ''));
        if ($summary !== '') {
            $body .= $this->h('Ringkasan Pembahasan');
            $body .= $this->multiline($summary);
        }

        if ($items !== []) {
            $body .= $this->h('Hasil Pembahasan dan Tindak Lanjut');
            $rows = [];
            $i = 1;
            foreach ($items as $it) {
                $agenda = trim((string) ($it['agenda_title'] ?? ''));
                $pic = trim((string) ($it['pic_name'] ?? ''));
                $due = trim((string) ($it['due_date'] ?? ''));
                $rows[] = [
                    (string) $i,
                    $agenda !== '' ? $agenda : '—',
                    (string) ($it['decision_text'] ?? ''),
                    (string) ($it['follow_up_text'] ?? ''),
                    $pic !== '' ? $pic : '—',
                    $due !== '' ? self::formatDate($due) : '—',
                    ($it['follow_up_status'] ?? 'open') === 'done' ? 'Selesai' : 'Belum',
                ];
                $i++;
            }
            $body .= $this->table(['No', 'Agenda', 'Keputusan', 'Tindak Lanjut', 'PIC', 'Tenggat', 'Status'], $rows, [380, 1600, 2200, 2200, 1400, 1100, 758]);
        }

        $notes = trim((string) ($minutes['notes_text'] ?? ''));
        if ($notes !== '') {
            $body .= $this->h('Catatan Lain');
            $body .= $this->multiline($notes);
        }

        if ($participants !== []) {
            $body .= $this->h('Peserta');
            $rows = [];
            $i = 1;
            foreach ($participants as $p) {
                $rows[] = [
                    (string) $i,
                    (string) ($p['participant_name'] ?? ''),
                    (string) ($p['role_text'] ?? 'Peserta'),
                    (string) ($p['_attendance_label'] ?? ($p['attendance_status'] ?? 'invited')),
                ];
                $i++;
            }
            $body .= $this->table(['No', 'Nama', 'Peran', 'Kehadiran'], $rows, [480, 3600, 2400, 3158]);
        }

        $body .= $this->signatureBlock(
            (string) ($institution['city'] ?? ''),
            (string) ($meeting['meeting_date'] ?? date('Y-m-d')),
            (string) ($minutes['signature_position'] ?? ''),
            (string) ($minutes['signature_name'] ?? ''),
            (string) ($minutes['signature_nip'] ?? '')
        );

        return $this->buildDoc($body);
    }

    /**
     * Daftar hadir Word (kolom tanda tangan kosong untuk ditandatangani basah).
     *
     * @param array<string,mixed> $meeting meetings
     * @param list<array<string,mixed>> $rows baris daftar hadir (nama, peran, waktu, metode, status label)
     * @param array{name:string,address:string,city:string} $institution
     */
    public function buildAttendanceList(array $meeting, array $rows, array $institution): string
    {
        $body = '';
        $body .= $this->kopBlock($institution);
        $body .= $this->p([$this->r('DAFTAR HADIR RAPAT', ['b' => true, 'sz' => 26])], ['jc' => 'center', 'after' => 300]);
        $body .= $this->kv('Perihal', (string) ($meeting['title'] ?? ''));
        $body .= $this->kv('Hari/Tanggal', self::formatDate((string) ($meeting['meeting_date'] ?? '')));
        $body .= $this->kv('Tempat', (string) ($meeting['place_name'] ?? ''));

        $tableRows = [];
        $i = 1;
        foreach ($rows as $r) {
            $tableRows[] = [
                (string) $i,
                (string) ($r['name'] ?? ''),
                (string) ($r['role'] ?? 'Peserta'),
                (string) ($r['time'] ?? '—'),
                (string) ($r['method'] ?? '—'),
                (string) ($r['status'] ?? '—'),
                '',
            ];
            $i++;
        }
        $body .= $this->h('Daftar Hadir');
        $body .= $this->table(['No', 'Nama', 'Peran', 'Waktu Hadir', 'Metode', 'Status', 'Tanda Tangan'], $tableRows, [380, 2600, 1400, 1300, 1100, 1200, 1658]);

        return $this->buildDoc($body);
    }

    // ------------------------------------------------------------------ blok

    /**
     * @param array{name:string,address:string,city:string} $institution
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

    private function h(string $text): string
    {
        return $this->p([$this->r($text, ['b' => true, 'sz' => 22])], ['before' => 260, 'after' => 120]);
    }

    private function kv(string $label, string $value): string
    {
        $value = trim($value);

        return $this->p([
            $this->r(str_pad($label, 30) . ': ', ['b' => true]),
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

    /**
     * @param array<int,string> $headers
     * @param array<int,array<int,string>> $rows
     * @param array<int,int> $widths twip, jumlah = 9638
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

        $grid = '';
        foreach ($widths as $w) {
            $grid .= '<w:gridCol w:w="' . $w . '"/>';
        }

        $tbl = '<w:tbl><w:tblPr><w:tblW w:w="9638" w:type="dxa"/>'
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
                $tr .= $cell((string) $val, $widths[$i]);
            }
            $tr .= '</w:tr>';
            $tbl .= $tr;
        }

        $tbl .= '</w:tbl>';

        return $tbl . $this->p([$this->r('')], ['after' => 120]);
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

    private function dash(string $value): string
    {
        $value = trim($value);

        return $value !== '' ? $value : '…………………………';
    }

    // ------------------------------------------------------------------ WordprocessingML (pola GenericDocumentDocx)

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
        foreach (preg_split('/(\\t)/u', $this->clean($text), -1, PREG_SPLIT_DELIM_CAPTURE) as $part) {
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
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>';
    }

    private function documentRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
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
            . '</w:tblCellMar></w:tblPr></w:style>'
            . '</w:styles>';
    }

    /**
     * ZIP minimal (tanpa ext-zip), pola GenericDocumentDocx.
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

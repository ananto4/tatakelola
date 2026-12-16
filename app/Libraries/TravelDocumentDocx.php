<?php

namespace App\Libraries;


/**
 * Dokumen Word (.docx): Surat Tugas dan SPPD.
 *
 * Tanpa dependensi (pola sama BmnDocumentDocx/LeaveFormDocx):
 * WordprocessingML + ZIP ditulis langsung. Seluruh isi diambil dari
 * snapshot travel_orders / travel_participants / sppds agar dokumen
 * tetap benar walau data induk berubah kemudian. Penandatangan ST dan
 * SPPD dipilih manual per dokumen (snapshot *_signatory_*).
 *
 * Komponen biaya SPPD hanya tercetak bila petugas mengisinya; aplikasi
 * tidak menghitung hak menurut standar biaya (total = jumlah komponen).
 *
 * Tanpa approval: nomor ST/SPPD diinput petugas dan terkunci sesudah
 * disimpan (controller yang menegakkan).
 */
class TravelDocumentDocx
{
    public static function formatDate(?string $ymd): string
    {
        return LeaveFormDocx::formatDate($ymd);
    }

    public static function formatMoney($value): string
    {
        if ($value === null || $value === '' || (float) $value === 0.0) {
            return '—';
        }

        return 'Rp ' . number_format((float) $value, 0, ',', '.');
    }

    /**
     * @param array<string,mixed> $order travel_orders
     * @param array<int,array<string,mixed>> $participants travel_participants urut sequence_no
     * @param array{name:string,address:string,city:string} $institution
     */
    public function buildTravelOrder(array $order, array $participants, array $institution): string
    {
        $body = '';

        // Judul & nomor (tanggal dipindah ke blok tanda tangan: "Dikeluarkan di / Pada tanggal")
        $body .= $this->p([$this->r('SURAT TUGAS', ['b' => true, 'sz' => 26])], ['jc' => 'center', 'after' => 60]);
        $body .= $this->p([$this->r('Nomor: ' . $this->dash((string) ($order['st_number'] ?? '')))], ['jc' => 'center', 'after' => 300]);

        // Kalimat pembuka: jabatan penandatangan, fallback "Ketua {instansi}" / "Pimpinan"
        $instName = trim((string) ($institution['name'] ?? ''));
        $head     = trim((string) ($order['st_signature_position'] ?? ''));
        if ($head === '') {
            $head = $instName !== '' ? 'Ketua ' . $instName : 'Pimpinan';
        }
        $body .= $this->p([$this->r($head . ' dengan ini menugaskan:')], ['after' => 120]);

        // Data pegawai (Nama, NIP, Pangkat/Gol, Jabatan)
        $body .= $this->participantsTable($participants);

        // Untuk: maksud tugas + dasar undangan
        $purpose = trim((string) ($order['purpose'] ?? ''));
        $basis   = trim((string) ($order['legal_basis'] ?? ''));
        $untuk   = 'Untuk : ' . $this->dash($purpose);
        if ($basis !== '') {
            $untuk .= ' sesuai ' . $basis;
        }
        $untuk .= ', yang akan dilaksanakan pada:';
        $body .= $this->p([$this->r($untuk)], ['before' => 200, 'after' => 120]);

        // Rincian kegiatan (event_* opsional; fallback dari tanggal/tujuan perjalanan)
        $eventDateRaw = trim((string) ($order['event_date'] ?? ''));
        if ($eventDateRaw === '') {
            $eventDateRaw = trim((string) ($order['departure_date'] ?? ''));
        }
        $eventPlace = trim((string) ($order['event_place'] ?? ''));
        if ($eventPlace === '') {
            $eventPlace = trim((string) ($order['destination_text'] ?? ''));
        }
        $body .= $this->kv('Hari/Tanggal', trim($this->dayName($eventDateRaw) . ', ' . self::formatDate($eventDateRaw), ', '));
        $body .= $this->kv('Waktu', (string) ($order['event_time'] ?? ''));
        $body .= $this->kv('Tempat', $eventPlace);
        $body .= $this->kv('Acara', (string) ($order['event_name'] ?? ''));

        // Lama perjalanan (terbilang)
        $depRaw = (string) ($order['departure_date'] ?? '');
        $retRaw = (string) ($order['return_date'] ?? '');
        $dur    = $this->durationDays($depRaw, $retRaw);

        $transport = trim((string) ($order['transport_text'] ?? ''));
        if ($transport === '' && trim((string) ($order['vehicle_detail_snapshot'] ?? '')) !== '') {
            $transport = (string) $order['vehicle_detail_snapshot'];
        }

        $trip = 'Lama perjalanan dinas';
        if ($dur !== null && $dur > 0) {
            $trip .= ' selama ' . $dur . ' (' . $this->terbilang($dur) . ') hari';
        }
        $trip .= ', terhitung mulai tanggal ' . $this->dash(self::formatDate($depRaw))
               . ' s.d. ' . $this->dash(self::formatDate($retRaw))
               . ', dengan tujuan dari ' . $this->dash((string) ($order['origin_text'] ?? ''))
               . ' ke ' . $this->dash((string) ($order['destination_text'] ?? ''))
               . ' (pulang pergi)';
        if ($transport !== '') {
            $trip .= ' menggunakan ' . $transport;
        }
        $trip .= '.';
        $body .= $this->p([$this->r($trip)], ['before' => 200, 'after' => 120]);

        // Biaya (opsional)
        $budget = trim((string) ($order['budget_text'] ?? ''));
        if ($budget !== '') {
            $body .= $this->p([$this->r('Biaya perjalanan dinas dibebankan pada ' . $budget . '.')], ['after' => 120]);
        }

        // Pelaporan & penutup
        $body .= $this->p([$this->r('Setelah selesai melaksanakan tugas, yang bersangkutan agar melaporkan hasilnya secara tertulis kepada ' . $head . '.')], ['after' => 120]);
        $body .= $this->p([$this->r('Demikian surat tugas ini dibuat untuk dilaksanakan dengan penuh tanggung jawab.')], ['after' => 200]);

        // Tanda tangan: "Dikeluarkan di ... / Pada tanggal ..."
        $body .= $this->signatureBlock(
            (string) ($institution['city'] ?? ''),
            (string) ($order['st_date'] ?? date('Y-m-d')),
            (string) ($order['st_signature_position'] ?? ''),
            (string) ($order['st_signature_name'] ?? ''),
            (string) ($order['st_signature_nip'] ?? '')
        );

        // Tembusan (satu baris per item di field carbon_copy)
        $cc = trim((string) ($order['carbon_copy'] ?? ''));
        if ($cc !== '') {
            $body .= $this->p([$this->r('Tembusan:', ['b' => true])], ['before' => 300, 'after' => 60]);
            $i = 1;
            foreach (preg_split('/\R/', $cc) as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }
                $body .= $this->p([$this->r($i++ . '. ' . $line)], ['after' => 0]);
            }
        }

        return $this->buildDoc($this->kopBlock($institution) . $body);
    }
    /**
     * @param array<string,mixed> $sppd baris sppds bergabung
     * @param array<string,mixed> $order travel_orders (untuk nomor ST)
     * @param array{name:string,address:string,city:string} $institution
     */
    public function buildSppd(array $sppd, array $order, array $institution): string
    {
        return $this->buildDoc($this->sppdBody($sppd, $order, $institution));
    }

    /**
     * Beberapa SPPD dalam satu berkas Word (tiap SPPD dipisah page break).
     *
     * @param array<int,array<string,mixed>> $sppdList
     * @param array<string,mixed> $order
     * @param array{name:string,address:string,city:string} $institution
     */
    public function buildSppdCombined(array $sppdList, array $order, array $institution): string
    {
        $bodies = [];
        foreach ($sppdList as $sppd) {
            $bodies[] = $this->sppdBody($sppd, $order, $institution);
        }

        return $this->buildDoc(implode('<w:p><w:r><w:br w:type="page"/></w:r></w:p>', $bodies));
    }

    // ------------------------------------------------------------------ blok

    /**
     * @param array<string,mixed> $sppd
     * @param array<string,mixed> $order
     * @param array{name:string,address:string,city:string} $institution
     */
    private function sppdBody(array $sppd, array $order, array $institution): string
    {
        $body = $this->kopBlock($institution);
        $body .= $this->p([$this->r('SURAT PERINTAH PERJALANAN DINAS', ['b' => true, 'sz' => 26])], ['jc' => 'center', 'after' => 60]);
        $body .= $this->p([$this->r('(SPPD)', ['b' => true, 'sz' => 22])], ['jc' => 'center', 'after' => 200]);
        $body .= $this->p([$this->r('Nomor: ' . $this->dash((string) ($sppd['sppd_number'] ?? '')))], ['jc' => 'center', 'after' => 200]);
        $body .= $this->p([$this->r('Surat Tugas terkait: ' . $this->dash(trim((string) ($order['st_number'] ?? '') . ' tanggal ' . self::formatDate((string) ($order['st_date'] ?? '')))) )], ['jc' => 'center', 'after' => 300]);

        $body .= $this->h('I. Pejabat yang Berwenang Memberi Perintah');
        $body .= $this->kv('Nama', (string) ($sppd['sppd_signature_name'] ?? ''));
        $body .= $this->kv('NIP', (string) ($sppd['sppd_signature_nip'] ?? ''));
        $body .= $this->kv('Jabatan', (string) ($sppd['sppd_signature_position'] ?? ''));

        $body .= $this->h('II. Pegawai yang Diperintah');
        $body .= $this->kv('Nama', (string) ($sppd['employee_full_name'] ?? ''));
        $body .= $this->kv('NIP', (string) ($sppd['employee_nip'] ?? ''));
        $body .= $this->kv('Pangkat/Golongan', (string) ($sppd['employee_rank_grade'] ?? ''));
        $body .= $this->kv('Jabatan', (string) ($sppd['employee_position_name'] ?? ''));
        $body .= $this->kv('Unit Kerja', (string) ($sppd['employee_work_unit_name'] ?? ''));

        $body .= $this->h('III. Maksud Perjalanan Dinas');
        $body .= $this->multiline((string) ($sppd['purpose'] ?? ''));
        $body .= $this->kv('Tempat Berangkat', (string) ($sppd['origin_text'] ?? ''));
        $body .= $this->kv('Tempat Tujuan', (string) ($sppd['destination_text'] ?? ''));
        $body .= $this->kv('Tanggal Berangkat', self::formatDate((string) ($sppd['departure_date'] ?? '')));
        $body .= $this->kv('Tanggal Kembali', self::formatDate((string) ($sppd['return_date'] ?? '')));
        $dur = $this->durationDays((string) ($sppd['departure_date'] ?? ''), (string) ($sppd['return_date'] ?? ''));
        if ($dur !== null && $dur > 0) {
            $body .= $this->kv('Lama Perjalanan', $dur . ' hari');
        }
        $body .= $this->kv('Alat Angkut yang Digunakan', (string) ($sppd['transport_text'] ?? ''));
        $body .= $this->kv('Tingkat Biaya Perjalanan Dinas', (string) ($sppd['allowance_level'] ?? ''));
        $companion = trim((string) ($sppd['companion_text'] ?? ''));
        if ($companion !== '') {
            $body .= $this->kv('Pengikut', $companion);
        }

        $body .= $this->costSection($sppd);
        $body .= $this->p([$this->r('Demikian SPPD ini diterbitkan untuk dipergunakan sebagaimana mestinya.')], ['before' => 200]);
        $body .= $this->signatureBlock(
            (string) ($institution['city'] ?? ''),
            (string) ($sppd['sppd_date'] ?? date('Y-m-d')),
            (string) ($sppd['sppd_signature_position'] ?? ''),
            (string) ($sppd['sppd_signature_name'] ?? ''),
            (string) ($sppd['sppd_signature_nip'] ?? '')
        );

        // ===================== LEMBAR II ====================
        $body .= '<w:p><w:r><w:br w:type="page"/></w:r></w:p>';
        $body .= $this->sppdSecondSheet($sppd);

        return $body;
    }

    /**
     * Lembar II: pengesahan keberangkatan dan kedatangan.
     *
     * @param array<string,mixed> $sppd
     */
    private function sppdSecondSheet(array $sppd): string
    {
        $origin = (string) ($sppd['origin_text'] ?? '');
        $destination = (string) ($sppd['destination_text'] ?? '');
        $departure = self::formatDate((string) ($sppd['departure_date'] ?? ''));
        $return = self::formatDate((string) ($sppd['return_date'] ?? ''));

        $position = (string) ($sppd['sppd_signature_position'] ?? '');
        $name = (string) ($sppd['sppd_signature_name'] ?? '');
        $nip = (string) ($sppd['sppd_signature_nip'] ?? '');
        $officer = $this->sheetSignature($position, $name, $nip);
        $blank = $this->sheetSignature('Kepala', '', '');

        $xml = $this->p([$this->r('Lembar II', ['sz' => 18])], ['jc' => 'right', 'after' => 0]);
        $xml .= $this->p([$this->r('SPPD Nomor: ' . $this->dash((string) ($sppd['sppd_number'] ?? '')), ['sz' => 18])], ['jc' => 'right', 'after' => 80]);

        $xml .= '<w:tbl><w:tblPr><w:tblW w:w="5000" w:type="pct"/><w:tblBorders>';
        foreach (['top', 'left', 'bottom', 'right', 'insideH', 'insideV'] as $side) {
            $xml .= '<w:' . $side . ' w:val="single" w:sz="4" w:space="0" w:color="000000"/>';
        }
        $xml .= '</w:tblBorders><w:tblLayout w:type="fixed"/></w:tblPr>';
        $xml .= '<w:tblGrid><w:gridCol w:w="4513"/><w:gridCol w:w="4513"/></w:tblGrid>';

        // I. Berangkat dari tempat kedudukan
        $xml .= $this->sheetRow(
            $this->sheetLine('I. Berangkat dari', $origin)
                . $this->sheetLine('(Tempat Kedudukan)', null)
                . $this->sheetLine('Ke', $destination)
                . $this->sheetLine('Pada Tanggal', $departure)
                . $officer,
            null
        );

        // II - IV. Diisi dan dicap oleh pejabat di tempat tujuan/persinggahan
        foreach (['II' => $destination, 'III' => '', 'IV' => ''] as $number => $place) {
            $xml .= $this->sheetRow(
                $this->sheetLine($number . '. Tiba di', $place)
                    . $this->sheetLine('Pada Tanggal', '')
                    . $blank,
                $this->sheetLine('Berangkat dari', $place)
                    . $this->sheetLine('Ke', '')
                    . $this->sheetLine('Pada Tanggal', '')
                    . $blank
            );
        }

        // V. Tiba kembali di tempat kedudukan
        $xml .= $this->sheetRow(
            $this->sheetLine('V. Tiba di', $origin)
                . $this->sheetLine('(Tempat Kedudukan)', null)
                . $this->sheetLine('Pada Tanggal', $return)
                . $officer,
            $this->sheetLine('Telah diperiksa dengan keterangan bahwa perjalanan tersebut di atas dilakukan atas perintahnya dan semata-mata untuk kepentingan jabatan dalam waktu yang sesingkat-singkatnya.', null)
                . $officer
        );

        $xml .= $this->sheetRow($this->sheetLine('VI. Catatan Lain-lain', ''), null);
        $xml .= $this->sheetRow(
            $this->sheetLine('VII. PERHATIAN', null)
                . $this->sheetLine('PPK yang menerbitkan SPD, pegawai yang melakukan perjalanan dinas, para pejabat yang mengesahkan tanggal berangkat/tiba, serta bendahara pengeluaran bertanggung jawab berdasarkan peraturan-peraturan Keuangan Negara apabila negara menderita rugi akibat kesalahan, kelalaian, dan kealpaannya.', null),
            null
        );

        $xml .= '</w:tbl>';

        return $xml;
    }

    /** Satu baris tabel. Jika $right null, sel kiri melebar 2 kolom. */
    private function sheetRow(string $left, ?string $right): string
    {
        $row = '<w:tr><w:trPr><w:cantSplit/></w:trPr>';
        if ($right === null) {
            $row .= '<w:tc><w:tcPr><w:tcW w:w="5000" w:type="pct"/><w:gridSpan w:val="2"/></w:tcPr>' . $left . '</w:tc>';
        } else {
            foreach ([$left, $right] as $content) {
                $row .= '<w:tc><w:tcPr><w:tcW w:w="2500" w:type="pct"/></w:tcPr>' . $content . '</w:tc>';
            }
        }

        return $row . '</w:tr>';
    }

    /** Baris "Label : isi". Jika $value null, hanya label yang ditampilkan. */
    private function sheetLine(string $label, ?string $value): string
    {
        $style = ['sz' => 18];
        if ($value === null) {
            return $this->p([$this->r($label, $style)], ['after' => 0]);
        }

        return '<w:p><w:pPr><w:tabs><w:tab w:val="left" w:pos="1700"/></w:tabs>'
            . '<w:spacing w:after="0"/><w:ind w:left="1840" w:hanging="1840"/></w:pPr>'
            . $this->r($label, $style)
            . '<w:r><w:tab/></w:r>'
            . $this->r(': ' . $value, $style)
            . '</w:p>';
    }

    /** Blok tanda tangan di dalam sel. Nama/NIP kosong menjadi titik-titik. */
    private function sheetSignature(string $position, string $name, string $nip): string
    {
        $style = ['sz' => 18];
        $center = ['jc' => 'center', 'after' => 0];
        $name = trim($name) !== '' ? $name : '..........................................';

        $xml = $this->p([$this->r($position, $style)], $center);
        $xml .= str_repeat($this->p([$this->r('', $style)], $center), 3);
        $xml .= $this->p([$this->r('( ' . $name . ' )', $style)], $center);
        $xml .= $this->p([$this->r('NIP. ' . trim($nip), $style)], $center);

        return $xml;
    }

    /**
     * @param array<int,array<string,mixed>> $participants
     */
    private function participantsTable(array $participants): string
    {
        $headers = ['No', 'Nama Pegawai', 'NIP', 'Pangkat / Golongan', 'Jabatan'];
        $widths  = [480, 2600, 2100, 1900, 2558];

        $rows = [];
        if ($participants === []) {
            $rows[] = ['—', 'Belum ada peserta.', '', '', ''];
        } else {
            $i = 1;
            foreach ($participants as $p) {
                $rows[] = [
                    (string) $i,
                    (string) ($p['employee_full_name'] ?? ''),
                    (string) ($p['employee_nip'] ?? ''),
                    (string) ($p['employee_rank_grade'] ?? ''),
                    (string) ($p['employee_position_name'] ?? ''),
                ];
                $i++;
            }
        }

        return $this->table($headers, $rows, $widths);
    }

    /**
     * @param array<string,mixed> $sppd
     */
    private function costSection(array $sppd): string
    {
        $daily    = $sppd['cost_daily'] ?? null;
        $lodging  = $sppd['cost_lodging'] ?? null;
        $trans    = $sppd['cost_transport'] ?? null;
        $other    = $sppd['cost_other'] ?? null;
        $any      = (float) ($daily ?? 0) > 0 || (float) ($lodging ?? 0) > 0 || (float) ($trans ?? 0) > 0 || (float) ($other ?? 0) > 0;

        if (! $any) {
            return '';
        }

        $total = (float) ($daily ?? 0) + (float) ($lodging ?? 0) + (float) ($trans ?? 0) + (float) ($other ?? 0);

        $out = $this->h('IV. Komponen Biaya Perjalanan Dinas');
        $out .= $this->kv('Uang Harian', self::formatMoney($daily));
        $out .= $this->kv('Penginapan', self::formatMoney($lodging));
        $out .= $this->kv('Transportasi', self::formatMoney($trans));
        $out .= $this->kv('Lain-lain', self::formatMoney($other));
        $out .= $this->kv('Jumlah', self::formatMoney($total));
        if (trim((string) ($sppd['cost_notes'] ?? '')) !== '') {
            $out .= $this->kv('Keterangan Biaya', (string) $sppd['cost_notes']);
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
            $run      = '<w:r>' . ($bold ? '<w:rPr><w:b/></w:rPr>' : '')
                . '<w:t xml:space="preserve">' . htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</w:t></w:r>';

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

    private function dayName(string $date): string
    {
        $ts = strtotime($date);
        if ($ts === false || trim($date) === '') {
            return '';
        }
        $days = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

        return $days[(int) date('w', $ts)];
    }

    private function terbilang(int $n): string
    {
        $w = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];
        if ($n < 12) {
            return $w[$n];
        }
        if ($n < 20) {
            return $w[$n - 10] . ' belas';
        }
        if ($n < 100) {
            return $w[intdiv($n, 10)] . ' puluh' . ($n % 10 ? ' ' . $w[$n % 10] : '');
        }

        return (string) $n; // di atas 99 hari jarang dipakai
    }
    private function durationDays(string $from, string $to): ?int
    {
        $a = strtotime($from);
        $b = strtotime($to);
        if ($a === false || $b === false) {
            return null;
        }

        return (int) floor(($b - $a) / 86400) + 1;
    }

    private function dash(string $value): string
    {
        $value = trim($value);

        return $value !== '' ? $value : '…………………………';
    }

    // ------------------------------------------------------------------ WordprocessingML (pola BmnDocumentDocx)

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
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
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
     * ZIP minimal (tanpa ext-zip), pola BmnDocumentDocx.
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

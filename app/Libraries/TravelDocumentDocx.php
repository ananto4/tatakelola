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
    /** Teks bawaan Mengingat (satu butir per baris). Sesuaikan dengan dasar hukum instansi Anda. */
    private const DEFAULT_REMEMBERING = "Undang-Undang Nomor 20 Tahun 2023 tentang Aparatur Sipil Negara;\n"
        . "Peraturan perundang-undangan yang mengatur perjalanan dinas dalam negeri bagi pejabat negara, pegawai negeri, dan pegawai tidak tetap;\n"
        . "Daftar Isian Pelaksanaan Anggaran (DIPA) yang berlaku pada tahun anggaran berjalan;";

    /** Font kop surat. Ganti bila instansi memakai font lain (mis. 'Times New Roman'). */
    private const KOP_FONT = 'Bookman Old Style';

    /** Lebar kolom logo (twip). Kolom kanan dibuat sama agar teks kop tetap di tengah halaman. */
    private const KOP_LOGO_COL_TWIPS = 1400;

    /** Lebar area tulis: A4 11906 - margin kiri/kanan 1134 x 2 = 9638 (sama dengan table()). */
    private const KOP_TOTAL_TWIPS = 9638;

    /** Logo yang dipakai dokumen ini: path => data gambar & relasi. */
    private array $images = [];

    private int $drawingId = 0;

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
     * @param array<string,mixed> $institution name, parent_n2, parent_n1, address, city, logo_path (path absolut)
     */
    public function buildTravelOrder(array $order, array $participants, array $institution): string
    {
        $body = '';

        // Judul & nomor (tanggal dipindah ke blok tanda tangan: "Dikeluarkan di / Pada tanggal")
        $body .= $this->p([$this->r('SURAT TUGAS', ['b' => true, 'sz' => 26])], ['jc' => 'center', 'after' => 60]);
        $body .= $this->p([$this->r('Nomor: ' . $this->dash((string) ($order['st_number'] ?? '')))], ['jc' => 'center', 'after' => 300]);

        // Menimbang & Mengingat: pakai isi field bila ada, selain itu teks bawaan
        $considering = trim((string) ($order['st_considering'] ?? ''));
        if ($considering === '') {
            $purposeText = trim((string) ($order['purpose'] ?? ''));
            $considering = $purposeText !== ''
                ? 'bahwa untuk ' . lcfirst($purposeText) . ', perlu menugaskan pegawai yang namanya tercantum dalam surat tugas ini;'
                : 'bahwa dalam rangka kelancaran pelaksanaan tugas dan fungsi, perlu menugaskan pegawai yang namanya tercantum dalam surat tugas ini;';
        }

        $remembering = trim((string) ($order['st_remembering'] ?? ''));
        if ($remembering === '') {
            $remembering = self::DEFAULT_REMEMBERING;
        }

        $body .= $this->clauseBlock('Menimbang', $considering, 'alpha');
        $body .= $this->clauseBlock('Mengingat', $remembering, 'number');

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
        $body .= $this->labelLine('Hari/Tanggal', trim($this->dayName($eventDateRaw) . ', ' . self::formatDate($eventDateRaw), ', '));
        $body .= $this->labelLine('Waktu', (string) ($order['event_time'] ?? ''));
        $body .= $this->labelLine('Tempat', $eventPlace);
        $body .= $this->labelLine('Acara', (string) ($order['event_name'] ?? ''));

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
     * @param array<string,mixed> $institution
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
     * @param array<string,mixed> $institution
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
     * Blok "Menimbang"/"Mengingat": label, titik dua, lalu butir berhuruf/bernomor
     * dengan hanging indent. $raw dipisah per baris.
     */
    private function clauseBlock(string $label, string $raw, string $style = 'number'): string
    {
        $lines = [];
        foreach (preg_split('/\R/', trim($raw)) as $line) {
            $line = trim($line);
            if ($line !== '') {
                $lines[] = $line;
            }
        }
        if (! $lines) {
            return '';
        }

        $tab  = '<w:r><w:tab/></w:r>';
        $out  = '';
        $last = count($lines) - 1;

        foreach ($lines as $i => $line) {
            $marker = $style === 'alpha' ? chr(97 + $i) . '.' : ($i + 1) . '.';
            $after  = $i === $last ? 200 : 60;

            $pPr = '<w:pPr>'
                 . '<w:tabs>'
                 . '<w:tab w:val="left" w:pos="1700"/>'
                 . '<w:tab w:val="left" w:pos="1950"/>'
                 . '<w:tab w:val="left" w:pos="2400"/>'
                 . '</w:tabs>'
                 . '<w:spacing w:before="0" w:after="' . $after . '"/>'
                 . '<w:ind w:left="2400" w:hanging="2400"/>'
                 . '<w:jc w:val="both"/>'
                 . '</w:pPr>';

            if ($i === 0) {
                // Menimbang <tab> : <tab> a. <tab> isi
                $runs = $this->r($label) . $tab . $this->r(':') . $tab
                      . $this->r($marker) . $tab . $this->r($line);
            } else {
                // <tab><tab> b. <tab> isi
                $runs = $tab . $tab . $this->r($marker) . $tab . $this->r($line);
            }

            $out .= '<w:p>' . $pPr . $runs . '</w:p>';
        }

        return $out;
    }

    /**
     * Baris "Label : isi" dengan titik dua sejajar (kolom sama dengan clauseBlock).
     * Teks panjang yang membungkus tetap rata di kolom isi (hanging indent).
     */
    private function labelLine(string $label, string $value, bool $last = false): string
    {
        $value = trim($value);
        $tab   = '<w:r><w:tab/></w:r>';

        $pPr = '<w:pPr>'
             . '<w:tabs>'
             . '<w:tab w:val="left" w:pos="1700"/>'
             . '<w:tab w:val="left" w:pos="2400"/>'
             . '</w:tabs>'
             . '<w:spacing w:before="0" w:after="' . ($last ? 200 : 60) . '"/>'
             . '<w:ind w:left="2400" w:hanging="2400"/>'
             . '</w:pPr>';

        return '<w:p>' . $pPr
            . $this->r($label) . $tab . $this->r(':') . $tab
            . $this->r($value !== '' ? $value : '—')
            . '</w:p>';
    }

    /**
     * @param array<string,mixed> $sppd
     * @param array<string,mixed> $order
     * @param array<string,mixed> $institution
     */
    private function sppdBody(array $sppd, array $order, array $institution): string
    {
        $body = $this->kopBlock($institution);
        $body .= $this->p([$this->r('SURAT PERINTAH PERJALANAN DINAS', ['b' => true, 'sz' => 26])], ['jc' => 'center', 'after' => 60]);
        $body .= $this->p([$this->r('(SPPD)', ['b' => true, 'sz' => 22])], ['jc' => 'center', 'after' => 200]);
        $body .= $this->p([$this->r('Nomor: ' . $this->dash((string) ($sppd['sppd_number'] ?? '')))], ['jc' => 'center', 'after' => 200]);
        $body .= $this->p([$this->r('Surat Tugas terkait: ' . $this->dash(trim((string) ($order['st_number'] ?? '') . ' tanggal ' . self::formatDate((string) ($order['st_date'] ?? '')))))], ['jc' => 'center', 'after' => 300]);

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
        $origin      = (string) ($sppd['origin_text'] ?? '');
        $destination = (string) ($sppd['destination_text'] ?? '');
        $departure   = self::formatDate((string) ($sppd['departure_date'] ?? ''));
        $return      = self::formatDate((string) ($sppd['return_date'] ?? ''));

        $position = (string) ($sppd['sppd_signature_position'] ?? '');
        $name     = (string) ($sppd['sppd_signature_name'] ?? '');
        $nip      = (string) ($sppd['sppd_signature_nip'] ?? '');
        $officer  = $this->sheetSignature($position, $name, $nip);
        $blank    = $this->sheetSignature('Kepala', '', '');

        $xml = $this->p([$this->r('Lembar II', ['sz' => 18])], ['jc' => 'right', 'after' => 0]);
        $xml .= $this->p([$this->r('SPPD Nomor: ' . $this->dash((string) ($sppd['sppd_number'] ?? '')), ['sz' => 18])], ['jc' => 'right', 'after' => 80]);

        $xml .= '<w:tbl><w:tblPr><w:tblW w:w="5000" w:type="pct"/><w:tblBorders>';
        foreach (['top', 'left', 'bottom', 'right', 'insideH', 'insideV'] as $side) {
            $xml .= '<w:' . $side . ' w:val="single" w:sz="4" w:space="0" w:color="000000"/>';
        }
        $xml .= '</w:tblBorders><w:tblLayout w:type="fixed"/></w:tblPr>';
        $xml .= '<w:tblGrid><w:gridCol w:w="4819"/><w:gridCol w:w="4819"/></w:tblGrid>';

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

        // Paragraf penutup agar bagian dokumen tidak berakhir tepat pada tabel.
        $xml .= $this->p([], ['after' => 0]);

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
        $style  = ['sz' => 18];
        $center = ['jc' => 'center', 'after' => 0];
        $name   = trim($name) !== '' ? $name : '..........................................';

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
        $daily   = $sppd['cost_daily'] ?? null;
        $lodging = $sppd['cost_lodging'] ?? null;
        $trans   = $sppd['cost_transport'] ?? null;
        $other   = $sppd['cost_other'] ?? null;
        $any     = (float) ($daily ?? 0) > 0 || (float) ($lodging ?? 0) > 0 || (float) ($trans ?? 0) > 0 || (float) ($other ?? 0) > 0;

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

        // Border hitam (sebelumnya hijau 548235 warisan dokumen BMN).
        $tbl = '<w:tbl><w:tblPr><w:tblW w:w="9638" w:type="dxa"/>'
            . '<w:tblBorders><w:top w:val="single" w:sz="6" w:space="0" w:color="000000"/>'
            . '<w:left w:val="single" w:sz="6" w:space="0" w:color="000000"/>'
            . '<w:bottom w:val="single" w:sz="6" w:space="0" w:color="000000"/>'
            . '<w:right w:val="single" w:sz="6" w:space="0" w:color="000000"/>'
            . '<w:insideH w:val="single" w:sz="6" w:space="0" w:color="000000"/>'
            . '<w:insideV w:val="single" w:sz="6" w:space="0" w:color="000000"/></w:tblBorders></w:tblPr>'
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
     * Kop surat: logo di kiri, nama instansi bertingkat (tebal, tengah),
     * alamat (kecil), lalu pemisah. Tanpa logo, teks tampil penuh di tengah.
     *
     * $institution: parent_n2, parent_n1, name, address (boleh banyak baris),
     * logo_path (path ABSOLUT PNG/JPEG; kosong => FCPATH . 'assets/img/logo.png').
     *
     * @param array<string,mixed> $institution
     */
    private function kopBlock(array $institution): string
    {
        $logoRun = $this->logoDrawing($institution);   // '' bila tidak ada/tidak valid
        $hasLogo = $logoRun !== '';

        $parentN2 = trim((string) ($institution['parent_n2'] ?? ''));
        $parentN1 = trim((string) ($institution['parent_n1'] ?? ''));
        $name     = trim((string) ($institution['name'] ?? ''));
        $addr     = trim((string) ($institution['address'] ?? ''));

        // --- Teks kop ---
        $text = '';
        foreach ([$parentN2, $parentN1, $name] as $line) {
            if ($line !== '') {
                $text .= $this->p(
                    [$this->r(mb_strtoupper($line), ['b' => true, 'sz' => 28, 'font' => self::KOP_FONT])],
                    ['jc' => 'center', 'after' => 40]
                );
            }
        }

        if ($addr !== '') {
            $addrLines = array_values(array_filter(
                array_map('trim', preg_split('/\R/u', $addr) ?: []),
                static fn ($l) => $l !== ''
            ));
            $lastIdx = count($addrLines) - 1;
            foreach ($addrLines as $i => $line) {
                // Jarak bawah hanya di baris terakhir; dalam tabel tidak perlu (pemisah ada di bawah tabel).
                $after = $i === $lastIdx ? ($hasLogo ? 0 : 200) : 0;
                $text .= $this->p(
                    [$this->r($line, ['sz' => 20, 'font' => self::KOP_FONT])],
                    ['jc' => 'center', 'after' => $after]
                );
            }
        }

        $separator = $this->p([$this->r('— — —', ['sz' => 20])], ['jc' => 'center', 'after' => 300]);

        // Tanpa logo: teks penuh di tengah.
        if (! $hasLogo) {
            return $text . $separator;
        }

        if ($text === '') {
            $text = $this->p([], ['after' => 0]);   // sel tabel wajib berisi paragraf
        }

        // --- Tabel 3 kolom tanpa border: [logo] [teks kop] [spacer selebar logo] ---
        $logoW = self::KOP_LOGO_COL_TWIPS;
        $textW = self::KOP_TOTAL_TWIPS - (2 * $logoW);

        $noBorders = '<w:tblBorders>'
            . '<w:top w:val="nil"/><w:left w:val="nil"/><w:bottom w:val="nil"/>'
            . '<w:right w:val="nil"/><w:insideH w:val="nil"/><w:insideV w:val="nil"/>'
            . '</w:tblBorders>';

        $cellMar = '<w:tblCellMar>'
            . '<w:top w:w="0" w:type="dxa"/><w:left w:w="0" w:type="dxa"/>'
            . '<w:bottom w:w="0" w:type="dxa"/><w:right w:w="0" w:type="dxa"/>'
            . '</w:tblCellMar>';

        $cell = static fn (int $w, string $inner): string =>
            '<w:tc><w:tcPr><w:tcW w:w="' . $w . '" w:type="dxa"/><w:vAlign w:val="center"/></w:tcPr>'
            . $inner . '</w:tc>';

        $tbl = '<w:tbl>'
            . '<w:tblPr><w:tblW w:w="' . self::KOP_TOTAL_TWIPS . '" w:type="dxa"/>'
            . '<w:tblLayout w:type="fixed"/>' . $noBorders . $cellMar . '</w:tblPr>'
            . '<w:tblGrid><w:gridCol w:w="' . $logoW . '"/><w:gridCol w:w="' . $textW . '"/><w:gridCol w:w="' . $logoW . '"/></w:tblGrid>'
            . '<w:tr>'
            . $cell($logoW, $this->p([$logoRun], ['jc' => 'left', 'after' => 0]))
            . $cell($textW, $text)
            . $cell($logoW, $this->p([], ['after' => 0]))
            . '</w:tr></w:tbl>';

        // Paragraf kecil sesudah tabel (wajib di Word) + pemisah.
        return $tbl . $this->p([], ['after' => 120]) . $separator;
    }

    /**
     * Run <w:drawing> berisi logo (inline). String kosong bila logo tidak ada/tidak valid.
     *
     * @param array<string,mixed> $institution
     */
          /**
     * Run <w:drawing> berisi logo (inline). String kosong bila logo tidak ada/tidak valid.
     *
     * @param array<string,mixed> $institution
     */
    private function logoDrawing(array $institution): string
    {
        $path = $this->resolveLogoPath((string) ($institution['logo_path'] ?? ''));

        if ($path === '') {
            log_message('warning', 'TravelDocumentDocx: logo tidak ditemukan untuk logo_path="'
                . ($institution['logo_path'] ?? '') . '"');

            return '';
        }

        if (! isset($this->images[$path])) {
            $data = file_get_contents($path);
            $info = $data !== false ? @getimagesizefromstring($data) : false;
            if (! $info || ! in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true) || $info[0] < 1 || $info[1] < 1) {
                log_message('warning', 'TravelDocumentDocx: logo bukan PNG/JPEG valid: ' . $path);

                return '';
            }

            $ext = $info[2] === IMAGETYPE_PNG ? 'png' : 'jpeg';
            $n   = count($this->images) + 1;
            $cy  = 900000;                                   // tinggi 2,5 cm (EMU)
            $cx  = (int) round($cy * $info[0] / $info[1]);   // lebar mengikuti rasio aspek
            $max = 857250;                                   // lebar maks. kolom logo
            if ($cx > $max) {
                $cy = (int) round($cy * $max / $cx);
                $cx = $max;
            }

            $this->images[$path] = [
                'rid'  => 'rId' . ($n + 1),
                'file' => 'media/logo' . $n . '.' . $ext,
                'data' => $data,
                'cx'   => $cx,
                'cy'   => $cy,
            ];
        }

        $img = $this->images[$path];
        $id  = ++$this->drawingId;
        $ext = '<a:ext cx="' . $img['cx'] . '" cy="' . $img['cy'] . '"/>';

        return '<w:r><w:drawing><wp:inline distT="0" distB="0" distL="0" distR="0">'
            . '<wp:extent cx="' . $img['cx'] . '" cy="' . $img['cy'] . '"/>'
            . '<wp:docPr id="' . $id . '" name="Logo ' . $id . '"/>'
            . '<wp:cNvGraphicFramePr><a:graphicFrameLocks noChangeAspect="1"/></wp:cNvGraphicFramePr>'
            . '<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture">'
            . '<pic:pic><pic:nvPicPr><pic:cNvPr id="' . $id . '" name="logo"/><pic:cNvPicPr/></pic:nvPicPr>'
            . '<pic:blipFill><a:blip r:embed="' . $img['rid'] . '"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>'
            . '<pic:spPr><a:xfrm><a:off x="0" y="0"/>' . $ext . '</a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr>'
            . '</pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r>';
    }

    /**
     * Mengubah logo_path (absolut/relatif) menjadi path file yang ada dan terbaca.
     * Path relatif dicari di writable/, lalu public/. Kosong bila tidak ketemu.
     */
    private function resolveLogoPath(string $raw): string
    {
        $raw = trim($raw);
        $candidates = [];

        if ($raw === '') {
            if (defined('FCPATH')) {
                $candidates[] = FCPATH . 'assets/img/logo.png';
            }
        } elseif ($this->isAbsolutePath($raw)) {
            $candidates[] = $raw;
        } else {
            $rel = ltrim(str_replace('\\', '/', $raw), '/');
            if (defined('WRITEPATH')) {
                $candidates[] = WRITEPATH . $rel;        // writable/uploads/branding/...
            }
            if (defined('FCPATH')) {
                $candidates[] = FCPATH . $rel;           // public/uploads/branding/...
            }
            $candidates[] = '/var/www/html/writable/' . $rel;
        }

        foreach ($candidates as $c) {
            if (is_file($c) && is_readable($c)) {
                return $c;
            }
        }

        return '';
    }

    private function isAbsolutePath(string $p): bool
    {
        return $p !== '' && ($p[0] === '/' || $p[0] === '\\' || (bool) preg_match('/^[A-Za-z]:[\\\\\/]/', $p));
    }


    /** Relasi gambar untuk word/_rels/document.xml.rels. */
    private function imageRels(): string
    {
        $x = '';
        foreach ($this->images as $img) {
            $x .= '<Relationship Id="' . $img['rid'] . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="' . $img['file'] . '"/>';
        }

        return $x;
    }

    private function h(string $text): string
    {
        return $this->p([$this->r($text, ['b' => true, 'sz' => 22])], ['before' => 260, 'after' => 120]);
    }

    /**
     * Baris "Label : isi" dengan titik dua sejajar memakai tab stop
     * (sebelumnya str_pad, yang tidak lurus di font proporsional).
     */
    private function kv(string $label, string $value): string
    {
        $value = trim($value);

        $pPr = '<w:pPr>'
             . '<w:tabs><w:tab w:val="left" w:pos="4000"/></w:tabs>'
             . '<w:spacing w:before="0" w:after="60" w:line="240" w:lineRule="auto"/>'
             . '<w:ind w:left="4000" w:hanging="3640"/>'
             . '</w:pPr>';

        return '<w:p>' . $pPr
            . $this->r($label, ['b' => true])
            . '<w:r><w:tab/></w:r>'
            . $this->r(': ' . ($value !== '' ? $value : '—'))
            . '</w:p>';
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
            . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"'
            . ' xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing"'
            . ' xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"'
            . ' xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"><w:body>'
            . $body . $sect . '</w:body></w:document>';

        $files = [
            '[Content_Types].xml'          => $this->contentTypes(),
            '_rels/.rels'                  => $this->rootRels(),
            'word/_rels/document.xml.rels' => $this->documentRels(),
            'word/styles.xml'              => $this->styles(),
            'word/document.xml'            => $document,
        ];
        foreach ($this->images as $img) {
            $files['word/' . $img['file']] = $img['data'];
        }

        $zip = $this->zip($files);

        // Kosongkan agar instance yang dipakai ulang tidak membawa logo dokumen sebelumnya
        $this->images    = [];
        $this->drawingId = 0;

        return $zip;
    }

    /**
     * @param array<int,string> $runs
     * @param array<string,mixed> $opts before/after (twip), ind (left indent twip), jc, tabs
     */
    private function p(array $runs, array $opts = []): string
    {
        $pr = '';

        // Urutan elemen pPr sesuai skema OOXML: tabs, spacing, ind, jc
        if (isset($opts['tabs']) && is_array($opts['tabs'])) {
            $tabs = '';
            foreach ($opts['tabs'] as $tab) {
                $tabs .= '<w:tab w:val="left" w:pos="' . (int) $tab . '"/>';
            }
            if ($tabs !== '') {
                $pr .= '<w:tabs>' . $tabs . '</w:tabs>';
            }
        }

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

        if (isset($opts['ind'])) {
            $pr .= '<w:ind w:left="' . (int) $opts['ind'] . '"/>';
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
     * @param array{b?:bool,i?:bool,sz?:int,font?:string} $o sz dalam setengah poin (20 = 10pt)
     */
    private function r(string $text, array $o = []): string
    {
        $pr = '';
        if (! empty($o['font'])) {
            $f = htmlspecialchars((string) $o['font'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $pr .= '<w:rFonts w:ascii="' . $f . '" w:hAnsi="' . $f . '" w:cs="' . $f . '" w:eastAsia="' . $f . '"/>';
        }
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
            . '<Default Extension="png" ContentType="image/png"/>'
            . '<Default Extension="jpeg" ContentType="image/jpeg"/>'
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
            . $this->imageRels()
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
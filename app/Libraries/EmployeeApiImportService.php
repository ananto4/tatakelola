<?php

namespace App\Libraries;

use App\Models\EmployeeModel;
use Config\Database;
use Throwable;

/**
 * Impor data pegawai dari URL API/share eksternal SIMTEPA (v1.0.65).
 *
 * URL diisi admin satker di Pengaturan (kolom institution_settings.
 * employee_api_url); tidak ada URL bawaan di kode. Endpoint yang sudah
 * terbukti adalah halaman HTML tabel SIMTEPA:
 *   https://simtepa.mahkamahagung.go.id/share/data_pegawai/absen/{token}
 * Baris: [No. | <b>{Nama, Gelar}</b><br>Nip. {NIP} | {Jabatan}<br>{Pangkat Golongan} | Tanda Tangan]
 *
 * Aturan anti-duplikat (sesuai permintaan): NIP dinormalisasi menjadi
 * angka saja (titik/spasi dibuang) lalu dicek terhadap employees.nip
 * (juga dinormalisasi) — NIP yang sudah ada DI-SKIP tanpa mengubah data
 * lama. Kolom unik DB employees.nip tetap jadi pagar terakhir, dan
 * seluruh insert dibungkus satu transaksi sehingga kegagalan membatalkan
 * semua (hasil parsial tidak pernah tersimpan).
 *
 * Pemetaan jujur terhadap skema employees:
 *  - nip            : angka NIP (titik dibuang), unik.
 *  - full_name      : nama tanpa gelar depan/belakang bila terdeteksi;
 *                     gelar depan dikenal (Dra., Drs., Dr., Hj., H., dll),
 *                     gelar belakang = teks setelah koma terakhir yang
 *                     berisi singkatan gelar (titik/koma, huruf kapital).
 *                     Bila ragu, nama utuh tanpa gelar belakang dipakai.
 *  - rank_grade     : baris pangkat/golongan persis apa adanya dari sumber.
 *  - position_id    : dicocokkan nama jabatan persis (case-insensitive)
 *                     ke positions.name yang aktif; tidak ketemu = NULL
 *                     (pegawai tetap terimpor, HR menetapkan jabatan manual
 *                     lewat Edit — tidak membuat jabatan baru diam-diam).
 *  - employment_type: sumber SIMTEPA absen tidak membedakan PNS/PPPK;
 *                     selalu 'PNS' (boleh diubah manual di Edit).
 *  - appointment_date: sumber tidak punya TMT; diestimasi dari komponen
 *                     tahun-bulan NIP (format 18 digit YYYYMMDD.YYYYMM.URUTAN)
 *                     hari-01. NIP PPPK 8 digit awal tetap dibaca tanggal
 *                     lahirnya (bukan TMT) — HR wajib memeriksa ulang.
 *  - system_role    : selalu 'employee'; akun login TIDAK dibuat otomatis.
 *  - is_active      : 1.
 *
 * Kegagalan jaringan/parse dikembalikan sebagai ['ok' => false, 'message']
 * (pola TanggalMerahClient) agar controller menampilkan pesan jelas;
 * URL tidak pernah ditulis apa adanya ke log/pesan (token adalah rahasia).
 */
class EmployeeApiImportService
{
    private const TIMEOUT          = 20;
    private const CONNECT_TIMEOUT  = 8;
    private const MAX_BYTES        = 5 * 1024 * 1024;
    private const USER_AGENT = 'TataKelola-EmployeeImport/1.0';

    /** Gelar depan yang umum di lingkungan peradilan/ASN. */
    private const FRONT_TITLES = [
        'dr.', 'dra.', 'drs.', 'prof.', 'prof. dr.', 'ir.', 'drs', 'dra',
        'hj.', 'h.', 'kh.', 'kyai', 'ustadz', 'ustadzah',
    ];

    /**
     * @return array{ok:bool,message?:string,total?:int,inserted?:int,skipped?:int,invalid?:int,
     *               duplicates?:list<array{nip:string,name:string}>,invalid_rows?:list<string>}
     */
    public function importFromUrl(string $url, ?string $htmlOverride = null): array
    {
        $url = trim($url);
        if ($url === '' || $htmlOverride === null && ! $this->isHttpUrl($url)) {
            return ['ok' => false, 'message' => 'URL API data pegawai belum diisi atau tidak valid. Isi dulu di menu Pengaturan Satker.'];
        }

        if ($htmlOverride === null) {
            $fetched = $this->fetch($url);
            if (! $fetched['ok']) {
                return $fetched;
            }
            $html = (string) $fetched['body'];
        } else {
            $html = $htmlOverride;
        }

        $rows = $this->parse($html);
        if ($rows === []) {
            return ['ok' => false, 'message' => 'Tidak ditemukan baris data pegawai pada respons API. Periksa kembali URL di Pengaturan Satker.'];
        }

        try {
            return $this->store($rows);
        } catch (Throwable $e) {
            log_message('error', 'EmployeeApiImport gagal menyimpan: ' . $e->getMessage());

            return ['ok' => false, 'message' => 'Impor gagal disimpan dan seluruhnya dibatalkan. Periksa log aplikasi lalu coba lagi.'];
        }
    }

    /**
     * Parse HTML tabel SIMTEPA menjadi baris pegawai ternormalisasi.
     * Publik agar bisa diuji tanpa jaringan.
     *
     * @return list<array{nip:string,full_name:string,front_title:?string,back_title:?string,
     *                     position_name:string,rank_grade:?string}>
     */
    public function parse(string $html): array
    {
        if (trim($html) === '') {
            return [];
        }

        // JSON opsional: bila satker memakai endpoint JSON di masa depan,
        // terima array objek berkunci nip/nama/jabatan/pangkat (dan sinonim umum).
        $trimmed = ltrim($html);
        if (str_starts_with($trimmed, '[') || str_starts_with($trimmed, '{')) {
            $decoded = json_decode($html, true);
            if (is_array($decoded)) {
                $list = array_is_list($decoded) ? $decoded : ($decoded['data'] ?? $decoded['pegawai'] ?? []);
                if (is_array($list)) {
                    return $this->normalizeJsonRows($list);
                }
            }
        }

        if (! preg_match_all('/<tr[^>]*>(.*?)<\/tr>/is', $html, $trs)) {
            return [];
        }

        $rows = [];
        foreach ($trs[1] as $tr) {
            if (! preg_match_all('/<t[dh][^>]*>(.*?)<\/t[dh]>/is', $tr, $cells)) {
                continue;
            }
            $tds = $cells[1];
            if (count($tds) < 3) {
                continue; // baris header / baris lain
            }

            $nameCell = $tds[1];
            $jobCell  = $tds[2];

            // NIP: teks "Nip. {angka.titik}" di sel nama.
            $plainName = $this->cellText($nameCell);
            if (! preg_match('/Nip\.?\s*([0-9][0-9.\s]*[0-9])+/i', $plainName, $m)) {
                continue;
            }
            $nip = $this->normalizeNip($m[1]);
            if (strlen($nip) < 8) {
                continue;
            }

            // Nama: teks <b> bila ada, selain itu seluruh sel sebelum "Nip.".
            $rawName = '';
            if (preg_match('/<b[^>]*>(.*?)<\/b>/is', $nameCell, $bm)) {
                $rawName = $this->cellText($bm[1]);
            } else {
                $rawName = trim((string) preg_replace('/Nip\.?[0-9.\s]*$/i', '', $plainName));
            }
            $rawName = trim($rawName);
            if ($rawName === '') {
                continue;
            }

            [$fullName, $frontTitle, $backTitle] = $this->splitTitles($rawName);

            // Jabatan & pangkat: pisahkan dengan <br> sebelum strip tag agar barisnya utuh.
            $jobParts = preg_split('/<br\s*\/?>/i', $jobCell) ?: [];
            $positionName = isset($jobParts[0]) ? $this->cellText($jobParts[0]) : '';
            $rankGrade    = isset($jobParts[1]) ? $this->cellText($jobParts[1]) : '';
            if ($positionName === '') {
                continue;
            }

            $rows[] = [
                'nip'           => $nip,
                'full_name'     => mb_substr($fullName, 0, 255),
                'front_title'   => $frontTitle !== null ? mb_substr($frontTitle, 0, 50) : null,
                'back_title'    => $backTitle !== null ? mb_substr($backTitle, 0, 100) : null,
                'position_name' => mb_substr($positionName, 0, 255),
                'rank_grade'    => $rankGrade !== '' ? mb_substr($rankGrade, 0, 100) : null,
            ];
        }

        return $rows;
    }

    /**
     * Normalisasi NIP menjadi angka saja. Dua NIP yang hanya berbeda
     * pemisah titik dianggap sama persis.
     */
    public function normalizeNip(string $nip): string
    {
        return (string) preg_replace('/\D+/', '', $nip);
    }

    /**
     * Simpan hasil parse dengan dedup NIP + satu transaksi.
     *
     * @param list<array{nip:string,full_name:string,front_title:?string,back_title:?string,position_name:string,rank_grade:?string}> $rows
     * @return array{ok:bool,total:int,inserted:int,skipped:int,invalid:int,duplicates:list<array{nip:string,name:string}>,invalid_rows:list<string>}
     */
    private function store(array $rows): array
    {
        $db = Database::connect();

        // Peta jabatan aktif: nama ternormalisasi (lowercase, spasi rapat) -> id.
        $positionMap = [];
        foreach ($db->table('positions')->select('id, name')->where('is_active', 1)->get()->getResultArray() as $pos) {
            $positionMap[$this->normKey((string) $pos['name'])] = (int) $pos['id'];
        }

        // Peta NIP existing (dinormalisasi sama) -> nama, untuk dedup lintas format.
        $existingNips = [];
        foreach ($db->table('employees')->select('nip, full_name')->get()->getResultArray() as $emp) {
            $key = $this->normalizeNip((string) $emp['nip']);
            if ($key !== '') {
                $existingNips[$key] = (string) $emp['full_name'];
            }
        }

        $empModel  = new EmployeeModel();
        $inserted  = 0;
        $skipped   = 0;
        $invalid   = 0;
        $duplicates = [];
        $invalidRows = [];
        $seenInBatch = []; // NIP yang sama dua kali dalam satu respons hanya disimpan sekali.

        $db->transStart();

        try {
            foreach ($rows as $row) {
                $nip  = $this->normalizeNip((string) $row['nip']);
                $name = trim((string) $row['full_name']);

                if (strlen($nip) < 8 || strlen($nip) > 30 || $name === '') {
                    $invalid++;
                    $invalidRows[] = $name !== '' ? $name : ('NIP ' . $nip);
                    continue;
                }

                if (isset($existingNips[$nip]) || isset($seenInBatch[$nip])) {
                    $skipped++;
                    $duplicates[] = ['nip' => $nip, 'name' => $name];
                    continue;
                }
                $seenInBatch[$nip] = true;

                $empModel->insert([
                    'nip'               => $nip,
                    'full_name'         => $name,
                    'front_title'       => $row['front_title'],
                    'back_title'        => $row['back_title'],
                    'employment_type'   => 'PNS',
                    'position_id'       => $positionMap[$this->normKey((string) $row['position_name'])] ?? null,
                    'rank_grade'        => $row['rank_grade'],
                    'appointment_date'  => $this->appointmentDateFromNip($nip),
                    'contract_end_date' => null,
                    'photo_path'        => null,
                    'system_role'       => 'employee',
                    'is_active'         => 1,
                ], true);

                $inserted++;
            }

            $db->transComplete();

            if (! $db->transStatus()) {
                throw new \RuntimeException('Transaksi impor pegawai gagal (status transaksi false).');
            }
        } catch (Throwable $e) {
            try {
                $db->transRollback();
            } catch (Throwable) {
                // rollback ganda diabaikan; kegagalan asli tetap dilempar ke pemanggil
            }
            throw $e;
        }

        return [
            'ok'           => true,
            'total'        => count($rows),
            'inserted'     => $inserted,
            'skipped'      => $skipped,
            'invalid'      => $invalid,
            'duplicates'   => $duplicates,
            'invalid_rows' => $invalidRows,
        ];
    }

    /**
     * @param list<mixed> $list
     * @return list<array{nip:string,full_name:string,front_title:?string,back_title:?string,position_name:string,rank_grade:?string}>
     */
    private function normalizeJsonRows(array $list): array
    {
        $rows = [];
        foreach ($list as $item) {
            if (! is_array($item)) {
                continue;
            }
            $pick = static function (array $keys) use ($item): string {
                foreach ($keys as $k) {
                    if (isset($item[$k]) && trim((string) $item[$k]) !== '') {
                        return trim((string) $item[$k]);
                    }
                }
                return '';
            };

            $nip = $this->normalizeNip($pick(['nip', 'NIP', 'no_induk', 'nomor_induk']));
            $rawName = $pick(['nama', 'name', 'full_name', 'Nama']);
            $positionName = $pick(['jabatan', 'position', 'position_name', 'Jabatan']);
            if (strlen($nip) < 8 || $rawName === '' || $positionName === '') {
                continue;
            }

            [$fullName, $frontTitle, $backTitle] = $this->splitTitles($rawName);
            $rank = $pick(['pangkat_golongan', 'pangkat', 'rank_grade', 'golongan']);

            $rows[] = [
                'nip'           => $nip,
                'full_name'     => mb_substr($fullName, 0, 255),
                'front_title'   => $frontTitle !== null ? mb_substr($frontTitle, 0, 50) : null,
                'back_title'    => $backTitle !== null ? mb_substr($backTitle, 0, 100) : null,
                'position_name' => mb_substr($positionName, 0, 255),
                'rank_grade'    => $rank !== '' ? mb_substr($rank, 0, 100) : null,
            ];
        }

        return $rows;
    }

    /**
     * Pisahkan gelar depan/belakang dari nama utuh SIMTEPA.
     * Konservatif: gelar belakang hanya diakui bila segmen setelah koma
     * terakhir seluruhnya singkatan gelar (berisi titik, 2–5 segmen).
     *
     * @return array{0:string,1:?string,2:?string} [nama, gelar depan, gelar belakang]
     */
    private function splitTitles(string $rawName): array
    {
        $name = trim(preg_replace('/\s+/', ' ', $rawName) ?? $rawName);

        $frontTitle = null;
        $lower = strtolower($name);
        $candidates = self::FRONT_TITLES;
        usort($candidates, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        foreach ($candidates as $candidate) {
            if (str_starts_with($lower, $candidate . ' ')) {
                $frontTitle = trim(mb_substr($name, 0, strlen($candidate)));
                $name = trim(mb_substr($name, strlen($candidate)));
                break;
            }
        }
        // Normalisasi gelar depan berhuruf kapital semua (DRS.) -> Drs.
        if ($frontTitle !== null && $frontTitle === strtoupper($frontTitle)) {
            $frontTitle = mb_strtolower($frontTitle);
            $frontTitle = str_replace('.', '. ', $frontTitle);
            $frontTitle = rtrim(trim($frontTitle));
            if (! str_ends_with($frontTitle, '.')) {
                $frontTitle .= '.';
            }
            $frontTitle = ucfirst($frontTitle);
        }

        $backTitle = null;
        // Gelar belakang bisa beberapa segmen: "Irmawati, S.Ag., S.H., M.H."
        // Ambil sufiks terpanjang segmen-segmen yang semuanya gelar.
        $parts = array_map('trim', explode(',', $name));
        if (count($parts) > 1) {
            $titleSuffix = [];
            for ($i = count($parts) - 1; $i >= 1; $i--) {
                if ($this->looksLikeTitleSegment($parts[$i])) {
                    array_unshift($titleSuffix, $parts[$i]);
                    continue;
                }
                break;
            }
            if ($titleSuffix !== []) {
                $backTitle = implode(', ', $titleSuffix);
                $name = trim(implode(', ', array_slice($parts, 0, count($parts) - count($titleSuffix))));
            }
        }

        return [$name !== '' ? $name : trim($rawName), $frontTitle, $backTitle];
    }

    private function looksLikeTitleSegment(string $segment): bool
    {
        $segment = trim($segment);
        if ($segment === '' || mb_strlen($segment) > 40) {
            return false;
        }
        // S.H. / M.H. / S.Ag. — daftar singkatan bertitik penuh.
        if (preg_match('/^([A-Z][a-z]*\.)+$/', $segment)) {
            return true;
        }
        // S.Kom / S.H.M.H — singkatan bertitik tanpa titik akhir.
        if (preg_match('/^([A-Z][a-z]*\.)+[A-Z][a-z]*$/', $segment)) {
            return true;
        }
        // SH / MH / SAG — singkatan huruf kapital polos.
        if (preg_match('/^[A-Z]{2,6}$/', $segment)) {
            return true;
        }

        return false;
    }

    /**
     * Estimasi TMT dari NIP 18 digit (YYYYMMDD.YYYYMM.URUTAN): komponen
     * tahun-bulan pengangkatan (digit 9–14), hari = 01. Selain itu
     * (termasuk NIP PPPK): tanggal lahir dari 8 digit pertama, hari = 01.
     */
    private function appointmentDateFromNip(string $nipDigits): string
    {
        if (strlen($nipDigits) === 18) {
            $year  = (int) substr($nipDigits, 8, 4);
            $month = (int) substr($nipDigits, 12, 2);
            if ($year >= 1900 && $year <= 2100 && $month >= 1 && $month <= 12) {
                return sprintf('%04d-%02d-01', $year, $month);
            }
        }

        if (strlen($nipDigits) >= 8) {
            $year  = (int) substr($nipDigits, 0, 4);
            $month = (int) substr($nipDigits, 4, 2);
            if ($year >= 1900 && $year <= 2100 && $month >= 1 && $month <= 12) {
                return sprintf('%04d-%02d-01', $year, $month);
            }
        }

        return date('Y-m-d');
    }

    private function normKey(string $value): string
    {
        $value = strtolower(trim($value));
        $value = preg_replace('/\s+/', ' ', $value) ?? $value;

        return $value;
    }

    private function cellText(string $htmlFragment): string
    {
        $text = strip_tags($htmlFragment);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/', ' ', $text) ?? $text);
    }

    private function isHttpUrl(string $url): bool
    {
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        $scheme = strtolower((string) (parse_url($url, PHP_URL_SCHEME) ?? ''));

        return in_array($scheme, ['http', 'https'], true);
    }

    /**
     * @return array{ok:bool,body?:string,message?:string}
     */
    private function fetch(string $url): array
    {
        if (! function_exists('curl_init')) {
            return ['ok' => false, 'message' => 'Server tidak memiliki ekstensi cURL sehingga impor dari API tidak dapat dilakukan. Hubungi administrator server.'];
        }

        try {
            $handle = curl_init($url);
            if ($handle === false) {
                return ['ok' => false, 'message' => 'Gagal menyiapkan koneksi ke API data pegawai.'];
            }

            curl_setopt_array($handle, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => self::TIMEOUT,
                CURLOPT_CONNECTTIMEOUT => self::CONNECT_TIMEOUT,
                CURLOPT_HTTPHEADER     => [
                    'Accept: text/html,application/json;q=0.9,*/*;q=0.5',
                    'User-Agent: ' . self::USER_AGENT,
                ],
                // Verifikasi TLS tetap aktif (default cURL): URL berisi token satker.
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 3,
            ]);

            $body  = curl_exec($handle);
            $error = curl_error($handle);
            $code  = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
            curl_close($handle);
        } catch (Throwable $e) {
            log_message('error', 'EmployeeApiImport curl gagal: ' . $e->getMessage());

            return ['ok' => false, 'message' => 'Tidak dapat terhubung ke API data pegawai. Periksa koneksi internet server lalu coba lagi.'];
        }

        if ($body === false || $error !== '') {
            log_message('error', 'EmployeeApiImport curl error: ' . $error);

            return ['ok' => false, 'message' => 'Tidak dapat terhubung ke API data pegawai (' . $error . '). Periksa koneksi internet server lalu coba lagi.'];
        }

        if ((int) strlen((string) $body) > self::MAX_BYTES) {
            return ['ok' => false, 'message' => 'Respons API data pegawai terlalu besar dan impor dibatalkan.'];
        }

        if ($code !== 200) {
            log_message('error', 'EmployeeApiImport HTTP ' . $code);

            return ['ok' => false, 'message' => 'Sumber API data pegawai membalas HTTP ' . $code . '. Periksa kembali URL di Pengaturan Satker (token bisa sudah berubah/kedaluwarsa).'];
        }

        return ['ok' => true, 'body' => (string) $body];
    }
}

<?php

namespace App\Libraries;

use App\Models\DocumentNumberPatternModel;
use Config\Database;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Mesin penomoran dokumen generik.
 *
 * Satu-satunya jalur penerbitan nomor untuk surat keluar, SK, BAST, dan
 * dokumen lain. Pola memakai token kurawal:
 *
 *   {seq} {seq:03} {sub} {bulan} {bulan_romawi} {tahun} {satker} ...
 *
 * Urutan diambil dari tabel counter per pola per tahun (tahun mengikuti
 * tanggal dokumen), dinaikkan dalam transaksi dengan kunci baris.
 * Nomor yang sudah diterbitkan dicatat di log issues dan tidak pernah
 * dipakai ulang, termasuk bila dokumen pemiliknya dihapus.
 */
class DocumentNumberService
{
    /** Token bawaan yang tidak perlu nilai segmen dari petugas. */
    private const BUILTIN_TOKENS = ['seq', 'sub', 'bulan', 'bulan_romawi', 'tahun'];

    /**
     * Validasi template pola.
     *
     * @return list<string> pesan kesalahan (kosong = valid)
     */
    public static function validateTemplate(string $template): array
    {
        $template = trim($template);
        $errors   = [];

        if ($template === '') {
            return ['Template pola wajib diisi.'];
        }
        if (mb_strlen($template) > 500) {
            $errors[] = 'Template pola maksimal 500 karakter.';
        }
        if (preg_match('/[{}]/', (string) preg_replace('/\{[a-z][a-z0-9_\-]*(?::\d+)?\}/', '', $template))) {
            $errors[] = 'Kurung kurawal hanya boleh dipakai untuk token, misalnya {seq} atau {satker}.';
        }

        preg_match_all('/\{([a-z][a-z0-9_\-]*)(?::(\d+))?\}/', $template, $matches, PREG_SET_ORDER);

        $tokens = [];
        foreach ($matches as $m) {
            $tokens[] = $m[1];
            if ($m[1] === 'seq' && isset($m[2]) && $m[2] !== '') {
                $width = (int) $m[2];
                if ($width < 1 || $width > 10) {
                    $errors[] = 'Lebar urutan pada {seq} harus antara 1 sampai 10 digit.';
                }
            }
            if ($m[1] !== 'seq' && isset($m[2]) && $m[2] !== '') {
                $errors[] = 'Lebar hanya boleh ditulis pada token {seq}, bukan {' . $m[1] . '}.';
            }
        }

        if (! in_array('seq', $tokens, true)) {
            $errors[] = 'Template wajib memuat token urutan {seq}.';
        }
        if (count($tokens) !== count(array_unique($tokens))) {
            $errors[] = 'Setiap token hanya boleh muncul satu kali pada template.';
        }
        if (! in_array('tahun', $tokens, true)) {
            $errors[] = 'Template wajib memuat token {tahun} agar urutan reset per tahun pengarsipan terikat tanggal dokumen.';
        }

        return $errors;
    }

    /**
     * Nama segmen dari template (di luar token bawaan), urut kemunculan.
     *
     * @return list<string>
     */
    public static function segmentTokens(string $template): array
    {
        preg_match_all('/\{([a-z][a-z0-9_\-]*)(?::\d+)?\}/', $template, $matches);

        $out = [];
        foreach ($matches[1] as $token) {
            if (! in_array($token, self::BUILTIN_TOKENS, true) && ! in_array($token, $out, true)) {
                $out[] = $token;
            }
        }

        return $out;
    }

    public static function romanMonth(int $month): string
    {
        $map = [
            1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI',
            7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII',
        ];

        return $map[$month] ?? '';
    }

    /**
     * Bentuk teks nomor dari pola, urutan, dan nilai segmen.
     * Tidak menyentuh database dan tidak menaikkan counter.
     *
     * @param array<string,string> $segments nilai segmen per nama token
     */
    public static function render(string $template, int $sequence, string $documentDate, array $segments = [], ?int $subSequence = null): string
    {
        $ts = strtotime($documentDate);
        if ($ts === false) {
            throw new InvalidArgumentException('Tanggal dokumen tidak valid.');
        }

        $values = [
            'sub' => $subSequence !== null ? (string) $subSequence : '',
            'bulan' => date('m', $ts),
            'bulan_romawi' => self::romanMonth((int) date('n', $ts)),
            'tahun' => date('Y', $ts),
        ];

        $rendered = preg_replace_callback(
            '/\{([a-z][a-z0-9_\-]*)(?::(\d+))?\}/',
            static function (array $m) use ($sequence, $values, $segments): string {
                $token = $m[1];
                if ($token === 'seq') {
                    $text = (string) $sequence;
                    if (isset($m[2]) && $m[2] !== '') {
                        $text = str_pad($text, (int) $m[2], '0', STR_PAD_LEFT);
                    }

                    return $text;
                }
                if (array_key_exists($token, $values)) {
                    return $values[$token];
                }
                if (array_key_exists($token, $segments)) {
                    return trim((string) $segments[$token]);
                }

                throw new InvalidArgumentException('Nilai segmen {' . $token . '} wajib diisi.');
            },
            $template
        );

        if ($rendered === null || trim($rendered) === '') {
            throw new RuntimeException('Nomor hasil tidak valid.');
        }

        return trim($rendered);
    }

    /**
     * Terbitkan nomor baru dari pola.
     *
     * Transaksi: kunci/buat baris counter pola+tahun, naikkan urut,
     * bentuk nomor, lalu catat ke log issues. Kegagalan di tengah jalan
     * membatalkan transaksi sehingga urut tidak terbuang.
     *
     * @param array<string,string> $segments nilai segmen per nama token
     *
     * @return array{
     *     issue_id:int, pattern_id:int, year:int, sequence_no:int,
     *     sub_sequence_no:?int, number_text:string, document_date:string,
     *     pattern_snapshot:string, segments_snapshot:?string,
     *     document_ref_type:?string, document_ref_id:?int
     * }
     */
    public function issue(
        int $patternId,
        string $documentDate,
        array $segments = [],
        ?string $documentRefType = null,
        ?int $documentRefId = null,
        ?int $subSequence = null
    ): array {
        $pattern = (new DocumentNumberPatternModel())->find($patternId);
        if (! $pattern) {
            throw new InvalidArgumentException('Pola penomoran tidak ditemukan.');
        }
        if ((int) ($pattern['is_active'] ?? 0) !== 1) {
            throw new InvalidArgumentException('Pola penomoran sedang tidak aktif.');
        }

        $errors = self::validateTemplate((string) $pattern['template']);
        if ($errors !== []) {
            throw new InvalidArgumentException(implode(' ', $errors));
        }

        $ts = strtotime($documentDate);
        if ($ts === false) {
            throw new InvalidArgumentException('Tanggal dokumen tidak valid.');
        }
        $year = (int) date('Y', $ts);

        // Pratinjau render untuk memastikan semua segmen terisi sebelum
        // counter disentuh; urutan dummy diganti urutan final di bawah.
        $requiredSegments = self::segmentTokens((string) $pattern['template']);
        foreach ($requiredSegments as $token) {
            if (! isset($segments[$token]) || trim((string) $segments[$token]) === '') {
                throw new InvalidArgumentException('Nilai segmen {' . $token . '} wajib diisi.');
            }
        }
        self::render((string) $pattern['template'], 1, $documentDate, $segments, $subSequence);

        $db = Database::connect();

        $db->transStart();

        try {
            $this->ensureCounterRow($db, $patternId, $year);

            $counter = $db->table('document_number_counters')
                ->where('pattern_id', $patternId)
                ->where('year', $year)
                ->get()
                ->getRowArray();

            if (! $counter) {
                throw new RuntimeException('Baris counter penomoran tidak ditemukan.');
            }

            // Kunci baris agar dua penerbitan bersamaan tidak membaca
            // last_sequence yang sama. CI4 builder: prefix raw pada select.
            $locked = $db->query(
                'SELECT id, last_sequence FROM document_number_counters WHERE pattern_id = ? AND year = ? FOR UPDATE',
                [$patternId, $year]
            )->getRowArray();

            if (! $locked) {
                throw new RuntimeException('Baris counter penomoran tidak dapat dikunci.');
            }

            $sequence = (int) $locked['last_sequence'] + 1;

            $numberText = self::render((string) $pattern['template'], $sequence, $documentDate, $segments, $subSequence);

            $db->table('document_number_counters')
                ->where('id', (int) $locked['id'])
                ->update([
                    'last_sequence' => $sequence,
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);

            $session = null;
            try {
                $session = session();
            } catch (Throwable) {
                $session = null;
            }

            $db->table('document_number_issues')->insert([
                'pattern_id' => $patternId,
                'year' => $year,
                'sequence_no' => $sequence,
                'number_text' => $numberText,
                'document_date' => $documentDate,
                'pattern_snapshot' => (string) $pattern['template'],
                'segments_snapshot' => $segments === [] ? null : json_encode($segments, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'document_ref_type' => $documentRefType,
                'document_ref_id' => $documentRefId,
                'issued_by_user_id' => $session && $session->get('user_id') ? (int) $session->get('user_id') : null,
                'issued_by_name' => $session ? (trim((string) ($session->get('user_name') ?? '')) ?: null) : null,
                'issued_at' => date('Y-m-d H:i:s'),
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);

            $issueId = (int) $db->insertID();

            $db->transComplete();

            if ($db->transStatus() === false) {
                throw new RuntimeException('Transaksi penerbitan nomor gagal.');
            }
        } catch (Throwable $e) {
            if ($db->transStatus() !== false) {
                $db->transRollback();
            }
            throw $e;
        }

        return [
            'issue_id' => $issueId,
            'pattern_id' => $patternId,
            'year' => $year,
            'sequence_no' => $sequence,
            'sub_sequence_no' => $subSequence,
            'number_text' => $numberText,
            'document_date' => $documentDate,
            'pattern_snapshot' => (string) $pattern['template'],
            'segments_snapshot' => $segments === [] ? null : json_encode($segments, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'document_ref_type' => $documentRefType,
            'document_ref_id' => $documentRefId,
        ];
    }

    /**
     * Pratinjau nomor berikutnya tanpa mencatat apa pun.
     * Urutan yang ditampilkan adalah last_sequence + 1 saat ini;
     * nomor final hanya pasti setelah issue() dipanggil.
     *
     * @param array<string,string> $segments
     */
    public function previewNext(int $patternId, string $documentDate, array $segments = [], ?int $subSequence = null): string
    {
        $pattern = (new DocumentNumberPatternModel())->find($patternId);
        if (! $pattern) {
            throw new InvalidArgumentException('Pola penomoran tidak ditemukan.');
        }

        $ts = strtotime($documentDate);
        if ($ts === false) {
            throw new InvalidArgumentException('Tanggal dokumen tidak valid.');
        }
        $year = (int) date('Y', $ts);

        $row = Database::connect()->table('document_number_counters')
            ->select('last_sequence')
            ->where('pattern_id', $patternId)
            ->where('year', $year)
            ->get()
            ->getRowArray();

        $next = ($row ? (int) $row['last_sequence'] : 0) + 1;

        return self::render((string) $pattern['template'], $next, $documentDate, $segments, $subSequence);
    }

    /** @param array<string,string> $segments */
    public function ensureCounterRow(object $db, int $patternId, int $year): void
    {
        $exists = $db->table('document_number_counters')
            ->where('pattern_id', $patternId)
            ->where('year', $year)
            ->countAllResults();

        if ($exists === 0) {
            try {
                $db->table('document_number_counters')->insert([
                    'pattern_id' => $patternId,
                    'year' => $year,
                    'last_sequence' => 0,
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            } catch (Throwable) {
                // Baris dibuat proses lain lebih dulu; unique constraint
                // pattern+year menjaga tidak dobel.
            }
        }
    }
}

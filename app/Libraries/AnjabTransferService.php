<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use Throwable;

/**
 * Transfer data Analisis Jabatan antar-satker:
 *
 * 1. Paket JSON  — clone lossless seluruh hierarki anjab (tugas→tahapan,
 *    komponen, korelasi, lingkungan, syarat). Jabatan tujuan dicocokkan
 *    lewat KODE POSISI (positions.code), bukan ID.
 * 2. Excel (.xlsx) — workbook multi-sheet yang bisa diedit manual sebelum
 *    diimpor; diparse kembali menjadi paket lalu diproses jalur yang sama.
 *
 * Hasil impor selalu berstatus DRAFT (versi baru) — verifikasi & pengesahan
 * tetap wewenang manusia melalui panel.
 *
 * Metode publik pengubah data mengembalikan
 * ['ok' => bool, 'message' => string, ...data tambahan].
 */
class AnjabTransferService
{
    public const FORMAT         = 'anjab-package';
    public const FORMAT_VERSION = 1;

    public const SHEET_INFO     = 'Informasi';
    public const SHEET_TASKS     = 'Tugas';
    public const SHEET_STEPS     = 'Tahapan';
    public const SHEET_COMPONENT = 'Komponen';
    public const SHEET_CORREL    = 'Korelasi';
    public const SHEET_ENVIRON   = 'Lingkungan';
    public const SHEET_REQUIRE   = 'Syarat';
    public const SHEET_GUIDE     = 'Petunjuk';

    private BaseConnection $db;

    public function __construct()
    {
        $this->db = Database::connect();
    }

    // ------------------------------------------------------------------
    // Ekspor
    // ------------------------------------------------------------------

    /**
     * Susun paket transfer dari satu anjab (status apa pun).
     *
     * @return array<string,mixed>|null null bila anjab tidak ditemukan
     */
    public function exportPackage(int $anjabId): ?array
    {
        $analysis = (new JobAnalysisService())->load($anjabId);
        if (! $analysis) {
            return null;
        }

        // Kode jabatan terkait korelasi (untuk pencocokan di satker tujuan)
        $codeById = [];
        $rows = $this->db->table('positions')->select('id, code')->get()->getResultArray();
        foreach ($rows as $r) {
            $codeById[(int) $r['id']] = (string) $r['code'];
        }

        $institution = function_exists('institution') ? institution('institution_name', app_name()) : app_name();

        $tasks = [];
        foreach ((array) $analysis['tasks'] as $t) {
            $steps = [];
            foreach ((array) ($t['steps'] ?? []) as $s) {
                $steps[] = [
                    'sort_order'       => (int) $s['sort_order'],
                    'description'      => (string) $s['description'],
                    'duration_minutes' => (float) $s['duration_minutes'],
                ];
            }
            $tasks[] = [
                'sort_order'              => (int) $t['sort_order'],
                'description'             => (string) $t['description'],
                'output_name'             => $t['output_name'],
                'output_unit'             => $t['output_unit'],
                'annual_output_volume'    => (float) $t['annual_output_volume'],
                'completion_time_minutes' => (float) $t['completion_time_minutes'],
                'is_main_task'            => (int) $t['is_main_task'],
                'steps'                   => $steps,
            ];
        }

        $correlations = [];
        foreach ((array) $analysis['correlations'] as $c) {
            $relatedId = (int) ($c['related_position_id'] ?? 0);
            $correlations[] = [
                'related_position_code' => $relatedId > 0 ? ($codeById[$relatedId] ?? null) : null,
                'related_party'         => $c['related_party'],
                'regarding'             => $c['regarding'],
            ];
        }

        return [
            'format'         => self::FORMAT,
            'format_version' => self::FORMAT_VERSION,
            'exported_at'    => date('c'),
            'source'         => [
                'institution'     => $institution,
                'work_unit'       => (string) ($analysis['work_unit_name'] ?? ''),
                'position_code'   => (string) $analysis['position_code'],
                'position_name'   => (string) $analysis['position_name'],
                'anjab_version'   => (int) $analysis['version'],
                'year'            => (int) $analysis['year'],
            ],
            'position'       => ['code' => (string) $analysis['position_code']],
            'analysis'       => [
                'year'         => (int) $analysis['year'],
                'job_summary'  => (string) ($analysis['job_summary'] ?? ''),
            ],
            'tasks'          => $tasks,
            'components'     => (array) $analysis['components'],
            'correlations'   => $correlations,
            'environments'   => (array) $analysis['environments'],
            'requirements'   => (array) $analysis['requirements'],
        ];
    }

    /** Bangun workbook Excel (.xlsx) dari sebuah paket. */
    public function buildWorkbook(array $pkg): Spreadsheet
    {
        $ss = new Spreadsheet();
        $ss->getProperties()->setCreator('Tata Kelola — Modul Anjab')
            ->setTitle('Paket Analisis Jabatan ' . (string) ($pkg['source']['position_code'] ?? ''));

        $headerFill = ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1D4ED8']];
        $headerFont = ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11];

        $styleHeader = static function (\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $ws, int $cols) use ($headerFill, $headerFont): void {
            for ($c = 1; $c <= $cols; $c++) {
                $coord = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c) . '1';
                $cell  = $ws->getCell($coord);
                $cell->getStyle()->getFill()->applyFromArray($headerFill);
                $cell->getStyle()->getFont()->applyFromArray($headerFont);
            }
            $last = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($cols);
            $ws->getStyle('A1:' . $last . '1')
                ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        };

        // --- Informasi ---
        $info = $ss->getSheet(0);
        $info->setTitle(self::SHEET_INFO);
        $src  = (array) ($pkg['source'] ?? []);
        $info->fromArray([
            ['Field', 'Nilai'],
            ['kode_posisi', (string) ($pkg['position']['code'] ?? '')],
            ['nama_jabatan', (string) ($src['position_name'] ?? '')],
            ['satker_asal', (string) ($src['institution'] ?? '') . ' / ' . (string) ($src['work_unit'] ?? '')],
            ['tahun', (int) ($pkg['analysis']['year'] ?? 0)],
            ['ikhtisar_jabatan', (string) ($pkg['analysis']['job_summary'] ?? '')],
        ], null, 'A1');
        $info->getColumnDimension('A')->setWidth(22);
        $info->getColumnDimension('B')->setWidth(90);
        $info->getCell('B6')->getStyle()->getAlignment()->setWrapText(true);
        $styleHeader($info, 2);

        // --- Tugas ---
        $tugas = $ss->createSheet();
        $tugas->setTitle(self::SHEET_TASKS);
        $tugas->fromArray([[
            'No', 'Tugas Utama (Ya/Tidak)', 'Uraian Tugas', 'Nama Hasil',
            'Satuan Hasil', 'Jumlah Hasil per Tahun', 'Waktu Penyelesaian (menit)',
        ]], null, 'A1');
        $r = 2;
        foreach ((array) ($pkg['tasks'] ?? []) as $t) {
            $tugas->fromArray([[
                $r - 1,
                ((int) ($t['is_main_task'] ?? 0)) === 1 ? 'Ya' : 'Tidak',
                (string) ($t['description'] ?? ''),
                (string) ($t['output_name'] ?? ''),
                (string) ($t['output_unit'] ?? ''),
                (float) ($t['annual_output_volume'] ?? 0),
                (float) ($t['completion_time_minutes'] ?? 0),
            ]], null, 'A' . $r);
            $r++;
        }
        foreach (['A' => 6, 'B' => 20, 'C' => 70, 'D' => 22, 'E' => 14, 'F' => 22, 'G' => 24] as $col => $w) {
            $tugas->getColumnDimension($col)->setWidth($w);
        }
        $tugas->getStyle('C2:C' . max(2, $r - 1))->getAlignment()->setWrapText(true);
        $styleHeader($tugas, 7);

        // --- Tahapan ---
        $tahapan = $ss->createSheet();
        $tahapan->setTitle(self::SHEET_STEPS);
        $tahapan->fromArray([['No Tugas', 'Urutan', 'Uraian Tahapan', 'Durasi (menit)']], null, 'A1');
        $r = 2;
        $no = 0;
        foreach ((array) ($pkg['tasks'] ?? []) as $t) {
            $no++;
            foreach ((array) ($t['steps'] ?? []) as $s) {
                $tahapan->fromArray([[
                    $no, (int) $s['sort_order'], (string) $s['description'], (float) $s['duration_minutes'],
                ]], null, 'A' . $r);
                $r++;
            }
        }
        foreach (['A' => 10, 'B' => 8, 'C' => 80, 'D' => 16] as $col => $w) {
            $tahapan->getColumnDimension($col)->setWidth($w);
        }
        $styleHeader($tahapan, 4);

        // --- Komponen ---
        $komponen = $ss->createSheet();
        $komponen->setTitle(self::SHEET_COMPONENT);
        $komponen->fromArray([['Tipe', 'Uraian', 'Tujuan / Keterangan']], null, 'A1');
        $r = 2;
        foreach (JobAnalysisService::COMPONENT_TYPES as $type => $label) {
            foreach ((array) ($pkg['components'][$type] ?? []) as $c) {
                $komponen->fromArray([[$label, (string) $c['description'], (string) ($c['purpose'] ?? '')]], null, 'A' . $r);
                $r++;
            }
        }
        foreach (['A' => 22, 'B' => 70, 'C' => 40] as $col => $w) {
            $komponen->getColumnDimension($col)->setWidth($w);
        }
        $styleHeader($komponen, 3);

        // --- Korelasi ---
        $korelasi = $ss->createSheet();
        $korelasi->setTitle(self::SHEET_CORREL);
        $korelasi->fromArray([['Kode Jabatan Terkait', 'Pihak Terkait', 'Hubungan / Keterangan']], null, 'A1');
        $r = 2;
        foreach ((array) ($pkg['correlations'] ?? []) as $c) {
            $korelasi->fromArray([[
                (string) ($c['related_position_code'] ?? ''),
                (string) ($c['related_party'] ?? ''),
                (string) ($c['regarding'] ?? ''),
            ]], null, 'A' . $r);
            $r++;
        }
        foreach (['A' => 24, 'B' => 30, 'C' => 70] as $col => $w) {
            $korelasi->getColumnDimension($col)->setWidth($w);
        }
        $styleHeader($korelasi, 3);

        // --- Lingkungan ---
        $lingkungan = $ss->createSheet();
        $lingkungan->setTitle(self::SHEET_ENVIRON);
        $lingkungan->fromArray([['Aspek', 'Kondisi']], null, 'A1');
        $r = 2;
        foreach ((array) ($pkg['environments'] ?? []) as $e) {
            $lingkungan->fromArray([[(string) $e['aspect'], (string) $e['condition']]], null, 'A' . $r);
            $r++;
        }
        foreach (['A' => 24, 'B' => 80] as $col => $w) {
            $lingkungan->getColumnDimension($col)->setWidth($w);
        }
        $styleHeader($lingkungan, 2);

        // --- Syarat ---
        $syarat = $ss->createSheet();
        $syarat->setTitle(self::SHEET_REQUIRE);
        $syarat->fromArray([['Kategori', 'Uraian']], null, 'A1');
        $r = 2;
        foreach (JobAnalysisService::REQUIREMENT_CATEGORIES as $cat => $label) {
            foreach ((array) ($pkg['requirements'][$cat] ?? []) as $q) {
                $syarat->fromArray([[$label, (string) $q['description']]], null, 'A' . $r);
                $r++;
            }
        }
        foreach (['A' => 34, 'B' => 90] as $col => $w) {
            $syarat->getColumnDimension($col)->setWidth($w);
        }
        $styleHeader($syarat, 2);

        // --- Petunjuk ---
        $petunjuk = $ss->createSheet();
        $petunjuk->setTitle(self::SHEET_GUIDE);
        $componentLabels = implode(', ', array_values(JobAnalysisService::COMPONENT_TYPES));
        $requireLabels   = implode(', ', array_values(JobAnalysisService::REQUIREMENT_CATEGORIES));
        $petunjuk->fromArray([[ 'Petunjuk Pengisian' ]], null, 'A1');
        $petunjuk->fromArray([[
            "File Excel ini adalah hasil ekspor paket Analisis Jabatan. Dapat diedit lalu diimpor kembali "
            . 'melalui menu Analisis Jabatan → Impor. Jabatan tujuan dicocokkan berdasarkan KODE POSISI '
            . '(sheet Informasi). Hasil impor selalu berstatus Draft untuk diperiksa sebelum diajukan.',
        ]], null, 'A2');
        $petunjuk->fromArray([['Nilai yang dikenal:']], null, 'A4');
        $petunjuk->fromArray([['- Sheet Tugas → Tugas Utama: Ya / Tidak']], null, 'A5');
        $petunjuk->fromArray([['- Sheet Komponen → Tipe: ' . $componentLabels]], null, 'A6');
        $petunjuk->fromArray([['- Sheet Syarat → Kategori: ' . $requireLabels]], null, 'A7');
        $petunjuk->fromArray([['- Sheet Korelasi → Kode Jabatan Terkait: kosongkan bila pihak eksternal (isi di Pihak Terkait)']], null, 'A8');
        $petunjuk->fromArray([['- Sheet Tahapan → No Tugas merujuk nomor urut pada sheet Tugas']], null, 'A9');
        $petunjuk->getColumnDimension('A')->setWidth(130);
        $petunjuk->getStyle('A2')->getAlignment()->setWrapText(true);
        $petunjuk->getRowDimension(2)->setRowHeight(60);
        $petunjuk->getStyle('A1')->getFont()->setBold(true)->setSize(13);

        foreach ($ss->getAllSheets() as $sheet) {
            $sheet->getStyle('A1:Z1')->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        }

        return $ss;
    }

    // ------------------------------------------------------------------
    // Impor
    // ------------------------------------------------------------------

    /**
     * Impor paket: buat draft anjab baru untuk jabatan dengan kode sesuai
     * paket. Seluruh isi disalin; status awal Draft.
     *
     * @param array<string,mixed> $pkg
     * @return array{ok:bool,message:string,id?:int,problems?:list<string>}
     */
    public function importPackage(array $pkg, ?int $actorId): array
    {
        if ((string) ($pkg['format'] ?? '') !== self::FORMAT) {
            return $this->fail('Format file tidak dikenali (bukan paket ' . self::FORMAT . ').');
        }
        $ver = (int) ($pkg['format_version'] ?? 0);
        if ($ver < 1 || $ver > self::FORMAT_VERSION) {
            return $this->fail('Versi format paket tidak didukung (' . $ver . '; maksimal ' . self::FORMAT_VERSION . ').');
        }

        $code = strtoupper(trim((string) ($pkg['position']['code'] ?? '')));
        if ($code === '') {
            return $this->fail('Kode posisi tidak ada di dalam paket.');
        }

        $position = $this->db->table('positions')
            ->where('UPPER(code)', $code)
            ->where('is_active', 1)
            ->orderBy('id', 'ASC')
            ->get()->getRowArray();
        if (! $position) {
            return $this->fail('Jabatan dengan kode "' . $code . '" tidak ditemukan / tidak aktif di satker ini. '
                . 'Lengkapi master jabatan terlebih dahulu sebelum mengimpor paket.');
        }

        // Pets: kode jabatan terkait korelasi → id lokal
        $idByCode = [];
        foreach ($this->db->table('positions')->select('id, code')->get()->getResultArray() as $p) {
            $idByCode[strtoupper((string) $p['code'])] = (int) $p['id'];
        }

        $service = new JobAnalysisService();
        $created = $service->createDraft((int) $position['id'], $actorId);
        if (! $created['ok']) {
            return $this->fail($created['message']);
        }
        $newId = (int) $created['id'];

        // Susun post sesuai format saveContent()
        $tasks = [];
        foreach ((array) ($pkg['tasks'] ?? []) as $t) {
            $steps = [];
            foreach ((array) ($t['steps'] ?? []) as $s) {
                $steps[] = [
                    'description'      => (string) $s['description'],
                    'duration_minutes' => $s['duration_minutes'] ?? 0,
                ];
            }
            $tasks[] = [
                'description'             => (string) $t['description'],
                'output_name'             => $t['output_name'] ?? null,
                'output_unit'             => $t['output_unit'] ?? null,
                'annual_output_volume'    => $t['annual_output_volume'] ?? 0,
                'completion_time_minutes' => $t['completion_time_minutes'] ?? 0,
                'is_main_task'            => ! empty($t['is_main_task']),
                'steps'                   => $steps,
            ];
        }

        $correlations = [];
        foreach ((array) ($pkg['correlations'] ?? []) as $c) {
            $relCode = strtoupper(trim((string) ($c['related_position_code'] ?? '')));
            $correlations[] = [
                'related_position_id' => $relCode !== '' ? ($idByCode[$relCode] ?? 0) : 0,
                'related_party'       => $c['related_party'] ?? null,
                'regarding'           => $c['regarding'] ?? null,
            ];
        }

        $post = [
            'year'         => (int) ($pkg['analysis']['year'] ?? (int) date('Y')),
            'job_summary'  => (string) ($pkg['analysis']['job_summary'] ?? ''),
            'tasks'        => $tasks,
            'components'   => (array) ($pkg['components'] ?? []),
            'correlations' => $correlations,
            'environments' => (array) ($pkg['environments'] ?? []),
            'requirements' => (array) ($pkg['requirements'] ?? []),
        ];

        $saved = $service->saveContent($newId, $post);
        if (! $saved['ok']) {
            // Rollback draft kosong agar tidak menggantung
            $service->delete($newId);

            return $this->fail('Gagal menyalin isi paket: ' . $saved['message']);
        }

        $this->db->table('status_histories')->insert([
            'entity_type' => 'job_analysis',
            'entity_id'   => $newId,
            'old_status'  => null,
            'new_status'  => 'draft',
            'changed_by'  => $actorId,
            'notes'       => 'Diimpor dari paket transfer'
                . (isset($pkg['source']['institution']) ? ' (sumber: ' . $pkg['source']['institution'] . ')' : '')
                . '. Posisi dicocokkan via kode ' . $code . '.',
            'created_at'  => date('Y-m-d H:i:s'),
        ]);

        return [
            'ok'      => true,
            'message' => 'Paket berhasil diimpor sebagai Draft anjab "' . (string) $position['name']
                . '" versi ' . $this->currentVersion($newId) . '. Periksa isian lalu ajukan untuk diverifikasi.',
            'id'      => $newId,
        ];
    }

    /**
     * Parse workbook Excel menjadi paket.
     *
     * @return array{pkg?:array<string,mixed>,problems:list<string>}
     */
    public function parseWorkbook(string $path): array
    {
        $problems = [];
        $fatal    = [];

        try {
            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(true);
            $ss = $reader->load($path);
        } catch (Throwable $e) {
            return ['problems' => ['File Excel tidak dapat dibaca: ' . $e->getMessage()]];
        }

        $sheetNames = array_map(
            static fn (string $n): string => mb_strtolower($n),
            $ss->getSheetNames()
        );
        $find = static function (string $name) use ($ss, $sheetNames) {
            $idx = array_search(mb_strtolower($name), $sheetNames, true);

            return $idx === false ? null : $ss->getSheet($idx);
        };

        // --- Informasi: kode posisi, tahun, ikhtisar ---
        $infoSheet = $find(self::SHEET_INFO);
        $code      = '';
        $year      = (int) date('Y');
        $summary   = '';
        if ($infoSheet) {
            foreach ($infoSheet->toArray(null, true, true, false) as $row) {
                $field = mb_strtolower(trim((string) ($row[0] ?? '')));
                $value = trim((string) ($row[1] ?? ''));
                match ($field) {
                    'kode_posisi', 'kode posisi' => $code = strtoupper($value),
                    'tahun'                      => $year = (int) $value,
                    'ikhtisar_jabatan', 'ikhtisar jabatan' => $summary = $value,
                    default                      => null,
                };
            }
        } else {
            $problems[] = $fatal[] = 'Sheet "Informasi" tidak ditemukan.';
        }
        if ($code === '') {
            $problems[] = $fatal[] = 'Sheet "Informasi": kode_posisi kosong — jabatan tujuan tidak dapat dicocokkan.';
        }
        if ($year < 2000 || $year > 2100) {
            $year = (int) date('Y');
        }

        // --- Tugas ---
        $tasks = [];
        $taskSheet = $find(self::SHEET_TASKS);
        if ($taskSheet) {
            $rows = $taskSheet->toArray(null, true, true, false);
            array_shift($rows); // header
            foreach ($rows as $i => $row) {
                $desc = trim((string) ($row[2] ?? ''));
                if ($desc === '' && trim((string) ($row[0] ?? '')) === '') {
                    continue; // baris kosong
                }
                if ($desc === '') {
                    $problems[] = 'Sheet "Tugas" baris ' . ($i + 2) . ': Uraian Tugas kosong — baris dilewati.';
                    continue;
                }
                $main = mb_strtolower(trim((string) ($row[1] ?? '')));
                $tasks[] = [
                    'sort_order'              => count($tasks) + 1,
                    'description'             => $desc,
                    'output_name'             => trim((string) ($row[3] ?? '')) ?: null,
                    'output_unit'             => trim((string) ($row[4] ?? '')) ?: null,
                    'annual_output_volume'    => $this->num($row[5] ?? 0),
                    'completion_time_minutes' => $this->num($row[6] ?? 0),
                    'is_main_task'            => in_array($main, ['ya', 'y', '1', 'yes', 'true'], true) ? 1 : 0,
                    'steps'                   => [],
                ];
            }
        } else {
            $problems[] = $fatal[] = 'Sheet "Tugas" tidak ditemukan.';
        }
        if ($tasks === []) {
            $problems[] = $fatal[] = 'Tidak ada uraian tugas yang bisa dibaca (sheet "Tugas" kosong).';
        }

        // --- Tahapan (No Tugas merujuk nomor urut tugas) ---
        $stepSheet = $find(self::SHEET_STEPS);
        if ($stepSheet) {
            $rows = $stepSheet->toArray(null, true, true, false);
            array_shift($rows);
            foreach ($rows as $i => $row) {
                $taskNo = (int) ($row[0] ?? 0);
                $desc   = trim((string) ($row[2] ?? ''));
                if ($desc === '' && $taskNo === 0) {
                    continue;
                }
                if ($taskNo < 1 || $taskNo > count($tasks)) {
                    $problems[] = 'Sheet "Tahapan" baris ' . ($i + 2) . ': No Tugas tidak valid — baris dilewati.';
                    continue;
                }
                if ($desc === '') {
                    continue;
                }
                $idx           = $taskNo - 1;
                $tasks[$idx]['steps'][] = [
                    'sort_order'       => count($tasks[$idx]['steps']) + 1,
                    'description'      => $desc,
                    'duration_minutes' => $this->num($row[3] ?? 0),
                ];
            }
        }

        // --- Komponen (label → tipe; kunci mentah juga diterima) ---
        $components = [];
        $typeMap = $this->labelKeyMap(JobAnalysisService::COMPONENT_TYPES);
        $compSheet = $find(self::SHEET_COMPONENT);
        if ($compSheet) {
            $rows = $compSheet->toArray(null, true, true, false);
            array_shift($rows);
            foreach ($rows as $i => $row) {
                $typeRaw = mb_strtolower(trim((string) ($row[0] ?? '')));
                $desc    = trim((string) ($row[1] ?? ''));
                if ($desc === '' && $typeRaw === '') {
                    continue;
                }
                $type = $typeMap[$typeRaw] ?? null;
                if ($type === null) {
                    $problems[] = 'Sheet "Komponen" baris ' . ($i + 2) . ': tipe "' . $typeRaw . '" tidak dikenal — baris dilewati.';
                    continue;
                }
                if ($desc === '') {
                    continue;
                }
                $components[$type][] = [
                    'description' => $desc,
                    'purpose'     => trim((string) ($row[2] ?? '')) ?: null,
                ];
            }
        }

        // --- Korelasi ---
        $correlations = [];
        $corrSheet = $find(self::SHEET_CORREL);
        if ($corrSheet) {
            $rows = $corrSheet->toArray(null, true, true, false);
            array_shift($rows);
            foreach ($rows as $row) {
                $relCode = strtoupper(trim((string) ($row[0] ?? '')));
                $party   = trim((string) ($row[1] ?? ''));
                $regard  = trim((string) ($row[2] ?? ''));
                if ($relCode === '' && $party === '' && $regard === '') {
                    continue;
                }
                $correlations[] = [
                    'related_position_code' => $relCode !== '' ? $relCode : null,
                    'related_party'         => $party !== '' ? $party : null,
                    'regarding'             => $regard !== '' ? $regard : null,
                ];
            }
        }

        // --- Lingkungan ---
        $environments = [];
        $envSheet = $find(self::SHEET_ENVIRON);
        if ($envSheet) {
            $rows = $envSheet->toArray(null, true, true, false);
            array_shift($rows);
            foreach ($rows as $row) {
                $aspect    = trim((string) ($row[0] ?? ''));
                $condition = trim((string) ($row[1] ?? ''));
                if ($aspect === '' || $condition === '') {
                    continue;
                }
                $environments[] = ['aspect' => $aspect, 'condition' => $condition];
            }
        }

        // --- Syarat (label → kategori; kunci mentah juga diterima) ---
        $requirements = [];
        $catMap = $this->labelKeyMap(JobAnalysisService::REQUIREMENT_CATEGORIES);
        $reqSheet = $find(self::SHEET_REQUIRE);
        if ($reqSheet) {
            $rows = $reqSheet->toArray(null, true, true, false);
            array_shift($rows);
            foreach ($rows as $i => $row) {
                $catRaw = mb_strtolower(trim((string) ($row[0] ?? '')));
                $desc   = trim((string) ($row[1] ?? ''));
                if ($desc === '' && $catRaw === '') {
                    continue;
                }
                $cat = $catMap[$catRaw] ?? null;
                if ($cat === null) {
                    $problems[] = 'Sheet "Syarat" baris ' . ($i + 2) . ': kategori "' . $catRaw . '" tidak dikenal — baris dilewati.';
                    continue;
                }
                if ($desc === '') {
                    continue;
                }
                $requirements[$cat][] = ['description' => $desc];
            }
        }

        // $fatal = sheet wajib hilang / data pokok tidak ada → impor dibatalkan.
        // Sisa $problems = peringatan per baris (baris tsb. dilewati), impor tetap jalan.
        if ($fatal !== []) {
            return ['problems' => $problems];
        }

        return [
            'pkg' => [
                'format'         => self::FORMAT,
                'format_version' => self::FORMAT_VERSION,
                'exported_at'    => date('c'),
                'source'         => ['institution' => '(impor Excel)'],
                'position'       => ['code' => $code],
                'analysis'       => ['year' => $year, 'job_summary' => $summary],
                'tasks'          => $tasks,
                'components'     => $components,
                'correlations'   => $correlations,
                'environments'   => $environments,
                'requirements'   => $requirements,
            ],
            'problems' => $problems,
        ];
    }

    // ------------------------------------------------------------------
    // Internal
    // ------------------------------------------------------------------

    private function currentVersion(int $anjabId): int
    {
        $row = $this->db->table('job_analyses')->select('version')->where('id', $anjabId)->get()->getRowArray();

        return (int) ($row['version'] ?? 0);
    }

    /**
     * Peta label→kunci dan kunci→kunci, pencocokan case-insensitive.
     *
     * @param array<string,string> $labels
     * @return array<string,string>
     */
    private function labelKeyMap(array $labels): array
    {
        $map = [];
        foreach ($labels as $key => $label) {
            $map[mb_strtolower((string) $label)] = (string) $key;
            $map[mb_strtolower((string) $key)]   = (string) $key;
        }

        return $map;
    }

    private function num(mixed $value): float
    {
        if (is_numeric($value)) {
            return max(0.0, round((float) $value, 2));
        }
        $s = str_replace(['.', ' '], ['', ''], str_replace(',', '.', trim((string) $value)));

        return max(0.0, round((float) $s, 2));
    }

    /** @return array{ok:false,message:string} */
    private function fail(string $message, array $extra = []): array
    {
        return ['ok' => false, 'message' => $message] + $extra;
    }
}
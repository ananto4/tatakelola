<?php

namespace App\Controllers;

use App\Libraries\AuditLog;
use App\Libraries\TanggalMerahClient;
use App\Models\HolidayModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;
use Throwable;

class HolidayController extends Controller
{
    /** Nama hari (ISO-1..7) dalam Bahasa Indonesia. */
    private const DAY_NAMES = [
        1 => 'Senin',
        2 => 'Selasa',
        3 => 'Rabu',
        4 => 'Kamis',
        5 => 'Jumat',
        6 => 'Sabtu',
        7 => 'Minggu',
    ];

    private const MONTH_NAMES = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    public function index()
    {
        helper(['url', 'form']);

        $model    = new HolidayModel();
        $keyword  = trim((string) ($this->request->getGet('q') ?? ''));
        $year     = trim((string) ($this->request->getGet('tahun') ?? ''));
        if ($year === '' || ! ctype_digit($year)) {
            $year = (string) active_year();
        }
        $jenis    = trim((string) ($this->request->getGet('jenis') ?? ''));

        $builder = $model->orderBy('holiday_date', 'ASC');

        if ($keyword !== '') {
            $builder->like('description', $keyword);
        }

        if ($year !== '' && ctype_digit($year)) {
            $builder->where('holiday_date >=', $year . '-01-01')
                ->where('holiday_date <=', $year . '-12-31');
        }

        if ($jenis === 'joint') {
            $builder->where('is_joint_leave', 1);
        } elseif ($jenis === 'regular') {
            $builder->where('is_joint_leave', 0);
        }

        $holidays = $builder->findAll();

        foreach ($holidays as &$holiday) {
            $holiday['day_name']     = $this->dayName((string) $holiday['holiday_date']);
            $holiday['date_display'] = $this->displayDate((string) $holiday['holiday_date']);
        }
        unset($holiday);

        return view('panel/holidays/index', [
            'title'       => 'Hari Libur — Tata Kelola',
            'pageHeading' => 'Hari Libur',
            'activeMenu'  => 'holidays',
            'holidays'    => $holidays,
            'years'       => $this->availableYears(),
            'filters'     => [
                'q'     => $keyword,
                'tahun' => $year,
                'jenis' => $jenis,
            ],
        ]);
    }

    public function create()
    {
        helper(['url', 'form']);

        return view('panel/holidays/form', [
            'title'       => 'Tambah Hari Libur — Tata Kelola',
            'pageHeading' => 'Tambah Hari Libur',
            'activeMenu'  => 'holidays',
            'mode'        => 'create',
            'holiday'     => null,
        ]);
    }

    public function store()
    {
        helper(['url', 'form']);

        if (! $this->validate($this->rules(), $this->messages())) {
            return redirect()->back()->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $data = $this->payload();
        if ($data instanceof \CodeIgniter\HTTP\RedirectResponse) {
            return $data;
        }

        $model = new HolidayModel();

        try {
            $model->insert($data);
            $id = (int) $model->getInsertID();
        } catch (Throwable $e) {
            log_message('error', 'Holiday store error: ' . $e->getMessage());

            return redirect()->back()->withInput()
                ->with('error', 'Gagal menyimpan hari libur. Tanggal mungkin sudah terdaftar.');
        }

        AuditLog::record('holiday.create', 'holiday', $id, [
            'holiday_date'         => $data['holiday_date'],
            'description'          => $data['description'],
            'is_joint_leave'       => (bool) $data['is_joint_leave'],
            'deducts_annual_leave' => (bool) $data['deducts_annual_leave'],
        ]);

        return redirect()->to(site_url('panel/hari-libur'))
            ->with('success', 'Hari libur berhasil ditambahkan.');
    }

    public function edit(int $id)
    {
        helper(['url', 'form']);

        $holiday = (new HolidayModel())->find($id);

        if (! $holiday) {
            throw PageNotFoundException::forPageNotFound('Hari libur tidak ditemukan.');
        }

        return view('panel/holidays/form', [
            'title'       => 'Edit Hari Libur — Tata Kelola',
            'pageHeading' => 'Edit Hari Libur',
            'activeMenu'  => 'holidays',
            'mode'        => 'edit',
            'holiday'     => $holiday,
        ]);
    }

    public function update(int $id)
    {
        helper(['url', 'form']);

        $model    = new HolidayModel();
        $existing = $model->find($id);

        if (! $existing) {
            throw PageNotFoundException::forPageNotFound('Hari libur tidak ditemukan.');
        }

        if (! $this->validate($this->rules($id), $this->messages())) {
            return redirect()->back()->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $data = $this->payload();
        if ($data instanceof \CodeIgniter\HTTP\RedirectResponse) {
            return $data;
        }

        try {
            $model->update($id, $data);
        } catch (Throwable $e) {
            log_message('error', 'Holiday update error: ' . $e->getMessage());

            return redirect()->back()->withInput()
                ->with('error', 'Gagal memperbarui hari libur. Tanggal mungkin sudah digunakan hari libur lain.');
        }

        AuditLog::record('holiday.update', 'holiday', $id, [
            'holiday_date'         => $data['holiday_date'],
            'description'          => $data['description'],
            'is_joint_leave'       => (bool) $data['is_joint_leave'],
            'deducts_annual_leave' => (bool) $data['deducts_annual_leave'],
        ]);

        return redirect()->to(site_url('panel/hari-libur'))
            ->with('success', 'Hari libur berhasil diperbarui.');
    }

    public function delete(int $id)
    {
        $model    = new HolidayModel();
        $existing = $model->find($id);

        if (! $existing) {
            return redirect()->to(site_url('panel/hari-libur'))
                ->with('error', 'Hari libur tidak ditemukan.');
        }

        try {
            $model->delete($id);
        } catch (Throwable $e) {
            log_message('error', 'Holiday delete error: ' . $e->getMessage());

            return redirect()->to(site_url('panel/hari-libur'))
                ->with('error', 'Gagal menghapus hari libur.');
        }

        AuditLog::record('holiday.delete', 'holiday', $id, [
            'holiday_date' => (string) ($existing['holiday_date'] ?? ''),
            'description'  => (string) ($existing['description'] ?? ''),
        ]);

        return redirect()->to(site_url('panel/hari-libur'))
            ->with('success', 'Hari libur berhasil dihapus.');
    }

    public function importForm()
    {
        helper(['url', 'form']);

        $client      = new TanggalMerahClient();
        $sourceYears = [];
        $yearsResult = $client->years();
        if ($yearsResult['ok']) {
            $sourceYears = $yearsResult['years'] ?? [];
        } else {
            log_message('error', 'Impor hari libur: daftar tahun gagal dimuat: ' . ($yearsResult['message'] ?? ''));
        }

        $yearRaw = trim((string) ($this->request->getGet('tahun') ?? ''));
        $year    = ($yearRaw !== '' && ctype_digit($yearRaw)) ? (int) $yearRaw : null;

        $preview = null;
        if ($year !== null) {
            $result = $client->holidays($year);

            if (! $result['ok']) {
                return redirect()->back()
                    ->with('error', $result['message'] ?? 'Gagal memuat pratinjau hari libur.');
            }

            $items = $result['items'] ?? [];
            $existing = $this->existingHolidayDates(array_column($items, 'holiday_date'));

            foreach ($items as &$item) {
                $item['exists']       = isset($existing[$item['holiday_date']]);
                $item['day_name']     = $this->dayName($item['holiday_date']);
                $item['date_display'] = $this->displayDate($item['holiday_date']);
            }
            unset($item);

            $preview = ['year' => $year, 'items' => $items];
        }

        return view('panel/holidays/import', [
            'title'        => 'Impor Hari Libur — Tata Kelola',
            'pageHeading'  => 'Impor Hari Libur',
            'activeMenu'   => 'holidays',
            'sourceYears'  => $sourceYears,
            'selectedYear' => $year ?? active_year(),
            'preview'      => $preview,
        ]);
    }

    public function importStore()
    {
        helper(['url', 'form']);

        $yearRaw = trim((string) ($this->request->getPost('tahun') ?? ''));
        $year    = ($yearRaw !== '' && ctype_digit($yearRaw)) ? (int) $yearRaw : null;

        if ($year === null) {
            return redirect()->to(site_url('panel/hari-libur/impor'))
                ->with('error', 'Tahun impor tidak valid.');
        }

        $picked = $this->request->getPost('pilih');
        if (! is_array($picked) || $picked === []) {
            return redirect()->to(site_url('panel/hari-libur/impor?tahun=' . $year))
                ->with('error', 'Tidak ada hari libur yang dipilih untuk disimpan.');
        }

        // Ambil ULANG dari sumber (jangan percaya data dari form).
        $client = new TanggalMerahClient();
        $result = $client->holidays($year);

        if (! $result['ok']) {
            return redirect()->to(site_url('panel/hari-libur/impor?tahun=' . $year))
                ->with('error', $result['message'] ?? 'Gagal memuat data sumber untuk disimpan.');
        }

        $items = $result['items'] ?? [];
        $model = new HolidayModel();
        $db    = Database::connect();

        $inserted = 0;
        $skipped  = 0;
        $failed   = 0;

        $db->transStart();
        try {
            $existing = $this->existingHolidayDates(array_column($items, 'holiday_date'));

            foreach ($picked as $pickedIndex) {
                if (! is_numeric($pickedIndex)) {
                    $failed++;
                    continue;
                }

                $index = (int) $pickedIndex;
                if (! isset($items[$index])) {
                    $failed++;
                    continue;
                }

                $item = $items[$index];
                $date = $item['holiday_date'];

                if (isset($existing[$date])) {
                    $skipped++;
                    continue;
                }

                $model->insert([
                    'holiday_date'         => $date,
                    'description'          => $item['description'],
                    'is_joint_leave'       => $item['type'] === 'leave' ? 1 : 0,
                    // Potong saldo tidak ditebak dari API; petugas menentukannya manual bila perlu.
                    'deducts_annual_leave' => 0,
                ]);

                $existing[$date] = true;
                $inserted++;
            }

            if ($db->transStatus() === false) {
                throw new \RuntimeException('Transaksi impor hari libur gagal.');
            }

            $db->transComplete();
        } catch (Throwable $e) {
            if ($db->transStatus() !== false) {
                $db->transRollback();
            }
            log_message('error', 'Holiday import error: ' . $e->getMessage());

            return redirect()->to(site_url('panel/hari-libur/impor?tahun=' . $year))
                ->with('error', 'Gagal menyimpan hari libur dari sumber. Tidak ada data yang berubah. Silakan coba lagi.');
        }

        AuditLog::record('holiday.import', 'holiday', $year, [
            'year'     => $year,
            'inserted' => $inserted,
            'skipped'  => $skipped,
            'failed'   => $failed,
            'source'   => 'tanggalmerah.upset.dev',
        ]);

        return redirect()->to(site_url('panel/hari-libur?tahun=' . $year))
            ->with('success', "Impor selesai: {$inserted} hari libur baru disimpan, {$skipped} dilewati karena sudah ada" . ($failed > 0 ? ", {$failed} gagal dipilih." : '.'));
    }

    /**
     * @param list<string> $dates
     * @return array<string,bool>
     */
    private function existingHolidayDates(array $dates): array
    {
        $dates = array_values(array_filter(array_unique($dates), static fn ($d): bool => is_string($d) && $d !== ''));
        if ($dates === []) {
            return [];
        }

        $rows = (new HolidayModel())->whereIn('holiday_date', $dates)->findAll();

        $map = [];
        foreach ($rows as $row) {
            $date = (string) ($row['holiday_date'] ?? '');
            if ($date !== '') {
                $map[$date] = true;
            }
        }

        return $map;
    }

    /**
     * @return array<string,string>
     */
    private function rules(?int $excludeId = null): array
    {
        $unique = $excludeId !== null
            ? 'is_unique[holidays.holiday_date,id,' . $excludeId . ']'
            : 'is_unique[holidays.holiday_date]';

        return [
            'holiday_date' => 'required|valid_date[Y-m-d]|' . $unique,
            'description'  => 'required|min_length[3]|max_length[255]',
        ];
    }

    /**
     * @return array<string,array<string,string>>
     */
    private function messages(): array
    {
        return [
            'holiday_date' => [
                'required'   => 'Tanggal libur wajib diisi.',
                'valid_date' => 'Format tanggal tidak valid.',
                'is_unique'  => 'Tanggal ini sudah terdaftar sebagai hari libur.',
            ],
            'description' => [
                'required'   => 'Keterangan wajib diisi.',
                'min_length' => 'Keterangan minimal 3 karakter.',
                'max_length' => 'Keterangan maksimal 255 karakter.',
            ],
        ];
    }

    /**
     * @return array{holiday_date:string,description:string,is_joint_leave:int,deducts_annual_leave:int}|\CodeIgniter\HTTP\RedirectResponse
     */
    private function payload(): array|\CodeIgniter\HTTP\RedirectResponse
    {
        $isJointLeave       = $this->request->getPost('is_joint_leave') ? 1 : 0;
        $deductsAnnualLeave = $this->request->getPost('deducts_annual_leave') ? 1 : 0;

        if ($deductsAnnualLeave === 1 && $isJointLeave === 0) {
            return redirect()->back()->withInput()
                ->with('errors', [
                    'deducts_annual_leave' => 'Opsi "Potong Saldo Cuti Tahunan" hanya berlaku untuk Cuti Bersama. Centang "Cuti Bersama" terlebih dahulu.',
                ]);
        }

        return [
            'holiday_date'         => trim((string) $this->request->getPost('holiday_date')),
            'description'          => trim((string) $this->request->getPost('description')),
            'is_joint_leave'       => $isJointLeave,
            'deducts_annual_leave' => $deductsAnnualLeave,
        ];
    }

    private function dayName(string $date): string
    {
        $time = strtotime($date);
        if ($time === false) {
            return '-';
        }

        return self::DAY_NAMES[(int) date('N', $time)] ?? '-';
    }

    private function displayDate(string $date): string
    {
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)) {
            return $date;
        }

        $month = self::MONTH_NAMES[(int) $m[2]] ?? $m[2];

        return sprintf('%d %s %d', (int) $m[3], $month, (int) $m[1]);
    }

    /**
     * @return list<int>
     */
    private function availableYears(): array
    {
        try {
            $rows = Database::connect()->query(
                'SELECT DISTINCT YEAR(holiday_date) AS y FROM holidays ORDER BY y DESC'
            )->getResultArray();

            $years = array_map('intval', array_column($rows, 'y'));

            // Tahun aktif selalu hadir di dropdown walau belum ada libur
            // padanya, agar bawaan filter (active_year) benar-benar terpilih.
            $active = active_year();
            if (! in_array($active, $years, true)) {
                $years[] = $active;
                rsort($years, SORT_NUMERIC);
            }

            return $years;
        } catch (Throwable $e) {
            log_message('error', 'Holiday years error: ' . $e->getMessage());

            return [];
        }
    }
}

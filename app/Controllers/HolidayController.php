<?php

namespace App\Controllers;

use App\Libraries\AuditLog;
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

            return array_map('intval', array_column($rows, 'y'));
        } catch (Throwable $e) {
            log_message('error', 'Holiday years error: ' . $e->getMessage());

            return [];
        }
    }
}

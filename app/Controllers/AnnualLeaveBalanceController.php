<?php

namespace App\Controllers;

use App\Models\AnnualLeaveBalanceModel;
use App\Models\EmployeeModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;
use Throwable;

class AnnualLeaveBalanceController extends Controller
{
    public function index()
    {
        helper(['url', 'form']);

        $db      = Database::connect();
        $year    = (int) ($this->request->getGet('year') ?: active_year());
        $keyword = trim((string) ($this->request->getGet('q') ?? ''));

        $builder = $db->table('annual_leave_balances alb')
            ->select('alb.*, e.nip, e.full_name, e.front_title, e.back_title, e.employment_type, e.is_active AS emp_active, p.name AS position_name')
            ->join('employees e', 'e.id = alb.employee_id', 'inner')
            ->join('positions p', 'p.id = e.position_id', 'left')
            ->where('alb.leave_year', $year)
            ->orderBy('e.full_name', 'ASC');

        if ($keyword !== '') {
            $builder->groupStart()
                ->like('e.nip', $keyword)
                ->orLike('e.full_name', $keyword)
                ->orLike('p.name', $keyword)
            ->groupEnd();
        }

        $rows     = $builder->get()->getResultArray();
        $empModel = new EmployeeModel();

        foreach ($rows as &$r) {
            $r['display_name'] = $empModel->formatDisplayName($r);

            $remN2 = max(0, (int) ($r['two_years_ago_remaining'] ?? 0) - (int) ($r['used_two_years_ago'] ?? 0));
            $remN1 = max(0, (int) ($r['previous_year_remaining'] ?? 0) - (int) ($r['used_previous_year'] ?? 0));
            $remN  = max(0, (int) ($r['current_year_quota'] ?? 0) - (int) ($r['used_current_year'] ?? 0));

            $r['rem_n2']    = $remN2;
            $r['rem_n1']    = $remN1;
            $r['rem_n']     = $remN;
            $r['total_rem'] = $remN2 + $remN1 + $remN;
        }
        unset($r);

        return view('panel/leave_balances/index', [
            'title'       => "Saldo Cuti Tahunan {$year} — Tata Kelola",
            'pageHeading' => 'Saldo Cuti Tahunan (FIFO N-2, N-1, N)',
            'activeMenu'  => 'leave_balances',
            'balances'    => $rows,
            'year'        => $year,
            'keyword'     => $keyword,
        ]);
    }

    public function create()
    {
        helper(['url', 'form']);

        $year = (int) ($this->request->getGet('year') ?: active_year());

        return view('panel/leave_balances/form', [
            'title'       => 'Tambah Saldo Cuti — Tata Kelola',
            'pageHeading' => 'Tambah Saldo Cuti Pegawai',
            'activeMenu'  => 'leave_balances',
            'mode'        => 'create',
            'balance'     => null,
            'year'        => $year,
            'employees'   => $this->getActiveEmployees(),
        ]);
    }

    public function store()
    {
        helper(['url', 'form']);

        $rules = [
            'employee_id'             => 'required|is_natural_no_zero',
            'leave_year'              => 'required|integer|greater_than_equal_to[2020]|less_than_equal_to[2099]',
            'two_years_ago_remaining' => 'required|integer|greater_than_equal_to[0]|less_than_equal_to[60]',
            'used_two_years_ago'      => 'required|integer|greater_than_equal_to[0]|less_than_equal_to[60]',
            'previous_year_remaining' => 'required|integer|greater_than_equal_to[0]|less_than_equal_to[60]',
            'used_previous_year'      => 'required|integer|greater_than_equal_to[0]|less_than_equal_to[60]',
            'current_year_quota'      => 'required|integer|greater_than_equal_to[0]|less_than_equal_to[60]',
            'used_current_year'       => 'required|integer|greater_than_equal_to[0]|less_than_equal_to[60]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $employeeId = (int) $this->request->getPost('employee_id');
        $year       = (int) $this->request->getPost('leave_year');
        $model      = new AnnualLeaveBalanceModel();

        $duplicate = $model->where('employee_id', $employeeId)
            ->where('leave_year', $year)
            ->first();

        if ($duplicate) {
            return redirect()->back()->withInput()
                ->with('error', "Saldo cuti tahun {$year} untuk pegawai tersebut sudah ada. Silakan edit data yang tersedia.");
        }

        try {
            $model->insert([
                'employee_id'             => $employeeId,
                'leave_year'              => $year,
                'two_years_ago_remaining' => (int) $this->request->getPost('two_years_ago_remaining'),
                'used_two_years_ago'      => (int) $this->request->getPost('used_two_years_ago'),
                'previous_year_remaining' => (int) $this->request->getPost('previous_year_remaining'),
                'used_previous_year'      => (int) $this->request->getPost('used_previous_year'),
                'current_year_quota'      => (int) $this->request->getPost('current_year_quota'),
                'used_current_year'       => (int) $this->request->getPost('used_current_year'),
            ]);
        } catch (Throwable $e) {
            log_message('error', 'AnnualLeaveBalance store error: ' . $e->getMessage());

            return redirect()->back()->withInput()
                ->with('error', 'Gagal menyimpan saldo cuti tahunan.');
        }

        return redirect()->to(site_url('panel/saldo-cuti?year=' . $year))
            ->with('success', "Saldo cuti tahun {$year} berhasil ditambahkan.");
    }

    public function edit(int $id)
    {
        helper(['url', 'form']);

        $model   = new AnnualLeaveBalanceModel();
        $balance = $model->find($id);

        if (! $balance) {
            throw PageNotFoundException::forPageNotFound('Data saldo cuti tidak ditemukan.');
        }

        return view('panel/leave_balances/form', [
            'title'       => 'Edit Saldo Cuti — Tata Kelola',
            'pageHeading' => 'Edit Saldo Cuti Pegawai',
            'activeMenu'  => 'leave_balances',
            'mode'        => 'edit',
            'balance'     => $balance,
            'year'        => (int) $balance['leave_year'],
            'employees'   => $this->getActiveEmployees(),
        ]);
    }

    public function update(int $id)
    {
        helper(['url', 'form']);

        $model    = new AnnualLeaveBalanceModel();
        $existing = $model->find($id);

        if (! $existing) {
            throw PageNotFoundException::forPageNotFound('Data saldo cuti tidak ditemukan.');
        }

        $rules = [
            'leave_year'              => 'required|integer|greater_than_equal_to[2020]|less_than_equal_to[2099]',
            'two_years_ago_remaining' => 'required|integer|greater_than_equal_to[0]|less_than_equal_to[60]',
            'used_two_years_ago'      => 'required|integer|greater_than_equal_to[0]|less_than_equal_to[60]',
            'previous_year_remaining' => 'required|integer|greater_than_equal_to[0]|less_than_equal_to[60]',
            'used_previous_year'      => 'required|integer|greater_than_equal_to[0]|less_than_equal_to[60]',
            'current_year_quota'      => 'required|integer|greater_than_equal_to[0]|less_than_equal_to[60]',
            'used_current_year'       => 'required|integer|greater_than_equal_to[0]|less_than_equal_to[60]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $year = (int) $this->request->getPost('leave_year');

        try {
            $model->update($id, [
                'leave_year'              => $year,
                'two_years_ago_remaining' => (int) $this->request->getPost('two_years_ago_remaining'),
                'used_two_years_ago'      => (int) $this->request->getPost('used_two_years_ago'),
                'previous_year_remaining' => (int) $this->request->getPost('previous_year_remaining'),
                'used_previous_year'      => (int) $this->request->getPost('used_previous_year'),
                'current_year_quota'      => (int) $this->request->getPost('current_year_quota'),
                'used_current_year'       => (int) $this->request->getPost('used_current_year'),
            ]);
        } catch (Throwable $e) {
            log_message('error', 'AnnualLeaveBalance update error: ' . $e->getMessage());

            return redirect()->back()->withInput()
                ->with('error', 'Gagal memperbarui saldo cuti tahunan.');
        }

        return redirect()->to(site_url('panel/saldo-cuti?year=' . $year))
            ->with('success', 'Saldo cuti tahunan berhasil diperbarui.');
    }

    public function delete(int $id)
    {
        $model    = new AnnualLeaveBalanceModel();
        $existing = $model->find($id);

        if (! $existing) {
            return redirect()->to(site_url('panel/saldo-cuti'))
                ->with('error', 'Data saldo cuti tidak ditemukan.');
        }

        $year = (int) $existing['leave_year'];

        try {
            $model->delete($id);
        } catch (Throwable $e) {
            log_message('error', 'AnnualLeaveBalance delete error: ' . $e->getMessage());

            return redirect()->to(site_url('panel/saldo-cuti?year=' . $year))
                ->with('error', 'Gagal menghapus data saldo cuti.');
        }

        return redirect()->to(site_url('panel/saldo-cuti?year=' . $year))
            ->with('success', 'Data saldo cuti berhasil dihapus.');
    }

    /**
     * Inisialisasi saldo cuti tahunan secara massal untuk seluruh pegawai aktif
     * yang belum memiliki saldo pada tahun yang dipilih.
     */
    public function initializeYear()
    {
        helper(['url']);

        $year         = (int) ($this->request->getPost('year') ?: active_year());
        $defaultQuota = (int) ($this->request->getPost('current_year_quota') ?: 12);
        $defaultN1    = (int) ($this->request->getPost('previous_year_remaining') ?: 0);
        $defaultN2    = (int) ($this->request->getPost('two_years_ago_remaining') ?: 0);

        if ($year < 2020 || $year > 2099 || $defaultQuota < 0 || $defaultQuota > 60) {
            return redirect()->to(site_url('panel/saldo-cuti?year=' . $year))
                ->with('error', 'Parameter tahun atau kuota bawaan tidak valid.');
        }

        $db         = Database::connect();
        $employees  = $db->table('employees')->select('id')->where('is_active', 1)->get()->getResultArray();
        $existing   = $db->table('annual_leave_balances')->select('employee_id')->where('leave_year', $year)->get()->getResultArray();
        $existingId = array_flip(array_map(static fn ($r) => (int) $r['employee_id'], $existing));

        $now       = date('Y-m-d H:i:s');
        $inserted  = 0;
        $batchData = [];

        foreach ($employees as $emp) {
            $empId = (int) $emp['id'];
            if (isset($existingId[$empId])) {
                continue;
            }

            $batchData[] = [
                'employee_id'             => $empId,
                'leave_year'              => $year,
                'two_years_ago_remaining' => max(0, $defaultN2),
                'used_two_years_ago'      => 0,
                'previous_year_remaining' => max(0, $defaultN1),
                'used_previous_year'      => 0,
                'current_year_quota'      => $defaultQuota,
                'used_current_year'       => 0,
                'created_at'              => $now,
                'updated_at'              => $now,
            ];
            $inserted++;
        }

        if ($batchData !== []) {
            $db->table('annual_leave_balances')->insertBatch($batchData);
        }

        return redirect()->to(site_url('panel/saldo-cuti?year=' . $year))
            ->with('success', "Inisialisasi tahun {$year} selesai: {$inserted} saldo pegawai baru ditambahkan.");
    }

    private function getActiveEmployees(): array
    {
        $db       = Database::connect();
        $rows     = $db->table('employees')
            ->select('id, nip, full_name, front_title, back_title')
            ->where('is_active', 1)
            ->orderBy('full_name', 'ASC')
            ->get()
            ->getResultArray();
        $empModel = new EmployeeModel();

        foreach ($rows as &$r) {
            $r['display_name'] = $empModel->formatDisplayName($r);
        }
        unset($r);

        return $rows;
    }
}
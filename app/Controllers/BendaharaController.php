<?php

namespace App\Controllers;

use App\Libraries\AuditLog;
use App\Libraries\Notifier;
use App\Models\BendaharaEmployeeIncomeModel;
use App\Models\BendaharaIncomeTypeModel;
use App\Models\BendaharaLoanInstallmentModel;
use App\Models\BendaharaLoanModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;
use Throwable;

/**
 * Potongan Bendahara — penghasilan & cicilan/pinjaman pegawai.
 *
 * Bendahara (bendahara.manage) mengelola katalog sumber penghasilan custom,
 * isian penghasilan per pegawai per bulan, serta pinjaman/kredit (koperasi/
 * bank/lainnya) dengan jadwal angsuran: jumlah cicilan custom, angsuran bisa
 * ditangguhkan dengan alasan (jatuh tempo digeser) atau dilunasi lebih awal.
 * Pegawai (bendahara.view) melihat penghasilan & cicilan miliknya sendiri +
 * ringkasan di dashboard.
 *
 * Tanpa approval berjenjang — bendahara berwenang penuh.
 */
class BendaharaController extends Controller
{
    /* ------------------------------------------------------------------
     | Ringkasan & halaman pegawai
     * ------------------------------------------------------------------ */

    public function index()
    {
        helper(['url']);

        $deny = $this->requireManage();
        if ($deny !== null) {
            return $deny;
        }

        $db     = Database::connect();
        $year   = (int) date('Y');
        $month  = (int) date('n');

        $activeEmployees = (int) $db->table('employees')->where('is_active', 1)->countAllResults();
        $activeLoans     = (int) $db->table('bendahara_loans')->where('status', 'aktif')->countAllResults();
        $incomeThisMonth = (float) ($db->table('bendahara_employee_incomes')
            ->where('period_year', $year)->where('period_month', $month)
            ->selectSum('amount', 'total')->get()->getRow()['total'] ?? 0);
        $dueThisMonth = (float) ($db->table('bendahara_loan_installments i')
            ->join('bendahara_loans l', 'l.id = i.loan_id', 'inner')
            ->where('i.due_year', $year)->where('i.due_month', $month)
            ->whereIn('i.status', BendaharaLoanInstallmentModel::UNPAID_STATUSES)
            ->selectSum('i.amount', 'total')->get()->getRow()['total'] ?? 0);
        $undueCount = (int) $db->table('bendahara_loan_installments')
            ->where('due_year', $year)->where('due_month', $month)
            ->where('status', 'jatuh_tempo')
            ->countAllResults();

        return view('panel/bendahara/index', [
            'title'       => 'Bendahara — Tata Kelola',
            'pageHeading' => 'Potongan Bendahara',
            'activeMenu'  => 'bendahara',
            'year'        => $year,
            'month'       => $month,
            'activeEmployees'  => $activeEmployees,
            'activeLoans'      => $activeLoans,
            'incomeThisMonth'  => $incomeThisMonth,
            'dueThisMonth'     => $dueThisMonth,
            'undueCount'       => $undueCount,
        ]);
    }

    /** Halaman pegawai: penghasilan & cicilan miliknya sendiri. */
    public function saya()
    {
        helper(['url']);

        $employeeId = $this->employeeId();
        if ($employeeId === null) {
            return redirect()->to(site_url('panel'))->with('error', 'Akun Anda belum terhubung ke data pegawai.');
        }

        $db = Database::connect();

        // Riwayat penghasilan per bulan (grup + total).
        $incomeRows = $db->table('bendahara_employee_incomes i')
            ->select('i.*, t.name AS type_name')
            ->join('bendahara_income_types t', 't.id = i.income_type_id', 'inner')
            ->where('i.employee_id', $employeeId)
            ->orderBy('i.period_year', 'DESC')
            ->orderBy('i.period_month', 'DESC')
            ->orderBy('t.sort_order', 'ASC')
            ->get()->getResultArray();
        $incomeByPeriod = [];
        foreach ($incomeRows as $r) {
            $key = (int) $r['period_year'] . '-' . (int) $r['period_month'];
            $incomeByPeriod[$key]['year']  = (int) $r['period_year'];
            $incomeByPeriod[$key]['month'] = (int) $r['period_month'];
            $incomeByPeriod[$key]['items'][] = $r;
            $incomeByPeriod[$key]['total'] = ($incomeByPeriod[$key]['total'] ?? 0.0) + (float) $r['amount'];
        }

        // Pinjaman + jadwal + progres.
        $loans = $db->table('bendahara_loans')
            ->where('employee_id', $employeeId)
            ->orderBy('start_year', 'DESC')
            ->orderBy('start_month', 'DESC')
            ->get()->getResultArray();
        $installmentsByLoan = [];
        if ($loans) {
            $loanIds = implode(',', array_map(static fn ($l) => (int) $l['id'], $loans));
            foreach ($db->table('bendahara_loan_installments')
                ->where("loan_id IN ({$loanIds})")
                ->orderBy('installment_number', 'ASC')
                ->get()->getResultArray() as $ins) {
                $installmentsByLoan[(int) $ins['loan_id']][] = $ins;
            }
        }

        $nowYear  = (int) date('Y');
        $nowMonth = (int) date('n');
        $deductThisMonth = 0.0;
        $remainingTotal  = 0.0;
        $activeLoanCount = 0;
        foreach ($loans as $l) {
            $ins = $installmentsByLoan[(int) $l['id']] ?? [];
            if ((string) $l['status'] === 'aktif') {
                $activeLoanCount++;
            }
            foreach ($ins as $i) {
                $dueMatch = (int) $i['due_year'] === $nowYear && (int) $i['due_month'] === $nowMonth;
                if ($dueMatch && in_array((string) $i['status'], ['jatuh_tempo', 'terpotong'], true)) {
                    $deductThisMonth += (float) $i['amount'];
                }
                if (in_array((string) $i['status'], BendaharaLoanInstallmentModel::UNPAID_STATUSES, true)) {
                    $remainingTotal += (float) $i['amount'];
                }
            }
        }

        return view('panel/bendahara/saya', [
            'title'       => 'Potongan Saya — Tata Kelola',
            'pageHeading' => 'Potongan & Cicilan Saya',
            'activeMenu'  => 'bendahara_saya',
            'incomeByPeriod' => $incomeByPeriod,
            'loans'          => $loans,
            'installmentsByLoan' => $installmentsByLoan,
            'deductThisMonth'   => $deductThisMonth,
            'remainingTotal'    => $remainingTotal,
            'activeLoanCount'   => $activeLoanCount,
        ]);
    }

    /* ------------------------------------------------------------------
     | Katalog tipe penghasilan (custom)
     * ------------------------------------------------------------------ */

    public function incomeTypes()
    {
        helper(['url']);

        $deny = $this->requireManage();
        if ($deny !== null) {
            return $deny;
        }

        $db = Database::connect();
        $types = $db->table('bendahara_income_types')->orderBy('sort_order', 'ASC')->orderBy('name', 'ASC')->get()->getResultArray();
        $usage = [];
        foreach ($db->table('bendahara_employee_incomes')->select('income_type_id')->selectCount('*', 'cnt')->groupBy('income_type_id')->get()->getResultArray() as $u) {
            $usage[(int) $u['income_type_id']] = (int) $u['cnt'];
        }

        return view('panel/bendahara/income_types', [
            'title'       => 'Tipe Penghasilan — Bendahara',
            'pageHeading' => 'Tipe Sumber Penghasilan',
            'activeMenu'  => 'bendahara_types',
            'types'       => $types,
            'usage'       => $usage,
        ]);
    }

    public function storeIncomeType()
    {
        helper(['url']);

        $deny = $this->requireManage();
        if ($deny !== null) {
            return $deny;
        }

        $name  = trim((string) ($this->request->getPost('name') ?? ''));
        $notes = trim((string) ($this->request->getPost('notes') ?? ''));

        if ($name === '' || mb_strlen($name) > 100) {
            return redirect()->to(site_url('panel/bendahara/tipe-penghasilan'))->with('error', 'Nama tipe penghasilan wajib diisi (maks. 100 karakter).');
        }

        $model = new BendaharaIncomeTypeModel();
        $dup   = $model->where('name', $name)->countAllResults();
        if ($dup > 0) {
            return redirect()->to(site_url('panel/bendahara/tipe-penghasilan'))->with('error', 'Tipe penghasilan "' . $name . '" sudah ada.');
        }

        $id = (int) $model->insert([
            'name'       => $name,
            'is_active'  => 1,
            'sort_order' => (int) ($this->request->getPost('sort_order') ?? 0),
            'notes'      => $notes !== '' ? $notes : null,
        ], true);

        AuditLog::record('bendahara.income_type.create', 'bendahara_income_types', $id, ['name' => $name]);

        return redirect()->to(site_url('panel/bendahara/tipe-penghasilan'))->with('success', 'Tipe penghasilan "' . $name . '" ditambahkan.');
    }

    public function updateIncomeType(int $id)
    {
        helper(['url']);

        $deny = $this->requireManage();
        if ($deny !== null) {
            return $deny;
        }

        $type = (new BendaharaIncomeTypeModel())->find($id);
        if (! $type) {
            throw PageNotFoundException::forPageNotFound('Tipe penghasilan tidak ditemukan.');
        }

        $name  = trim((string) ($this->request->getPost('name') ?? ''));
        $notes = trim((string) ($this->request->getPost('notes') ?? ''));

        if ($name === '' || mb_strlen($name) > 100) {
            return redirect()->back()->with('error', 'Nama tipe penghasilan wajib diisi (maks. 100 karakter).');
        }
        if ((new BendaharaIncomeTypeModel())->where('name', $name)->where('id !=', $id)->countAllResults() > 0) {
            return redirect()->back()->with('error', 'Tipe penghasilan "' . $name . '" sudah ada.');
        }

        (new BendaharaIncomeTypeModel())->update($id, [
            'name'  => $name,
            'notes' => $notes !== '' ? $notes : null,
        ]);

        AuditLog::record('bendahara.income_type.update', 'bendahara_income_types', $id, ['name' => $name]);

        return redirect()->to(site_url('panel/bendahara/tipe-penghasilan'))->with('success', 'Tipe penghasilan diperbarui.');
    }

    public function toggleIncomeType(int $id)
    {
        helper(['url']);

        $deny = $this->requireManage();
        if ($deny !== null) {
            return $deny;
        }

        $type = (new BendaharaIncomeTypeModel())->find($id);
        if (! $type) {
            throw PageNotFoundException::forPageNotFound('Tipe penghasilan tidak ditemukan.');
        }

        $new = (int) $type['is_active'] === 1 ? 0 : 1;
        (new BendaharaIncomeTypeModel())->update($id, ['is_active' => $new]);
        AuditLog::record('bendahara.income_type.toggle', 'bendahara_income_types', $id, ['is_active' => $new]);

        return redirect()->to(site_url('panel/bendahara/tipe-penghasilan'))
            ->with('success', 'Tipe "' . $type['name'] . '" ' . ($new === 1 ? 'diaktifkan' : 'dinonaktifkan') . '.');
    }

    public function deleteIncomeType(int $id)
    {
        helper(['url']);

        $deny = $this->requireManage();
        if ($deny !== null) {
            return $deny;
        }

        $type = (new BendaharaIncomeTypeModel())->find($id);
        if (! $type) {
            throw PageNotFoundException::forPageNotFound('Tipe penghasilan tidak ditemukan.');
        }

        $used = (new BendaharaEmployeeIncomeModel())->where('income_type_id', $id)->countAllResults();
        if ($used > 0) {
            return redirect()->to(site_url('panel/bendahara/tipe-penghasilan'))
                ->with('error', 'Tipe "' . $type['name'] . '" masih dipakai ' . $used . ' baris isian penghasilan — nonaktifkan saja, jangan dihapus.');
        }

        (new BendaharaIncomeTypeModel())->delete($id);
        AuditLog::record('bendahara.income_type.delete', 'bendahara_income_types', $id, ['name' => $type['name']]);

        return redirect()->to(site_url('panel/bendahara/tipe-penghasilan'))->with('success', 'Tipe penghasilan dihapus.');
    }

    /* ------------------------------------------------------------------
     | Isian penghasilan per pegawai per bulan (matriks)
     * ------------------------------------------------------------------ */

    public function incomes()
    {
        helper(['url']);

        $deny = $this->requireManage();
        if ($deny !== null) {
            return $deny;
        }

        $year  = (int) ($this->request->getGet('year') ?: (int) date('Y'));
        $month = (int) ($this->request->getGet('month') ?: (int) date('n'));
        if ($year < 2000 || $year > 2100 || $month < 1 || $month > 12) {
            $year  = (int) date('Y');
            $month = (int) date('n');
        }

        $db = Database::connect();
        $employees = $db->table('employees')
            ->select('id, nip, full_name, front_title, back_title')
            ->where('is_active', 1)
            ->orderBy('full_name', 'ASC')
            ->get()->getResultArray();
        $types = $db->table('bendahara_income_types')->where('is_active', 1)->orderBy('sort_order', 'ASC')->orderBy('name', 'ASC')->get()->getResultArray();

        // Peta isian existing: employee_id => type_id => amount.
        $existing = [];
        if ($types) {
            foreach ($db->table('bendahara_employee_incomes')
                ->where('period_year', $year)->where('period_month', $month)
                ->get()->getResultArray() as $row) {
                $existing[(int) $row['employee_id']][(int) $row['income_type_id']] = (float) $row['amount'];
            }
        }

        return view('panel/bendahara/incomes', [
            'title'       => 'Penghasilan Pegawai — Bendahara',
            'pageHeading' => 'Isian Penghasilan Bulanan',
            'activeMenu'  => 'bendahara_incomes',
            'year'        => $year,
            'month'       => $month,
            'employees'   => $employees,
            'types'       => $types,
            'existing'    => $existing,
        ]);
    }

    public function storeIncomes()
    {
        helper(['url']);

        $deny = $this->requireManage();
        if ($deny !== null) {
            return $deny;
        }

        $year  = (int) ($this->request->getPost('period_year') ?? 0);
        $month = (int) ($this->request->getPost('period_month') ?? 0);
        if ($year < 2000 || $year > 2100 || $month < 1 || $month > 12) {
            return redirect()->back()->with('error', 'Tahun/bulan periode tidak valid.');
        }

        $payload = $this->request->getPost('incomes');
        if (! is_array($payload)) {
            return redirect()->back()->with('error', 'Tidak ada isian penghasilan.');
        }

        // Pass 1: validasi seluruh sel dulu — bila ada yang invalid, tidak ada
        // yang tersimpan (hindar simpan sebagian).
        $entries = [];
        $errors  = [];
        foreach ($payload as $empId => $byType) {
            $empId = (int) $empId;
            if (! is_array($byType)) {
                continue;
            }
            foreach ($byType as $typeId => $raw) {
                $typeId = (int) $typeId;
                $raw    = trim((string) $raw);
                if ($raw === '') {
                    continue; // kosong = lewati (jangan hapus baris lama)
                }
                if (preg_match('/^\d+(\.\d{1,2})?$/', $raw) !== 1) {
                    $errors[] = 'Nominal tidak valid pada salah satu sel (gunakan angka, mis. 5000000 atau 5000000.50).';
                    continue 2;
                }
                $entries[] = ['employee_id' => $empId, 'income_type_id' => $typeId, 'amount' => (float) $raw];
            }
        }
        if ($errors !== []) {
            return redirect()->back()->with('error', $errors[0]);
        }

        // Pass 2: simpan (upsert per employee+type+periode).
        $model = new BendaharaEmployeeIncomeModel();
        $saved = 0;
        foreach ($entries as $e) {
            $row = $model->where('employee_id', $e['employee_id'])
                ->where('income_type_id', $e['income_type_id'])
                ->where('period_year', $year)
                ->where('period_month', $month)
                ->first();
            if ($row) {
                $model->update((int) $row['id'], ['amount' => $e['amount']]);
            } else {
                $model->insert([
                    'employee_id'    => $e['employee_id'],
                    'income_type_id' => $e['income_type_id'],
                    'period_year'    => $year,
                    'period_month'   => $month,
                    'amount'         => $e['amount'],
                ], true);
            }
            $saved++;
        }

        AuditLog::record('bendahara.incomes.store', 'bendahara_employee_incomes', null, ['year' => $year, 'month' => $month, 'rows' => $saved]);

        $label = $this->monthLabel($month) . ' ' . $year;
        return redirect()->to(site_url('panel/bendahara/penghasilan?year=' . $year . '&month=' . $month))
            ->with('success', 'Penghasilan ' . $label . ' tersimpan (' . $saved . ' baris).');
    }

    /** Salin isian bulan sebelumnya ke bulan target (timpa baris yang sama). */
    public function copyIncomes()
    {
        helper(['url']);

        $deny = $this->requireManage();
        if ($deny !== null) {
            return $deny;
        }

        $year  = (int) ($this->request->getPost('period_year') ?? 0);
        $month = (int) ($this->request->getPost('period_month') ?? 0);
        if ($year < 2000 || $year > 2100 || $month < 1 || $month > 12) {
            return redirect()->back()->with('error', 'Tahun/bulan tujuan tidak valid.');
        }

        // Sumber = bulan sebelumnya (Des → tahun sebelumnya).
        [$srcYear, $srcMonth] = $month === 1 ? [$year - 1, 12] : [$year, $month - 1];

        $db = Database::connect();
        $srcRows = $db->table('bendahara_employee_incomes')
            ->where('period_year', $srcYear)->where('period_month', $srcMonth)
            ->get()->getResultArray();

        if ($srcRows === []) {
            return redirect()->back()->with('error', 'Tidak ada isian bulan ' . $this->monthLabel($srcMonth) . ' ' . $srcYear . ' untuk disalin.');
        }

        $model = new BendaharaEmployeeIncomeModel();
        $copied = 0;
        foreach ($srcRows as $src) {
            $row = $model->where('employee_id', (int) $src['employee_id'])
                ->where('income_type_id', (int) $src['income_type_id'])
                ->where('period_year', $year)
                ->where('period_month', $month)
                ->first();
            if ($row) {
                $model->update((int) $row['id'], ['amount' => (float) $src['amount']]);
            } else {
                $model->insert([
                    'employee_id'    => (int) $src['employee_id'],
                    'income_type_id' => (int) $src['income_type_id'],
                    'period_year'    => $year,
                    'period_month'   => $month,
                    'amount'         => (float) $src['amount'],
                ], true);
            }
            $copied++;
        }

        AuditLog::record('bendahara.incomes.copy', 'bendahara_employee_incomes', null, [
            'from' => $srcYear . '-' . $srcMonth, 'to' => $year . '-' . $month, 'rows' => $copied,
        ]);

        return redirect()->to(site_url('panel/bendahara/penghasilan?year=' . $year . '&month=' . $month))
            ->with('success', $copied . ' baris disalin dari ' . $this->monthLabel($srcMonth) . ' ' . $srcYear . '.');
    }

    /* ------------------------------------------------------------------
     | Pinjaman / kredit + jadwal angsuran
     * ------------------------------------------------------------------ */

    public function loans()
    {
        helper(['url']);

        $deny = $this->requireManage();
        if ($deny !== null) {
            return $deny;
        }

        $db     = Database::connect();
        $status = trim((string) ($this->request->getGet('status') ?? ''));
        $q      = trim((string) ($this->request->getGet('q') ?? ''));

        $builder = $db->table('bendahara_loans l')
            ->select('l.*, e.full_name, e.nip, e.front_title, e.back_title')
            ->join('employees e', 'e.id = l.employee_id', 'inner')
            ->orderBy('l.id', 'DESC');
        if (in_array($status, BendaharaLoanModel::STATUSES, true)) {
            $builder->where('l.status', $status);
        }
        if ($q !== '') {
            $like = $db->escape($q, false);
            $builder->groupStart()
                ->like('l.loan_number', $q)
                ->or_like('l.creditor_name', $q)
                ->or_like('e.full_name', $q)
                ->or_like('e.nip', $q)
                ->groupEnd();
        }
        $loans = $builder->get()->getResultArray();

        // Progres per pinjaman (terpotong/dilunasi vs total).
        $progress = [];
        if ($loans) {
            $ids = implode(',', array_map(static fn ($l) => (int) $l['id'], $loans));
            foreach ($db->table('bendahara_loan_installments')
                ->select('loan_id')
                ->selectCount('*', 'cnt')
                ->selectSum('amount', 'total')
                ->where("loan_id IN ({$ids})")
                ->whereIn('status', ['terpotong', 'dilunasi'])
                ->groupBy('loan_id')
                ->get()->getResultArray() as $p) {
                $progress[(int) $p['loan_id']] = ['paid' => (int) $p['cnt'], 'paid_amount' => (float) $p['total']];
            }
        }

        return view('panel/bendahara/loans', [
            'title'       => 'Cicilan & Pinjaman — Bendahara',
            'pageHeading' => 'Cicilan & Pinjaman Pegawai',
            'activeMenu'  => 'bendahara_loans',
            'loans'       => $loans,
            'progress'    => $progress,
            'status'      => $status,
            'q'           => $q,
        ]);
    }

    public function loanForm()
    {
        helper(['url']);

        $deny = $this->requireManage();
        if ($deny !== null) {
            return $deny;
        }

        $employees = Database::connect()->table('employees')
            ->select('id, nip, full_name, front_title, back_title')
            ->where('is_active', 1)
            ->orderBy('full_name', 'ASC')
            ->get()->getResultArray();

        return view('panel/bendahara/loan_form', [
            'title'       => 'Pinjaman Baru — Bendahara',
            'pageHeading' => 'Catat Pinjaman / Kredit Baru',
            'activeMenu'  => 'bendahara_loans',
            'employees'   => $employees,
            'creditorTypes' => BendaharaLoanModel::CREDITOR_LABELS,
            'year'        => (int) date('Y'),
            'month'       => (int) date('n'),
        ]);
    }

    public function storeLoan()
    {
        helper(['url']);

        $deny = $this->requireManage();
        if ($deny !== null) {
            return $deny;
        }

        $employeeId   = (int) ($this->request->getPost('employee_id') ?? 0);
        $creditorType = (string) ($this->request->getPost('creditor_type') ?? 'lainnya');
        $creditorName = trim((string) ($this->request->getPost('creditor_name') ?? ''));
        $purpose      = trim((string) ($this->request->getPost('purpose') ?? ''));
        $principalRaw = trim((string) ($this->request->getPost('principal') ?? ''));
        $countRaw     = trim((string) ($this->request->getPost('installment_count') ?? ''));
        $startYear    = (int) ($this->request->getPost('start_year') ?? 0);
        $startMonth   = (int) ($this->request->getPost('start_month') ?? 0);
        $notes        = trim((string) ($this->request->getPost('notes') ?? ''));

        $back = site_url('panel/bendahara/cicilan/buat');

        if (! in_array($creditorType, BendaharaLoanModel::CREDITOR_TYPES, true)) {
            return redirect()->to($back)->with('error', 'Jenis kreditur tidak valid.');
        }
        if ($creditorName === '' || mb_strlen($creditorName) > 150) {
            return redirect()->to($back)->with('error', 'Nama kreditur wajib diisi (maks. 150 karakter).');
        }
        if (preg_match('/^\d+(\.\d{1,2})?$/', $principalRaw) !== 1 || (float) $principalRaw <= 0.0) {
            return redirect()->to($back)->with('error', 'Pokok pinjaman harus angka positif.');
        }
        if (preg_match('/^\d+$/', $countRaw) !== 1 || (int) $countRaw < 1 || (int) $countRaw > 600) {
            return redirect()->to($back)->with('error', 'Jumlah cicilan harus angka 1–600.');
        }
        if ($startYear < 2000 || $startYear > 2100 || $startMonth < 1 || $startMonth > 12) {
            return redirect()->to($back)->with('error', 'Bulan mulai cicilan tidak valid.');
        }
        $employee = Database::connect()->table('employees')->where('id', $employeeId)->where('is_active', 1)->get()->getRowArray();
        if (! $employee) {
            return redirect()->to($back)->with('error', 'Pegawai tidak ditemukan / tidak aktif.');
        }

        $principal   = (float) $principalRaw;
        $count       = (int) $countRaw;

        // Angsuran per baris: pokok dibagi rata dalam SEN (hindari float);
        // sisa pembulatan ditaruh di cicilan-cicilan awal.
        $totalCents = (int) round($principal * 100);
        $baseCents  = intdiv($totalCents, $count);
        $remainder  = $totalCents - $baseCents * $count;

        $db   = Database::connect();
        $year = (int) date('Y');
        $rows = $db->table('bendahara_loans')->select('loan_number')->where('loan_number LIKE', 'CK-' . $year . '-%')->get()->getResultArray();
        $maxSeq = 0;
        foreach ($rows as $r) {
            if (preg_match('/-(\d{4})$/', (string) $r['loan_number'], $m)) {
                $maxSeq = max($maxSeq, (int) $m[1]);
            }
        }
        $loanNumber = sprintf('CK-%d-%04d', $year, $maxSeq + 1);

        $loanId = (int) (new BendaharaLoanModel())->insert([
            'loan_number'        => $loanNumber,
            'employee_id'        => $employeeId,
            'creditor_type'      => $creditorType,
            'creditor_name'      => $creditorName,
            'purpose'            => $purpose !== '' ? $purpose : null,
            'principal'          => $principal,
            'installment_count'  => $count,
            'installment_amount' => $baseCents / 100,
            'start_year'         => $startYear,
            'start_month'        => $startMonth,
            'status'             => 'aktif',
            'notes'              => $notes !== '' ? $notes : null,
            'created_by'         => $this->userId(),
        ], true);

        // Jadwal N baris: jatuh tempo = bulan mulai + (i-1) bulan.
        $insModel = new BendaharaLoanInstallmentModel();
        for ($i = 1; $i <= $count; $i++) {
            $t        = ($startMonth - 1) + ($i - 1);
            $dueYear  = $startYear + intdiv($t, 12);
            $dueMonth = ($t % 12) + 1;
            $cents    = $baseCents + ($i <= $remainder ? 1 : 0);
            $insModel->insert([
                'loan_id'            => $loanId,
                'installment_number' => $i,
                'due_year'           => $dueYear,
                'due_month'          => $dueMonth,
                'amount'             => $cents / 100,
                'status'             => 'jatuh_tempo',
            ], true);
        }

        AuditLog::record('bendahara.loan.create', 'bendahara_loans', $loanId, [
            'loan_number' => $loanNumber, 'employee_id' => $employeeId,
            'principal' => $principal, 'installment_count' => $count,
        ]);

        $this->notifyEmployee(
            $employeeId,
            'bendahara.loan_created',
            'Pinjaman baru dicatat',
            'Pinjaman ' . $loanNumber . ' (' . BendaharaLoanModel::CREDITOR_LABELS[$creditorType] . ' ' . $creditorName . ') sebesar Rp '
                . $this->fmtMoney($principal) . ' dicatat dengan ' . $count . ' kali cicilan @ Rp ' . $this->fmtMoney($baseCents / 100) . '.',
            site_url('panel/bendahara/cicilan/' . $loanId)
        );

        return redirect()->to(site_url('panel/bendahara/cicilan/' . $loanId))
            ->with('success', 'Pinjaman ' . $loanNumber . ' tercatat dengan jadwal ' . $count . ' angsuran.');
    }

    public function loanShow(int $id)
    {
        helper(['url']);

        $deny = $this->requireManage();
        if ($deny !== null) {
            return $deny;
        }

        $loan = $this->findLoan($id);
        if (! $loan) {
            throw PageNotFoundException::forPageNotFound('Pinjaman tidak ditemukan.');
        }

        $db = Database::connect();
        $employee = $db->table('employees')->where('id', (int) $loan['employee_id'])->get()->getRowArray();
        $installments = $db->table('bendahara_loan_installments')
            ->where('loan_id', $id)
            ->orderBy('installment_number', 'ASC')
            ->get()->getResultArray();

        $remaining = 0.0;
        $paidAmount = 0.0;
        foreach ($installments as $i) {
            if (in_array((string) $i['status'], BendaharaLoanInstallmentModel::UNPAID_STATUSES, true)) {
                $remaining += (float) $i['amount'];
            } else {
                $paidAmount += (float) $i['amount'];
            }
        }

        return view('panel/bendahara/loan_detail', [
            'title'         => 'Pinjaman ' . $loan['loan_number'] . ' — Bendahara',
            'pageHeading'   => 'Pinjaman ' . $loan['loan_number'],
            'activeMenu'    => 'bendahara_loans',
            'loan'          => $loan,
            'employee'      => $employee,
            'installments'  => $installments,
            'remaining'     => $remaining,
            'paidAmount'    => $paidAmount,
        ]);
    }

    /** Pelunasan: semua angsuran belum terbayar → dilunasi; pinjaman → lunas. */
    public function payOffLoan(int $id)
    {
        helper(['url']);

        $deny = $this->requireManage();
        if ($deny !== null) {
            return $deny;
        }

        $loan = $this->findLoan($id);
        if (! $loan) {
            throw PageNotFoundException::forPageNotFound('Pinjaman tidak ditemukan.');
        }
        if ((string) $loan['status'] === 'lunas') {
            return redirect()->to(site_url('panel/bendahara/cicilan/' . $id))->with('error', 'Pinjaman ini sudah berstatus lunas.');
        }

        $db = Database::connect();
        $unpaid = $db->table('bendahara_loan_installments')
            ->where('loan_id', $id)
            ->whereIn('status', BendaharaLoanInstallmentModel::UNPAID_STATUSES)
            ->get()->getResultArray();

        if ($unpaid === []) {
            return redirect()->to(site_url('panel/bendahara/cicilan/' . $id))->with('error', 'Tidak ada angsuran yang belum terbayar.');
        }

        $remaining = 0.0;
        foreach ($unpaid as $i) {
            $remaining += (float) $i['amount'];
        }

        (new BendaharaLoanInstallmentModel())->whereIn('loan_id', [$id])
            ->whereIn('status', BendaharaLoanInstallmentModel::UNPAID_STATUSES)
            ->update(null, ['status' => 'dilunasi']);
        (new BendaharaLoanModel())->update($id, ['status' => 'lunas', 'paid_off_at' => date('Y-m-d H:i:s')]);

        AuditLog::record('bendahara.loan.payoff', 'bendahara_loans', $id, [
            'loan_number' => $loan['loan_number'], 'remaining' => $remaining, 'installments' => count($unpaid),
        ]);

        $this->notifyEmployee(
            (int) $loan['employee_id'],
            'bendahara.loan_finished',
            'Pinjaman lunas',
            'Pinjaman ' . $loan['loan_number'] . ' (' . $loan['creditor_name'] . ') telah dilunasi. Sisa pelunasan Rp ' . $this->fmtMoney($remaining) . '.',
            site_url('panel/bendahara/cicilan/' . $id)
        );

        return redirect()->to(site_url('panel/bendahara/cicilan/' . $id))
            ->with('success', 'Pinjaman ' . $loan['loan_number'] . ' dilunasi (sisa Rp ' . $this->fmtMoney($remaining) . ').');
    }

    /** Hapus pinjaman — hanya bila belum ada angsuran terpotong/dilunasi. */
    public function deleteLoan(int $id)
    {
        helper(['url']);

        $deny = $this->requireManage();
        if ($deny !== null) {
            return $deny;
        }

        $loan = $this->findLoan($id);
        if (! $loan) {
            throw PageNotFoundException::forPageNotFound('Pinjaman tidak ditemukan.');
        }

        $touched = (new BendaharaLoanInstallmentModel())
            ->where('loan_id', $id)
            ->whereIn('status', ['terpotong', 'dilunasi'])
            ->countAllResults();
        if ($touched > 0) {
            return redirect()->to(site_url('panel/bendahara/cicilan'))
                ->with('error', 'Pinjaman ' . $loan['loan_number'] . ' sudah punya angsuran terpotong/dilunasi dan tidak bisa dihapus — lunasi saja lewat pelunasan.');
        }

        (new BendaharaLoanInstallmentModel())->where('loan_id', $id)->delete();
        (new BendaharaLoanModel())->delete($id);

        AuditLog::record('bendahara.loan.delete', 'bendahara_loans', $id, ['loan_number' => $loan['loan_number']]);

        return redirect()->to(site_url('panel/bendahara/cicilan'))->with('success', 'Pinjaman ' . $loan['loan_number'] . ' dihapus.');
    }

    /* ------------------------------------------------------------------
     | Mekanika angsuran: terpotong / tangguh / batal tangguh
     * ------------------------------------------------------------------ */

    public function markDeducted(int $installmentId)
    {
        helper(['url']);

        $deny = $this->requireManage();
        if ($deny !== null) {
            return $deny;
        }

        $ins = $this->findInstallment($installmentId);
        if (! $ins) {
            throw PageNotFoundException::forPageNotFound('Angsuran tidak ditemukan.');
        }
        if ((string) $ins['status'] !== 'jatuh_tempo') {
            return redirect()->back()->with('error', 'Hanya angsuran berstatus jatuh tempo yang bisa ditandai terpotong.');
        }

        $year  = (int) ($this->request->getPost('deducted_year') ?: (int) date('Y'));
        $month = (int) ($this->request->getPost('deducted_month') ?: (int) date('n'));
        if ($year < 2000 || $year > 2100 || $month < 1 || $month > 12) {
            return redirect()->back()->with('error', 'Bulan pemotongan tidak valid.');
        }

        (new BendaharaLoanInstallmentModel())->update($installmentId, [
            'status'         => 'terpotong',
            'deducted_year'  => $year,
            'deducted_month' => $month,
            'deducted_at'    => date('Y-m-d H:i:s'),
        ]);

        AuditLog::record('bendahara.installment.deduct', 'bendahara_loan_installments', $installmentId, [
            'loan_id' => (int) $ins['loan_id'], 'installment_number' => (int) $ins['installment_number'],
            'deducted' => $year . '-' . $month,
        ]);

        return redirect()->back()->with('success', 'Angsuran ke-' . $ins['installment_number'] . ' ditandai terpotong (' . $this->monthLabel($month) . ' ' . $year . ').');
    }

    /** Tunda angsuran: alasan wajib, jatuh tempo digeser (default +1 bulan). */
    public function postponeInstallment(int $installmentId)
    {
        helper(['url']);

        $deny = $this->requireManage();
        if ($deny !== null) {
            return $deny;
        }

        $ins = $this->findInstallment($installmentId);
        if (! $ins) {
            throw PageNotFoundException::forPageNotFound('Angsuran tidak ditemukan.');
        }
        if (! in_array((string) $ins['status'], ['jatuh_tempo', 'ditangguh'], true)) {
            return redirect()->back()->with('error', 'Angsuran ini sudah terpotong/dilunasi dan tidak bisa ditangguhkan.');
        }

        $reason = trim((string) ($this->request->getPost('postpone_reason') ?? ''));
        if ($reason === '' || mb_strlen($reason) > 255) {
            return redirect()->back()->with('error', 'Alasan penangguhan wajib diisi (maks. 255 karakter).');
        }

        $newYear  = (int) ($this->request->getPost('new_due_year') ?: (int) $ins['due_year']);
        $newMonth = (int) ($this->request->getPost('new_due_month') ?: (int) $ins['due_month']);
        if ($newYear < 2000 || $newYear > 2100 || $newMonth < 1 || $newMonth > 12) {
            return redirect()->back()->with('error', 'Jatuh tempo baru tidak valid.');
        }
        // Default +1 bulan bila tidak diisi eksplisit.
        if (! $this->request->getPost('new_due_year') && ! $this->request->getPost('new_due_month')) {
            [$newYear, $newMonth] = $this->addMonth((int) $ins['due_year'], (int) $ins['due_month'], 1);
        }

        (new BendaharaLoanInstallmentModel())->update($installmentId, [
            'status'          => 'ditangguh',
            'postpone_reason' => $reason,
            'postponed_at'    => date('Y-m-d H:i:s'),
            'due_year'        => $newYear,
            'due_month'       => $newMonth,
        ]);

        AuditLog::record('bendahara.installment.postpone', 'bendahara_loan_installments', $installmentId, [
            'loan_id' => (int) $ins['loan_id'], 'installment_number' => (int) $ins['installment_number'],
            'reason' => $reason, 'new_due' => $newYear . '-' . $newMonth,
        ]);

        $loan = $this->findLoan((int) $ins['loan_id']);
        $this->notifyEmployee(
            $loan ? (int) $loan['employee_id'] : 0,
            'bendahara.installment_postponed',
            'Angsuran ditangguhkan',
            'Angsuran ke-' . $ins['installment_number'] . ' pinjaman ' . ($loan['loan_number'] ?? '?') . ' ditangguhkan: ' . $reason
                . '. Jatuh tempo baru: ' . $this->monthLabel($newMonth) . ' ' . $newYear . '.',
            $loan ? site_url('panel/bendahara/cicilan/' . (int) $loan['id']) : ''
        );

        return redirect()->back()->with('success', 'Angsuran ke-' . $ins['installment_number'] . ' ditangguhkan — jatuh tempo baru ' . $this->monthLabel($newMonth) . ' ' . $newYear . '.');
    }

    /** Batalkan penangguhan → kembali jatuh tempo di bulan yang digeser. */
    public function undoPostpone(int $installmentId)
    {
        helper(['url']);

        $deny = $this->requireManage();
        if ($deny !== null) {
            return $deny;
        }

        $ins = $this->findInstallment($installmentId);
        if (! $ins) {
            throw PageNotFoundException::forPageNotFound('Angsuran tidak ditemukan.');
        }
        if ((string) $ins['status'] !== 'ditangguh') {
            return redirect()->back()->with('error', 'Angsuran ini tidak berstatus ditangguh.');
        }

        (new BendaharaLoanInstallmentModel())->update($installmentId, [
            'status'          => 'jatuh_tempo',
            'postpone_reason' => null,
            'postponed_at'    => null,
        ]);

        AuditLog::record('bendahara.installment.undo_postpone', 'bendahara_loan_installments', $installmentId, [
            'loan_id' => (int) $ins['loan_id'], 'installment_number' => (int) $ins['installment_number'],
        ]);

        return redirect()->back()->with('success', 'Penangguhan angsuran ke-' . $ins['installment_number'] . ' dibatalkan.');
    }

    /* ------------------------------------------------------------------
     | Rekap bulanan (penghasilan − angsuran jatuh tempo = net)
     * ------------------------------------------------------------------ */

    public function recap()
    {
        helper(['url']);

        $deny = $this->requireManage();
        if ($deny !== null) {
            return $deny;
        }

        $year  = (int) ($this->request->getGet('year') ?: (int) date('Y'));
        $month = (int) ($this->request->getGet('month') ?: (int) date('n'));
        if ($year < 2000 || $year > 2100 || $month < 1 || $month > 12) {
            $year  = (int) date('Y');
            $month = (int) date('n');
        }

        $db = Database::connect();

        // Penghasilan per pegawai bulan itu.
        $income = [];
        foreach ($db->table('bendahara_employee_incomes')
            ->where('period_year', $year)->where('period_month', $month)
            ->select('employee_id')
            ->selectSum('amount', 'total')
            ->groupBy('employee_id')
            ->get()->getResultArray() as $r) {
            $income[(int) $r['employee_id']] = (float) $r['total'];
        }

        // Angsuran jatuh tempo bulan itu (ditangguh tidak ikut — sudah digeser).
        $due = [];
        foreach ($db->table('bendahara_loan_installments')
            ->where('due_year', $year)->where('due_month', $month)
            ->whereIn('status', ['jatuh_tempo', 'terpotong'])
            ->select('loan_id')
            ->selectSum('amount', 'total')
            ->selectCount('*', 'cnt')
            ->groupBy('loan_id')
            ->get()->getResultArray() as $r) {
            $due[(int) $r['loan_id']] = ['total' => (float) $r['total'], 'cnt' => (int) $r['cnt']];
        }

        // Kumpulkan employee_id terdampak (penghasilan + pemilik pinjaman ber-JATUH TEMPO).
        $loanEmp = [];
        if ($due !== []) {
            $loanIds = implode(',', array_map('intval', array_keys($due)));
            foreach ($db->table('bendahara_loans')->select('id, employee_id')->where("id IN ({$loanIds})")->get()->getResultArray() as $l) {
                $loanEmp[(int) $l['id']] = (int) $l['employee_id'];
            }
        }
        $empIds = array_unique(array_merge(array_keys($income), array_values($loanEmp)));
        $empIds = array_values(array_filter($empIds));

        $rows = [];
        if ($empIds !== []) {
            $in = implode(',', array_map('intval', $empIds));
            $empDue = [];
            foreach ($due as $loanId => $d) {
                $emp = $loanEmp[(int) $loanId] ?? 0;
                if ($emp <= 0) {
                    continue;
                }
                $empDue[$emp]['total'] = ($empDue[$emp]['total'] ?? 0.0) + $d['total'];
                $empDue[$emp]['cnt']   = ($empDue[$emp]['cnt'] ?? 0) + $d['cnt'];
            }
            foreach ($db->table('employees')->select('id, nip, full_name, front_title, back_title')->whereIn('id', $empIds)->get()->getResultArray() as $e) {
                $empIncome = $income[(int) $e['id']] ?? 0.0;
                $empDueRow = $empDue[(int) $e['id']] ?? ['total' => 0.0, 'cnt' => 0];
                $rows[] = [
                    'employee'     => $e,
                    'income'       => $empIncome,
                    'due'          => $empDueRow['total'],
                    'due_count'    => $empDueRow['cnt'],
                    'net'          => $empIncome - $empDueRow['total'],
                ];
            }
            usort($rows, static fn ($a, $b) => strcmp((string) $a['employee']['full_name'], (string) $b['employee']['full_name']));
        }

        $totalIncome = array_sum(array_column($rows, 'income'));
        $totalDue    = array_sum(array_column($rows, 'due'));

        return view('panel/bendahara/recap', [
            'title'       => 'Rekap Bulanan — Bendahara',
            'pageHeading' => 'Rekap Potongan Bulanan',
            'activeMenu'  => 'bendahara_recap',
            'year'        => $year,
            'month'       => $month,
            'rows'        => $rows,
            'totalIncome' => $totalIncome,
            'totalDue'    => $totalDue,
        ]);
    }

    /** Tandai semua angsuran jatuh tempo bulan terpilih sebagai terpotong. */
    public function recapDeductAll()
    {
        helper(['url']);

        $deny = $this->requireManage();
        if ($deny !== null) {
            return $deny;
        }

        $year  = (int) ($this->request->getPost('period_year') ?? 0);
        $month = (int) ($this->request->getPost('period_month') ?? 0);
        if ($year < 2000 || $year > 2100 || $month < 1 || $month > 12) {
            return redirect()->back()->with('error', 'Tahun/bulan tidak valid.');
        }

        // Hitung dulu lewat builder (Model::update versi CI4 ini mengembalikan
        // bool, bukan jumlah baris terdampak).
        $count = (int) Database::connect()->table('bendahara_loan_installments')
            ->where('due_year', $year)
            ->where('due_month', $month)
            ->where('status', 'jatuh_tempo')
            ->countAllResults();

        if ($count === 0) {
            return redirect()->to(site_url('panel/bendahara/rekap?year=' . $year . '&month=' . $month))
                ->with('error', 'Tidak ada angsuran jatuh tempo ' . $this->monthLabel($month) . ' ' . $year . ' yang belum terpotong.');
        }

        (new BendaharaLoanInstallmentModel())
            ->where('due_year', $year)
            ->where('due_month', $month)
            ->where('status', 'jatuh_tempo')
            ->update(null, [
                'status'         => 'terpotong',
                'deducted_year'  => $year,
                'deducted_month' => $month,
                'deducted_at'    => date('Y-m-d H:i:s'),
            ]);

        AuditLog::record('bendahara.recap.deduct_all', 'bendahara_loan_installments', null, [
            'year' => $year, 'month' => $month, 'rows' => $count,
        ]);

        return redirect()->to(site_url('panel/bendahara/rekap?year=' . $year . '&month=' . $month))
            ->with('success', $count . ' angsuran jatuh tempo ' . $this->monthLabel($month) . ' ' . $year . ' ditandai terpotong.');
    }

    /* ------------------------------------------------------------------
     | Helper privat
     * ------------------------------------------------------------------ */

    /** Menolak non-bendahara: kembalikan respons redirect (null bila berhak). */
    private function requireManage(): ?\CodeIgniter\HTTP\RedirectResponse
    {
        if (can('bendahara.manage')) {
            return null;
        }
        return redirect()->to(site_url('panel'))->with('error', 'Anda tidak berhak membuka halaman bendahara.');
    }

    private function employeeId(): ?int
    {
        $id = session()->get('employee_id');
        return $id ? (int) $id : null;
    }

    private function userId(): ?int
    {
        $id = session()->get('user_id');
        return $id ? (int) $id : null;
    }

    /** @return array<string,mixed>|null */
    private function findLoan(int $id): ?array
    {
        return Database::connect()->table('bendahara_loans')->where('id', $id)->get()->getRowArray() ?: null;
    }

    /** @return array<string,mixed>|null */
    private function findInstallment(int $id): ?array
    {
        return Database::connect()->table('bendahara_loan_installments')->where('id', $id)->get()->getRowArray() ?: null;
    }

    /** Notifikasi ke 1 pegawai (inbox+FCM); gagal kirim tidak gagalkan aksi. */
    private function notifyEmployee(int $employeeId, string $type, string $title, string $body, string $url = ''): void
    {
        try {
            if ($employeeId <= 0) {
                return;
            }
            helper(['url']);
            Notifier::notifyEmployees(
                [$employeeId],
                $type,
                $title,
                $body,
                $url !== '' ? Notifier::relativePath($url) : '',
                $this->userId()
            );
        } catch (Throwable $e) {
            log_message('error', 'Notifikasi bendahara gagal: ' . $e->getMessage());
        }
    }

    /** Geser bulan+n bulan → [tahun, bulan] (1..12). */
    private function addMonth(int $year, int $month, int $n): array
    {
        $t = ($month - 1) + $n;
        return [$year + intdiv($t, 12), (($t % 12) + 12) % 12 + 1];
    }

    private function monthLabel(int $month): string
    {
        $names = [1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'];
        return $names[$month] ?? (string) $month;
    }

    /** Format uang tampilan: bulat tanpa desimal, selain itu 2 desimal. */
    private function fmtMoney(?float $value): string
    {
        if ($value === null) {
            return '-';
        }
        if (abs($value - round($value)) < 0.005) {
            return number_format($value, 0, ',', '.');
        }
        return number_format($value, 2, ',', '.');
    }
}
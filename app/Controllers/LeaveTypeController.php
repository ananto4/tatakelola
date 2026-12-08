<?php

namespace App\Controllers;

use App\Models\LeaveTypeModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Throwable;

class LeaveTypeController extends Controller
{
    public function index()
    {
        helper(['url', 'form']);

        $model   = new LeaveTypeModel();
        $keyword = trim((string) ($this->request->getGet('q') ?? ''));
        $status  = trim((string) ($this->request->getGet('status') ?? ''));

        $builder = $model->orderBy('is_active', 'DESC')->orderBy('id', 'ASC');

        if ($keyword !== '') {
            $builder->groupStart()
                ->like('code', $keyword)
                ->orLike('name', $keyword)
                ->orLike('description', $keyword)
            ->groupEnd();
        }

        if ($status === '1' || $status === '0') {
            $builder->where('is_active', (int) $status);
        }

        return view('panel/leave_types/index', [
            'title'       => 'Jenis Cuti — Tata Kelola',
            'pageHeading' => 'Master Jenis Cuti',
            'activeMenu'  => 'leave_types',
            'leaveTypes'  => $builder->findAll(),
            'filters'     => [
                'q'      => $keyword,
                'status' => $status,
            ],
        ]);
    }

    public function create()
    {
        helper(['url', 'form']);

        return view('panel/leave_types/form', [
            'title'       => 'Tambah Jenis Cuti — Tata Kelola',
            'pageHeading' => 'Tambah Jenis Cuti',
            'activeMenu'  => 'leave_types',
            'mode'        => 'create',
            'leaveType'   => null,
        ]);
    }

    public function store()
    {
        helper(['url', 'form']);

        $rules = [
            'code'                 => 'required|alpha_numeric_punct|min_length[2]|max_length[20]|is_unique[leave_types.code]',
            'name'                 => 'required|min_length[3]|max_length[150]',
            'description'          => 'permit_empty|max_length[500]',
            'max_days_per_request' => 'permit_empty|is_natural_no_zero|less_than_equal_to[366]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $maxDaysRaw = trim((string) $this->request->getPost('max_days_per_request'));
        $model      = new LeaveTypeModel();

        try {
            $model->insert([
                'code'                   => strtoupper(trim((string) $this->request->getPost('code'))),
                'name'                   => trim((string) $this->request->getPost('name')),
                'description'            => $this->nullIfEmpty($this->request->getPost('description')),
                'deducts_annual_balance' => $this->request->getPost('deducts_annual_balance') ? 1 : 0,
                'counts_working_days'    => $this->request->getPost('counts_working_days') ? 1 : 0,
                'requires_attachment'    => $this->request->getPost('requires_attachment') ? 1 : 0,
                'max_days_per_request'   => $maxDaysRaw !== '' ? (int) $maxDaysRaw : null,
                'is_active'              => $this->request->getPost('is_active') ? 1 : 0,
            ]);
        } catch (Throwable $e) {
            log_message('error', 'LeaveType store error: ' . $e->getMessage());

            return redirect()->back()->withInput()
                ->with('error', 'Gagal menyimpan jenis cuti.');
        }

        return redirect()->to(site_url('panel/jenis-cuti'))
            ->with('success', 'Jenis cuti berhasil ditambahkan.');
    }

    public function edit(int $id)
    {
        helper(['url', 'form']);

        $model     = new LeaveTypeModel();
        $leaveType = $model->find($id);

        if (! $leaveType) {
            throw PageNotFoundException::forPageNotFound('Jenis cuti tidak ditemukan.');
        }

        return view('panel/leave_types/form', [
            'title'       => 'Edit Jenis Cuti — Tata Kelola',
            'pageHeading' => 'Edit Jenis Cuti',
            'activeMenu'  => 'leave_types',
            'mode'        => 'edit',
            'leaveType'   => $leaveType,
        ]);
    }

    public function update(int $id)
    {
        helper(['url', 'form']);

        $model    = new LeaveTypeModel();
        $existing = $model->find($id);

        if (! $existing) {
            throw PageNotFoundException::forPageNotFound('Jenis cuti tidak ditemukan.');
        }

        $rules = [
            'code'                 => "required|alpha_numeric_punct|min_length[2]|max_length[20]|is_unique[leave_types.code,id,{$id}]",
            'name'                 => 'required|min_length[3]|max_length[150]',
            'description'          => 'permit_empty|max_length[500]',
            'max_days_per_request' => 'permit_empty|is_natural_no_zero|less_than_equal_to[366]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $maxDaysRaw = trim((string) $this->request->getPost('max_days_per_request'));

        try {
            $model->update($id, [
                'code'                   => strtoupper(trim((string) $this->request->getPost('code'))),
                'name'                   => trim((string) $this->request->getPost('name')),
                'description'            => $this->nullIfEmpty($this->request->getPost('description')),
                'deducts_annual_balance' => $this->request->getPost('deducts_annual_balance') ? 1 : 0,
                'counts_working_days'    => $this->request->getPost('counts_working_days') ? 1 : 0,
                'requires_attachment'    => $this->request->getPost('requires_attachment') ? 1 : 0,
                'max_days_per_request'   => $maxDaysRaw !== '' ? (int) $maxDaysRaw : null,
                'is_active'              => $this->request->getPost('is_active') ? 1 : 0,
            ]);
        } catch (Throwable $e) {
            log_message('error', 'LeaveType update error: ' . $e->getMessage());

            return redirect()->back()->withInput()
                ->with('error', 'Gagal memperbarui jenis cuti.');
        }

        return redirect()->to(site_url('panel/jenis-cuti'))
            ->with('success', 'Jenis cuti berhasil diperbarui.');
    }

    public function delete(int $id)
    {
        $model    = new LeaveTypeModel();
        $existing = $model->find($id);

        if (! $existing) {
            return redirect()->to(site_url('panel/jenis-cuti'))
                ->with('error', 'Jenis cuti tidak ditemukan.');
        }

        try {
            $model->delete($id);
        } catch (Throwable $e) {
            // Jika sudah dipakai pada pengajuan cuti, nonaktifkan saja agar riwayat aman
            $model->update($id, ['is_active' => 0]);

            return redirect()->to(site_url('panel/jenis-cuti'))
                ->with('success', 'Jenis cuti sudah digunakan pada pengajuan sehingga diubah menjadi Nonaktif.');
        }

        return redirect()->to(site_url('panel/jenis-cuti'))
            ->with('success', 'Jenis cuti berhasil dihapus.');
    }

    private function nullIfEmpty(mixed $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed === '' ? null : $trimmed;
    }
}
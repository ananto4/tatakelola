<?php

namespace App\Controllers;

use App\Libraries\AuditLog;
use App\Models\BmnRoomModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;
use Throwable;

class BmnRoomController extends Controller
{
    public function index()
    {
        helper(['url', 'form']);

        $rows = Database::connect()->table('bmn_rooms r')
            ->select('r.*, wu.name AS work_unit_name, pic.full_name AS pic_full_name, pic.front_title AS pic_front_title, pic.back_title AS pic_back_title, pic.nip AS pic_nip, pos.name AS pic_position_name, (SELECT COUNT(*) FROM bmn_assets a WHERE a.room_id = r.id AND a.is_active = 1) AS asset_count')
            ->join('work_units wu', 'wu.id = r.work_unit_id', 'left')
            ->join('employees pic', 'pic.id = r.pic_employee_id', 'left')
            ->join('positions pos', 'pos.id = pic.position_id', 'left')
            ->orderBy('r.is_active', 'DESC')
            ->orderBy('r.name', 'ASC')
            ->get()
            ->getResultArray();

        foreach ($rows as &$row) {
            $row['pic_display_name'] = \App\Models\BmnAssetModel::picDisplayName($row);
        }
        unset($row);

        return view('panel/bmn/rooms_index', [
            'title'       => 'Ruangan BMN — Tata Kelola',
            'pageHeading' => 'Ruangan BMN',
            'activeMenu'  => 'bmn_rooms',
            'rooms'       => $rows,
        ]);
    }

    public function create()
    {
        helper(['url', 'form']);

        return view('panel/bmn/rooms_form', [
            'title'       => 'Tambah Ruangan — Tata Kelola',
            'pageHeading' => 'Tambah Ruangan',
            'activeMenu'  => 'bmn_rooms',
            'mode'        => 'create',
            'room'        => null,
            'employees'   => $this->activeEmployees(),
            'workUnits'   => $this->workUnits(),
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

        // Validasi PIC benar-benar pegawai aktif (bila dipilih).
        if ($data['pic_employee_id'] !== null && ! $this->isActiveEmployee($data['pic_employee_id'])) {
            return redirect()->back()->withInput()
                ->with('errors', ['pic_employee_id' => 'Penanggung jawab ruangan tidak ditemukan atau sudah nonaktif.']);
        }

        try {
            (new BmnRoomModel())->insert($data);
            $id = (int) (new BmnRoomModel())->getInsertID();
        } catch (Throwable $e) {
            log_message('error', 'BmnRoom store error: ' . $e->getMessage());

            return redirect()->back()->withInput()
                ->with('error', 'Gagal menyimpan ruangan.');
        }

        AuditLog::record('bmn.room.create', 'bmn_room', $id, ['name' => $data['name']]);

        return redirect()->to(site_url('panel/bmn/ruangan'))
            ->with('success', 'Ruangan berhasil ditambahkan.');
    }

    public function edit(int $id)
    {
        helper(['url', 'form']);

        $room = (new BmnRoomModel())->find($id);
        if (! $room) {
            throw PageNotFoundException::forPageNotFound('Ruangan tidak ditemukan.');
        }

        return view('panel/bmn/rooms_form', [
            'title'       => 'Edit Ruangan — Tata Kelola',
            'pageHeading' => 'Edit Ruangan',
            'activeMenu'  => 'bmn_rooms',
            'mode'        => 'edit',
            'room'        => $room,
            'employees'   => $this->activeEmployees(),
            'workUnits'   => $this->workUnits(),
        ]);
    }

    public function update(int $id)
    {
        helper(['url', 'form']);

        $model    = new BmnRoomModel();
        $existing = $model->find($id);
        if (! $existing) {
            throw PageNotFoundException::forPageNotFound('Ruangan tidak ditemukan.');
        }

        if (! $this->validate($this->rules(), $this->messages())) {
            return redirect()->back()->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $data = $this->payload();
        if ($data['pic_employee_id'] !== null && ! $this->isActiveEmployee($data['pic_employee_id'])) {
            return redirect()->back()->withInput()
                ->with('errors', ['pic_employee_id' => 'Penanggung jawab ruangan tidak ditemukan atau sudah nonaktif.']);
        }

        try {
            $model->update($id, $data);
        } catch (Throwable $e) {
            log_message('error', 'BmnRoom update error: ' . $e->getMessage());

            return redirect()->back()->withInput()
                ->with('error', 'Gagal memperbarui ruangan.');
        }

        AuditLog::record('bmn.room.update', 'bmn_room', $id, ['name' => $data['name']]);

        return redirect()->to(site_url('panel/bmn/ruangan'))
            ->with('success', 'Ruangan berhasil diperbarui.');
    }

    public function delete(int $id)
    {
        $model    = new BmnRoomModel();
        $existing = $model->find($id);

        if (! $existing) {
            return redirect()->to(site_url('panel/bmn/ruangan'))
                ->with('error', 'Ruangan tidak ditemukan.');
        }

        try {
            // Nonaktifkan bila masih dipakai aset agar riwayat aman;
            // hapus fisik hanya bila benar-benar kosong.
            $count = Database::connect()->table('bmn_assets')->where('room_id', $id)->countAllResults();
            if ($count > 0) {
                $model->update($id, ['is_active' => 0]);

                return redirect()->to(site_url('panel/bmn/ruangan'))
                    ->with('success', 'Ruangan masih dipakai aset sehingga diubah menjadi Nonaktif.');
            }

            $model->delete($id);
        } catch (Throwable $e) {
            log_message('error', 'BmnRoom delete error: ' . $e->getMessage());

            return redirect()->to(site_url('panel/bmn/ruangan'))
                ->with('error', 'Gagal menghapus ruangan.');
        }

        AuditLog::record('bmn.room.delete', 'bmn_room', $id, [
            'name' => (string) ($existing['name'] ?? ''),
        ]);

        return redirect()->to(site_url('panel/bmn/ruangan'))
            ->with('success', 'Ruangan berhasil dihapus.');
    }

    /**
     * @return array<string,string>
     */
    private function rules(): array
    {
        return [
            'name'            => 'required|min_length[2]|max_length[150]',
            'work_unit_id'    => 'permit_empty|is_natural_no_zero',
            'pic_employee_id' => 'permit_empty|is_natural_no_zero',
        ];
    }

    /**
     * @return array<string,array<string,string>>
     */
    private function messages(): array
    {
        return [
            'name' => [
                'required'   => 'Nama ruangan wajib diisi.',
                'min_length' => 'Nama ruangan minimal 2 karakter.',
            ],
            'pic_employee_id' => [
                'is_natural_no_zero' => 'Penanggung jawab ruangan tidak valid.',
            ],
        ];
    }

    /**
     * @return array{name:string,work_unit_id:int|null,pic_employee_id:int|null,is_active:int}
     */
    private function payload(): array
    {
        $wu  = trim((string) $this->request->getPost('work_unit_id'));
        $pic = trim((string) $this->request->getPost('pic_employee_id'));

        return [
            'name'            => trim((string) $this->request->getPost('name')),
            'work_unit_id'    => $wu !== '' ? (int) $wu : null,
            'pic_employee_id' => $pic !== '' ? (int) $pic : null,
            'is_active'       => $this->request->getPost('is_active') ? 1 : 0,
        ];
    }

    private function isActiveEmployee(int $id): bool
    {
        if ($id <= 0) {
            return false;
        }

        return Database::connect()->table('employees')
            ->where('id', $id)
            ->where('is_active', 1)
            ->countAllResults() > 0;
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function activeEmployees(): array
    {
        return Database::connect()->table('employees e')
            ->select('e.id, e.nip, e.full_name, e.front_title, e.back_title, p.name AS position_name')
            ->join('positions p', 'p.id = e.position_id', 'left')
            ->where('e.is_active', 1)
            ->orderBy('e.full_name', 'ASC')
            ->get()
            ->getResultArray();
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function workUnits(): array
    {
        return Database::connect()->table('work_units')
            ->select('id, name')
            ->where('is_active', 1)
            ->orderBy('name', 'ASC')
            ->get()
            ->getResultArray();
    }
}

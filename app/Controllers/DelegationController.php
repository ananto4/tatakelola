<?php

namespace App\Controllers;

use App\Libraries\AuditLog;
use App\Libraries\Delegations;
use App\Models\AuthorityDelegationModel;
use App\Models\EmployeeModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;

/**
 * Plt / Plh dan delegasi wewenang (PPK/PyB). Dibatasi permission delegation.manage.
 *
 * Efek di aplikasi selama delegasi berlaku:
 *  - Pengajuan BARU: atasan langsung otomatis = pelaksana Plt/Plh bila jabatan atasan sedang dijabat sementara.
 *  - Pengajuan yang sedang berjalan: pelaksana (Plt/Plh/delegasi) dapat memberi pertimbangan atau memutuskan
 *    atas nama pejabat yang digantikan, dan melihatnya di antrean persetujuan.
 */
class DelegationController extends Controller
{
    private const PER_PAGE = 50;

    public function index()
    {
        helper(['url']);

        $q      = trim((string) ($this->request->getGet('q') ?? ''));
        $type   = trim((string) ($this->request->getGet('type') ?? ''));
        $status = trim((string) ($this->request->getGet('status') ?? ''));
        $page   = max(1, (int) ($this->request->getGet('page') ?? 1));
        $today  = date('Y-m-d');

        $builder = Database::connect()->table('authority_delegations d')
            ->select("d.*, p.name AS position_name, wu.name AS unit_name,
                      ae.nip AS acting_nip, ae.full_name AS acting_full_name, ae.front_title AS acting_front, ae.back_title AS acting_back,
                      (SELECT he.full_name FROM employees he WHERE he.position_id = d.original_position_id AND he.is_active = 1 ORDER BY he.id LIMIT 1) AS holder_name")
            ->join('positions p', 'p.id = d.original_position_id', 'left')
            ->join('work_units wu', 'wu.id = p.work_unit_id', 'left')
            ->join('employees ae', 'ae.id = d.acting_employee_id', 'left');

        if ($q !== '') {
            $builder->groupStart()
                ->like('p.name', $q)->orLike('ae.full_name', $q)->orLike('ae.nip', $q)->orLike('d.decree_number', $q)
                ->groupEnd();
        }
        if (isset(Delegations::TYPES[$type])) {
            $builder->where('d.acting_type', $type);
        }
        $db = Database::connect();
        switch ($status) {
            case 'running':
                $builder->where('d.is_active', 1)->where('d.start_date <=', $today)->where('d.end_date >=', $today);
                break;
            case 'upcoming':
                $builder->where('d.is_active', 1)->where('d.start_date >', $today);
                break;
            case 'ended':
                $builder->where('d.is_active', 1)->where('d.end_date <', $today);
                break;
            case 'inactive':
                $builder->where('d.is_active', 0);
                break;
        }

        $total = (int) $builder->countAllResults(false);
        $rows  = $builder->orderBy('d.start_date', 'DESC')->orderBy('d.id', 'DESC')
            ->limit(self::PER_PAGE, ($page - 1) * self::PER_PAGE)
            ->get()
            ->getResultArray();

        $empModel = new EmployeeModel();
        foreach ($rows as &$r) {
            $r['acting_display'] = $empModel->formatDisplayName([
                'full_name'   => $r['acting_full_name'],
                'front_title' => $r['acting_front'],
                'back_title'  => $r['acting_back'],
            ]);
            $r['status'] = Delegations::statusOf($r, $today);
        }
        unset($r);

        return view('panel/delegations/index', [
            'title'       => 'Plt / Plh & PPK — Tata Kelola',
            'pageHeading' => 'Plt / Plh & Delegasi Wewenang (PPK)',
            'activeMenu'  => 'delegations',
            'rows'        => $rows,
            'filters'     => ['q' => $q, 'type' => $type, 'status' => $status],
            'types'       => Delegations::TYPES,
            'page'        => $page,
            'pages'       => max(1, (int) ceil($total / self::PER_PAGE)),
            'total'       => $total,
        ]);
    }

    public function create()
    {
        helper(['url', 'form']);

        return view('panel/delegations/form', $this->formData('create', null));
    }

    public function store()
    {
        helper(['url', 'form']);

        if (! $this->validate($this->rules())) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $data = $this->collect();
        if ($err = $this->businessErrors($data, 0)) {
            return redirect()->back()->withInput()->with('error', $err);
        }

        $id = (int) (new AuthorityDelegationModel())->insert($data);
        AuditLog::record('delegation.create', 'delegation', $id, $this->auditSummary($data));

        return redirect()->to(site_url('panel/delegasi'))->with('success', 'Penunjukan berhasil ditambahkan.');
    }

    public function edit(int $id)
    {
        helper(['url', 'form']);

        $row = (new AuthorityDelegationModel())->find($id);
        if (! $row) {
            throw PageNotFoundException::forPageNotFound('Data penunjukan tidak ditemukan.');
        }

        return view('panel/delegations/form', $this->formData('edit', $row));
    }

    public function update(int $id)
    {
        helper(['url', 'form']);

        $model = new AuthorityDelegationModel();
        $row   = $model->find($id);
        if (! $row) {
            throw PageNotFoundException::forPageNotFound('Data penunjukan tidak ditemukan.');
        }

        if (! $this->validate($this->rules())) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $data = $this->collect();
        if ($err = $this->businessErrors($data, $id)) {
            return redirect()->back()->withInput()->with('error', $err);
        }

        $model->update($id, $data);

        $diff = [];
        foreach ($data as $k => $v) {
            $old = $row[$k];
            $old = is_bool($old) ? (int) $old : $old;
            if ((string) $old !== (string) ($v ?? '')) {
                $diff[$k] = ['dari' => $old, 'menjadi' => $v];
            }
        }
        if ($diff !== []) {
            AuditLog::record('delegation.update', 'delegation', $id, $diff);
        }

        return redirect()->to(site_url('panel/delegasi'))->with('success', 'Penunjukan berhasil diperbarui.');
    }

    /** Menghentikan penunjukan tanpa menghapus catatannya. */
    public function deactivate(int $id)
    {
        helper(['url']);

        $model = new AuthorityDelegationModel();
        $row   = $model->find($id);
        if (! $row) {
            return redirect()->to(site_url('panel/delegasi'))->with('error', 'Data penunjukan tidak ditemukan.');
        }

        $model->update($id, ['is_active' => 0]);
        AuditLog::record('delegation.deactivate', 'delegation', $id, ['jenis' => $row['acting_type'], 'jabatan_id' => $row['original_position_id']]);

        return redirect()->to(site_url('panel/delegasi'))->with('success', 'Penunjukan dinonaktifkan. Wewenang pelaksana berhenti seketika.');
    }

    public function delete(int $id)
    {
        helper(['url']);

        $model = new AuthorityDelegationModel();
        $row   = $model->find($id);
        if (! $row) {
            return redirect()->to(site_url('panel/delegasi'))->with('error', 'Data penunjukan tidak ditemukan.');
        }

        $model->delete($id);
        AuditLog::record('delegation.delete', 'delegation', $id, $this->auditSummary($row));

        return redirect()->to(site_url('panel/delegasi'))->with('success', 'Penunjukan dihapus.');
    }

    // ------------------------------------------------------------------

    /**
     * @return array<string,string>
     */
    private function rules(): array
    {
        return [
            'acting_type'          => 'required|in_list[PLT,PLH,DELEGATION]',
            'original_position_id' => 'required|is_natural_no_zero|is_not_unique[positions.id]',
            'acting_employee_id'   => 'required|is_natural_no_zero|is_not_unique[employees.id]',
            'start_date'           => 'required|valid_date[Y-m-d]',
            'end_date'             => 'required|valid_date[Y-m-d]',
            'decree_number'        => 'permit_empty|max_length[150]',
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private function collect(): array
    {
        $post   = $this->request;
        $decree = trim((string) $post->getPost('decree_number'));

        return [
            'acting_type'          => (string) $post->getPost('acting_type'),
            'original_position_id' => (int) $post->getPost('original_position_id'),
            'acting_employee_id'   => (int) $post->getPost('acting_employee_id'),
            'start_date'           => (string) $post->getPost('start_date'),
            'end_date'             => (string) $post->getPost('end_date'),
            'decree_number'        => $decree !== '' ? $decree : null,
            'is_active'            => $post->getPost('is_active') ? 1 : 0,
        ];
    }

    /**
     * @param array<string,mixed> $d
     */
    private function businessErrors(array $d, int $selfId): ?string
    {
        $db = Database::connect();

        if ($d['end_date'] < $d['start_date']) {
            return 'Tanggal berakhir tidak boleh sebelum tanggal mulai.';
        }

        $acting = $db->table('employees')->select('id, is_active, position_id')->where('id', $d['acting_employee_id'])->get()->getRowArray();
        if (! $acting || (int) $acting['is_active'] !== 1) {
            return 'Pegawai pelaksana harus berstatus aktif.';
        }

        if ((int) $acting['position_id'] === $d['original_position_id']) {
            return 'Pelaksana tidak dapat ditunjuk untuk jabatan yang ia duduki sendiri.';
        }

        // Mencegah pemberian wewenang kepada diri sendiri oleh non-admin
        $myEmp = session()->get('employee_id') ? (int) session()->get('employee_id') : null;
        if ($myEmp !== null && $d['acting_employee_id'] === $myEmp && ! in_array('admin', user_roles(), true)) {
            return 'Anda tidak dapat menunjuk diri sendiri sebagai pelaksana atau penerima delegasi.';
        }

        // Tumpang tindih pada jabatan yang sama (hanya penunjukan aktif yang dihitung)
        if ((int) $d['is_active'] === 1) {
            $overlap = $db->table('authority_delegations d')
                ->select('d.acting_type, d.acting_employee_id, d.start_date, d.end_date, e.full_name')
                ->join('employees e', 'e.id = d.acting_employee_id', 'left')
                ->where('d.original_position_id', $d['original_position_id'])
                ->where('d.is_active', 1)
                ->where('d.id !=', $selfId)
                ->where('d.start_date <=', $d['end_date'])
                ->where('d.end_date >=', $d['start_date'])
                ->get()
                ->getResultArray();

            foreach ($overlap as $o) {
                $bothActing = in_array($d['acting_type'], ['PLT', 'PLH'], true) && in_array($o['acting_type'], ['PLT', 'PLH'], true);
                $samePerson = (int) $o['acting_employee_id'] === $d['acting_employee_id'];

                if ($bothActing || $samePerson) {
                    return 'Bertabrakan dengan penunjukan lain pada jabatan ini: ' . (Delegations::TYPES[$o['acting_type']] ?? $o['acting_type'])
                        . ' — ' . ($o['full_name'] ?? '-') . ' (' . $o['start_date'] . ' s/d ' . $o['end_date'] . '). '
                        . 'Hanya satu Plt/Plh yang boleh berlaku pada satu jabatan dalam periode yang sama.';
                }
            }
        }

        return null;
    }

    /**
     * @param array<string,mixed> $d
     * @return array<string,mixed>
     */
    private function auditSummary(array $d): array
    {
        return [
            'jenis'      => $d['acting_type'],
            'jabatan_id' => $d['original_position_id'],
            'pelaksana'  => $d['acting_employee_id'],
            'periode'    => $d['start_date'] . ' s/d ' . $d['end_date'],
            'sk'         => $d['decree_number'] ?? null,
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private function formData(string $mode, ?array $row): array
    {
        $db = Database::connect();

        $positions = $db->table('positions p')
            ->select('p.id, p.name, p.is_active, wu.name AS unit_name,
                      (SELECT e.full_name FROM employees e WHERE e.position_id = p.id AND e.is_active = 1 ORDER BY e.id LIMIT 1) AS holder_name')
            ->join('work_units wu', 'wu.id = p.work_unit_id', 'left')
            ->orderBy('wu.name', 'ASC')->orderBy('p.display_order', 'ASC')->orderBy('p.name', 'ASC')
            ->get()->getResultArray();

        $empModel  = new EmployeeModel();
        $employees = $db->table('employees e')
            ->select('e.id, e.nip, e.full_name, e.front_title, e.back_title, e.is_active, p.name AS position_name')
            ->join('positions p', 'p.id = e.position_id', 'left')
            ->orderBy('e.full_name', 'ASC')
            ->get()->getResultArray();
        foreach ($employees as &$e) {
            $e['display_name'] = $empModel->formatDisplayName($e);
        }
        unset($e);

        return [
            'title'       => ($mode === 'edit' ? 'Edit Penunjukan' : 'Tambah Penunjukan') . ' — Tata Kelola',
            'pageHeading' => $mode === 'edit' ? 'Edit Penunjukan' : 'Tambah Penunjukan Plt / Plh / Delegasi',
            'activeMenu'  => 'delegations',
            'mode'        => $mode,
            'row'         => $row,
            'positions'   => $positions,
            'employees'   => $employees,
            'types'       => Delegations::TYPES,
        ];
    }
}
<?php

namespace App\Controllers;

use App\Libraries\AuditLog;
use App\Libraries\OrgTree;
use App\Models\WorkUnitModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;
use Throwable;

/**
 * Unit kerja (hierarki). Dibatasi permission organization.manage.
 */
class WorkUnitController extends Controller
{
    public function index()
    {
        helper(['url']);

        $db   = Database::connect();
        $rows = $db->query(
            'SELECT wu.*, parent.name AS parent_name,
                    (SELECT COUNT(*) FROM positions p WHERE p.work_unit_id = wu.id) AS position_count,
                    (SELECT COUNT(*) FROM work_units c WHERE c.parent_work_unit_id = wu.id) AS child_count
               FROM work_units wu
               LEFT JOIN work_units parent ON parent.id = wu.parent_work_unit_id
              ORDER BY wu.name ASC'
        )->getResultArray();

        return view('panel/organization/units_index', [
            'title'       => 'Unit Kerja — Tata Kelola',
            'pageHeading' => 'Unit Kerja & Jabatan',
            'activeMenu'  => 'org',
            'tab'         => 'units',
            'units'       => OrgTree::flatten($rows, 'parent_work_unit_id'),
        ]);
    }

    public function create()
    {
        helper(['url', 'form']);

        return view('panel/organization/unit_form', $this->formData('create', null));
    }

    public function store()
    {
        helper(['url', 'form']);

        if (! $this->validate($this->rules(0))) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $parentId = $this->parentFromPost();

        $model = new WorkUnitModel();
        $id    = (int) $model->insert([
            'parent_work_unit_id' => $parentId,
            'code'                => strtoupper(trim((string) $this->request->getPost('code'))),
            'name'                => trim((string) $this->request->getPost('name')),
            'is_active'           => $this->request->getPost('is_active') ? 1 : 0,
        ]);

        AuditLog::record('org.unit.create', 'work_unit', $id, [
            'kode' => strtoupper(trim((string) $this->request->getPost('code'))),
            'nama' => trim((string) $this->request->getPost('name')),
        ]);

        return redirect()->to(site_url('panel/organisasi'))->with('success', 'Unit kerja berhasil ditambahkan.');
    }

    public function edit(int $id)
    {
        helper(['url', 'form']);

        $unit = (new WorkUnitModel())->find($id);
        if (! $unit) {
            throw PageNotFoundException::forPageNotFound('Unit kerja tidak ditemukan.');
        }

        return view('panel/organization/unit_form', $this->formData('edit', $unit));
    }

    public function update(int $id)
    {
        helper(['url', 'form']);

        $model = new WorkUnitModel();
        $unit  = $model->find($id);
        if (! $unit) {
            throw PageNotFoundException::forPageNotFound('Unit kerja tidak ditemukan.');
        }

        if (! $this->validate($this->rules($id))) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $parentId = $this->parentFromPost();

        // Cegah siklus: induk tidak boleh diri sendiri atau salah satu keturunannya
        if ($parentId !== null) {
            $parents = $this->parentMap();
            if ($parentId === $id || in_array($parentId, OrgTree::descendants($parents, $id), true)) {
                return redirect()->back()->withInput()
                    ->with('error', 'Unit induk tidak boleh unit itu sendiri atau salah satu unit di bawahnya.');
            }
        }

        $new = [
            'parent_work_unit_id' => $parentId,
            'code'                => strtoupper(trim((string) $this->request->getPost('code'))),
            'name'                => trim((string) $this->request->getPost('name')),
            'is_active'           => $this->request->getPost('is_active') ? 1 : 0,
        ];

        $model->update($id, $new);

        $diff = [];
        foreach ($new as $k => $v) {
            $old = $unit[$k];
            if ((string) ($old === true ? 1 : ($old === false ? 0 : $old)) !== (string) $v) {
                $diff[$k] = ['dari' => $old, 'menjadi' => $v];
            }
        }
        if ($diff !== []) {
            AuditLog::record('org.unit.update', 'work_unit', $id, $diff);
        }

        return redirect()->to(site_url('panel/organisasi'))->with('success', 'Unit kerja berhasil diperbarui.');
    }

    public function delete(int $id)
    {
        helper(['url']);

        $model = new WorkUnitModel();
        $unit  = $model->find($id);
        if (! $unit) {
            return redirect()->to(site_url('panel/organisasi'))->with('error', 'Unit kerja tidak ditemukan.');
        }

        $db        = Database::connect();
        $children  = (int) $db->table('work_units')->where('parent_work_unit_id', $id)->countAllResults();
        $positions = (int) $db->table('positions')->where('work_unit_id', $id)->countAllResults();

        if ($children > 0 || $positions > 0) {
            $why = [];
            if ($children > 0) {
                $why[] = "{$children} unit di bawahnya";
            }
            if ($positions > 0) {
                $why[] = "{$positions} jabatan";
            }

            return redirect()->to(site_url('panel/organisasi'))
                ->with('error', 'Unit tidak dapat dihapus karena masih memiliki ' . implode(' dan ', $why) . '. Pindahkan atau hapus terlebih dahulu, atau nonaktifkan unit ini.');
        }

        try {
            $model->delete($id);
        } catch (Throwable $e) {
            log_message('error', 'Hapus unit gagal: ' . $e->getMessage());

            return redirect()->to(site_url('panel/organisasi'))
                ->with('error', 'Unit tidak dapat dihapus karena masih dipakai data lain. Nonaktifkan saja.');
        }

        AuditLog::record('org.unit.delete', 'work_unit', $id, ['kode' => $unit['code'], 'nama' => $unit['name']]);

        return redirect()->to(site_url('panel/organisasi'))->with('success', 'Unit kerja dihapus.');
    }

    // ------------------------------------------------------------------

    /**
     * @return array<string,string>
     */
    private function rules(int $ignoreId): array
    {
        return [
            'code'                => "required|min_length[2]|max_length[50]|regex_match[/^[A-Za-z0-9][A-Za-z0-9_\\-]*$/]|is_unique[work_units.code,id,{$ignoreId}]",
            'name'                => 'required|min_length[3]|max_length[255]',
            'parent_work_unit_id' => 'permit_empty|is_natural_no_zero|is_not_unique[work_units.id]',
        ];
    }

    private function parentFromPost(): ?int
    {
        $raw = trim((string) $this->request->getPost('parent_work_unit_id'));

        return $raw !== '' ? (int) $raw : null;
    }

    /**
     * @return array<int,int|null>
     */
    private function parentMap(): array
    {
        $map = [];
        foreach (Database::connect()->table('work_units')->select('id, parent_work_unit_id')->get()->getResultArray() as $r) {
            $map[(int) $r['id']] = $r['parent_work_unit_id'] !== null ? (int) $r['parent_work_unit_id'] : null;
        }

        return $map;
    }

    /**
     * @return array<string,mixed>
     */
    private function formData(string $mode, ?array $unit): array
    {
        $all = Database::connect()->table('work_units')->orderBy('name', 'ASC')->get()->getResultArray();

        // Pilihan induk: semua unit kecuali diri sendiri dan keturunannya
        $exclude = [];
        if ($unit) {
            $exclude = array_merge([(int) $unit['id']], OrgTree::descendants($this->parentMap(), (int) $unit['id']));
        }
        $options = array_values(array_filter(
            OrgTree::flatten($all, 'parent_work_unit_id'),
            static fn ($u) => ! in_array((int) $u['id'], $exclude, true)
        ));

        return [
            'title'       => ($mode === 'edit' ? 'Edit Unit Kerja' : 'Tambah Unit Kerja') . ' — Tata Kelola',
            'pageHeading' => $mode === 'edit' ? 'Edit Unit Kerja' : 'Tambah Unit Kerja',
            'activeMenu'  => 'org',
            'mode'        => $mode,
            'unit'        => $unit,
            'parentOptions' => $options,
        ];
    }
}
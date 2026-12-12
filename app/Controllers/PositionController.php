<?php

namespace App\Controllers;

use App\Libraries\AuditLog;
use App\Libraries\OrgTree;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;
use Throwable;

/**
 * Jabatan (hierarki atasan struktural). Dibatasi permission organization.manage.
 *
 * Catatan: parent_position_id menentukan atasan langsung pada alur persetujuan cuti
 * (atasan = pegawai yang menduduki jabatan induk). Perubahan hanya memengaruhi pengajuan BARU;
 * pengajuan lama menyimpan snapshot atasan.
 */
class PositionController extends Controller
{
    private const PER_PAGE = 50;

    public function index()
    {
        helper(['url']);

        $q      = trim((string) ($this->request->getGet('q') ?? ''));
        $unitId = trim((string) ($this->request->getGet('unit') ?? ''));
        $status = trim((string) ($this->request->getGet('status') ?? ''));
        $page   = max(1, (int) ($this->request->getGet('page') ?? 1));

        $db      = Database::connect();
        $builder = $db->table('positions p')
            ->select('p.*, wu.name AS work_unit_name, parent.name AS parent_name,
                      (SELECT COUNT(*) FROM employees e WHERE e.position_id = p.id) AS employee_count')
            ->join('work_units wu', 'wu.id = p.work_unit_id', 'left')
            ->join('positions parent', 'parent.id = p.parent_position_id', 'left');

        if ($q !== '') {
            $builder->groupStart()->like('p.name', $q)->orLike('p.code', $q)->groupEnd();
        }
        if ($unitId !== '' && ctype_digit($unitId)) {
            $builder->where('p.work_unit_id', (int) $unitId);
        }
        if ($status === '0' || $status === '1') {
            $builder->where('p.is_active', (int) $status);
        }

        $total = (int) $builder->countAllResults(false);

        // Urutan hierarki: jabatan tanpa induk (Ketua) pertama, lalu turunannya
        // berjenjang. Daftar diflatten dari seluruh hasil filter, lalu dipotong
        // sesuai halaman — pagination tetap benar terhadap urutan pohon.
        $allRows = $builder->get()->getResultArray();

        // Di dalam satu induk, saudara kandung mengikuti display_order lalu nama.
        $childrenOf = [];
        foreach ($allRows as $r) {
            $p = ! empty($r['parent_position_id']) ? (int) $r['parent_position_id'] : 0;
            $childrenOf[$p][] = $r;
        }
        foreach ($childrenOf as &$siblings) {
            usort($siblings, static function (array $a, array $b): int {
                $byOrder = (int) ($a['display_order'] ?? 0) <=> (int) ($b['display_order'] ?? 0);
                return $byOrder !== 0 ? $byOrder : strcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
            });
        }
        unset($siblings);

        $byId = [];
        foreach ($allRows as $r) {
            $byId[(int) $r['id']] = $r;
        }

        $ordered = [];
        $walk    = static function (int $parentId, int $depth) use (&$walk, &$ordered, $childrenOf, $byId): void {
            foreach ($childrenOf[$parentId] ?? [] as $child) {
                $id        = (int) $child['id'];
                $ordered[] = $byId[$id] + ['depth' => $depth];
                $walk($id, $depth + 1);
            }
        };
        $walk(0, 0);

        // Node yang hanya terjangkau lewat siklus / induk terfilter: tampilkan
        // di posisi akar relatif agar tidak hilang dari daftar.
        $seen = [];
        foreach ($ordered as $r) {
            $seen[(int) $r['id']] = true;
        }
        foreach ($allRows as $r) {
            if (! isset($seen[(int) $r['id']])) {
                $ordered[] = $r + ['depth' => 0];
                $seen[(int) $r['id']] = true;
            }
        }

        $rows = array_slice($ordered, ($page - 1) * self::PER_PAGE, self::PER_PAGE);

        return view('panel/organization/positions_index', [
            'title'       => 'Jabatan — Tata Kelola',
            'pageHeading' => 'Unit Kerja & Jabatan',
            'activeMenu'  => 'org',
            'tab'         => 'positions',
            'positions'   => $rows,
            'units'       => $db->table('work_units')->orderBy('name', 'ASC')->get()->getResultArray(),
            'filters'     => ['q' => $q, 'unit' => $unitId, 'status' => $status],
            'page'        => $page,
            'pages'       => max(1, (int) ceil($total / self::PER_PAGE)),
            'total'       => $total,
        ]);
    }

    public function create()
    {
        helper(['url', 'form']);

        return view('panel/organization/position_form', $this->formData('create', null));
    }

    public function store()
    {
        helper(['url', 'form']);

        if (! $this->validate($this->rules(0))) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $data = $this->collect();
        if ($err = $this->businessErrors($data, 0)) {
            return redirect()->back()->withInput()->with('error', $err);
        }

        $now = date('Y-m-d H:i:s');
        $db  = Database::connect();
        $db->table('positions')->insert($data + ['created_at' => $now, 'updated_at' => $now]);
        $id = (int) $db->insertID();

        AuditLog::record('org.position.create', 'position', $id, ['kode' => $data['code'], 'nama' => $data['name']]);

        return redirect()->to(site_url('panel/organisasi/jabatan'))->with('success', 'Jabatan berhasil ditambahkan.');
    }

    public function edit(int $id)
    {
        helper(['url', 'form']);

        $position = $this->find($id);
        if (! $position) {
            throw PageNotFoundException::forPageNotFound('Jabatan tidak ditemukan.');
        }

        return view('panel/organization/position_form', $this->formData('edit', $position));
    }

    public function update(int $id)
    {
        helper(['url', 'form']);

        $position = $this->find($id);
        if (! $position) {
            throw PageNotFoundException::forPageNotFound('Jabatan tidak ditemukan.');
        }

        if (! $this->validate($this->rules($id))) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $data = $this->collect();
        if ($err = $this->businessErrors($data, $id)) {
            return redirect()->back()->withInput()->with('error', $err);
        }

        $db = Database::connect();
        $db->table('positions')->where('id', $id)->update($data + ['updated_at' => date('Y-m-d H:i:s')]);

        $diff = [];
        foreach ($data as $k => $v) {
            if ((string) ($position[$k] ?? '') !== (string) ($v ?? '')) {
                $diff[$k] = ['dari' => $position[$k] ?? null, 'menjadi' => $v];
            }
        }
        if ($diff !== []) {
            AuditLog::record('org.position.update', 'position', $id, $diff);
        }

        $msg = 'Jabatan berhasil diperbarui.';
        if ((int) $data['is_active'] === 0 && (int) $position['is_active'] === 1) {
            $emps = (int) $db->table('employees')->where('position_id', $id)->countAllResults();
            if ($emps > 0) {
                $msg .= " Perhatian: masih ada {$emps} pegawai yang menduduki jabatan ini.";
            }
        }

        return redirect()->to(site_url('panel/organisasi/jabatan'))->with('success', $msg);
    }

    public function delete(int $id)
    {
        helper(['url']);

        $position = $this->find($id);
        if (! $position) {
            return redirect()->to(site_url('panel/organisasi/jabatan'))->with('error', 'Jabatan tidak ditemukan.');
        }

        $db   = Database::connect();
        $used = [
            'pegawai'           => (int) $db->table('employees')->where('position_id', $id)->countAllResults(),
            'jabatan di bawahnya' => (int) $db->table('positions')->where('parent_position_id', $id)->countAllResults(),
            'delegasi'          => (int) $db->table('authority_delegations')->where('original_position_id', $id)->countAllResults(),
            'aturan persetujuan' => (int) $db->table('leave_approval_rules')->where('specific_position_id', $id)->countAllResults(),
            'riwayat pengajuan cuti' => (int) $db->table('leave_requests')->where('snapshot_applicant_position_id', $id)->countAllResults(),
        ];
        $blockers = [];
        foreach ($used as $label => $n) {
            if ($n > 0) {
                $blockers[] = "{$n} {$label}";
            }
        }

        if ($blockers !== []) {
            return redirect()->to(site_url('panel/organisasi/jabatan'))
                ->with('error', 'Jabatan tidak dapat dihapus karena masih dipakai: ' . implode(', ', $blockers) . '. Nonaktifkan saja jabatan ini.');
        }

        try {
            $db->table('positions')->where('id', $id)->delete();
        } catch (Throwable $e) {
            log_message('error', 'Hapus jabatan gagal: ' . $e->getMessage());

            return redirect()->to(site_url('panel/organisasi/jabatan'))
                ->with('error', 'Jabatan tidak dapat dihapus karena masih dipakai data lain. Nonaktifkan saja.');
        }

        AuditLog::record('org.position.delete', 'position', $id, ['kode' => $position['code'], 'nama' => $position['name']]);

        return redirect()->to(site_url('panel/organisasi/jabatan'))->with('success', 'Jabatan dihapus.');
    }

    // ------------------------------------------------------------------

    /**
     * @return array<string,mixed>|null
     */
    private function find(int $id): ?array
    {
        return Database::connect()->table('positions')->where('id', $id)->get()->getRowArray() ?: null;
    }

    /**
     * @return array<string,string>
     */
    private function rules(int $ignoreId): array
    {
        return [
            'code'               => "required|min_length[2]|max_length[50]|regex_match[/^[A-Za-z0-9][A-Za-z0-9_\\-]*$/]|is_unique[positions.code,id,{$ignoreId}]",
            'name'               => 'required|min_length[3]|max_length[255]',
            'work_unit_id'       => 'required|is_natural_no_zero|is_not_unique[work_units.id]',
            'parent_position_id' => 'permit_empty|is_natural_no_zero|is_not_unique[positions.id]',
            'echelon_level'      => 'permit_empty|max_length[50]',
            'display_order'      => 'permit_empty|is_natural|less_than[100000]',
            'orgchart_template'  => 'permit_empty|alpha_dash|max_length[50]',
            'orgchart_tags'      => 'permit_empty|max_length[255]',
        ];
    }

    /**
     * Mengumpulkan input form menjadi baris tabel.
     *
     * @return array<string,mixed>
     */
    private function collect(): array
    {
        $post   = $this->request;
        $parent = trim((string) $post->getPost('parent_position_id'));
        $order  = trim((string) $post->getPost('display_order'));

        $tags = [];
        foreach (explode(',', (string) $post->getPost('orgchart_tags')) as $t) {
            $t = strtolower(trim($t));
            if ($t !== '' && preg_match('/^[a-z0-9_\-]{1,30}$/', $t)) {
                $tags[] = $t;
            }
        }
        $tags = array_slice(array_values(array_unique($tags)), 0, 10);

        $echelon  = trim((string) $post->getPost('echelon_level'));
        $template = trim((string) $post->getPost('orgchart_template'));

        return [
            'parent_position_id'          => $parent !== '' ? (int) $parent : null,
            'work_unit_id'                => (int) $post->getPost('work_unit_id'),
            'code'                        => strtoupper(trim((string) $post->getPost('code'))),
            'name'                        => trim((string) $post->getPost('name')),
            'echelon_level'               => $echelon !== '' ? $echelon : null,
            'is_unit_head'                => $post->getPost('is_unit_head') ? 1 : 0,
            'is_delegated_leave_approver' => $post->getPost('is_delegated_leave_approver') ? 1 : 0,
            'display_order'               => $order !== '' ? (int) $order : 0,
            'orgchart_template'           => $template !== '' ? $template : null,
            'orgchart_tags'               => $tags === [] ? null : json_encode($tags),
            'is_active'                   => $post->getPost('is_active') ? 1 : 0,
        ];
    }

    /**
     * Aturan bisnis di luar validasi bentuk. Mengembalikan pesan galat atau null.
     *
     * @param array<string,mixed> $data
     */
    private function businessErrors(array $data, int $selfId): ?string
    {
        $db = Database::connect();

        // Induk tidak boleh diri sendiri / keturunannya (mencegah siklus atasan)
        if ($data['parent_position_id'] !== null && $selfId > 0) {
            $parents = $this->parentMap();
            if ($data['parent_position_id'] === $selfId
                || in_array($data['parent_position_id'], OrgTree::descendants($parents, $selfId), true)
            ) {
                return 'Jabatan atasan tidak boleh jabatan itu sendiri atau salah satu jabatan di bawahnya.';
            }
        }

        // Satu unit hanya memiliki satu pimpinan aktif
        if ((int) $data['is_unit_head'] === 1 && (int) $data['is_active'] === 1) {
            $other = $db->table('positions')
                ->select('name')
                ->where('work_unit_id', $data['work_unit_id'])
                ->where('is_unit_head', 1)
                ->where('is_active', 1)
                ->where('id !=', $selfId)
                ->get()
                ->getRowArray();

            if ($other) {
                return 'Unit kerja ini sudah memiliki pimpinan: ' . $other['name'] . '. Hilangkan tanda pimpinan pada jabatan tersebut terlebih dahulu.';
            }
        }

        return null;
    }

    /**
     * @return array<int,int|null>
     */
    private function parentMap(): array
    {
        $map = [];
        foreach (Database::connect()->table('positions')->select('id, parent_position_id')->get()->getResultArray() as $r) {
            $map[(int) $r['id']] = $r['parent_position_id'] !== null ? (int) $r['parent_position_id'] : null;
        }

        return $map;
    }

    /**
     * @return array<string,mixed>
     */
    private function formData(string $mode, ?array $position): array
    {
        $db = Database::connect();

        $units = $db->table('work_units')->orderBy('name', 'ASC')->get()->getResultArray();

        $exclude = [];
        if ($position) {
            $exclude = array_merge([(int) $position['id']], OrgTree::descendants($this->parentMap(), (int) $position['id']));
        }
        $parents = array_values(array_filter(
            $db->table('positions p')
                ->select('p.id, p.name, p.is_active, wu.name AS work_unit_name')
                ->join('work_units wu', 'wu.id = p.work_unit_id', 'left')
                ->orderBy('wu.name', 'ASC')->orderBy('p.display_order', 'ASC')->orderBy('p.name', 'ASC')
                ->get()->getResultArray(),
            static fn ($p) => ! in_array((int) $p['id'], $exclude, true)
        ));

        $tags = [];
        if ($position && ! empty($position['orgchart_tags'])) {
            $decoded = json_decode((string) $position['orgchart_tags'], true);
            $tags    = is_array($decoded) ? $decoded : [];
        }

        return [
            'title'       => ($mode === 'edit' ? 'Edit Jabatan' : 'Tambah Jabatan') . ' — Tata Kelola',
            'pageHeading' => $mode === 'edit' ? 'Edit Jabatan' : 'Tambah Jabatan',
            'activeMenu'  => 'org',
            'mode'        => $mode,
            'position'    => $position,
            'units'       => $units,
            'parents'     => $parents,
            'tagsText'    => implode(', ', $tags),
        ];
    }
}
<?php

namespace App\Controllers;

use App\Libraries\AuditLog;
use App\Models\TodoModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;
use Throwable;

/**
 * Panel Daftar Tugas (ToDo) personal + delegasi.
 *
 * Satu permission todo.manage untuk semua role. Scope per-baris:
 * pengguna hanya melihat/mengelola tugasnya sendiri (created_by) atau
 * tugas yang ditugaskan ke employee_id-nya (assigned_to_employee_id).
 *
 * Route grup `panel/todos` filter permission:todo.manage.
 * Tugas bertenggat + belum selesai ikut tampil di Kalender Kerja
 * (lihat CalendarEventService::todoEvents()).
 */
class TodoController extends Controller
{
    public function index()
    {
        helper(['url', 'form']);

        $db      = Database::connect();
        $userId  = (int) (session()->get('user_id') ?? 0);
        $empId   = (int) (session()->get('employee_id') ?? 0);
        $q       = trim((string) ($this->request->getGet('q') ?? ''));
        $status  = trim((string) ($this->request->getGet('status') ?? ''));
        $priority = trim((string) ($this->request->getGet('priority') ?? ''));

        // Scope personal: tugas sendiri ATAU ditugaskan ke saya (bisa banyak).
        $builder = $db->table('todos t')
            ->select('t.*')
            ->groupStart()
            ->where('t.created_by', $userId)
            ->orWhere('EXISTS (SELECT 1 FROM todo_assignees ta WHERE ta.todo_id = t.id AND ta.employee_id = ' . ($empId > 0 ? $empId : -1) . ')')
            ->groupEnd();

        if ($q !== '') {
            $builder->like('t.title', $q);
        }
        if ($status === 'open' || $status === 'done') {
            $builder->where('t.is_done', $status === 'done' ? 1 : 0);
        } elseif ($status === 'overdue') {
            $builder->where('t.is_done', 0)
                ->where('t.due_date <', date('Y-m-d'));
        }
        if (in_array($priority, TodoModel::PRIORITIES, true)) {
            $builder->where('t.priority', $priority);
        }

        // Tenggat terdekat dulu; tanpa tenggat di akhir; lalu paling baru.
        $todos = $builder
            ->orderBy('t.is_done', 'ASC')
            ->orderBy('t.due_date IS NULL', 'ASC', false)
            ->orderBy('t.due_date', 'ASC')
            ->orderBy('t.id', 'DESC')
            ->get()->getResultArray();

        $counts = [
            'all'     => 0,
            'open'    => 0,
            'overdue' => 0,
            'done'    => 0,
        ];
        foreach ($db->table('todos')
            ->groupStart()
            ->where('created_by', $userId)
            ->orWhere('EXISTS (SELECT 1 FROM todo_assignees ta WHERE ta.todo_id = todos.id AND ta.employee_id = ' . ($empId > 0 ? $empId : -1) . ')')
            ->groupEnd()
            ->get()->getResultArray() as $row) {
            $counts['all']++;
            if ((int) $row['is_done'] === 1) {
                $counts['done']++;
            } else {
                $counts['open']++;
                if (! empty($row['due_date']) && $row['due_date'] < date('Y-m-d')) {
                    $counts['overdue']++;
                }
            }
        }

        // Nama pegawai penugasan per tugas (multi).
        $assigneeNames = [];
        if ($todos !== []) {
            $todoIds = array_map(static fn ($t) => (int) $t['id'], $todos);
            $assigneeRows = $db->table('todo_assignees ta')
                ->select('ta.todo_id, e.full_name')
                ->join('employees e', 'e.id = ta.employee_id', 'inner')
                ->whereIn('ta.todo_id', $todoIds)
                ->orderBy('e.full_name', 'ASC')
                ->get()->getResultArray();
            foreach ($assigneeRows as $row) {
                $assigneeNames[(int) $row['todo_id']][] = (string) $row['full_name'];
            }
        }

        return view('panel/todos/index', [
            'title'         => 'Daftar Tugas — Tata Kelola',
            'pageHeading'   => 'Daftar Tugas Saya',
            'activeMenu'    => 'todos',
            'todos'         => $todos,
            'assigneeNames' => $assigneeNames,
            'counts'        => $counts,
            'employees'     => $this->assignableEmployees(),
            'filters'       => ['q' => $q, 'status' => $status, 'priority' => $priority],
        ]);
    }

    public function create()
    {
        helper(['url', 'form']);

        return view('panel/todos/form', [
            'title'      => 'Tambah Tugas — Tata Kelola',
            'pageHeading' => 'Tambah Tugas',
            'activeMenu' => 'todos',
            'mode'       => 'create',
            'todo'       => null,
            'employees'  => $this->assignableEmployees(),
        ]);
    }

    public function store()
    {
        helper(['url', 'form']);

        $data    = $this->todoInput();
        $message = $this->validateTodo($data);
        if ($message !== null) {
            return redirect()->back()->withInput()->with('error', $message);
        }

        $db   = Database::connect();
        $now  = date('Y-m-d H:i:s');
        $user = (int) (session()->get('user_id') ?? 0);

        try {
            $db->transStart();
            $db->table('todos')->insert([
                'title'      => $data['title'],
                'notes'      => $data['notes'],
                'due_date'   => $data['due_date'],
                'due_time'   => $data['due_time'],
                'priority'   => $data['priority'],
                'created_by' => $user > 0 ? $user : null,
                'is_done'    => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $todoId = (int) $db->insertID();
            $this->replaceAssignees($todoId, $data['assigned_employee_ids'], $now);
            $db->transComplete();

            if ($db->transStatus() === false) {
                throw new \RuntimeException('Transaksi gagal.');
            }
        } catch (Throwable $e) {
            log_message('error', 'Todo store error: ' . $e->getMessage());

            return redirect()->back()->withInput()->with('error', 'Gagal menyimpan tugas.');
        }

        AuditLog::record('todo.create', 'todo', $todoId, ['title' => $data['title'], 'assignees' => count($data['assigned_employee_ids'])]);

        return redirect()->to(site_url('panel/todos'))
            ->with('success', 'Tugas berhasil dibuat.');
    }

    public function edit(int $id)
    {
        helper(['url', 'form']);

        $todo = $this->findOwned($id);

        // Pre-select daftar penugasan saat ini (child table todo_assignees).
        $assigneeIds = array_map(
            static fn (array $row): int => (int) $row['employee_id'],
            Database::connect()->table('todo_assignees')->where('todo_id', $id)->get()->getResultArray()
        );

        return view('panel/todos/form', [
            'title'       => 'Edit Tugas — Tata Kelola',
            'pageHeading' => 'Edit Tugas',
            'activeMenu'  => 'todos',
            'mode'        => 'edit',
            'todo'        => $todo,
            'employees'   => $this->assignableEmployees(),
            'assigneeIds' => $assigneeIds,
        ]);
    }

    public function update(int $id)
    {
        helper(['url', 'form']);

        $this->findOwned($id);

        $data    = $this->todoInput();
        $message = $this->validateTodo($data);
        if ($message !== null) {
            return redirect()->back()->withInput()->with('error', $message);
        }

        try {
            Database::connect()->transStart();
            Database::connect()->table('todos')->where('id', $id)->update([
                'title'      => $data['title'],
                'notes'      => $data['notes'],
                'due_date'   => $data['due_date'],
                'due_time'   => $data['due_time'],
                'priority'   => $data['priority'],
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            $this->replaceAssignees($id, $data['assigned_employee_ids'], date('Y-m-d H:i:s'));
            Database::connect()->transComplete();

            if (Database::connect()->transStatus() === false) {
                throw new \RuntimeException('Transaksi gagal.');
            }
        } catch (Throwable $e) {
            log_message('error', 'Todo update error: ' . $e->getMessage());

            return redirect()->back()->withInput()->with('error', 'Gagal memperbarui tugas.');
        }

        AuditLog::record('todo.update', 'todo', $id, ['title' => $data['title'], 'assignees' => count($data['assigned_employee_ids'])]);

        return redirect()->to(site_url('panel/todos'))
            ->with('success', 'Tugas berhasil diperbarui.');
    }

    /**
     * Toggle selesai/belum dari index.
     */
    public function toggle(int $id)
    {
        $todo = $this->findOwned($id);
        $done = empty($todo['is_done']) ? 1 : 0;

        Database::connect()->table('todos')->where('id', $id)->update([
            'is_done'      => $done,
            'done_at'      => $done === 1 ? date('Y-m-d H:i:s') : null,
            'updated_at'   => date('Y-m-d H:i:s'),
        ]);

        AuditLog::record($done === 1 ? 'todo.complete' : 'todo.uncomplete', 'todo', $id);

        return redirect()->to(site_url('panel/todos'))
            ->with('success', $done === 1 ? 'Tugas ditandai selesai.' : 'Tugas dibuka kembali.');
    }

    public function delete(int $id)
    {
        $this->findOwned($id);

        try {
            Database::connect()->table('todos')->where('id', $id)->delete();
        } catch (Throwable $e) {
            log_message('error', 'Todo delete error: ' . $e->getMessage());

            return redirect()->to(site_url('panel/todos'))
                ->with('error', 'Gagal menghapus tugas.');
        }

        AuditLog::record('todo.delete', 'todo', $id);

        return redirect()->to(site_url('panel/todos'))
            ->with('success', 'Tugas dihapus.');
    }

    // ------------------------------------------------------------- input & validasi

    /** @return array<string,mixed> */
    private function todoInput(): array
    {
        $post     = $this->request;
        $assigned = $post->getPost('assigned_employee_ids');
        $ids      = is_array($assigned) ? $assigned : ($assigned !== null && $assigned !== '' ? [$assigned] : []);
        $clean    = [];
        foreach ($ids as $id) {
            if (is_numeric($id) && (int) $id > 0) {
                $clean[(int) $id] = true;
            }
        }
        $assignedIds = array_keys($clean);

        $dueDate = $this->dateOrNull($post->getPost('due_date'));
        $dueTime = $this->timeOrNull($post->getPost('due_time'));

        // Tenggat jam hanya bermakna bersama tanggal.
        if ($dueDate === null) {
            $dueTime = null;
        }

        $priority = trim((string) $post->getPost('priority'));
        if (! in_array($priority, TodoModel::PRIORITIES, true)) {
            $priority = TodoModel::PRIORITY_MEDIUM;
        }

        return [
            'title'                 => trim((string) $post->getPost('title')),
            'notes'                 => trim((string) $post->getPost('notes')) !== '' ? trim((string) $post->getPost('notes')) : null,
            'due_date'              => $dueDate,
            'due_time'              => $dueTime,
            'priority'              => $priority,
            'assigned_employee_ids' => $assignedIds,
        ];
    }

    /**
     * Validasi input tugas. Null = sah; string = alasan tolak.
     */
    private function validateTodo(array $data): ?string
    {
        if ($data['title'] === '' || mb_strlen($data['title']) > 255) {
            return 'Judul tugas wajib diisi maksimal 255 karakter.';
        }
        if ($data['notes'] !== null && mb_strlen($data['notes']) > 5000) {
            return 'Catatan tugas maksimal 5000 karakter.';
        }
        if ($data['assigned_employee_ids'] !== []) {
            $valid = Database::connect()->table('employees')
                ->whereIn('id', $data['assigned_employee_ids'])
                ->where('is_active', 1)
                ->countAllResults();
            if ($valid !== count($data['assigned_employee_ids'])) {
                return 'Semua pegawai yang ditugaskan harus valid dan aktif.';
            }
        }

        return null;
    }

    /**
     * Ganti daftar penugasan tugas (full-replace, di dalam transaksi pemanggil).
     *
     * @param list<int> $employeeIds
     */
    private function replaceAssignees(int $todoId, array $employeeIds, string $now): void
    {
        $db = Database::connect();
        $db->table('todo_assignees')->where('todo_id', $todoId)->delete();
        foreach (array_unique($employeeIds) as $employeeId) {
            $db->table('todo_assignees')->insert([
                'todo_id'     => $todoId,
                'employee_id' => (int) $employeeId,
                'created_at'  => $now,
                'updated_at'  => $now,
            ]);
        }
    }

    // ------------------------------------------------------------- helper

    /**
     * Ambil tugas milik pemanggil (created_by ATAU ditugaskan ke employee_id-nya).
     * 404 bila bukan milik pemanggil.
     */
    private function findOwned(int $id): array
    {
        $userId = (int) (session()->get('user_id') ?? 0);
        $empId  = (int) (session()->get('employee_id') ?? 0);

        $row = Database::connect()->table('todos')->where('id', $id)->get()->getRowArray();
        if (! $row) {
            throw PageNotFoundException::forPageNotFound('Tugas tidak ditemukan.');
        }

        $owner = (int) ($row['created_by'] ?? 0) === $userId;
        $assignee = $empId > 0 && Database::connect()->table('todo_assignees')
            ->where('todo_id', $id)
            ->where('employee_id', $empId)
            ->countAllResults() > 0;
        if (! $owner && ! $assignee) {
            throw PageNotFoundException::forPageNotFound('Tugas tidak ditemukan.');
        }

        return $row;
    }

    /** Pegawai aktif untuk pilihan penugasan. @return list<array<string,mixed>> */
    private function assignableEmployees(): array
    {
        return Database::connect()->table('employees')
            ->select('id, full_name')
            ->where('is_active', 1)
            ->orderBy('full_name', 'ASC')
            ->get()->getResultArray();
    }

    private function dateOrNull(mixed $raw): ?string
    {
        $value = trim((string) $raw);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : null;
    }

    private function timeOrNull(mixed $raw): ?string
    {
        $value = trim((string) $raw);
        if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) !== 1) {
            return null;
        }

        return substr($value, 0, 5);
    }
}

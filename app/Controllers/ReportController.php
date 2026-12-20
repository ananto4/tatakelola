<?php

namespace App\Controllers;

use App\Libraries\AuditLog;
use App\Models\ReportFileModel;
use App\Models\ReportRegisterModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;
use Throwable;

/**
 * Panel Register & Tracking Laporan (Pelaporan) — tanpa approval.
 *
 * Satu permission: report.manage (hr_verifier/admin). Isi register laporan
 * wajib satker: judul, kategori teks bebas, periodisitas, tenggat periode
 * berjalan, penanggung jawab opsional, dan status pelacakan
 * belum_disusun → disusun → diserahkan.
 *
 * Saat status ditandai "diserahkan", pengelola dapat mencentang "lanjut ke
 * periode berikutnya": due_date dimajukan sesuai periodisitas (ADVANCE_STEPS)
 * dan status kembali efektif untuk siklus baru — yaitu due_date maju tanpa
 * mengubah status penyerahan periode ini (riwayat waktu penyerahan tersimpan
 * di last_delivered_at). Feed dashboard "Perlu Tindakan Saya" menghitung
 * register yang belum diserahkan dengan tenggat ≤ 7 hari / lampau.
 *
 * Berkas pendukung privat per register (writable/uploads/reports/{id}/) —
 * tiruan pola lampiran SopController.
 */
class ReportController extends Controller
{
    private const FILE_DIR    = 'uploads/reports';
    private const FILE_MAX_KB = 10240;
    private const FILE_MIMES  = [
        'application/pdf',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'image/png',
        'image/jpeg',
        'text/plain',
    ];

    // ------------------------------------------------------------------ daftar

    public function index()
    {
        helper(['url', 'form']);

        $db         = Database::connect();
        $keyword    = trim((string) ($this->request->getGet('q') ?? ''));
        $status     = trim((string) ($this->request->getGet('status') ?? ''));
        $periodicity = trim((string) ($this->request->getGet('periodicity') ?? ''));
        $dueFilter  = trim((string) ($this->request->getGet('due') ?? ''));
        $today      = date('Y-m-d');
        $soon       = date('Y-m-d', strtotime($today . ' +7 days'));

        $builder = $db->table('report_registers r')
            ->select('r.*, e.full_name AS assigned_name')
            ->join('employees e', 'e.id = r.assigned_employee_id', 'left');

        if ($keyword !== '') {
            $builder->groupStart()
                ->like('r.title', $keyword)
                ->orLike('r.category', $keyword)
                ->groupEnd();
        }
        if (in_array($status, ReportRegisterModel::STATUSES, true)) {
            $builder->where('r.status', $status);
        }
        if (in_array($periodicity, ReportRegisterModel::PERIODICITIES, true)) {
            $builder->where('r.periodicity', $periodicity);
        }
        if ($dueFilter === 'segera') {
            $builder->where('r.due_date <=', $soon)
                ->where('r.due_date IS NOT NULL', null, false)
                ->where('r.status !=', ReportRegisterModel::STATUS_DELIVERED);
        } elseif ($dueFilter === 'terlambat') {
            $builder->where('r.due_date <', $today)
                ->where('r.status !=', ReportRegisterModel::STATUS_DELIVERED);
        }

        // Tenggat terdekat dulu (termasuk lampau); tanpa tenggat di akhir.
        $registers = $builder
            ->orderBy('r.due_date IS NULL', 'ASC', false)
            ->orderBy('r.due_date', 'ASC')
            ->orderBy('r.id', 'DESC')
            ->get()->getResultArray();

        $fileCounts = [];
        if ($registers !== []) {
            $rows = $db->table('report_files')
                ->select('report_id, COUNT(*) AS total')
                ->whereIn('report_id', array_map(static fn (array $r): int => (int) $r['id'], $registers))
                ->groupBy('report_id')
                ->get()->getResultArray();
            foreach ($rows as $row) {
                $fileCounts[(int) $row['report_id']] = (int) $row['total'];
            }
        }

        $counts = ['total' => 0, 'overdue' => 0, 'soon' => 0];
        foreach ($registers as $row) {
            $counts['total']++;
            if ((string) ($row['status']) === ReportRegisterModel::STATUS_DELIVERED || $row['due_date'] === null) {
                continue;
            }
            if ((string) $row['due_date'] < $today) {
                $counts['overdue']++;
            } elseif ((string) $row['due_date'] <= $soon) {
                $counts['soon']++;
            }
        }

        return view('panel/reports/index', [
            'title'          => 'Register Laporan — Tata Kelola',
            'pageHeading'    => 'Register & Tracking Laporan',
            'activeMenu'     => 'reports',
            'registers'      => $registers,
            'fileCounts'     => $fileCounts,
            'counts'         => $counts,
            'filters'        => ['q' => $keyword, 'status' => $status, 'periodicity' => $periodicity, 'due' => $dueFilter],
            'statusLabels'   => ReportRegisterModel::STATUS_LABELS,
            'periodicityLabels' => ReportRegisterModel::PERIODICITY_LABELS,
            'today'          => $today,
        ]);
    }

    // ------------------------------------------------------------------ CRUD register

    public function create()
    {
        helper(['url', 'form']);

        return view('panel/reports/form', [
            'title'       => 'Tambah Register Laporan — Tata Kelola',
            'pageHeading' => 'Tambah Register Laporan',
            'activeMenu'  => 'reports',
            'mode'        => 'create',
            'register'    => null,
            'employees'   => $this->assignableEmployees(),
            'periodicityLabels' => ReportRegisterModel::PERIODICITY_LABELS,
        ]);
    }

    public function store()
    {
        helper(['url', 'form']);

        $data    = $this->reportPayload();
        $message = $this->validateReport($data);
        if ($message !== null) {
            return redirect()->back()->withInput()->with('error', $message);
        }

        $user = (int) (session()->get('user_id') ?? 0);
        $data['status']     = ReportRegisterModel::STATUS_PENDING;
        $data['created_by'] = $user > 0 ? $user : null;
        $data['updated_by'] = $user > 0 ? $user : null;

        $model = new ReportRegisterModel();
        $model->insert($data);
        $registerId = (int) $model->getInsertID();

        AuditLog::record('report.create', 'report_register', $registerId, [
            'title'        => $data['title'],
            'periodicity'  => $data['periodicity'],
            'due_date'     => $data['due_date'],
        ]);

        return redirect()->to(site_url('panel/laporan/' . $registerId))
            ->with('success', 'Register laporan berhasil dibuat.');
    }

    public function edit(int $id)
    {
        helper(['url', 'form']);

        $register = $this->findRegister($id);

        return view('panel/reports/form', [
            'title'       => 'Edit Register Laporan — Tata Kelola',
            'pageHeading' => 'Edit Register Laporan',
            'activeMenu'  => 'reports',
            'mode'        => 'edit',
            'register'    => $register,
            'employees'   => $this->assignableEmployees(),
            'periodicityLabels' => ReportRegisterModel::PERIODICITY_LABELS,
        ]);
    }

    public function update(int $id)
    {
        helper(['url', 'form']);

        $register = $this->findRegister($id);
        $data     = $this->reportPayload();
        $message  = $this->validateReport($data);
        if ($message !== null) {
            return redirect()->back()->withInput()->with('error', $message);
        }

        $user = (int) (session()->get('user_id') ?? 0);
        $data['updated_by'] = $user > 0 ? $user : null;

        (new ReportRegisterModel())->update($id, $data);

        AuditLog::record('report.update', 'report_register', $id, [
            'title'       => $data['title'],
            'old_status'  => (string) $register['status'],
        ]);

        return redirect()->to(site_url('panel/laporan/' . $id))
            ->with('success', 'Register laporan diperbarui.');
    }

    public function show(int $id)
    {
        helper(['url', 'form']);

        $register = $this->findShowable($id);

        $files = (new ReportFileModel())
            ->where('report_id', $id)
            ->orderBy('id', 'ASC')
            ->findAll();

        $today = date('Y-m-d');
        $due   = $register['due_date'] !== null ? (string) $register['due_date'] : null;
        $isLate = $due !== null && $due < $today && (string) $register['status'] !== ReportRegisterModel::STATUS_DELIVERED;

        return view('panel/reports/show', [
            'title'       => 'Register Laporan — Tata Kelola',
            'pageHeading' => 'Detail Register Laporan',
            'activeMenu'  => 'reports',
            'register'    => $register,
            'files'       => $files,
            'isLate'      => $isLate,
            'today'       => $today,
            'statusLabels' => ReportRegisterModel::STATUS_LABELS,
            'periodicityLabels' => ReportRegisterModel::PERIODICITY_LABELS,
            'canAdvance'  => isset(ReportRegisterModel::ADVANCE_STEPS[(string) $register['periodicity']]),
        ]);
    }

    /**
     * Perbarui status pelacakan. Transisi bebas (belum_disusun ↔ disusun ↔
     * diserahkan) — alat tracking, bukan alur persetujuan. Saat menandai
     * "diserahkan": last_delivered_at dicatat; bila kotak "lanjut ke periode
     * berikutnya"dicentang DAN periodisitas punya langkah maju, tenggat
     * dipindah ke periode berikutnya dan status kembali ke "belum_disusun"
     * (siklus pelacakan baru mulai otomatis). Insidental tidak dimajukan —
     * hanya diberitahukan.
     */
    public function setStatus(int $id)
    {
        helper(['url']);

        $register = $this->findRegister($id);
        $target   = trim((string) ($this->request->getPost('status') ?? ''));
        if (! in_array($target, ReportRegisterModel::STATUSES, true)) {
            return redirect()->to(site_url('panel/laporan/' . $id))->with('error', 'Status tujuan tidak valid.');
        }

        $user    = (int) (session()->get('user_id') ?? 0);
        $now     = date('Y-m-d H:i:s');
        $advance = (string) ($this->request->getPost('advance_period') ?? '') === '1';
        $nextDue = null;

        if ($target === ReportRegisterModel::STATUS_DELIVERED && $advance) {
            $nextDue = ReportRegisterModel::advanceDue(
                (string) $register['periodicity'],
                $register['due_date'] !== null ? (string) $register['due_date'] : null
            );
        }

        // Penyerahan + maju periode → siklus baru: status kembali belum_disusun.
        $finalStatus = ($target === ReportRegisterModel::STATUS_DELIVERED && $nextDue !== null)
            ? ReportRegisterModel::STATUS_PENDING
            : $target;

        $update = [
            'status'     => $finalStatus,
            'updated_by' => $user > 0 ? $user : null,
            'updated_at' => $now,
        ];
        if ($target === ReportRegisterModel::STATUS_DELIVERED) {
            $update['last_delivered_at'] = $now;
        }
        if ($nextDue !== null) {
            $update['due_date'] = $nextDue;
        }

        (new ReportRegisterModel())->update($id, $update);

        AuditLog::record('report.status', 'report_register', $id, [
            'title'    => (string) $register['title'],
            'from'     => (string) $register['status'],
            'to'       => $finalStatus,
            'delivered'=> $target === ReportRegisterModel::STATUS_DELIVERED,
            'advanced' => $nextDue,
        ]);

        $flash = 'Status diperbarui menjadi "' . ReportRegisterModel::STATUS_LABELS[$finalStatus] . '".';
        if ($nextDue !== null) {
            $flash .= ' Periode diserahkan; tenggat maju ke periode berikutnya: ' . $nextDue . '.';
        } elseif ($target === ReportRegisterModel::STATUS_DELIVERED && $advance) {
            $flash .= ' Periodisitas insidental tidak memiliki periode berulang — tenggat tidak dimajukan.';
        }

        return redirect()->to(site_url('panel/laporan/' . $id))
            ->with('success', $flash);
    }

    public function delete(int $id)
    {
        helper(['url']);

        $register = $this->findRegister($id);

        // Unlink berkas di disk; baris report_files ikut terhapus oleh FK CASCADE.
        $files = (new ReportFileModel())->where('report_id', $id)->findAll();
        foreach ($files as $file) {
            $full = $this->fileFullPath($file);
            if ($full !== null) {
                @unlink($full);
            }
        }

        (new ReportRegisterModel())->delete($id);

        AuditLog::record('report.delete', 'report_register', $id, ['title' => (string) $register['title']]);

        return redirect()->to(site_url('panel/laporan'))
            ->with('success', 'Register laporan beserta berkasnya dihapus.');
    }

    // ------------------------------------------------------------------ berkas pendukung

    public function storeFile(int $id)
    {
        helper(['url']);

        $this->findRegister($id);

        $file = $this->request->getFile('berkas');
        if ($file === null || ! $file->isValid() || $file->hasMoved()) {
            return redirect()->to(site_url('panel/laporan/' . $id . '#berkas'))->with('error', 'Berkas tidak valid atau belum dipilih.');
        }
        if ($file->getSizeByUnit('kb') > self::FILE_MAX_KB) {
            return redirect()->to(site_url('panel/laporan/' . $id . '#berkas'))->with('error', 'Ukuran berkas melebihi 10 MB.');
        }
        $mime = (string) $file->getMimeType();
        if (! in_array($mime, self::FILE_MIMES, true)) {
            return redirect()->to(site_url('panel/laporan/' . $id . '#berkas'))
                ->with('error', 'Format berkas tidak diizinkan. Gunakan PDF, Word, Excel, gambar, atau teks.');
        }

        $label    = trim((string) ($this->request->getPost('label') ?? ''));
        $origName = (string) $file->getClientName();
        if ($label === '') {
            $label = $origName !== '' ? $origName : 'Berkas pendukung';
        }
        if (mb_strlen($label) > 150) {
            $label = mb_substr($label, 0, 150);
        }

        $targetDir = WRITEPATH . self::FILE_DIR . '/' . $id;
        if (! is_dir($targetDir)) {
            @mkdir($targetDir, 0755, true);
        }
        $newName = $file->getRandomName();

        try {
            $file->move($targetDir, $newName);
        } catch (Throwable $e) {
            log_message('error', 'Report file move error: ' . $e->getMessage());

            return redirect()->to(site_url('panel/laporan/' . $id . '#berkas'))->with('error', 'Gagal menyimpan berkas.');
        }

        $session = session();
        $model   = new ReportFileModel();
        try {
            $model->insert([
                'report_id'           => $id,
                'label'               => $label,
                'file_name_asli'      => $origName,
                'file_path'           => self::FILE_DIR . '/' . $id . '/' . $newName,
                'mime_type'           => $mime,
                'file_size_bytes'     => (int) $file->getSize(),
                'uploaded_by_user_id' => $session->get('user_id') ? (int) $session->get('user_id') : null,
                'uploaded_by_name'    => trim((string) ($session->get('user_name') ?? '')) ?: null,
            ]);
            $fileId = (int) $model->getInsertID();
        } catch (Throwable $e) {
            @unlink($targetDir . '/' . $newName);
            log_message('error', 'Report file insert error: ' . $e->getMessage());

            return redirect()->to(site_url('panel/laporan/' . $id . '#berkas'))->with('error', 'Gagal mencatat berkas.');
        }

        AuditLog::record('report.file.upload', 'report_file', $fileId, ['report_id' => $id, 'label' => $label]);

        return redirect()->to(site_url('panel/laporan/' . $id . '#berkas'))
            ->with('success', 'Berkas pendukung berhasil diunggah.');
    }

    public function deleteFile(int $id, int $fileId)
    {
        helper(['url']);

        $this->findRegister($id);
        $file = (new ReportFileModel())->where('report_id', $id)->find($fileId);
        if (! $file) {
            throw PageNotFoundException::forPageNotFound('Berkas tidak ditemukan.');
        }

        $full = $this->fileFullPath($file);
        if ($full !== null) {
            @unlink($full);
        }
        (new ReportFileModel())->delete($fileId);

        AuditLog::record('report.file.delete', 'report_register', $id, ['file_id' => $fileId, 'label' => (string) $file['label']]);

        return redirect()->to(site_url('panel/laporan/' . $id . '#berkas'))->with('success', 'Berkas dihapus.');
    }

    public function downloadFile(int $id, int $fileId)
    {
        helper(['url']);

        $this->findRegister($id);
        $file = (new ReportFileModel())->where('report_id', $id)->find($fileId);
        if (! $file) {
            throw PageNotFoundException::forPageNotFound('Berkas tidak ditemukan.');
        }

        $full = $this->fileFullPath($file);
        if ($full === null) {
            throw PageNotFoundException::forPageNotFound('Berkas tidak tersedia.');
        }

        AuditLog::record('report.file.download', 'report_file', $fileId, ['report_id' => $id]);

        $mime = trim((string) ($file['mime_type'] ?? '')) !== ''
            ? (string) $file['mime_type']
            : (mime_content_type($full) ?: 'application/octet-stream');

        return $this->response
            ->setHeader('Content-Type', $mime)
            ->setHeader('Content-Disposition', 'attachment; filename="' . $this->safeFilename((string) ($file['file_name_asli'] ?? 'berkas')) . '"')
            ->setHeader('Content-Length', (string) filesize($full))
            ->setHeader('Cache-Control', 'private, no-store')
            ->setBody((string) file_get_contents($full));
    }

    // ------------------------------------------------------------------ helper

    private function findRegister(int $id): array
    {
        $register = (new ReportRegisterModel())->find($id);
        if (! $register) {
            throw PageNotFoundException::forPageNotFound('Register laporan tidak ditemukan.');
        }

        return $this->withAssigneeName($register);
    }

    private function findShowable(int $id): array
    {
        // Raw builder dengan alias eksplisit (pola index) — Model->join()+alias
        // tidak resolves karena FROM model memakai nama tabel tanpa alias.
        $row = Database::connect()->table('report_registers r')
            ->select('r.*, e.full_name AS assigned_name')
            ->join('employees e', 'e.id = r.assigned_employee_id', 'left')
            ->where('r.id', $id)
            ->get()->getRowArray();
        if ($row === null) {
            throw PageNotFoundException::forPageNotFound('Register laporan tidak ditemukan.');
        }

        return $row;
    }

    /** Nama penanggung jawab untuk tampilan (null → null, aman untuk model tanpajoin). */
    private function withAssigneeName(array $register): array
    {
        if (array_key_exists('assigned_name', $register)) {
            return $register;
        }
        $empId = $register['assigned_employee_id'] !== null ? (int) $register['assigned_employee_id'] : 0;
        $register['assigned_name'] = null;
        if ($empId > 0) {
            $row = Database::connect()->table('employees')->select('full_name')->where('id', $empId)->get()->getRowArray();
            $register['assigned_name'] = $row !== null ? (string) $row['full_name'] : null;
        }

        return $register;
    }

    private function reportPayload(): array
    {
        $post     = $this->request;
        $assigned = (int) ($post->getPost('assigned_employee_id') ?? 0);

        return [
            'title'                => trim((string) $post->getPost('title')),
            'category'             => $this->nullIfEmpty($post->getPost('category')),
            'periodicity'          => strtolower(trim((string) $post->getPost('periodicity'))) ?: 'bulanan',
            'due_date'             => $this->dateOrNull($post->getPost('due_date')),
            'assigned_employee_id' => $assigned > 0 ? $assigned : null,
            'notes'                => $this->nullIfEmpty($post->getPost('notes')),
        ];
    }

    /** Pesan error pertama, atau null bila payload valid. */
    private function validateReport(array $data): ?string
    {
        if ($data['title'] === '') {
            return 'Judul laporan wajib diisi.';
        }
        if (mb_strlen($data['title']) > 255) {
            return 'Judul laporan maksimal 255 karakter.';
        }
        if ($data['category'] !== null && mb_strlen($data['category']) > 100) {
            return 'Kategori/jenis laporan maksimal 100 karakter.';
        }
        if (! in_array($data['periodicity'], ReportRegisterModel::PERIODICITIES, true)) {
            return 'Periodisitas tidak valid.';
        }
        if ($data['notes'] !== null && mb_strlen($data['notes']) > 20000) {
            return 'Catatan terlalu panjang (maksimal ±20.000 karakter).';
        }
        if ($data['assigned_employee_id'] !== null) {
            $valid = Database::connect()->table('employees')
                ->where('id', (int) $data['assigned_employee_id'])
                ->where('is_active', 1)
                ->countAllResults();
            if ($valid !== 1) {
                return 'Pegawai penanggung jawab tidak valid atau tidak aktif.';
            }
        }

        return null;
    }

    /** Pegawai aktif untuk pilihan penanggung jawab. @return list<array<string,mixed>> */
    private function assignableEmployees(): array
    {
        return Database::connect()->table('employees')
            ->select('id, full_name')
            ->where('is_active', 1)
            ->orderBy('full_name', 'ASC')
            ->get()->getResultArray();
    }

    private function nullIfEmpty(mixed $value): ?string
    {
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function dateOrNull(mixed $value): ?string
    {
        $trimmed = trim((string) $value);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) === 1 ? $trimmed : null;
    }

    /** Path absolut berkas hanya bila berada di bawah writable/uploads/reports/. */
    private function fileFullPath(array $file): ?string
    {
        $rel = trim((string) ($file['file_path'] ?? ''));
        if ($rel === '' || ! str_starts_with($rel, self::FILE_DIR . '/')) {
            return null;
        }
        $full = WRITEPATH . $rel;

        return is_file($full) ? $full : null;
    }

    private function safeFilename(string $name): string
    {
        $clean = preg_replace('/[^A-Za-z0-9._-]+/', '_', $name) ?? 'berkas';

        return $clean !== '' ? $clean : 'berkas';
    }
}

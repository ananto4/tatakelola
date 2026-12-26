<?php

namespace App\Controllers;

use App\Libraries\AttendanceService;
use App\Libraries\AuditLog;
use App\Libraries\Delegations;
use App\Libraries\ExitPermitDocx;
use App\Libraries\ExitPermitPdf;
use App\Libraries\Notifier;
use App\Models\EmployeeModel;
use App\Models\OfficeExitPermitModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;
use Throwable;

/**
 * Izin Keluar Kantor — versi rencana (tanpa actual keluar/kembali).
 *
 * Alur: form baru langsung diajukan (pending_supervisor, tanpa nomor; notifikasi
 * terkirim saat simpan) → diputuskan atasan langsung (approved/rejected) →
 * batal oleh pemilik. Status 'draft' tetap ada untuk data lama/edit.
 * Izin keluar tidak memakai nomor surat.
 * Izin "sementara" wajib jam kembali rencana; "pulang_awal" tanpa jam
 * kembali dan membuat check-out tidak ditandai pulang awal.
 *
 * Permission grup route: exitpermit.request,exitpermit.approve,
 * exitpermit.report (OR). Aksi mengelola dicek ulang di controller:
 * - pengajuan: hanya pemilik (atau pemegang hr.admin.manage bila membuat atas nama)
 * - keputusan: hanya snapshot supervisor / Plt-Plh penggantinya (+approver bila berhak)
 * - pantau/rekap: exitpermit.report
 */
class ExitPermitController extends Controller
{
    private const STATUSES = ['draft', 'pending_supervisor', 'approved', 'rejected', 'cancelled'];
    private const CATEGORIES = ['pribadi', 'dinas_lokal', 'lainnya'];
    private const TYPES = ['sementara', 'pulang_awal'];

    /* ------------------------------------------------------------------
     | Daftar & pantau
     * ------------------------------------------------------------------ */

    public function index()
    {
        helper(['url']);

        $db         = Database::connect();
        $employeeId = $this->employeeId();
        $status     = trim((string) ($this->request->getGet('status') ?? ''));
        $month      = trim((string) ($this->request->getGet('month') ?? ''));

        $builder = $db->table('office_exit_permits p')
            ->select('p.*')
            ->orderBy('p.id', 'DESC');

        $canReport = can('exitpermit.report');
        $canApprove = can('exitpermit.approve');

        if (! $canReport) {
            // Pegawai biasa: milik sendiri + yang menunggu keputusan saya.
            $builder->groupStart();
            if ($employeeId) {
                $builder->where('p.employee_id', $employeeId);
            } else {
                $builder->where('1 = 0', null, false);
            }
            if ($canApprove && $employeeId) {
                $ids = $this->myOfficialIds($employeeId);
                $builder->orWhereIn('p.snapshot_supervisor_employee_id', $ids);
            }
            $builder->groupEnd();
        }

        if ($status !== '' && in_array($status, self::STATUSES, true)) {
            $builder->where('p.status', $status);
        }
        if ($month !== '' && preg_match('/\A\d{4}-\d{2}\z/', $month)) {
            $builder->like('p.exit_date', $month, 'after');
        }

        $permits = $builder->get()->getResultArray();

        return view('panel/exit-permits/index', [
            'title'       => 'Izin Keluar Kantor — Tata Kelola',
            'pageHeading' => 'Izin Keluar Kantor',
            'activeMenu'  => 'exit_permits',
            'permits'     => $permits,
            'statusFilter' => $status,
            'monthFilter'  => $month,
            'canReport'    => $canReport,
            'canApprove'   => $canApprove,
        ]);
    }

    /**
     * Antrean persetujuan atasan: hanya izin berstatus pending_supervisor
     * yang benar-benar bisa diputus pengguna saat ini (definisi yang sama
     * dengan canDecidePermit() + helper pending_exit_permits_count()):
     *   - bukan milik sendiri,
     *   - snapshot supervisor = saya (termasuk Plt/Plh), atau
     *   - pemegang exitpermit.approve.
     * Diurutkan exit_date + exit_time menaik agar yang jadwal keluarnya
     * paling dekat berada di paling atas.
     */
    public function approvals()
    {
        helper(['url']);

        $db         = Database::connect();
        $employeeId = $this->employeeId();
        $canApprove = can('exitpermit.approve');

        if ($employeeId === null && ! $canApprove) {
            return redirect()->to(site_url('panel/izin-keluar'))
                ->with('error', 'Anda tidak berhak membuka antrean persetujuan izin keluar.');
        }

        $ids = $employeeId !== null ? $this->myOfficialIds($employeeId) : [0];

        $builder = $db->table('office_exit_permits p')
            ->select('p.*')
            ->where('p.status', 'pending_supervisor')
            ->orderBy('p.exit_date', 'ASC')
            ->orderBy('p.exit_time', 'ASC')
            ->orderBy('p.id', 'ASC');

        // Izin milik sendiri tidak pernah masuk antrean (tidak boleh
        // memutus izin sendiri — sama seperti canDecidePermit()).
        if ($employeeId !== null) {
            $builder->where('p.employee_id !=', $employeeId);
        }

        $builder->groupStart()
            ->whereIn('p.snapshot_supervisor_employee_id', $ids);
        if ($canApprove) {
            $builder->orWhere('1 = 1', null, false);
        }
        $builder->groupEnd();

        $permits = $builder->get()->getResultArray();

        // Badge sidebar dihitung dari definisi yang sama
        // (pending_exit_permits_count) agar angka dan isi daftar konsisten.
        helper(['approval']);
        $pendingCount = pending_exit_permits_count();

        /* --------------------------------------------------------------
         | Tab: 'pending' (antrean) | 'riwayat' (sudah saya putuskan)
         * -------------------------------------------------------------- */
        $tab = (string) ($this->request->getGet('tab') ?? 'pending');
        if ($tab !== 'riwayat') {
            $tab = 'pending';
        }

        // Riwayat persetujuan = izin yang sudah diputus oleh saya
        // (decided_by_employee_id = saya) beserta yang kemudian dibatalkan
        // pemilik setelah diputus, agar jejak keputusan tidak hilang.
        $historyQuery = static function () use ($db, $employeeId, $canApprove) {
            $b = $db->table('office_exit_permits p')
                ->whereIn('p.status', ['approved', 'rejected', 'cancelled'])
                ->where('p.decided_by_employee_id IS NOT NULL', null, false);

            if ($employeeId !== null) {
                $b->where('p.decided_by_employee_id', $employeeId);
            } elseif (! $canApprove) {
                $b->where('1 = 0', null, false);
            }

            return $b;
        };

        $perPage       = 10;
        $page          = max(1, (int) ($this->request->getGet('page') ?? 1));
        $historyTotal  = $historyQuery()->countAllResults(false);
        $historyPages  = max(1, (int) ceil($historyTotal / $perPage));
        if ($page > $historyPages) {
            $page = $historyPages;
        }
        $offset = ($page - 1) * $perPage;

        $history = $historyQuery()
            ->select('p.*')
            ->orderBy('p.decided_at', 'DESC')
            ->orderBy('p.id', 'DESC')
            ->limit($perPage, $offset)
            ->get()->getResultArray();

        return view('panel/exit-permits/approvals', [
            'title'        => 'Persetujuan Izin Keluar — Tata Kelola',
            'pageHeading'  => 'Persetujuan Izin Keluar Kantor',
            'activeMenu'   => 'exit_permits_approvals',
            'permits'      => $permits,
            'pendingCount' => $pendingCount,
            'tab'          => $tab,
            'history'      => $history,
            'historyTotal' => $historyTotal,
            'page'         => $page,
            'historyPages' => $historyPages,
            'perPage'      => $perPage,
        ]);
    }

    public function monitor()
    {
        helper(['url']);

        if (! can('exitpermit.report')) {
            return redirect()->to(site_url('panel/izin-keluar'))
                ->with('error', 'Anda tidak berhak membuka layar pantau izin keluar.');
        }

        $date  = trim((string) ($this->request->getGet('date') ?? date('Y-m-d')));
        if (! preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $date)) {
            $date = date('Y-m-d');
        }

        $db = Database::connect();

        $approved = $db->table('office_exit_permits')
            ->where('exit_date', $date)
            ->where('status', 'approved')
            ->orderBy('exit_time', 'ASC')
            ->get()->getResultArray();

        $pending = $db->table('office_exit_permits')
            ->where('exit_date', $date)
            ->where('status', 'pending_supervisor')
            ->orderBy('exit_time', 'ASC')
            ->get()->getResultArray();

        return view('panel/exit-permits/monitor', [
            'title'       => 'Pantau Izin Keluar — Tata Kelola',
            'pageHeading' => 'Pantau Izin Keluar',
            'activeMenu'  => 'exit_permits_monitor',
            'date'        => $date,
            'nowTime'     => date('H:i:s'),
            'approved'    => $approved,
            'pending'     => $pending,
        ]);
    }

    public function reportCsv()
    {
        helper(['url']);

        if (! can('exitpermit.report')) {
            return redirect()->to(site_url('panel/izin-keluar'))
                ->with('error', 'Anda tidak berhak mengunduh rekap izin keluar.');
        }

        $month = trim((string) ($this->request->getGet('month') ?? date('Y-m')));
        if (! preg_match('/\A\d{4}-\d{2}\z/', $month)) {
            $month = date('Y-m');
        }

        $rows = Database::connect()->table('office_exit_permits')
            ->where('SUBSTRING(exit_date,1,7)', $month)
            ->orderBy('exit_date', 'ASC')->orderBy('exit_time', 'ASC')
            ->get()->getResultArray();

        $labels = OfficeExitPermitModel::statusLabels();
        $cats   = OfficeExitPermitModel::categoryLabels();
        $types  = OfficeExitPermitModel::typeLabels();

        $out = fopen('php://temp', 'r+b');
        fputcsv($out, ['Pegawai', 'NIP', 'Unit', 'Tanggal', 'Jam Keluar', 'Jam Kembali Rencana', 'Jenis', 'Keperluan', 'Tujuan', 'Alasan', 'Status', 'Atasan'], ';');
        foreach ($rows as $r) {
            fputcsv($out, [
                $r['snapshot_employee_name'] ?? '',
                $r['snapshot_employee_nip'] ?? '',
                $r['snapshot_work_unit_name'] ?? '',
                $r['exit_date'] ?? '',
                substr((string) ($r['exit_time'] ?? ''), 0, 5),
                substr((string) ($r['expected_return_time'] ?? ''), 0, 5),
                $types[$r['type'] ?? ''] ?? ($r['type'] ?? ''),
                $cats[$r['category'] ?? ''] ?? ($r['category'] ?? ''),
                $r['destination'] ?? '',
                $r['reason'] ?? '',
                $labels[$r['status'] ?? ''] ?? ($r['status'] ?? ''),
                $r['snapshot_supervisor_name'] ?? '',
            ], ';');
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return $this->response
            ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="rekap-izin-keluar-' . $month . '.csv"')
            ->setBody("\xEF\xBB\xBF" . (string) $csv);
    }

    /* ------------------------------------------------------------------
     | Pembuatan & pengajuan
     * ------------------------------------------------------------------ */

    public function create()
    {
        helper(['url', 'form']);

        $employeeId = $this->employeeId();
        if (! $employeeId && ! can('hr.admin.manage')) {
            return redirect()->to(site_url('panel/izin-keluar'))
                ->with('error', 'Akun Anda belum terhubung ke data pegawai.');
        }

        return view('panel/exit-permits/form', [
            'title'       => 'Ajukan Izin Keluar — Tata Kelola',
            'pageHeading' => 'Ajukan Izin Keluar Kantor',
            'activeMenu'  => 'exit_permits_create',
            'permit'      => null,
            'pejabatList' => $this->activeEmployees($employeeId),
            'autoSupervisorName' => $this->autoSupervisorName($employeeId),
            'canManageOthers' => can('hr.admin.manage'),
        ]);
    }

    public function store()
    {
        helper(['url', 'form']);

        $data = $this->validatePayload(true);
        if ($data === null) {
            return redirect()->back()->withInput()
                ->with('error', (string) session()->getFlashdata('permit_error') ?: 'Periksa kembali isian izin keluar.');
        }

        $employeeId = $this->employeeId();
        $targetId   = (int) ($data['employee_id'] ?? $employeeId ?? 0);
        if ($targetId <= 0) {
            return redirect()->back()->withInput()
                ->with('error', 'Akun Anda belum terhubung ke data pegawai.');
        }
        if ($targetId !== $employeeId && ! can('hr.admin.manage')) {
            return redirect()->back()->withInput()
                ->with('error', 'Anda hanya dapat membuat izin keluar untuk diri sendiri.');
        }

        $snapshots = $this->buildSnapshots($targetId, $data['supervisor_employee_id'] ?? null);

        // Langsung diajukan setelah form disimpan: cek cuti & tumpang-tindih
        // (logika sama dengan submit()) sebelum menyimpan.
        $leave = (new AttendanceService())->leaveStatusToday($targetId, $data['exit_date']);
        if (! empty($leave['on_leave'])) {
            return redirect()->back()->withInput()
                ->with('error', 'Pegawai sedang cuti disetujui pada tanggal izin. Izin keluar tidak diperlukan.');
        }
        if ($this->overlapsApproved($targetId, $data['exit_date'], $data['exit_time'], $data['expected_return_time'] ?? null, 0)) {
            return redirect()->back()->withInput()
                ->with('error', 'Jendela waktu bertumpang-tindih dengan izin keluar lain yang sudah disetujui pada tanggal yang sama.');
        }

        $model = new OfficeExitPermitModel();
        $id = $model->insert([
            'employee_id'                     => $targetId,
            'snapshot_employee_name'          => $snapshots['employee_name'],
            'snapshot_employee_nip'           => $snapshots['employee_nip'],
            'snapshot_position_name'          => $snapshots['position_name'],
            'snapshot_work_unit_name'         => $snapshots['work_unit_name'],
            'snapshot_supervisor_employee_id' => $snapshots['supervisor_employee_id'],
            'snapshot_supervisor_name'        => $snapshots['supervisor_name'],
            'snapshot_supervisor_nip'         => $snapshots['supervisor_nip'],
            'category'                        => $data['category'],
            'type'                            => $data['type'],
            'reason'                          => $data['reason'],
            'destination'                     => $data['destination'],
            'exit_date'                       => $data['exit_date'],
            'exit_time'                       => $data['exit_time'],
            'expected_return_time'            => $data['expected_return_time'],
            'status'                          => 'pending_supervisor',
            'submitted_at'                    => date('Y-m-d H:i:s'),
        ], true);

        AuditLog::record('exitpermit.create', 'office_exit_permit', (int) $id, [
            'employee_id' => $targetId,
            'exit_date'   => $data['exit_date'],
        ]);
        AuditLog::record('exitpermit.submit', 'office_exit_permit', (int) $id, ['via' => 'form_langsung']);

        // Notifikasi ke atasan (snapshot) / pemegang exitpermit.report.
        $permitForNotify = $this->findPermit((int) $id);
        if ($permitForNotify !== null) {
            $this->notifySubmitted($permitForNotify, (int) $id);
        }

        return redirect()->to(site_url('panel/izin-keluar/' . (int) $id))
            ->with('success', 'Izin keluar berhasil diajukan dan menunggu persetujuan atasan.');
    }

    public function edit(int $id)
    {
        helper(['url', 'form']);

        $permit = $this->findPermit($id);
        if (! $permit) {
            throw PageNotFoundException::forPageNotFound('Izin keluar tidak ditemukan.');
        }
        if (! $this->canEditPermit($permit)) {
            return redirect()->to(site_url('panel/izin-keluar/' . $id))
                ->with('error', 'Izin yang sudah diajukan/diputuskan tidak dapat diubah.');
        }

        return view('panel/exit-permits/form', [
            'title'       => 'Ubah Izin Keluar — Tata Kelola',
            'pageHeading' => 'Ubah Izin Keluar Kantor',
            'activeMenu'  => 'exit_permits',
            'permit'      => $permit,
            'pejabatList' => $this->activeEmployees((int) $permit['employee_id']),
            'autoSupervisorName' => $this->autoSupervisorName((int) $permit['employee_id']),
            'canManageOthers' => can('hr.admin.manage'),
        ]);
    }

    public function update(int $id)
    {
        helper(['url', 'form']);

        $permit = $this->findPermit($id);
        if (! $permit) {
            throw PageNotFoundException::forPageNotFound('Izin keluar tidak ditemukan.');
        }
        if (! $this->canEditPermit($permit)) {
            return redirect()->to(site_url('panel/izin-keluar/' . $id))
                ->with('error', 'Izin yang sudah diajukan/diputuskan tidak dapat diubah.');
        }

        $data = $this->validatePayload(false, $id);
        if ($data === null) {
            return redirect()->back()->withInput()
                ->with('error', (string) session()->getFlashdata('permit_error') ?: 'Periksa kembali isian izin keluar.');
        }

        $snapshots = $this->buildSnapshots((int) $permit['employee_id'], $data['supervisor_employee_id'] ?? null);
        (new OfficeExitPermitModel())->update($id, [
            'snapshot_supervisor_employee_id' => $snapshots['supervisor_employee_id'],
            'snapshot_supervisor_name'        => $snapshots['supervisor_name'],
            'snapshot_supervisor_nip'         => $snapshots['supervisor_nip'],
            'category'                        => $data['category'],
            'type'                            => $data['type'],
            'reason'                          => $data['reason'],
            'destination'                     => $data['destination'],
            'exit_date'                       => $data['exit_date'],
            'exit_time'                       => $data['exit_time'],
            'expected_return_time'            => $data['expected_return_time'],
        ]);

        AuditLog::record('exitpermit.update', 'office_exit_permit', $id, []);

        return redirect()->to(site_url('panel/izin-keluar/' . $id))
            ->with('success', 'Izin keluar berhasil diperbarui.');
    }

    public function destroy(int $id)
    {
        helper(['url']);

        $permit = $this->findPermit($id);
        if (! $permit) {
            throw PageNotFoundException::forPageNotFound('Izin keluar tidak ditemukan.');
        }
        if (! $this->canEditPermit($permit)) {
            return redirect()->to(site_url('panel/izin-keluar/' . $id))
                ->with('error', 'Hanya draft yang dapat dihapus. Izin yang sudah diajukan harus dibatalkan.');
        }

        (new OfficeExitPermitModel())->delete($id);
        AuditLog::record('exitpermit.delete', 'office_exit_permit', $id, []);

        return redirect()->to(site_url('panel/izin-keluar'))
            ->with('success', 'Draft izin keluar berhasil dihapus.');
    }

    public function submit(int $id)
    {
        helper(['url', 'form']);

        $permit = $this->findPermit($id);
        if (! $permit) {
            throw PageNotFoundException::forPageNotFound('Izin keluar tidak ditemukan.');
        }
        if (! $this->canViewPermit($permit)) {
            return redirect()->to(site_url('panel/izin-keluar'))
                ->with('error', 'Anda tidak berhak mengajukan izin ini.');
        }
        if ((string) ($permit['status'] ?? '') !== 'draft') {
            return redirect()->to(site_url('panel/izin-keluar/' . $id))
                ->with('error', 'Hanya draft yang dapat diajukan.');
        }
        if ($this->overlapsApproved((int) $permit['employee_id'], (string) $permit['exit_date'], (string) $permit['exit_time'], $permit['expected_return_time'] ?? null, $id)) {
            return redirect()->to(site_url('panel/izin-keluar/' . $id))
                ->with('error', 'Jendela waktu bertumpang-tindih dengan izin keluar lain yang sudah disetujui pada tanggal yang sama.');
        }

        $leave = (new AttendanceService())->leaveStatusToday((int) $permit['employee_id'], (string) $permit['exit_date']);
        if (! empty($leave['on_leave'])) {
            return redirect()->to(site_url('panel/izin-keluar/' . $id))
                ->with('error', 'Pegawai sedang cuti disetujui pada tanggal izin. Izin keluar tidak diperlukan.');
        }

        $db = Database::connect();
        $db->transStart();
        try {
            $update = [
                'status'       => 'pending_supervisor',
                'submitted_at' => date('Y-m-d H:i:s'),
                'updated_at'   => date('Y-m-d H:i:s'),
            ];

            $db->table('office_exit_permits')
                ->where('id', $id)->where('status', 'draft')
                ->update($update);
            if ($db->affectedRows() !== 1) {
                throw new \RuntimeException('Status izin sudah berubah. Muat ulang halaman lalu coba lagi.');
            }
            $db->transComplete();
            if ($db->transStatus() === false) {
                throw new \RuntimeException('Transaksi pengajuan gagal.');
            }
        } catch (Throwable $e) {
            return redirect()->to(site_url('panel/izin-keluar/' . $id))
                ->with('error', 'Gagal mengajukan izin keluar: ' . $e->getMessage());
        }

        AuditLog::record('exitpermit.submit', 'office_exit_permit', $id, []);

        // Notifikasi ke atasan (snapshot); tanpa atasan → pemegang exitpermit.report.
        $this->notifySubmitted($permit, $id);

        return redirect()->to(site_url('panel/izin-keluar/' . $id))
            ->with('success', 'Izin keluar berhasil diajukan dan menunggu persetujuan atasan.');
    }

    /* ------------------------------------------------------------------
     | Keputusan atasan & pembatalan
     * ------------------------------------------------------------------ */

    public function decide(int $id)
    {
        helper(['url', 'form']);

        $decision = trim((string) ($this->request->getPost('decision') ?? ''));
        $note     = trim((string) ($this->request->getPost('decision_note') ?? ''));
        if (! in_array($decision, ['approved', 'rejected'], true)) {
            return redirect()->back()->withInput()
                ->with('error', 'Keputusan tidak valid.');
        }
        if ($decision === 'rejected' && $note === '') {
            return redirect()->back()->withInput()
                ->with('error', 'Catatan/alasan wajib diisi apabila menolak izin keluar.');
        }

        $permit = $this->findPermit($id);
        if (! $permit) {
            throw PageNotFoundException::forPageNotFound('Izin keluar tidak ditemukan.');
        }
        if (! $this->canDecidePermit($permit)) {
            return redirect()->to(site_url('panel/izin-keluar'))
                ->with('error', 'Anda tidak memiliki wewenang untuk memutus izin ini.');
        }
        if ((string) ($permit['status'] ?? '') !== 'pending_supervisor') {
            return redirect()->to(site_url('panel/izin-keluar/' . $id))
                ->with('error', 'Izin ini sudah diputus atau tidak sedang menunggu persetujuan.');
        }
        if ($decision === 'approved'
            && $this->overlapsApproved((int) $permit['employee_id'], (string) $permit['exit_date'], (string) $permit['exit_time'], $permit['expected_return_time'] ?? null, $id)) {
            return redirect()->to(site_url('panel/izin-keluar/' . $id))
                ->with('error', 'Jendela waktu bertumpang-tindih dengan izin keluar lain yang sudah disetujui pada tanggal yang sama.');
        }

        $employeeId = $this->employeeId();
        $db = Database::connect();
        $db->transStart();
        try {
            $fields = [
                'status'                   => $decision,
                'decided_at'               => date('Y-m-d H:i:s'),
                'decided_by_employee_id'   => $employeeId,
                'decision_note'            => $note !== '' ? $note : null,
                'updated_at'               => date('Y-m-d H:i:s'),
            ];
            if ($decision === 'approved' && trim((string) ($permit['verify_token'] ?? '')) === '') {
                $fields['verify_token'] = $this->newVerifyToken();
            }

            $db->table('office_exit_permits')
                ->where('id', $id)->where('status', 'pending_supervisor')
                ->update($fields);
            if ($db->affectedRows() !== 1) {
                $db->transRollback();
                return redirect()->to(site_url('panel/izin-keluar/' . $id))
                    ->with('error', 'Status izin sudah berubah. Muat ulang halaman lalu coba lagi.');
            }
            $db->transComplete();
            if ($db->transStatus() === false) {
                throw new \RuntimeException('Transaksi keputusan gagal.');
            }
        } catch (Throwable $e) {
            return redirect()->back()->withInput()
                ->with('error', 'Terjadi kesalahan saat menyimpan keputusan: ' . $e->getMessage());
        }

        AuditLog::record('exitpermit.decide', 'office_exit_permit', $id, [
            'decision' => $decision,
        ]);

        try {
            $actorId  = session()->get('user_id') ? (int) session()->get('user_id') : null;
            $label    = $decision === 'approved' ? 'Disetujui' : 'Ditolak';
            $bodyText = 'Izin keluar ' . mb_strtolower($label)
                . ($note !== '' ? '. Catatan: ' . mb_substr($note, 0, 200) : '.');
            Notifier::notifyEmployees(
                [(int) $permit['employee_id']],
                'exitpermit.decided',
                'Izin keluar ' . mb_strtolower($label),
                $bodyText,
                Notifier::relativePath(site_url('panel/izin-keluar/' . $id)),
                $actorId,
                ['exit_permit_id' => $id]
            );
        } catch (Throwable $e) {
            log_message('warning', 'Notifikasi exitpermit.decided gagal: ' . $e->getMessage());
        }

        // Bila putusan dilakukan dari antrean persetujuan, kembali ke
        // antrean agar atasan langsung bisa memproses berikutnya.
        $fromApprovals = trim((string) ($this->request->getPost('from_approvals') ?? '')) === '1';
        $target        = $fromApprovals
            ? site_url('panel/izin-keluar/persetujuan')
            : site_url('panel/izin-keluar/' . $id);

        return redirect()->to($target)
            ->with('success', 'Izin keluar berhasil ' . ($decision === 'approved' ? 'disetujui.' : 'ditolak.'));
    }

    public function cancel(int $id)
    {
        helper(['url', 'form']);

        $permit = $this->findPermit($id);
        if (! $permit) {
            throw PageNotFoundException::forPageNotFound('Izin keluar tidak ditemukan.');
        }

        $employeeId = $this->employeeId();
        $isOwner    = $employeeId !== null && (int) $permit['employee_id'] === $employeeId;
        if (! $isOwner && ! can('hr.admin.manage')) {
            return redirect()->to(site_url('panel/izin-keluar/' . $id))
                ->with('error', 'Hanya pemilik yang dapat membatalkan izin ini.');
        }

        $status = (string) ($permit['status'] ?? '');
        $now    = date('Y-m-d H:i:s');
        $start  = (string) $permit['exit_date'] . ' ' . (string) $permit['exit_time'];

        $allowed = false;
        if ($status === 'draft' || $status === 'pending_supervisor') {
            $allowed = true;
        } elseif ($status === 'approved' && $now < $start) {
            $allowed = true;
        }
        if (! $allowed) {
            return redirect()->to(site_url('panel/izin-keluar/' . $id))
                ->with('error', 'Izin dengan status/jadwal ini tidak dapat dibatalkan.');
        }

        $reason = trim((string) ($this->request->getPost('cancel_reason') ?? ''));
        if ($reason === '') {
            $reason = 'Dibatalkan oleh ' . ($isOwner ? 'pemilik' : 'pengelola');
        }

        $db = Database::connect();
        $db->transStart();
        try {
            $db->table('office_exit_permits')->where('id', $id)->where('status', $status)
                ->update([
                    'status'                    => 'cancelled',
                    'cancelled_at'              => $now,
                    'cancelled_by_employee_id'  => $employeeId,
                    'cancel_reason'             => mb_substr($reason, 0, 500),
                    'updated_at'                => $now,
                ]);
            if ($db->affectedRows() !== 1) {
                $db->transRollback();
                return redirect()->to(site_url('panel/izin-keluar/' . $id))
                    ->with('error', 'Status izin sudah berubah. Muat ulang halaman lalu coba lagi.');
            }
            $db->transComplete();
        } catch (Throwable $e) {
            return redirect()->to(site_url('panel/izin-keluar/' . $id))
                ->with('error', 'Terjadi kesalahan saat membatalkan izin: ' . $e->getMessage());
        }

        AuditLog::record('exitpermit.cancel', 'office_exit_permit', $id, ['reason' => $reason]);

        try {
            $supId = (int) ($permit['snapshot_supervisor_employee_id'] ?? 0);
            if ($supId > 0 && $supId !== $employeeId) {
                Notifier::notifyEmployees([$supId], 'exitpermit.cancelled', 'Izin keluar dibatalkan',
                    'Izin keluar dibatalkan. Alasan: ' . mb_substr($reason, 0, 200),
                    Notifier::relativePath(site_url('panel/izin-keluar/' . $id)),
                    session()->get('user_id') ? (int) session()->get('user_id') : null,
                    ['exit_permit_id' => $id]);
            }
        } catch (Throwable $e) {
            log_message('warning', 'Notifikasi exitpermit.cancelled gagal: ' . $e->getMessage());
        }

        return redirect()->to(site_url('panel/izin-keluar/' . $id))
            ->with('success', 'Izin keluar berhasil dibatalkan.');
    }

    /* ------------------------------------------------------------------
     | Detail & cetak
     * ------------------------------------------------------------------ */

    public function show(int $id)
    {
        helper(['url']);

        $permit = $this->findPermit($id);
        if (! $permit) {
            throw PageNotFoundException::forPageNotFound('Izin keluar tidak ditemukan.');
        }
        if (! $this->canViewPermit($permit)) {
            return redirect()->to(site_url('panel/izin-keluar'))
                ->with('error', 'Anda tidak berhak melihat izin keluar ini.');
        }

        $employeeId = $this->employeeId();
        $isOwner    = $employeeId !== null && (int) $permit['employee_id'] === $employeeId;
        $status     = (string) ($permit['status'] ?? '');
        $now        = date('Y-m-d H:i:s');
        $start      = (string) $permit['exit_date'] . ' ' . (string) $permit['exit_time'];
        $canManage  = can('hr.admin.manage');

        $canCancel = ($isOwner || $canManage) && ($status === 'draft' || $status === 'pending_supervisor'
            || ($status === 'approved' && $now < $start));

        return view('panel/exit-permits/show', [
            'title'       => 'Detail Izin Keluar — Tata Kelola',
            'pageHeading' => 'Detail Izin Keluar Kantor',
            'activeMenu'  => 'exit_permits',
            'permit'      => $permit,
            'canDecide'   => $this->canDecidePermit($permit),
            'canCancel'   => $canCancel,
            'canEdit'     => $this->canEditPermit($permit),
            'fromApprovals' => trim((string) ($this->request->getGet('from') ?? '')) === 'approvals',
        ]);
    }

    public function permitPdf(int $id)
    {
        helper(['url']);

        $permit = $this->findPermit($id);
        if (! $permit) {
            throw PageNotFoundException::forPageNotFound('Izin keluar tidak ditemukan.');
        }
        if (! $this->canViewPermit($permit)) {
            return redirect()->to(site_url('panel/izin-keluar'))
                ->with('error', 'Anda tidak berhak mencetak izin keluar ini.');
        }
        if ((string) ($permit['status'] ?? '') !== 'approved') {
            return redirect()->to(site_url('panel/izin-keluar/' . $id))
                ->with('error', 'Surat izin hanya dapat dicetak setelah disetujui atasan.');
        }

        // QR verifikasi: token dibuat sekali (permanen) bila belum ada.
        if (trim((string) ($permit['verify_token'] ?? '')) === '') {
            $token = $this->newVerifyToken();
            Database::connect()->table('office_exit_permits')->where('id', $id)
                ->where('status', 'approved')->update(['verify_token' => $token]);
            $permit['verify_token'] = $token;
        }

        $result = (new ExitPermitPdf())->render($permit, $this->institutionData());

        if (! $result['isPdf']) {
            // Dompdf tidak tersedia di hosting: halaman cetak browser
            // (tekan Cetak / Simpan PDF di halamannya) menggantikan PDF.
            return $this->response
                ->setContentType('text/html; charset=UTF-8')
                ->setHeader('Cache-Control', 'private, no-store')
                ->setBody($result['output']);
        }

        return $this->response
            ->setContentType('application/pdf')
            ->setHeader('Content-Disposition', 'inline; filename="izin-keluar-' . $id . '.pdf"')
            ->setBody($result['output']);
    }

    public function permitWord(int $id)
    {
        helper(['url']);

        $permit = $this->findPermit($id);
        if (! $permit) {
            throw PageNotFoundException::forPageNotFound('Izin keluar tidak ditemukan.');
        }
        if (! $this->canViewPermit($permit)) {
            return redirect()->to(site_url('panel/izin-keluar'))
                ->with('error', 'Anda tidak berhak mencetak izin keluar ini.');
        }
        if ((string) ($permit['status'] ?? '') !== 'approved') {
            return redirect()->to(site_url('panel/izin-keluar/' . $id))
                ->with('error', 'Surat izin hanya dapat dicetak setelah disetujui atasan.');
        }

        $bytes = (new ExitPermitDocx())->build($permit, $this->institutionData());

        return $this->response
            ->setContentType('application/vnd.openxmlformats-officedocument.wordprocessingml.document')
            ->setHeader('Content-Disposition', 'attachment; filename="izin-keluar-' . $id . '.docx"')
            ->setBody($bytes);
    }

    /* ------------------------------------------------------------------
     | Helper izin
     * ------------------------------------------------------------------ */

    private function employeeId(): ?int
    {
        $id = session()->get('employee_id');
        return $id ? (int) $id : null;
    }

    /** UUID v4 untuk QR verifikasi publik (pola BmnController::newToken()). */
    private function newVerifyToken(): string
    {
        if (function_exists('random_bytes')) {
            try {
                $bytes = random_bytes(16);
                $bytes[6] = chr(ord($bytes[6]) & 0x0f | 0x40);
                $bytes[8] = chr(ord($bytes[8]) & 0x3f | 0x80);
                $hex = bin2hex($bytes);

                return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20, 12);
            } catch (Throwable $e) {
                log_message('warning', 'random_bytes gagal untuk verify token izin keluar: ' . $e->getMessage());
            }
        }

        return sprintf('%08x-%04x-%04x-%04x-%04x%08x', mt_rand(), mt_rand(0, 0xffff), mt_rand(0, 0x0fff) | 0x4000, mt_rand(0, 0x3fff) | 0x8000, mt_rand(0, 0xffff), mt_rand());
    }

    /** Kirim notifikasi pengajuan izin keluar ke atasan (snapshot) atau pemegang exitpermit.report. */
    private function notifySubmitted(array $permit, int $id): void
    {
        try {
            $actorId = session()->get('user_id') ? (int) session()->get('user_id') : null;
            $url     = Notifier::relativePath(site_url('panel/izin-keluar/' . $id));
            $nama    = trim((string) ($permit['snapshot_employee_name'] ?? 'Pegawai'));
            $supId   = (int) ($permit['snapshot_supervisor_employee_id'] ?? 0);
            if ($supId > 0) {
                Notifier::notifyEmployees([$supId], 'exitpermit.submitted', 'Izin keluar menunggu persetujuan',
                    $nama . ' mengajukan izin keluar pada ' . $permit['exit_date'] . ' pukul ' . substr((string) $permit['exit_time'], 0, 5) . '. Mohon keputusan Anda.',
                    $url, $actorId, ['exit_permit_id' => $id]);
            } else {
                Notifier::notifyPermissionHolders('exitpermit.report', 'exitpermit.submitted', 'Izin keluar menunggu persetujuan',
                    $nama . ' mengajukan izin keluar pada ' . $permit['exit_date'] . ' pukul ' . substr((string) $permit['exit_time'], 0, 5) . '. Mohon keputusan atasan terkait.',
                    $url, $actorId, ['exit_permit_id' => $id]);
            }
        } catch (Throwable $e) {
            log_message('warning', 'Notifikasi exitpermit.submitted gagal: ' . $e->getMessage());
        }
    }

    /** @param array<string,mixed> $permit */
    private function findPermit(int $id): ?array
    {
        $row = Database::connect()->table('office_exit_permits')->where('id', $id)->get()->getRowArray();
        return $row ?: null;
    }

    /** @param array<string,mixed> $permit */
    private function canViewPermit(array $permit): bool
    {
        if (can('exitpermit.report')) {
            return true;
        }
        $employeeId = $this->employeeId();
        if ($employeeId === null) {
            return false;
        }
        if ((int) ($permit['employee_id'] ?? 0) === $employeeId) {
            return true;
        }
        return in_array((int) ($permit['snapshot_supervisor_employee_id'] ?? 0), $this->myOfficialIds($employeeId), true);
    }

    /** @param array<string,mixed> $permit */
    private function canEditPermit(array $permit): bool
    {
        if ((string) ($permit['status'] ?? '') !== 'draft') {
            return false;
        }
        $employeeId = $this->employeeId();
        return ($employeeId !== null && (int) ($permit['employee_id'] ?? 0) === $employeeId)
            || can('exitpermit.report');
    }

    /** @param array<string,mixed> $permit */
    private function canDecidePermit(array $permit): bool
    {
        if ((string) ($permit['status'] ?? '') !== 'pending_supervisor') {
            return false;
        }
        $employeeId = $this->employeeId();
        if ($employeeId === null) {
            return can('exitpermit.approve');
        }
        // Tidak boleh memutus izin sendiri.
        if ((int) ($permit['employee_id'] ?? 0) === $employeeId) {
            return false;
        }
        $isSupervisor = in_array((int) ($permit['snapshot_supervisor_employee_id'] ?? 0), $this->myOfficialIds($employeeId), true);
        return $isSupervisor || can('exitpermit.approve');
    }

    /** @return list<int> */
    private function myOfficialIds(int $employeeId): array
    {
        return array_merge([$employeeId], Delegations::activeActingFor($employeeId));
    }

    private function overlapsApproved(int $employeeId, string $date, string $exitTime, ?string $returnTime, int $excludeId): bool
    {
        $rows = Database::connect()->table('office_exit_permits')
            ->where('employee_id', $employeeId)
            ->where('exit_date', $date)
            ->where('status', 'approved')
            ->where('id !=', $excludeId)
            ->get()->getResultArray();

        $a1 = strtotime($date . ' ' . $exitTime);
        $a2 = $returnTime ? strtotime($date . ' ' . $returnTime) : strtotime($date . ' 23:59:59');
        if ($a1 === false || $a2 === false) {
            return false;
        }

        foreach ($rows as $r) {
            $b1 = strtotime($date . ' ' . (string) $r['exit_time']);
            $b2 = ! empty($r['expected_return_time'])
                ? strtotime($date . ' ' . (string) $r['expected_return_time'])
                : strtotime($date . ' 23:59:59');
            if ($b1 === false || $b2 === false) {
                continue;
            }
            if ($a1 < $b2 && $b1 < $a2) {
                return true;
            }
        }
        return false;
    }

    /**
     * @return array<string,mixed>|null payload tervalidasi, atau null bila gagal
     *         (pesan disimpan di flashdata 'permit_error')
     */
    private function validatePayload(bool $isCreate, ?int $excludeId = null): ?array
    {
        $fail = static function (string $msg): ?array {
            session()->setFlashdata('permit_error', $msg);
            return null;
        };

        $category = trim((string) ($this->request->getPost('category') ?? 'pribadi'));
        $type     = trim((string) ($this->request->getPost('type') ?? 'sementara'));
        $reason   = trim((string) ($this->request->getPost('reason') ?? ''));
        $destRaw  = trim((string) ($this->request->getPost('destination') ?? ''));
        $exitDate = trim((string) ($this->request->getPost('exit_date') ?? ''));
        $exitTime = trim((string) ($this->request->getPost('exit_time') ?? ''));
        $retTime  = trim((string) ($this->request->getPost('expected_return_time') ?? ''));

        if (! in_array($category, self::CATEGORIES, true)) {
            return $fail('Kategori keperluan tidak valid.');
        }
        if (! in_array($type, self::TYPES, true)) {
            return $fail('Jenis izin tidak valid.');
        }
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 1000) {
            return $fail('Alasan wajib diisi (5–1000 karakter).');
        }
        if (! preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $exitDate) || strtotime($exitDate) === false) {
            return $fail('Tanggal izin tidak valid.');
        }
        $exitTimeNorm = $this->normalizeTime($exitTime);
        if ($exitTimeNorm === null) {
            return $fail('Jam keluar tidak valid. Gunakan format HH:MM.');
        }
        $retNorm = null;
        if ($type === 'sementara') {
            $retNorm = $this->normalizeTime($retTime);
            if ($retNorm === null) {
                return $fail('Jam kembali rencana wajib untuk izin keluar sementara.');
            }
            if ($retNorm <= $exitTimeNorm) {
                return $fail('Jam kembali rencana harus setelah jam keluar.');
            }
        } elseif ($retTime !== '') {
            // Pulang awal: jam kembali diabaikan (disimpan NULL).
            $retNorm = null;
        }

        $supId = $this->request->getPost('supervisor_emp_id') ? (int) $this->request->getPost('supervisor_emp_id') : null;
        $empIdPost = $this->request->getPost('employee_id') ? (int) $this->request->getPost('employee_id') : null;

        return [
            'category'                => $category,
            'type'                    => $type,
            'reason'                  => $reason,
            'destination'             => $destRaw !== '' ? mb_substr($destRaw, 0, 255) : null,
            'exit_date'               => $exitDate,
            'exit_time'               => $exitTimeNorm,
            'expected_return_time'    => $retNorm,
            'supervisor_employee_id'  => $supId,
            'employee_id'             => $empIdPost,
        ];
    }

    private function normalizeTime(string $v): ?string
    {
        $v = trim($v);
        if (preg_match('/\A([01]\d|2[0-3]):([0-5]\d)\z/', $v)) {
            return $v . ':00';
        }
        if (preg_match('/\A([01]\d|2[0-3]):([0-5]\d):([0-5]\d)\z/', $v)) {
            return $v;
        }
        return null;
    }

    /**
     * Snapshot pegawai + atasan. Atasan kosong → struktur jabatan (Plt/Plh).
     *
     * @return array<string,mixed>
     */
    private function buildSnapshots(int $employeeId, ?int $supEmpId): array
    {
        $db       = Database::connect();
        $empModel = new EmployeeModel();

        $empRow = $db->table('employees e')
            ->select('e.*, p.name AS position_name, p.parent_position_id, wu.name AS work_unit_name')
            ->join('positions p', 'p.id = e.position_id', 'left')
            ->join('work_units wu', 'wu.id = p.work_unit_id', 'left')
            ->where('e.id', $employeeId)
            ->get()->getRowArray();

        $supervisorRow = null;
        if ($supEmpId) {
            $supervisorRow = $db->table('employees')->where('id', $supEmpId)->get()->getRowArray();
        } elseif (! empty($empRow['parent_position_id'])) {
            $supervisorRow = Delegations::holderOfPosition((int) $empRow['parent_position_id']);
        }

        // Pemeriksaan cuti disetujui dilakukan saat pengajuan (submit),
        // bukan saat draft dibuat, agar draft tetap bisa disimpan lebih awal.
        $onLeave = false;

        return [
            'employee_name'           => $empRow ? $empModel->formatDisplayName($empRow) : 'Pegawai',
            'employee_nip'            => $empRow['nip'] ?? null,
            'position_name'           => $empRow['position_name'] ?? null,
            'work_unit_name'          => $empRow['work_unit_name'] ?? null,
            'supervisor_employee_id'  => $supervisorRow ? (int) $supervisorRow['id'] : null,
            'supervisor_name'         => $supervisorRow ? $empModel->formatDisplayName($supervisorRow) : null,
            'supervisor_nip'          => $supervisorRow['nip'] ?? null,
            'on_leave_today'          => $onLeave,
        ];
    }

    /** @return list<array<string,mixed>> */
    private function activeEmployees(?int $excludeId): array
    {
        $db       = Database::connect();
        $empModel = new EmployeeModel();
        $q = $db->table('employees e')
            ->select('e.id, e.nip, e.full_name, e.front_title, e.back_title, p.name AS position_name')
            ->join('positions p', 'p.id = e.position_id', 'left')
            ->where('e.is_active', 1);
        if ($excludeId) {
            $q->where('e.id !=', $excludeId);
        }
        $rows = $q->orderBy('e.full_name', 'ASC')->get()->getResultArray();
        foreach ($rows as &$r) {
            $r['display_name'] = $empModel->formatDisplayName($r);
        }
        unset($r);
        return $rows;
    }

    /** Nama atasan langsung otomatis (pemegang jabatan induk, termasuk Plt/Plh) untuk label form. */
    private function autoSupervisorName(?int $employeeId): string
    {
        if (! $employeeId) {
            return '';
        }
        $db = Database::connect();
        $empRow = $db->table('employees e')
            ->select('e.id, p.parent_position_id')
            ->join('positions p', 'p.id = e.position_id', 'left')
            ->where('e.id', $employeeId)
            ->get()->getRowArray();
        if (empty($empRow['parent_position_id'])) {
            return '';
        }
        $supervisorRow = Delegations::holderOfPosition((int) $empRow['parent_position_id']);
        if (! $supervisorRow) {
            return '';
        }
        return (new EmployeeModel())->formatDisplayName($supervisorRow);
    }

    /** @return array{name:string,parent_n1:string,parent_n2:string,address:string,city:string,logo_path:string} */
    private function institutionData(): array
    {
        $row = Database::connect()->table('institution_settings')
            ->where('is_active', 1)->orderBy('id', 'DESC')->limit(1)->get()->getRowArray();
        if (! $row) {
            return ['name' => (string) (function_exists('app_name') ? (app_name() ?? '') : ''), 'parent_n1' => '', 'parent_n2' => '', 'address' => '', 'city' => '', 'logo_path' => '', 'letterhead_mode' => 'text', 'letterhead_path' => ''];
        }
        return [
            'name'              => trim((string) ($row['institution_name'] ?? ($row['app_name'] ?? ''))),
            'parent_n1'         => trim((string) ($row['parent_unit_n1_name'] ?? '')),
            'parent_n2'         => trim((string) ($row['parent_unit_n2_name'] ?? '')),
            'address'           => trim((string) ($row['address'] ?? '')),
            'city'              => trim((string) ($row['city'] ?? '')),
            'logo_path'         => trim((string) ($row['logo_path'] ?? '')),
            'letterhead_mode'   => trim((string) ($row['letterhead_mode'] ?? 'text')),
            'letterhead_path'   => trim((string) ($row['letterhead_path'] ?? '')),
        ];
    }
}

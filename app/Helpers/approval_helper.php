<?php

/**
 * Helper badge antrean persetujuan untuk layout panel.
 *
 * pending_approvals_count() menghitung pengajuan yang BENAR-BENAR bisa
 * ditindaklanjuti pengguna yang sedang login pada tahapnya masing-masing
 * — sama persis dengan cakupan ApprovalController::canActOnRequest():
 *   pending_supervisor : snapshot supervisor = saya (termasuk Plt/Plh),
 *                        atau saya pemegang leave.approve.supervisor
 *   pending_hr         : pemegang leave.verify
 *   pending_approver   : snapshot approver = saya (termasuk Plt/Plh),
 *                        atau pemegang leave.approve.final
 *Pengajuan milik sendiri selalu dikeluarkan (sama seperti canAct).
 * Angka 0 berarti tidak ada yang menunggu tindakan pengguna ini —
 * bukan jumlah seluruh pending di sistem.
 *
 * Catatan penting: pemegang leave.verify/admin memang MELIHAT seluruh
 * antrean aktif di daftar (ApprovalController::index), tetapi tombol
 * Proses hanya aktif pada tahap wewenangnya. Karena badge ini menjanjikan
 * "yang harus ditindak lanjut", cabang seesAll TIDAK boleh menghitung
 * seluruh pending — ia memakai aturan canAct yang sama dengan cabang
 * biasa, ditambah tahap pending_hr untuk pemegang leave.verify.
 *
 * Aman dipanggil dari view mana pun: kegagalan query menghasilkan 0,
 * bukan HTTP 500.
 */

use App\Libraries\Delegations;
use Config\Database;

if (! function_exists('pending_approvals_count')) {
    function pending_approvals_count(): int
    {
        $session    = session();
        $employeeId = $session->get('employee_id') ? (int) $session->get('employee_id') : null;
        $seesAll    = can('leave.verify');

        if ($employeeId === null && ! $seesAll) {
            return 0;
        }

        try {
            $db        = Database::connect();
            $ids       = $employeeId !== null
                ? array_merge([$employeeId], Delegations::activeActingFor($employeeId))
                : [0];
            $idList    = implode(',', array_map('intval', $ids));
            $canSup    = can('leave.approve.supervisor') ? '1' : '0';
            $canHr     = $seesAll ? '1' : '0';
            $canFinal  = can('leave.approve.final') ? '1' : '0';
            $empSql    = $employeeId !== null ? (int) $employeeId : 0;

            // Satu aturan untuk semua akun (termasuk seesAll): hanya tahap
            // yang boleh diproses pengguna ini lewat canActOnRequest().
            // Pengajuan milik sendiri dikeluarkan.
            $sql = "SELECT COUNT(*) AS c FROM leave_requests
                     WHERE employee_id <> {$empSql}
                       AND (
                         (status = 'pending_supervisor' AND (snapshot_supervisor_employee_id IN ({$idList}) OR {$canSup} = 1))
                         OR (status = 'pending_hr' AND {$canHr} = 1)
                         OR (status = 'pending_approver' AND (snapshot_approver_employee_id IN ({$idList}) OR {$canFinal} = 1))
                       )";
            $row = $db->query($sql)->getRowArray();

            return (int) ($row['c'] ?? 0);
        } catch (Throwable $e) {
            log_message('error', 'Hitung antrean persetujuan gagal: ' . $e->getMessage());

            return 0;
        }
    }
}

/**
 * Hitung izin keluar kantor yang berstatus `pending_supervisor` dan
 * BENAR-BENAR bisa diputus pengguna yang sedang login — definisi yang
 * sama persis dengan ExitPermitController::canDecidePermit() dan
 * daftar antrean persetujuan (method approvals()):
 *   - izin milik sendiri selalu dikeluarkan (tidak boleh memutus sendiri),
 *   - snapshot_supervisor_employee_id = saya (termasuk Plt/Plh), atau
 *   - saya pemegang exitpermit.approve (menurut canDecidePermit, pemegang
 *     permission ini boleh memutus izin siapa pun selama bukan miliknya
 *     dan selama statusnya pending_supervisor).
 *
 * Berbeda dengan pending_approvals_count() (Cuti), di sini pemegang
 * permission approve melihat SELURUH pending (kecuali miliknya) karena
 * canDecidePermit memang mengizinkan itu — jadi angka badge dan isi
 * antrean selalu konsisten.
 *
 * Aman dipanggil dari view mana pun: kegagalan query menghasilkan 0.
 */
if (! function_exists('pending_exit_permits_count')) {
    function pending_exit_permits_count(): int
    {
        $session    = session();
        $employeeId = $session->get('employee_id') ? (int) $session->get('employee_id') : null;
        $canApprove = can('exitpermit.approve');

        if ($employeeId === null && ! $canApprove) {
            return 0;
        }

        try {
            $db        = Database::connect();
            $ids       = $employeeId !== null
                ? array_merge([$employeeId], Delegations::activeActingFor($employeeId))
                : [0];
            $idList    = implode(',', array_map('intval', $ids));
            $empSql    = $employeeId !== null ? (int) $employeeId : 0;
            $apprSql   = $canApprove ? '1' : '0';

            $sql = "SELECT COUNT(*) AS c FROM office_exit_permits
                     WHERE status = 'pending_supervisor'
                       AND employee_id <> {$empSql}
                       AND (snapshot_supervisor_employee_id IN ({$idList}) OR {$apprSql} = 1)";
            $row = $db->query($sql)->getRowArray();

            return (int) ($row['c'] ?? 0);
        } catch (Throwable $e) {
            log_message('error', 'Hitung antrean izin keluar gagal: ' . $e->getMessage());

            return 0;
        }
    }
}

if (! function_exists('pending_sakip_count')) {
    /**
     * Hitung realisasi SAKIP berstatus `submitted` yang BENAR-BENAR bisa
     * diputus pengguna yang sedang login — definisi yang sama persis
     * dengan SakipController::canVerifyAchievement():
     *   - laporan milik sendiri selalu dikeluarkan (tidak boleh verifikasi sendiri),
     *   - verifier_employee_id pada target = saya, atau
     *   - saya pemegang sakip.manage.
     * Pemegang sakip.verify yang bukan verifikator snapshot tidak dihitung
     * (verifikasi dilakukan per IKU, bukan global).
     *
     * Aman dipanggil dari view mana pun: kegagalan query menghasilkan 0.
     */
    function pending_sakip_count(): int
    {
        $session    = session();
        $employeeId = $session->get('employee_id') ? (int) $session->get('employee_id') : null;
        $canManage  = can('sakip.manage');

        if ($employeeId === null && ! $canManage) {
            return 0;
        }

        try {
            $db        = Database::connect();
            $idList    = $employeeId !== null ? (string) $employeeId : '0';
            $empSql    = $employeeId !== null ? (int) $employeeId : 0;
            $verSql    = ($employeeId !== null && can('sakip.verify')) ? '1' : '0';
            $manageSql = $canManage ? '1' : '0';

            $sql = "SELECT COUNT(*) AS c FROM sakip_achievements a
                     JOIN sakip_indicator_targets t ON t.id = a.target_id
                     WHERE a.status = 'submitted'
                       AND COALESCE(a.submitted_by_employee_id, 0) <> {$empSql}
                       AND (t.verifier_employee_id IN ({$idList}) AND {$verSql} = 1 OR {$manageSql} = 1)";
            $row = $db->query($sql)->getRowArray();

            return (int) ($row['c'] ?? 0);
        } catch (Throwable $e) {
            log_message('error', 'Hitung antrean verifikasi SAKIP gagal: ' . $e->getMessage());

            return 0;
        }
    }
}

/**
 * Hitung kunjungan buku tamu yang menunggu tindakan pengguna saat ini:
 *  - petugas (guestbook.manage): status menunggu diproses;
 *  - pegawai yang ditemui: status ditugaskan menunggu konfirmasinya.
 * Aman dipanggil dari view mana pun: kegagalan query menghasilkan 0.
 */
if (! function_exists('pending_guestbook_count')) {
    function pending_guestbook_count(): int
    {
        $isOfficer  = can('guestbook.manage');
        $employeeId = (int) (session()->get('employee_id') ?? 0);

        if (! $isOfficer && $employeeId <= 0) {
            return 0;
        }

        try {
            $db       = Database::connect();
            $total    = 0;
            $empSql   = $employeeId;
            $manageSql = $isOfficer ? '1' : '0';

            $row = $db->query(
                "SELECT COUNT(*) AS c FROM guest_visits
                  WHERE ({$manageSql} = 1 AND status = 'menunggu')
                     OR (employee_id = {$empSql} AND status = 'ditugaskan')"
            )->getRowArray();

            return (int) ($row['c'] ?? 0);
        } catch (Throwable $e) {
            log_message('error', 'Hitung antrean buku tamu gagal: ' . $e->getMessage());

            return 0;
        }
    }
}

/**
 * Hitung cuti yang sudah `approved` tetapi surat izinnya belum terbit
 * (belum ada baris apa pun di leave_permits) — definisi yang sama dengan
 * substatus "Belum Terbit" di ApprovalController.
 *
 * Hanya bermakna bagi pemegang leave.permit.issue (yang bisa menerbitkannya
 * dari menu Persetujuan Cuti); pemanggil wajib memeriksa permission itu.
 * Pengajuan milik sendiri tetap dihitung karena yang dilihat di sini adalah
 * pekerjaan menerbitkan surat, bukan pekerjaan persetujuan.
 *
 * Aman dipanggil dari view mana pun: kegagalan query menghasilkan 0.
 */
if (! function_exists('unissued_permits_count')) {
    function unissued_permits_count(): int
    {
        try {
            $row = Database::connect()->query(
                "SELECT COUNT(*) AS c FROM leave_requests lr
                  WHERE lr.status = 'approved'
                    AND NOT EXISTS (SELECT 1 FROM leave_permits lp WHERE lp.leave_request_id = lr.id)"
            )->getRowArray();

            return (int) ($row['c'] ?? 0);
        } catch (Throwable $e) {
            log_message('error', 'Hitung surat izin belum terbit gagal: ' . $e->getMessage());

            return 0;
        }
    }
}

/**
 * Jumlah baris keranjang persediaan pegawai yang login saat ini
 * (draft bon terakhirnya). 0 bila tidak ada draft / belum tertaut.
 * Aman dipanggil dari view mana pun: kegagalan query menghasilkan 0.
 */
if (! function_exists('stock_cart_count')) {
    function stock_cart_count(): int
    {
        $employeeId = (int) (session()->get('employee_id') ?? 0);
        if ($employeeId <= 0) {
            return 0;
        }
        try {
            $row = Database::connect()->query(
                "SELECT COUNT(*) AS c FROM stock_request_lines l
                  JOIN stock_requests q ON q.id = l.request_id
                  WHERE q.requester_employee_id = {$employeeId} AND q.status = 'draft'
                    AND q.id = (SELECT MAX(id) FROM stock_requests
                                 WHERE requester_employee_id = {$employeeId} AND status = 'draft')"
            )->getRowArray();

            return (int) ($row['c'] ?? 0);
        } catch (Throwable $e) {
            log_message('error', 'Hitung keranjang persediaan gagal: ' . $e->getMessage());

            return 0;
        }
    }
}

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

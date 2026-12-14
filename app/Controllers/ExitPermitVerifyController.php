<?php

namespace App\Controllers;

use App\Libraries\LeaveFormDocx;
use App\Models\ExitPermitVerifyLogModel;
use App\Models\OfficeExitPermitModel;
use CodeIgniter\Controller;
use Config\Database;
use Throwable;

/**
 * Verifikasi publik Surat Izin Keluar via QR/token (tanpa login).
 * Data yang tampil sengaja minimal: tanpa NIP (pegawai/atasan), tanpa
 * alasan detail. Setiap upaya (temuan/tidak) dicatat ke
 * exitpermit_verify_logs. Status terkini DIBACA dari sistem: bila izin
 * sudah dibatalkan/ditolak sesudah PDF dicetak, halaman menampilkan
 * status terakhir (cancelled/rejected) agar QR tidak menyesatkan.
 */
class ExitPermitVerifyController extends Controller
{
    public function verify(string $token = '')
    {
        helper(['url']);

        $token = trim($token);
        $ip    = $this->request->getIPAddress();
        $ua    = (string) ($this->request->getHeaderLine('User-Agent') ?: '');

        $permit = null;
        if ($token !== '') {
            $permit = Database::connect()->table('office_exit_permits')
                ->select('id, verify_token, status, type, category, destination, exit_date, exit_time, expected_return_time, snapshot_employee_name, snapshot_position_name, snapshot_supervisor_name')
                ->where('verify_token', $token)
                ->get()
                ->getRowArray();
        }

        $result = $permit !== null ? 'VALID' : 'NOT_FOUND';

        try {
            (new ExitPermitVerifyLogModel())->insert([
                'exit_permit_id'      => $permit['id'] ?? null,
                'queried_token'       => substr($token, 0, 100),
                'verified_at'         => date('Y-m-d H:i:s'),
                'ip_address'          => $ip !== '' ? substr($ip, 0, 45) : null,
                'user_agent'          => $ua !== '' ? substr($ua, 0, 500) : null,
                'verification_result' => $result,
            ]);
        } catch (Throwable $e) {
            log_message('error', 'ExitPermitVerify log gagal: ' . $e->getMessage());
        }

        return view('public/verify_exitpermit', [
            'result'          => $result,
            'permit'          => $permit,
            'statusLabel'     => $permit !== null ? (OfficeExitPermitModel::statusLabels()[(string) $permit['status']] ?? (string) $permit['status']) : '',
            'typeLabel'       => $permit !== null ? (OfficeExitPermitModel::typeLabels()[(string) $permit['type']] ?? (string) $permit['type']) : '',
            'categoryLabel'   => $permit !== null ? (OfficeExitPermitModel::categoryLabels()[(string) $permit['category']] ?? (string) $permit['category']) : '',
            'institutionName' => institution('institution_name', app_name()),
            'formatDate'      => static fn (?string $d): string => LeaveFormDocx::formatDate($d),
        ]);
    }
}

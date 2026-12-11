<?php

namespace App\Controllers;

use App\Libraries\LeaveFormDocx;
use App\Libraries\LeavePermitService;
use App\Models\EmployeeModel;
use App\Models\LeavePermitModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;

/**
 * Verifikasi publik Surat Izin Cuti via token (halaman tanpa login, untuk QR).
 * Data yang tampil sengaja minimal: tanpa NIP, tanpa kontak.
 */
class LeaveVerifyController extends Controller
{
    public function verify(string $token)
    {
        helper(['url']);

        $ip        = $this->request->getIPAddress();
        $userAgent = (string) ($this->request->getHeaderLine('User-Agent') ?: '');
        if ($userAgent === '') {
            $userAgent = null;
        }

        $out = (new LeavePermitService())->verify($token, $ip !== '' ? $ip : null, $userAgent);

        $displayName = null;
        if (! empty($out['request'])) {
            $displayName = (new EmployeeModel())->formatDisplayName($out['request']);
        }

        $signatoryName = null;
        if (! empty($out['permit'])) {
            $signatoryName = $this->employeeDisplayName((int) $out['permit']['signatory_employee_id']);
        }

        return view('public/verify_leave', [
            'result'         => $out['result'],
            'permit'         => $out['permit'],
            'request'        => $out['request'],
            'displayName'    => $displayName,
            'signatoryName'  => $signatoryName,
            'institutionName'=> institution('institution_name', app_name()),
            'formatDate'     => static fn (?string $d): string => LeaveFormDocx::formatDate($d),
        ]);
    }

    private function employeeDisplayName(int $employeeId): ?string
    {
        if ($employeeId <= 0) {
            return null;
        }

        $row = Database::connect()->table('employees')
            ->where('id', $employeeId)
            ->get()
            ->getRowArray();

        return $row !== null ? (new EmployeeModel())->formatDisplayName($row) : null;
    }
}

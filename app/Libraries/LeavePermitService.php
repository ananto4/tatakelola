<?php

namespace App\Libraries;

use App\Models\EmployeeModel;
use App\Models\LeavePermitModel;
use App\Models\PermitVerificationLogModel;
use Config\Database;
use Throwable;

/**
 * Penerbitan & verifikasi Surat Izin Cuti (tabel leave_permits).
 *
 * - Penomoran MANUAL: nomor surat, tanggal terbit, dan penandatangan
 *   diinput petugas saat menerbitkan (issue). Nomor unik & terkunci
 *   setelah terbit (tidak dapat diubah; hanya dapat dicabut).
 * - Satu pengajuan = satu surat (UNIQUE leave_request_id).
 * - PDF digenerate server-side (LeavePermitPdf) dan disimpan privat;
 *   SHA-256 file dicatat untuk bukti integritas.
 * - Halaman publik memverifikasi lewat token UUID; setiap upaya verifikasi
 *   dicatat ke permit_verification_logs (termasuk token yang tidak ditemukan).
 */
class LeavePermitService
{
    /**
     * Terbitkan surat izin secara manual untuk pengajuan yang sudah disetujui.
     *
     * @param array<string,mixed> $request   baris leave_requests
     * @param array{permit_number:string, issued_date:string, signatory_employee_id:int, pdf_paper?:string} $input
     * @return array<string,mixed> baris leave_permits yang terbit
     * @throws \\InvalidArgumentException bila input tidak valid / nomor sudah dipakai
     * @throws \\RuntimeException bila pengajuan belum disetujui / surat sudah terbit
     */
    public function issueManually(array $request, array $input): array
    {
        $model = new LeavePermitModel();

        $existing = $model->where('leave_request_id', (int) $request['id'])->first();
        if ($existing !== null) {
            throw new \RuntimeException('Surat izin cuti untuk pengajuan ini sudah terbit (nomor ' . (string) $existing['permit_number'] . '). Nomor terkunci dan tidak dapat diubah.');
        }

        if ((string) ($request['status'] ?? '') !== 'approved') {
            throw new \RuntimeException('Surat izin cuti hanya dapat diterbitkan untuk pengajuan yang sudah disetujui final.');
        }

        $number = trim((string) ($input['permit_number'] ?? ''));
        if ($number === '' || mb_strlen($number) > 150 || preg_match('/[\x00-\x1F\x7F]/', $number)) {
            throw new \InvalidArgumentException('Nomor surat wajib diisi (maks. 150 karakter) dan tidak boleh mengandung karakter kontrol.');
        }

        $issuedDate = trim((string) ($input['issued_date'] ?? ''));
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $issuedDate)) {
            throw new \InvalidArgumentException('Tanggal terbit tidak valid (format YYYY-MM-DD).');
        }
        [$yy, $mm, $dd] = array_map('intval', explode('-', $issuedDate));
        if (! checkdate($mm, $dd, $yy)) {
            throw new \InvalidArgumentException('Tanggal terbit tidak valid.');
        }

        $signatoryIdInput = (int) ($input['signatory_employee_id'] ?? 0);
        [$signatoryId, $positionSnapshot] = $this->resolveSignatory($request, $signatoryIdInput);
        if ($signatoryId === null) {
            throw new \InvalidArgumentException('Penandatangan tidak ditemukan. Pilih pegawai yang valid sebagai penandatangan.');
        }

        // Nomor surat harus unik di seluruh tabel (termasuk yang sudah dicabut).
        $dup = $model->where('permit_number', $number)->first();
        if ($dup !== null) {
            throw new \InvalidArgumentException('Nomor surat "' . $number . '" sudah dipakai surat izin lain.');
        }

        $model->insert([
            'leave_request_id'            => (int) $request['id'],
            'permit_number'               => $number,
            'issued_date'                 => $issuedDate,
            'signatory_employee_id'       => $signatoryId,
            'signatory_position_snapshot' => $positionSnapshot,
            'verification_token'          => $this->newUuid(),
            'document_status'             => 'ACTIVE',
            'pdf_paper'                   => $this->normalizePaper((string) ($input['pdf_paper'] ?? 'F4')),
        ]);

        $permit = $model->where('leave_request_id', (int) $request['id'])->first();
        if ($permit === null) {
            throw new \RuntimeException('Gagal menerbitkan surat izin cuti.');
        }

        return $permit;
    }

    /**
     * Daftar kandidat penandatangan untuk form penerbitan manual:
     * PPK aktif dari Pengaturan Satker + pejabat berwenang snapshot.
     *
     * @param array<string,mixed> $request
     * @return list<array{id:int,name:string,position_name:string}>
     */
    public function signatoryCandidates(array $request): array
    {
        $ids = [];
        $setting = function_exists('institution_setting') ? institution_setting() : null;
        if ($setting !== null && ! empty($setting['ppk_employee_id'])) {
            $ids[] = (int) $setting['ppk_employee_id'];
        }
        if (! empty($request['snapshot_approver_employee_id'])) {
            $ids[] = (int) $request['snapshot_approver_employee_id'];
        }

        $out = [];
        $db  = Database::connect();
        $emp = new EmployeeModel();
        foreach (array_unique($ids) as $empId) {
            $row = $db->table('employees e')
                ->select('e.id, e.full_name, e.front_title, e.back_title, p.name AS position_name')
                ->join('positions p', 'p.id = e.position_id', 'left')
                ->where('e.id', $empId)
                ->get()
                ->getRowArray();
            if ($row === null) {
                continue;
            }
            $out[] = [
                'id'            => (int) $row['id'],
                'name'          => $emp->formatDisplayName($row),
                'position_name' => trim((string) ($row['position_name'] ?? '')) ?: 'Pejabat Berwenang',
            ];
        }

        return $out;
    }

    /**
     * Kabulkan penandatangan default untuk form: pilihan pertama kandidat.
     *
     * @param array<string,mixed> $request
     */
    public function defaultSignatoryId(array $request): ?int
    {
        $c = $this->signatoryCandidates($request);

        return $c[0]['id'] ?? null;
    }

    /**
     * Cabut surat izin (mis. cuti dibatalkan setelah disetujui).
     * No-op bila surat belum pernah / sudah tidak aktif.
     */
    public function revokeForRequest(int $leaveRequestId, string $reason = 'Pengajuan cuti dibatalkan.'): void
    {
        $model  = new LeavePermitModel();
        $permit = $model->where('leave_request_id', $leaveRequestId)
            ->where('document_status', 'ACTIVE')
            ->first();

        if ($permit === null) {
            return;
        }

        $model->update((int) $permit['id'], [
            'document_status'   => 'REVOKED',
            'revoked_at'        => date('Y-m-d H:i:s'),
            'revocation_reason' => $reason,
        ]);
    }

    /**
     * Verifikasi token dari halaman publik. Selalu mencatat upaya ke log.
     *
     * @return array{result:string, permit:array<string,mixed>|null, request:array<string,mixed>|null}
     */
    public function verify(string $token, ?string $ip = null, ?string $userAgent = null): array
    {
        $token = trim($token);
        $db    = Database::connect();

        $permit = null;
        if ($token !== '') {
            $permit = $db->table('leave_permits')
                ->where('verification_token', $token)
                ->get()
                ->getRowArray();
        }

        $request = null;
        if ($permit === null) {
            $result = 'NOT_FOUND';
        } else {
            $result = ((string) $permit['document_status'] === 'REVOKED') ? 'REVOKED' : 'VALID';

            $request = $db->table('leave_requests lr')
                ->select('lr.*, lt.name AS leave_type_name, e.full_name, e.front_title, e.back_title, e.rank_grade')
                ->join('leave_types lt', 'lt.id = lr.leave_type_id', 'left')
                ->join('employees e', 'e.id = lr.employee_id', 'left')
                ->where('lr.id', (int) $permit['leave_request_id'])
                ->get()
                ->getRowArray();
        }

        try {
            (new PermitVerificationLogModel())->insert([
                'leave_permit_id'    => $permit['id'] ?? null,
                'queried_token'      => substr($token, 0, 100),
                'verified_at'        => date('Y-m-d H:i:s'),
                'ip_address'         => $ip !== null && $ip !== '' ? substr($ip, 0, 45) : null,
                'user_agent'         => $userAgent !== null && $userAgent !== '' ? substr($userAgent, 0, 500) : null,
                'verification_result' => $result,
            ]);
        } catch (Throwable $e) {
            log_message('error', 'LeavePermit verify log gagal: ' . $e->getMessage());
        }

        return [
            'result'  => $result,
            'permit'  => $permit,
            'request' => $request,
        ];
    }

    /**
     * Penandatangan surat: pilihan manual petugas didahulukan (wajib termasuk
     * kandidat PPK/pejabat berwenang), lalu fallback PPK aktif, lalu pejabat
     * berwenang dari snapshot pengajuan.
     *
     * @param array<string,mixed> $request
     * @return array{0:int|null,1:string}
     */
    private function resolveSignatory(array $request, int $chosenId = 0): array
    {
        $candidates = [];

        if ($chosenId > 0) {
            $candidates[] = $chosenId;
        }

        $setting = function_exists('institution_setting') ? institution_setting() : null;
        if ($setting !== null && ! empty($setting['ppk_employee_id'])) {
            $candidates[] = (int) $setting['ppk_employee_id'];
        }
        if (! empty($request['snapshot_approver_employee_id'])) {
            $candidates[] = (int) $request['snapshot_approver_employee_id'];
        }
        $candidates = array_values(array_unique($candidates));

        $db = Database::connect();

        foreach ($candidates as $empId) {
            $row = $db->table('employees e')
                ->select('e.id, p.name AS position_name, p.is_active AS position_active')
                ->join('positions p', 'p.id = e.position_id', 'left')
                ->where('e.id', $empId)
                ->get()
                ->getRowArray();
            if ($row === null) {
                continue;
            }

            $positionName = trim((string) ($row['position_name'] ?? ''));
            if ($positionName === '') {
                $positionName = 'Pejabat Berwenang';
            }

            return [(int) $row['id'], $positionName];
        }

        return [null, ''];
    }

    /** Normalisasi pilihan kertas PDF: hanya F4 (folio) atau A4; default F4. */
    public static function normalizePaper(string $paper): string
    {
        return strtoupper(trim($paper)) === 'A4' ? 'A4' : 'F4';
    }

    private function newUuid(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }
}

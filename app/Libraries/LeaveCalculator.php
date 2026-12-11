<?php

namespace App\Libraries;

use Config\Database;
use DateTimeImmutable;

class LeaveCalculator
{
    /**
     * Menghitung jumlah hari kerja efektif antara start_date dan end_date
     * (mengecualikan Sabtu, Minggu, dan hari libur di tabel holidays).
     */
    public function countWorkingDays(string $startDate, string $endDate): int
    {
        $start = DateTimeImmutable::createFromFormat('Y-m-d', $startDate);
        $end   = DateTimeImmutable::createFromFormat('Y-m-d', $endDate);

        if (! $start || ! $end || $end < $start) {
            return 0;
        }

        $holidays = $this->getHolidayDates((int) $start->format('Y'), (int) $end->format('Y'));
        $days     = 0;
        $cursor   = $start;

        while ($cursor <= $end) {
            $dayOfWeek = (int) $cursor->format('N'); // 6 = Sabtu, 7 = Minggu
            $ymd       = $cursor->format('Y-m-d');

            if ($dayOfWeek < 6 && ! isset($holidays[$ymd])) {
                $days++;
            }

            $cursor = $cursor->modify('+1 day');
        }

        return $days;
    }

    /**
     * Menghitung hari kalender (termasuk akhir pekan & libur) — untuk jenis cuti
     * yang counts_working_days = 0.
     */
    public function countCalendarDays(string $startDate, string $endDate): int
    {
        $start = DateTimeImmutable::createFromFormat('Y-m-d', $startDate);
        $end   = DateTimeImmutable::createFromFormat('Y-m-d', $endDate);

        if (! $start || ! $end || $end < $start) {
            return 0;
        }

        return (int) $start->diff($end)->days + 1;
    }

   /**
     * Mengambil peta tanggal libur ['YYYY-MM-DD' => true] untuk rentang tahun tertentu.
     *
     * @return array<string, bool>
     */
    public function getHolidayDates(int $startYear, int $endYear): array
    {
        $db   = Database::connect();
        $rows = $db->table('holidays')
            ->select('holiday_date')
            ->where('holiday_date >=', sprintf('%04d-01-01', $startYear))
            ->where('holiday_date <=', sprintf('%04d-12-31', $endYear))
            ->get()
            ->getResultArray();

        $map = [];
        foreach ($rows as $row) {
            $rawDate = (string) ($row['holiday_date'] ?? '');
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDate)) {
                $map[$rawDate] = true;
            }
        }

        return $map;
    }

    /**
     * Menghitung total sisa hari cuti tahunan yang tersedia (N-2 + N-1 + N).
     */
    public function getAvailableAnnualBalance(int $employeeId, int $year, bool $lock = false): array
    {
        $db = Database::connect();

        if ($lock) {
            // Harus dipanggil di dalam transaksi: mengunci baris agar dua pengajuan
            // bersamaan tidak sama-sama lolos cek saldo.
            $row = $db->query(
                'SELECT * FROM annual_leave_balances WHERE employee_id = ? AND leave_year = ? LIMIT 1 FOR UPDATE',
                [$employeeId, $year]
            )->getRowArray();
        } else {
            $row = $db->table('annual_leave_balances')
                ->where('employee_id', $employeeId)
                ->where('leave_year', $year)
                ->get()
                ->getRowArray();
        }

        if (! $row) {
            return [
                'found'     => false,
                'row'       => null,
                'rem_n2'    => 0,
                'rem_n1'    => 0,
                'rem_n'     => 0,
                'total_rem' => 0,
            ];
        }

        $remN2 = max(0, (int) ($row['two_years_ago_remaining'] ?? 0) - (int) ($row['used_two_years_ago'] ?? 0));
        $remN1 = max(0, (int) ($row['previous_year_remaining'] ?? 0) - (int) ($row['used_previous_year'] ?? 0));
        $remN  = max(0, (int) ($row['current_year_quota'] ?? 0) - (int) ($row['used_current_year'] ?? 0));

        return [
            'found'     => true,
            'row'       => $row,
            'rem_n2'    => $remN2,
            'rem_n1'    => $remN1,
            'rem_n'     => $remN,
            'total_rem' => $remN2 + $remN1 + $remN,
        ];
    }

    /**
     * Memotong saldo cuti tahunan secara FIFO (N-2 -> N-1 -> N).
     * Mengembalikan rincian potongan agar mudah dikembalikan jika dibatalkan/ditolak.
     *
     * @return array{ok:bool,message:string,deductions:array{n2:int,n1:int,n:int}}
     */
    public function deductAnnualBalanceFifo(int $employeeId, int $year, int $daysNeeded): array
    {
        if ($daysNeeded <= 0) {
            return ['ok' => false, 'message' => 'Jumlah hari cuti tidak valid.', 'deductions' => ['n2' => 0, 'n1' => 0, 'n' => 0]];
        }

        $avail = $this->getAvailableAnnualBalance($employeeId, $year, true);
        if (! $avail['found'] || ! $avail['row']) {
            return ['ok' => false, 'message' => "Saldo cuti tahun {$year} belum diinisialisasi.", 'deductions' => ['n2' => 0, 'n1' => 0, 'n' => 0]];
        }

        if ($avail['total_rem'] < $daysNeeded) {
            return [
                'ok'         => false,
                'message'    => "Sisa cuti tahunan ({$avail['total_rem']} hari) tidak mencukupi untuk {$daysNeeded} hari kerja.",
                'deductions' => ['n2' => 0, 'n1' => 0, 'n' => 0],
            ];
        }

        $remaining = $daysNeeded;
        $takeN2    = min($remaining, $avail['rem_n2']);
        $remaining -= $takeN2;

        $takeN1    = min($remaining, $avail['rem_n1']);
        $remaining -= $takeN1;

        $takeN     = min($remaining, $avail['rem_n']);
        $remaining -= $takeN;

        if ($remaining > 0) {
            return ['ok' => false, 'message' => 'Kalkulasi saldo cuti tidak mencukupi.', 'deductions' => ['n2' => 0, 'n1' => 0, 'n' => 0]];
        }

        $row = $avail['row'];
        $db  = Database::connect();

        $db->table('annual_leave_balances')
            ->where('id', (int) $row['id'])
            ->update([
                'used_two_years_ago'  => (int) $row['used_two_years_ago'] + $takeN2,
                'used_previous_year'  => (int) $row['used_previous_year'] + $takeN1,
                'used_current_year'   => (int) $row['used_current_year'] + $takeN,
                'updated_at'          => date('Y-m-d H:i:s'),
            ]);

        return [
            'ok'         => true,
            'message'    => 'Saldo cuti berhasil dialokasikan.',
            'deductions' => ['n2' => $takeN2, 'n1' => $takeN1, 'n' => $takeN],
        ];
    }

    /**
     * Mengembalikan potongan saldo cuti jika pengajuan dibatalkan/ditolak.
     */
    public function refundAnnualBalance(int $employeeId, int $year, int $takeN2, int $takeN1, int $takeN): void
    {
        if ($takeN2 === 0 && $takeN1 === 0 && $takeN === 0) {
            return;
        }

        $db  = Database::connect();
        $row = $db->table('annual_leave_balances')
            ->where('employee_id', $employeeId)
            ->where('leave_year', $year)
            ->get()
            ->getRowArray();

        if (! $row) {
            return;
        }

        $db->table('annual_leave_balances')
            ->where('id', (int) $row['id'])
            ->update([
                'used_two_years_ago' => max(0, (int) $row['used_two_years_ago'] - $takeN2),
                'used_previous_year' => max(0, (int) $row['used_previous_year'] - $takeN1),
                'used_current_year'  => max(0, (int) $row['used_current_year'] - $takeN),
                'updated_at'         => date('Y-m-d H:i:s'),
            ]);
    }

    /**
     * Mengembalikan saldo sesuai rincian potongan yang tersimpan di leave_requests
     * (deducted_two_years_ago / deducted_previous_year / deducted_current_year),
     * lalu mengosongkan rincian itu supaya tidak bisa dikembalikan dua kali.
     *
     * Aman dipanggil untuk jenis cuti non-tahunan (rincian = 0 → tidak melakukan apa pun).
     * Panggil di dalam transaksi.
     */
    public function refundForRequest(array $request): void
    {
        $n2 = (int) ($request['deducted_two_years_ago'] ?? 0);
        $n1 = (int) ($request['deducted_previous_year'] ?? 0);
        $n  = (int) ($request['deducted_current_year'] ?? 0);

        if ($n2 === 0 && $n1 === 0 && $n === 0) {
            return;
        }

        $year = (int) ($request['leave_year'] ?? 0);
        if ($year === 0) {
            $year = (int) substr((string) ($request['start_date'] ?? date('Y-m-d')), 0, 4);
        }

        $this->refundAnnualBalance((int) $request['employee_id'], $year, $n2, $n1, $n);

        Database::connect()->table('leave_requests')
            ->where('id', (int) $request['id'])
            ->update([
                'deducted_two_years_ago' => 0,
                'deducted_previous_year' => 0,
                'deducted_current_year'  => 0,
                'updated_at'             => date('Y-m-d H:i:s'),
            ]);
    }

    /**
     * Mengembalikan sebagian saldo (untuk pemendekan cuti).
     *
     * Urutan pengembalian: N dulu, lalu N-1, lalu N-2 (kebalikan FIFO pemotongan),
     * dan tidak pernah melebihi jumlah yang dipotong dari masing-masing pos pada
     * pengajuan tersebut. Rincian deducted_* di leave_requests ikut dikurangi.
     * Panggil di dalam transaksi.
     *
     * @return array{n2:int,n1:int,n:int} jumlah yang benar-benar dikembalikan per pos
     */
    public function refundPartial(array $request, int $refundDays): array
    {
        $result = ['n2' => 0, 'n1' => 0, 'n' => 0];

        if ($refundDays <= 0) {
            return $result;
        }

        $d = [
            'n'  => (int) ($request['deducted_current_year'] ?? 0),
            'n1' => (int) ($request['deducted_previous_year'] ?? 0),
            'n2' => (int) ($request['deducted_two_years_ago'] ?? 0),
        ];

        $left = $refundDays;
        foreach (['n', 'n1', 'n2'] as $pos) {
            $take          = min($d[$pos], $left);
            $result[$pos]  = $take;
            $left         -= $take;
        }

        if ($result['n2'] + $result['n1'] + $result['n'] === 0) {
            return $result; // jenis cuti non-tahunan: tidak ada yang dipotong
        }

        $year = (int) ($request['leave_year'] ?? 0);
        if ($year === 0) {
            $year = (int) substr((string) ($request['start_date'] ?? date('Y-m-d')), 0, 4);
        }

        $this->refundAnnualBalance((int) $request['employee_id'], $year, $result['n2'], $result['n1'], $result['n']);

        Database::connect()->table('leave_requests')
            ->where('id', (int) $request['id'])
            ->update([
                'deducted_two_years_ago' => $d['n2'] - $result['n2'],
                'deducted_previous_year' => $d['n1'] - $result['n1'],
                'deducted_current_year'  => $d['n'] - $result['n'],
                'updated_at'             => date('Y-m-d H:i:s'),
            ]);

        return $result;
    }
}
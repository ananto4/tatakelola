<?php

namespace App\Libraries;

use Config\Database;

/**
 * Pelaksana Tugas (Plt), Pelaksana Harian (Plh), dan penerima delegasi wewenang (PPK/PyB).
 * Sumber data: tabel authority_delegations.
 *
 * Sebuah delegasi "berlaku" bila is_active = 1 dan hari ini berada di antara start_date dan end_date.
 */
class Delegations
{
    public const TYPES = [
        'PLT'        => 'Plt. (Pelaksana Tugas)',
        'PLH'        => 'Plh. (Pelaksana Harian)',
        'DELEGATION' => 'Delegasi Wewenang (PPK/PyB)',
    ];

    /** @var array<int,list<int>> */
    private static array $actingCache = [];

    /**
     * Id pegawai pemangku jabatan yang sedang saya gantikan/wakili saat ini.
     *
     * @return list<int>
     */
    public static function activeActingFor(int $actingEmployeeId): array
    {
        if (isset(self::$actingCache[$actingEmployeeId])) {
            return self::$actingCache[$actingEmployeeId];
        }

        $today = date('Y-m-d');
        $rows  = Database::connect()->table('authority_delegations d')
            ->select('e.id')
            ->join('employees e', 'e.position_id = d.original_position_id AND e.is_active = 1', 'inner')
            ->where('d.acting_employee_id', $actingEmployeeId)
            ->where('d.is_active', 1)
            ->where('d.start_date <=', $today)
            ->where('d.end_date >=', $today)
            ->get()
            ->getResultArray();

        return self::$actingCache[$actingEmployeeId] = array_values(array_unique(array_map('intval', array_column($rows, 'id'))));
    }

    /**
     * Pejabat yang efektif menduduki sebuah jabatan hari ini:
     * pelaksana Plt/Plh yang berlaku bila ada, jika tidak pemangku definitifnya.
     *
     * @return array<string,mixed>|null baris tabel employees
     */
    public static function holderOfPosition(int $positionId): ?array
    {
        $db    = Database::connect();
        $today = date('Y-m-d');

        $acting = $db->table('authority_delegations d')
            ->select('e.*')
            ->join('employees e', 'e.id = d.acting_employee_id AND e.is_active = 1', 'inner')
            ->where('d.original_position_id', $positionId)
            ->whereIn('d.acting_type', ['PLT', 'PLH'])
            ->where('d.is_active', 1)
            ->where('d.start_date <=', $today)
            ->where('d.end_date >=', $today)
            ->orderBy('d.start_date', 'DESC')
            ->get()
            ->getRowArray();

        if ($acting) {
            return $acting;
        }

        return $db->table('employees')
            ->where('position_id', $positionId)
            ->where('is_active', 1)
            ->get()
            ->getRowArray() ?: null;
    }

    /** Apakah akun pengguna ini sedang menjadi pelaksana/penerima delegasi? */
    public static function userHasActive(int $userId): bool
    {
        $today = date('Y-m-d');

        return (int) Database::connect()->table('authority_delegations d')
            ->join('users u', 'u.employee_id = d.acting_employee_id', 'inner')
            ->where('u.id', $userId)
            ->where('d.is_active', 1)
            ->where('d.start_date <=', $today)
            ->where('d.end_date >=', $today)
            ->countAllResults() > 0;
    }

    /**
     * @param array{is_active?:mixed,start_date:string,end_date:string} $row
     * @return 'running'|'upcoming'|'ended'|'inactive'
     */
    public static function statusOf(array $row, ?string $today = null): string
    {
        $today ??= date('Y-m-d');

        if ((int) ($row['is_active'] ?? 1) !== 1) {
            return 'inactive';
        }
        if ($today < $row['start_date']) {
            return 'upcoming';
        }
        if ($today > $row['end_date']) {
            return 'ended';
        }

        return 'running';
    }
}
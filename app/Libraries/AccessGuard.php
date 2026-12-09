<?php

namespace App\Libraries;

use App\Models\RoleModel;
use App\Models\UserModel;
use Throwable;

/**
 * Pagar eskalasi hak untuk pengguna yang boleh mengelola akun/pegawai tetapi bukan Administrator.
 *
 * Prinsip:
 *  1. Hanya Administrator yang boleh memberi/mencabut peran "admin" atau mengubah akun milik admin.
 *  2. Non-admin hanya boleh memberi/mencabut peran yang SELURUH permission-nya ia miliki sendiri.
 *     (Mencegah akses penuh lewat peran kustom yang berisi role.manage, user.manage, dst.)
 */
class AccessGuard
{
    public static function actorIsAdmin(): bool
    {
        return in_array('admin', user_roles(), true);
    }

    /** Apakah akun $userId memiliki peran admin. */
    public static function userIsAdmin(int $userId): bool
    {
        try {
            $um    = new UserModel();
            $roles = $um->getRoles($userId);
            if ($roles === []) {
                $row   = $um->select('role')->find($userId);
                $roles = $row ? [(string) $row['role']] : [];
            }

            return in_array('admin', $roles, true);
        } catch (Throwable $e) {
            log_message('error', 'Gagal memeriksa peran admin: ' . $e->getMessage());

            return true; // gagal aman: anggap admin agar non-admin tidak lolos
        }
    }

    /**
     * Boleh mengelola akun dengan peran-peran ini (ubah data/kata sandi/status, hapus)?
     * Non-admin hanya boleh bila SEMUA peran akun itu boleh ia berikan; mengganti kata sandi
     * akun berperan lebih tinggi sama dengan menyamar sebagai akun tersebut.
     *
     * @param list<string> $roles
     */
    public static function canManageRoles(array $roles): bool
    {
        if (self::actorIsAdmin()) {
            return true;
        }

        foreach ($roles as $code) {
            if (! self::canGrantRole((string) $code)) {
                return false;
            }
        }

        return true;
    }

    /** Boleh mengelola akun $userId? */
    public static function canManageUser(int $userId): bool
    {
        if (self::actorIsAdmin()) {
            return true;
        }

        try {
            $um    = new UserModel();
            $roles = $um->getRoles($userId);
            if ($roles === []) {
                $row   = $um->select('role')->find($userId);
                $roles = $row ? [(string) $row['role']] : [];
            }

            return self::canManageRoles($roles);
        } catch (Throwable $e) {
            log_message('error', 'Gagal memeriksa hak kelola akun: ' . $e->getMessage());

            return false; // gagal aman
        }
    }

    /** Boleh memberi / mencabut peran ini? */
    public static function canGrantRole(string $roleCode): bool
    {
        if (self::actorIsAdmin()) {
            return true;
        }

        if ($roleCode === 'admin') {
            return false;
        }

        foreach ((new RoleModel())->permissionCodesForRoles([$roleCode]) as $permission) {
            if (! can($permission)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Menentukan daftar peran akhir sebuah akun.
     *  - Peran yang boleh diberikan pelaku mengikuti permintaan.
     *  - Peran yang TIDAK boleh diberikan/dicabut pelaku dibiarkan seperti kondisi saat ini.
     *
     * @param list<string> $requested peran yang dikirim form
     * @param list<string> $current   peran akun saat ini (kosong untuk akun baru)
     * @return list<string>
     */
    public static function resolveRoles(array $requested, array $current = []): array
    {
        $requested = UserModel::sortRoles($requested);
        $current   = UserModel::sortRoles($current);

        if (self::actorIsAdmin()) {
            return $requested !== [] ? $requested : ['employee'];
        }

        $final = [];
        foreach (array_unique(array_merge($requested, $current)) as $code) {
            if (self::canGrantRole($code)) {
                if (in_array($code, $requested, true)) {
                    $final[] = $code;
                }
            } elseif (in_array($code, $current, true)) {
                $final[] = $code;
            }
        }

        $final = UserModel::sortRoles($final);

        return $final !== [] ? $final : ['employee'];
    }

    /** Catat percobaan yang ditolak. */
    public static function denied(string $what, int|string|null $targetId, array $details = []): void
    {
        AuditLog::record('user.denied', 'user', $targetId, ['aksi' => $what] + $details);
    }
}
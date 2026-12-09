<?php

namespace App\Libraries;

use App\Models\RoleModel;
use App\Models\UserModel;
use Config\Database;
use Throwable;

/**
 * Memuat role & permission pengguna ke session, dan mendeteksi perubahan sehingga
 * hak akses yang diubah admin berlaku pada permintaan berikutnya (tanpa login ulang).
 */
class SessionAccess
{
    /**
     * @return array{roles:list<string>,primary:string,permissions:list<string>,stamp:string}
     */
    public static function load(int $userId, string $fallbackRole = 'employee'): array
    {
        try {
            $roles = (new UserModel())->getRoles($userId);
        } catch (Throwable $e) {
            log_message('error', 'Gagal memuat role user: ' . $e->getMessage());
            $roles = [];
        }
        if ($roles === []) {
            $roles = [$fallbackRole];
        }

        try {
            $permissions = (new RoleModel())->permissionCodesForRoles($roles);
        } catch (Throwable $e) {
            log_message('error', 'Gagal memuat permission: ' . $e->getMessage());
            $permissions = [];
        }

        return [
            'roles'       => $roles,
            'primary'     => UserModel::primaryRole($roles),
            'permissions' => $permissions,
            'stamp'       => self::stamp($userId),
        ];
    }

    /**
     * Sidik jari hak akses: berubah bila peran/permission diedit atau peran user diganti.
     */
    public static function stamp(int $userId): string
    {
        try {
            $row = Database::connect()->query(
                'SELECT (SELECT COALESCE(MAX(updated_at), \'\') FROM roles) AS a,
                        (SELECT COUNT(*) FROM role_permissions) AS b,
                        (SELECT COUNT(*) FROM user_roles WHERE user_id = ?) AS c,
                        (SELECT COALESCE(updated_at, \'\') FROM users WHERE id = ?) AS d',
                [$userId, $userId]
            )->getRowArray();

            return md5(implode('|', (array) $row));
        } catch (Throwable $e) {
            return '';
        }
    }
}
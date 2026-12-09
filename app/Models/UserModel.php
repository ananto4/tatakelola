<?php

namespace App\Models;

use CodeIgniter\Model;

class UserModel extends Model
{
    /** Urutan prioritas: role pertama yang dimiliki menjadi "role utama". */
    public const ROLE_PRIORITY = ['admin', 'hr_verifier', 'approver', 'employee'];

    protected $table            = 'users';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'employee_id',
        'username',
        'email',
        'password_hash',
        'role',
        'is_active',
        'must_change_password',
        'failed_login_attempts',
        'locked_until',
        'last_login_at',
        'last_login_ip',
        'remember_token_hash',
    ];

    protected array $casts = [
        'id'                    => 'integer',
        'employee_id'           => '?integer',
        'is_active'             => 'boolean',
        'must_change_password'  => 'boolean',
        'failed_login_attempts' => 'integer',
    ];

    public function setPassword(string $plainPassword): string
    {
        return password_hash($plainPassword, PASSWORD_DEFAULT);
    }

    public function verifyPassword(string $plainPassword, string $passwordHash): bool
    {
        return password_verify($plainPassword, $passwordHash);
    }

    /**
     * @return list<string> role milik user (kosong bila tabel pivot belum terisi)
     */
    public function getRoles(int $userId): array
    {
        $rows = $this->db->table('user_roles')
            ->select('role')
            ->where('user_id', $userId)
            ->get()
            ->getResultArray();

        return self::sortRoles(array_column($rows, 'role'));
    }

    /**
     * Role utama = role dengan prioritas tertinggi.
     */
    public static function primaryRole(array $roles): string
    {
        foreach (self::ROLE_PRIORITY as $r) {
            if (in_array($r, $roles, true)) {
                return $r;
            }
        }

        return 'employee';
    }

    /**
     * @return list<string>
     */
    public static function sortRoles(array $roles): array
    {
        $roles = array_unique(array_map('strtolower', $roles));

        return array_values(array_filter(self::ROLE_PRIORITY, static fn ($r) => in_array($r, $roles, true)));
    }

    /**
     * Mengganti seluruh role user, lalu menyelaraskan users.role dan employees.system_role
     * dengan role utama. Panggil di dalam transaksi.
     *
     * @return string role utama
     */
    public function syncRoles(int $userId, array $roles): string
    {
        $roles = self::sortRoles($roles);
        if ($roles === []) {
            $roles = ['employee'];
        }

        $now = date('Y-m-d H:i:s');
        $this->db->table('user_roles')->where('user_id', $userId)->delete();
        foreach ($roles as $r) {
            $this->db->table('user_roles')->insert(['user_id' => $userId, 'role' => $r, 'created_at' => $now]);
        }

        $primary = self::primaryRole($roles);
        $this->db->table('users')->where('id', $userId)->update(['role' => $primary, 'updated_at' => $now]);

        $user = $this->db->table('users')->select('employee_id')->where('id', $userId)->get()->getRowArray();
        if (! empty($user['employee_id'])) {
            $this->db->table('employees')->where('id', (int) $user['employee_id'])
                ->update(['system_role' => $primary, 'updated_at' => $now]);
        }

        return $primary;
    }

    /**
     * Mengganti satu role dengan role lain tanpa menyentuh role tambahan lainnya
     * (dipakai form Data Pegawai yang hanya punya satu pilihan role).
     */
    public function replaceRole(int $userId, string $oldRole, string $newRole): string
    {
        $roles = $this->getRoles($userId);
        $roles = array_values(array_diff($roles, [$oldRole]));
        $roles[] = $newRole;

        return $this->syncRoles($userId, $roles);
    }
}
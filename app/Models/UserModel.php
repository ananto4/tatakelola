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
     * @return list<string> kode role milik user (kosong bila belum ada baris di user_roles)
     */
    public function getRoles(int $userId): array
    {
        $rows = $this->db->table('user_roles ur')
            ->select('r.code')
            ->join('roles r', 'r.id = ur.role_id')
            ->where('ur.user_id', $userId)
            ->get()
            ->getResultArray();

        return self::sortRoles(array_column($rows, 'code'));
    }

    /**
     * Role utama = role sistem dengan prioritas tertinggi yang dimiliki
     * (disimpan di users.role / employees.system_role yang bertipe ENUM empat nilai).
     * Jika hanya memiliki role kustom, role utamanya "employee".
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
     * Unik, huruf kecil; role sistem berurutan prioritas lebih dulu, role kustom menyusul (abjad).
     *
     * @return list<string>
     */
    public static function sortRoles(array $roles): array
    {
        $roles  = array_values(array_unique(array_map('strtolower', array_map('strval', $roles))));
        $system = array_values(array_filter(self::ROLE_PRIORITY, static fn ($r) => in_array($r, $roles, true)));
        $custom = array_values(array_diff($roles, self::ROLE_PRIORITY));
        sort($custom);

        return array_merge($system, $custom);
    }

    /**
     * Mengganti seluruh role user, lalu menyelaraskan users.role dan employees.system_role
     * dengan role utama. Kode role yang tidak ada di tabel roles diabaikan.
     * Panggil di dalam transaksi.
     *
     * @return string role utama
     */
    public function syncRoles(int $userId, array $roles): string
    {
        $roles = self::sortRoles($roles);

        $known = $this->db->table('roles')->select('id, code')->whereIn('code', $roles === [] ? [''] : $roles)->get()->getResultArray();
        if ($known === []) {
            $known = $this->db->table('roles')->select('id, code')->where('code', 'employee')->get()->getResultArray();
        }
        $codes = self::sortRoles(array_column($known, 'code'));

        $now = date('Y-m-d H:i:s');
        $this->db->table('user_roles')->where('user_id', $userId)->delete();
        foreach ($known as $k) {
            $this->db->table('user_roles')->insert(['user_id' => $userId, 'role_id' => (int) $k['id'], 'created_at' => $now]);
        }

        $primary = self::primaryRole($codes);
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
        $roles   = array_values(array_diff($this->getRoles($userId), [$oldRole]));
        $roles[] = $newRole;

        return $this->syncRoles($userId, $roles);
    }
}
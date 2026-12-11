<?php

namespace App\Models;

use CodeIgniter\Model;

class RoleModel extends Model
{
    protected $table            = 'roles';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = ['code', 'name', 'description', 'is_system'];

    /**
     * Peran untuk pilihan form: kode => nama (peran sistem lebih dulu).
     *
     * @return array<string,string>
     */
    public function options(): array
    {
        $rows = $this->select('code, name')->orderBy('is_system', 'DESC')->orderBy('name', 'ASC')->findAll();

        return array_column($rows, 'name', 'code');
    }

    /**
     * Seluruh kode permission yang dimiliki sekumpulan peran.
     *
     * @param list<string> $roleCodes
     * @return list<string>
     */
    public function permissionCodesForRoles(array $roleCodes): array
    {
        if ($roleCodes === []) {
            return [];
        }

        $rows = $this->db->table('role_permissions rp')
            ->select('p.code')
            ->distinct()
            ->join('roles r', 'r.id = rp.role_id')
            ->join('permissions p', 'p.id = rp.permission_id')
            ->whereIn('r.code', $roleCodes)
            ->get()
            ->getResultArray();

        return array_column($rows, 'code');
    }
}
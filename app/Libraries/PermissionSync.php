<?php

namespace App\Libraries;

use Config\Database;

/**
 * Menyelaraskan katalog permission di kode (Config\Permissions) ke tabel `permissions`.
 *
 *  - Permission baru → ditambahkan, lalu diberikan ke peran bawaan sesuai 'roles' (+ admin).
 *  - Permission lama → hanya label/modulnya diperbarui; pemetaan peran TIDAK disentuh,
 *    sehingga pengaturan yang dibuat admin instansi tidak hilang saat update.
 *  - Permission yang sudah tidak ada di katalog dibiarkan (tidak dihapus otomatis).
 *
 * Aman dipanggil berulang.
 */
class PermissionSync
{
    /**
     * @return array{added:list<string>,updated:int}
     */
    public function sync(): array
    {
        $db      = Database::connect();
        $catalog = config('Permissions')->catalog ?? [];
        $now     = date('Y-m-d H:i:s');

        $existing = [];
        foreach ($db->table('permissions')->select('id, code, module, description')->get()->getResultArray() as $r) {
            $existing[$r['code']] = $r;
        }

        $roleIds = [];
        foreach ($db->table('roles')->select('id, code')->get()->getResultArray() as $r) {
            $roleIds[$r['code']] = (int) $r['id'];
        }

        $added   = [];
        $updated = 0;

        foreach ($catalog as $code => $def) {
            $module = (string) ($def['module'] ?? '');
            $label  = (string) ($def['label'] ?? '');

            if (isset($existing[$code])) {
                if ($existing[$code]['module'] !== $module || $existing[$code]['description'] !== $label) {
                    $db->table('permissions')->where('id', (int) $existing[$code]['id'])
                        ->update(['module' => $module, 'description' => $label]);
                    $updated++;
                }

                continue;
            }

            $db->table('permissions')->insert([
                'code'        => $code,
                'module'      => $module,
                'description' => $label,
                'created_at'  => $now,
            ]);
            $permissionId = (int) $db->insertID();

            foreach (array_unique(array_merge(['admin'], $def['roles'] ?? [])) as $roleCode) {
                if (isset($roleIds[$roleCode])) {
                    $db->query(
                        'INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)',
                        [$roleIds[$roleCode], $permissionId]
                    );
                }
            }

            $added[] = $code;
        }

        return ['added' => $added, 'updated' => $updated];
    }
}
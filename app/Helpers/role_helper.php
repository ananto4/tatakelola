<?php

/**
 * Helper role untuk pengguna dengan banyak role.
 * Session menyimpan 'user_roles' (array) dan 'user_role' (role utama, untuk kompatibilitas).
 */

if (! function_exists('user_roles')) {
    /**
     * @return list<string>
     */
    function user_roles(): array
    {
        $session = session();
        $roles   = $session->get('user_roles');

        if (is_array($roles) && $roles !== []) {
            return array_values(array_map('strtolower', $roles));
        }

        $single = strtolower((string) ($session->get('user_role') ?? ''));

        return $single !== '' ? [$single] : [];
    }
}

if (! function_exists('has_role')) {
    /** True jika pengguna memiliki SALAH SATU dari role yang diminta. */
    function has_role(string ...$roles): bool
    {
        return array_intersect(array_map('strtolower', $roles), user_roles()) !== [];
    }
}

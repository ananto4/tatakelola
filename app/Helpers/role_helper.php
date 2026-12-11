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

if (! function_exists('user_permissions')) {
    /**
     * @return list<string> permission milik pengguna yang login (dimuat saat login)
     */
    function user_permissions(): array
    {
        $perms = session()->get('user_permissions');

        return is_array($perms) ? array_values($perms) : [];
    }
}

if (! function_exists('can')) {
    /**
     * True jika pengguna memiliki SALAH SATU permission yang diminta.
     * Role "admin" selalu lolos.
     */
    function can(string ...$permissions): bool
    {
        if (in_array('admin', user_roles(), true)) {
            return true;
        }

        return array_intersect($permissions, user_permissions()) !== [];
    }
}
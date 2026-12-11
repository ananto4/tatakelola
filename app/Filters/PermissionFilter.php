<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Pemakaian di route:  ['filter' => 'permission:leave.verify,leave.approve.final']
 * Lolos jika pengguna memiliki SALAH SATU permission yang disebut.
 */
class PermissionFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (is_cli()) {
            return null;
        }

        if (! session()->get('is_logged_in')) {
            return redirect()->to(site_url('login'))
                ->with('error', 'Sesi Anda telah berakhir. Silakan masuk kembali.');
        }

        $required = is_array($arguments) ? array_values(array_filter(array_map('trim', $arguments))) : [];
        if ($required === []) {
            return null;
        }

        if (! can(...$required)) {
            return redirect()->to(site_url('panel'))
                ->with('error', 'Anda tidak memiliki hak akses untuk membuka menu tersebut.');
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
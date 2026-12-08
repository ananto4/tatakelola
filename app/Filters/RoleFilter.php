<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class RoleFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (is_cli()) {
            return null;
        }

        $session = session();
        if (! $session->get('is_logged_in')) {
            return redirect()->to(site_url('login'))
                ->with('error', 'Sesi Anda telah berakhir. Silakan masuk kembali.');
        }

        $allowedRoles = is_array($arguments) ? array_map('strtolower', $arguments) : [];
        if ($allowedRoles === []) {
            return null;
        }

        $userRole = strtolower((string) ($session->get('user_role') ?? ''));
        if (! in_array($userRole, $allowedRoles, true)) {
            return redirect()->to(site_url('panel'))
                ->with('error', 'Anda tidak memiliki hak akses untuk membuka menu tersebut.');
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
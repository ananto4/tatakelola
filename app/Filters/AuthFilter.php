<?php

namespace App\Filters;

use App\Libraries\SessionAccess;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class AuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (is_cli()) {
            return null;
        }

        $session = session();
        if (! $session->get('is_logged_in') || ! $session->get('user_id')) {
            $currentUrl = current_url();
            $query      = $request->getUri()->getQuery();
            $intended   = $query !== '' ? "{$currentUrl}?{$query}" : $currentUrl;

            $session->set('intended_url', $intended);

            return redirect()->to(site_url('login'))
                ->with('error', 'Silakan masuk terlebih dahulu untuk mengakses halaman ini.');
        }

        // Hak akses yang diubah admin berlaku di permintaan berikutnya, tanpa login ulang
        try {
            $userId = (int) $session->get('user_id');
            $stamp  = SessionAccess::stamp($userId);

            if ($stamp !== '' && $stamp !== $session->get('access_stamp')) {
                $access = SessionAccess::load($userId, (string) ($session->get('user_role') ?: 'employee'));
                $session->set([
                    'user_role'        => $access['primary'],
                    'user_roles'       => $access['roles'],
                    'user_permissions' => $access['permissions'],
                    'access_stamp'     => $access['stamp'],
                ]);
            }
        } catch (\Throwable $e) {
            log_message('error', 'Gagal menyegarkan hak akses: ' . $e->getMessage());
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
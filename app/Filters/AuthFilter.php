<?php

namespace App\Filters;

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

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
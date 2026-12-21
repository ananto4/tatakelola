<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Autentikasi Bearer Token untuk API WhatsApp bot (integrasi wa-client).
 * Token diatur via env `wa.api.token`; bila belum diatur, semua permintaan
 * ditolak (503) agar API tidak terbuka tanpa autentikasi. Terpisah dari
 * token agent (agent.api.token) dan dari sesi browser/CSRF.
 */
class WaAuth implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $expected = (string) env('wa.api.token');

        if ($expected === '') {
            return service('response')->setStatusCode(503)->setJSON([
                'status'  => 'error',
                'message' => 'Token API WhatsApp belum dikonfigurasi (env wa.api.token).',
            ]);
        }

        $header = $request->getHeaderLine('Authorization');
        if ($header === '') {
            // Beberapa environment menyalin Authorization ke $_SERVER.
            $header = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
        }

        if (! preg_match('/^Bearer\s+(\S+)$/i', trim($header), $m)) {
            return $this->deny('Header Authorization tidak ada/salah. Format: Bearer <token>.');
        }

        if (! hash_equals($expected, $m[1])) {
            return $this->deny('Token API WhatsApp tidak valid.');
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }

    private function deny(string $message): ResponseInterface
    {
        return service('response')->setStatusCode(401)->setJSON([
            'status'  => 'error',
            'message' => $message,
        ]);
    }
}

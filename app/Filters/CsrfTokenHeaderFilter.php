<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Pancarkan token CSRF aktif pada SETIAP respons (header X-CSRF-TOKEN +
 * X-CSRF-TOKEN-NAME) agar klien AJAX bisa selalu tahu token yang valid.
 *
 * Alasan: Config\Security memakai strategi 'cookie' dengan regenerate=true,
 * sehingga setiap POST sukses merotasi token (Set-Cookie baru). Tanpa header
 * ini, input tersembunyi di halaman stuck di token lama dan POST AJAX
 * berikutnya ditolak CSRF filter (403) — persis kegagalan aktivasi push FCM
 * saat tab terbuka lama / registrasi ulang otomatis sudah pernah jalan.
 *
 * Nilai header = hash Security saat ini, sama dengan isi cookie
 * csrf_cookie_name pada respons yang sama — jadi apa pun yang disimpan
 * klien dari header akan lolos verifikasi request berikutnya.
 */
class CsrfTokenHeaderFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        // Tidak ada tindakan sebelum kontroler.
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        $security = service('security');
        $hash     = $security->getHash();

        if (is_string($hash) && $hash !== '') {
            $response->setHeader('X-CSRF-TOKEN', $hash);
            $response->setHeader('X-CSRF-TOKEN-NAME', $security->getTokenName());
        }
    }
}

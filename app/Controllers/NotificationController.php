<?php

namespace App\Controllers;

use App\Libraries\Notifier;
use App\Models\NotificationModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;
use Throwable;

/**
 * Inbox notifikasi pengguna yang login:
 *  - Daftar (GET panel/notifikasi)
 *  - Tandai dibaca per item / semua
 *  - Registrasi push FCM MULTI-PERANGKAT (tabel user_fcm_devices sejak
 *    migrasi 000073): tiap browser/HP yang menekan "Aktifkan Push FCM"
 *    terdaftar sebagai perangkat sendiri dengan label hasil parsing
 *    User-Agent + client hints; cabut per perangkat atau semua.
 *    (OneSignal dihapus total v1.0.32: UI, client, fallback, endpoint,
 *    service worker, kolom DB, dan kredensial .env-nya.)
 *
 * Route di grup `panel` filter `auth` saja — setiap user hanya melihat
 * dan mengubah notifikasi miliknya sendiri.
 */
class NotificationController extends Controller
{
    public function index()
    {
        helper(['url', 'form']);

        $userId = (int) (session()->get('user_id') ?? 0);
        $model  = new NotificationModel();
        $items  = $model->forUser($userId, 100);
        $unread = $model->unreadCount($userId);

        // Perangkat push terdaftar milik user (multi-device; registrasi lama
        // users.fcm_token sudah di-backfill ke tabel ini oleh migrasi 000073).
        $devices = Database::connect()->table('user_fcm_devices')
            ->select('id, device_label, platform, browser, os, last_seen_at, created_at')
            ->where('user_id', $userId)
            ->orderBy('last_seen_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->get()
            ->getResultArray();

        return view('panel/notifications/index', [
            'title'              => 'Notifikasi — Tata Kelola',
            'pageHeading'        => 'Notifikasi',
            'activeMenu'         => 'notifications',
            'notifications'      => $items,
            'unreadCount'        => $unread,
            'fcmSubscribed'      => $devices !== [],
            'devices'            => $devices,
            'fcmEnabled'         => \App\Libraries\FcmClient::webConfigured(),
            'fcmProjectId'       => \App\Libraries\FcmClient::projectId(),
            'fcmVapidKey'        => \App\Libraries\FcmClient::vapidPublicKey(),
            'fcmServerReady'     => \App\Libraries\FcmClient::configured(),
            'relativePath'       => static fn (string $u): string => Notifier::relativePath($u),
        ]);
    }

    /**
     * Tandai SATU notifikasi sebagai dibaca, lalu (bila punya url internal)
     * lanjutkan ke tujuan. Hanya milik sendiri.
     */
    public function read(int $id)
    {
        helper(['url']);

        $userId  = (int) (session()->get('user_id') ?? 0);
        $model   = new NotificationModel();
        $row     = $model->where('id', $id)->where('user_id', $userId)->first();

        if (! $row) {
            throw PageNotFoundException::forPageNotFound('Notifikasi tidak ditemukan.');
        }

        $model->markRead($id, $userId);

        $target = trim((string) ($row['url'] ?? ''));
        if ($target !== '' && ! preg_match('#^https?://#i', $target)) {
            return redirect()->to(site_url(ltrim($target, '/')));
        }

        return redirect()->to(site_url('panel/notifikasi'))
            ->with('success', 'Notifikasi ditandai telah dibaca.');
    }

    public function readAll()
    {
        helper(['url']);

        $userId = (int) (session()->get('user_id') ?? 0);
        (new NotificationModel())->markAllRead($userId);

        return redirect()->to(site_url('panel/notifikasi'))
            ->with('success', 'Semua notifikasi ditandai telah dibaca.');
    }

    /**
     * Token CSRF aktif saat ini untuk pemulihan klien AJAX (JSON).
     * Dipakai skrip halaman notifikasi bila POST ditolak 403 karena
     * token di DOM sudah berotasi/kedaluwarsa: ambil token baru di sini,
     * perbarui input tersembunyi, lalu ulangi POST sekali.
     */
    public function csrfToken()
    {
        $security = service('security');
        $hash     = $security->getHash();

        if (! is_string($hash) || $hash === '') {
            return $this->json(['ok' => false, 'message' => 'Token tidak tersedia.'], 500);
        }

        return $this->json([
            'ok'         => true,
            'tokenName'  => $security->getTokenName(),
            'headerName' => $security->getHeaderName(),
            'token'      => $hash,
        ]);
    }

    /** Batas perangkat push per akun — sanity terhadap baris tak terbatas. */
    public const MAX_FCM_DEVICES = 10;

    /**
     * Daftarkan/perbarui SATU perangkat push (upsert by token unik).
     * Info perangkat (platform/browser/OS/label) diparse server-side dari
     * User-Agent + client hints request registrasi. Token adalah kredensial
     * perangkat: tidak pernah di-log atau dikembalikan di respons.
     */
    public function registerFcmDevice()
    {
        helper(['url']);

        $userId = (int) (session()->get('user_id') ?? 0);
        if ($userId <= 0) {
            return $this->json(['ok' => false, 'message' => 'Sesi tidak valid.'], 401);
        }

        $token = trim((string) $this->request->getPost('fcm_token'));
        if ($token === '' || mb_strlen($token) > 255 || ! preg_match('/^[A-Za-z0-9_:\-]+$/', $token)) {
            return $this->json(['ok' => false, 'message' => 'Token perangkat tidak valid.'], 422);
        }

        $db = Database::connect();
        try {
            $existing = $db->table('user_fcm_devices')->where('token', $token)->get()->getRowArray();

            // Token milik akun lain: tolak (jangan sampai "diculik" antar akun).
            if ($existing !== null && (int) $existing['user_id'] !== $userId) {
                return $this->json(['ok' => false, 'message' => 'Token sudah terdaftar di akun lain.'], 409);
            }

            if ($existing === null) {
                $count = (int) $db->table('user_fcm_devices')->where('user_id', $userId)->countAllResults();
                if ($count >= self::MAX_FCM_DEVICES) {
                    return $this->json([
                        'ok'      => false,
                        'message' => 'Batas ' . self::MAX_FCM_DEVICES . ' perangkat tercapai — cabut salah satu dulu.',
                    ], 422);
                }
            }

            $info = $this->parseDeviceInfo();
            $now  = date('Y-m-d H:i:s');
            $row  = [
                'user_id'      => $userId,
                'platform'     => $info['platform'],
                'browser'      => $info['browser'],
                'os'           => $info['os'],
                'device_label' => $info['label'],
                'user_agent'   => $info['ua'],
                'last_seen_at' => $now,
                'updated_at'   => $now,
            ];

            if ($existing !== null) {
                // Perangkat sama daftar ulang (auto-renew token browser):
                // segarkan info + last_seen, jangan duplikat baris.
                $db->table('user_fcm_devices')->where('id', (int) $existing['id'])->update($row);
            } else {
                $row['token']      = $token;
                $row['created_at'] = $now;
                $db->table('user_fcm_devices')->insert($row);
            }
        } catch (Throwable $e) {
            log_message('error', 'Simpan perangkat FCM gagal: ' . $e->getMessage());
            return $this->json(['ok' => false, 'message' => 'Gagal menyimpan perangkat.'], 500);
        }

        return $this->json(['ok' => true]);
    }

    /**
     * Cabut SEMUA perangkat push milik user ini (opt-out total).
     * Pencabutan per perangkat lewat deleteDevice().
     */
    public function unregisterFcmDevice()
    {
        helper(['url']);

        $userId = (int) (session()->get('user_id') ?? 0);
        if ($userId <= 0) {
            return $this->json(['ok' => false, 'message' => 'Sesi tidak valid.'], 401);
        }

        try {
            Database::connect()->table('user_fcm_devices')->where('user_id', $userId)->delete();
        } catch (Throwable $e) {
            log_message('error', 'Hapus perangkat FCM gagal: ' . $e->getMessage());
            return $this->json(['ok' => false, 'message' => 'Gagal menghapus perangkat.'], 500);
        }

        return $this->json(['ok' => true]);
    }

    /**
     * Cabut SATU perangkat terdaftar (form POST ber-CSRF dari daftar
     * perangkat halaman notifikasi). Hanya milik sendiri yang boleh dicabut.
     */
    public function deleteDevice(int $id)
    {
        $userId = (int) (session()->get('user_id') ?? 0);
        $db     = Database::connect();

        $row = $db->table('user_fcm_devices')
            ->where('id', $id)
            ->where('user_id', $userId)
            ->get()
            ->getRowArray();

        if (! $row) {
            return redirect()->to(site_url('panel/notifikasi'))
                ->with('error', 'Perangkat tidak ditemukan.');
        }

        try {
            $db->table('user_fcm_devices')->where('id', $id)->delete();

            return redirect()->to(site_url('panel/notifikasi'))->with(
                'success',
                'Perangkat "' . (string) ($row['device_label'] ?? 'push') . '" dicabut.'
            );
        } catch (Throwable $e) {
            log_message('error', 'Hapus perangkat FCM #' . $id . ' gagal: ' . $e->getMessage());

            return redirect()->to(site_url('panel/notifikasi'))
                ->with('error', 'Gagal mencabut perangkat.');
        }
    }

    /**
     * Parse info perangkat dari header request registrasi push:
     * User-Agent (selalu ada) + client hints Chromium (Sec-CH-UA-Mobile /
     * Sec-CH-UA-Platform, akurat di Chrome/Edge; Safari/Firefox tidak
     * mengirim → fallback pola UA). Hasil: kategori platform, browser, OS,
     * dan label manusia-ready. Model/harga perangkat TIDAK diketahui web
     * push — best-effort sesuai header yang dikirim browser.
     *
     * @return array{platform:string,browser:string,os:string,label:string,ua:string}
     */
    private function parseDeviceInfo(): array
    {
        $req      = $this->request;
        $ua       = trim((string) $req->getHeaderLine('User-Agent'));
        $chMobile = strtolower(trim((string) $req->getHeaderLine('Sec-CH-UA-Mobile'))); // '?1'|'?0'|''
        $chPlat   = trim((string) $req->getHeaderLine('Sec-CH-UA-Platform'));            // mis. '"Android"'
        $uaL      = strtolower($ua);

        // --- OS ---
        $os = '';
        if (preg_match('/windows nt/i', $ua) === 1) {
            $os = 'Windows';
        } elseif (preg_match('/android/i', $ua) === 1) {
            $os = 'Android';
        } elseif (preg_match('/ipad|ipod|iphone/i', $ua) === 1) {
            $os = 'iOS';
        } elseif (preg_match('/mac os x|macintosh/i', $ua) === 1) {
            $os = 'macOS';
        } elseif (preg_match('/cros|chrome os/i', $ua) === 1) {
            $os = 'Chrome OS';
        } elseif (str_contains($uaL, 'linux') || str_contains($uaL, 'x11')) {
            $os = 'Linux';
        }

        // --- Browser (varian dulu baru induk) ---
        $browser = '';
        if (preg_match('/edg\/|edga|edge/i', $ua) === 1) {
            $browser = 'Edge';
        } elseif (preg_match('/opr\/|opera/i', $ua) === 1) {
            $browser = 'Opera';
        } elseif (preg_match('/samsungbrowser/i', $ua) === 1) {
            $browser = 'Samsung Internet';
        } elseif (preg_match('/firefox|fxios/i', $ua) === 1) {
            $browser = 'Firefox';
        } elseif (preg_match('/chrome|chromium/i', $ua) === 1) {
            $browser = 'Chrome';
        } elseif (preg_match('/safari/i', $ua) === 1) {
            $browser = 'Safari';
        }

        // --- Platform: client hints lebih akurat bila tersedia ---
        $platform = 'unknown';
        if (preg_match('/ipad|tablet/i', $ua) === 1
            || (str_contains($uaL, 'android') && ! str_contains($uaL, 'mobile'))) {
            $platform = 'tablet';
        } elseif ($chMobile === '?1' || preg_match('/mobi|iphone|ipod/i', $ua) === 1) {
            $platform = 'mobile';
        } elseif ($os !== '' || $chPlat !== '') {
            $platform = 'desktop';
        }

        $platLabel = match ($platform) {
            'mobile'  => 'Mobile',
            'tablet'  => 'Tablet',
            'desktop' => 'Desktop',
            default   => 'Perangkat',
        };

        $browserName = $browser !== '' ? $browser : 'Perangkat';
        $osName      = $os !== '' ? $os : str_replace('"', '', $chPlat);

        if ($ua === '' && $chMobile === '' && $chPlat === '') {
            $label = 'Perangkat tidak dikenal';
        } else {
            $label = $osName !== ''
                ? $browserName . ' · ' . $osName . ' · ' . $platLabel
                : $browserName . ' · ' . $platLabel;
        }

        return [
            'platform' => $platform,
            'browser'  => mb_substr($browser, 0, 40),
            'os'       => mb_substr($os, 0, 40),
            'label'    => mb_substr($label, 0, 120),
            'ua'       => mb_substr($ua, 0, 255),
        ];
    }

    /**
     * Service worker FCM (Firebase compat) di scope root origin.
     * Disajikan dinamis dari PHP (bukan file statis) karena konfigurasi
     * Firebase di-inject dari .env per instalasi — tidak ada kredensial
     * yang ter-commit di repo. Tanpa authentication: file ini publik
     * kontennya hanya config publik.
     */
    public function firebaseWorker()
    {
        $config = [
            'apiKey'            => trim((string) env('fcm.api_key')),
            'authDomain'        => trim((string) env('fcm.auth_domain')),
            'projectId'         => \App\Libraries\FcmClient::projectId(),
            'storageBucket'     => trim((string) env('fcm.storage_bucket')),
            'messagingSenderId' => trim((string) env('fcm.messaging_sender_id')),
            'appId'             => trim((string) env('fcm.web_app_id')),
        ];

        $body = "// Firebase Messaging service worker — dihasilkan oleh Tata Kelola.\n"
            . "importScripts('https://www.gstatic.com/firebasejs/10.12.2/firebase-app-compat.js');\n"
            . "importScripts('https://www.gstatic.com/firebasejs/10.12.2/firebase-messaging-compat.js');\n"
            . 'firebase.initializeApp(' . json_encode($config) . ");\n"
            . "const messaging = firebase.messaging();\n"
            . "messaging.onBackgroundMessage(function (payload) {\n"
            . "    var n = (payload && payload.notification) || {};\n"
            . "    var d = (payload && payload.data) || {};\n"
            . "    var title = n.title || d.title || 'Tata Kelola';\n"
            . "    var options = {\n"
            . "        body: n.body || d.body || '',\n"
            . "        icon: '/favicon.ico',\n"
            . "        data: d\n"
            . "    };\n"
            . "    return self.registration.showNotification(title, options);\n"
            . "});\n"
            . "self.addEventListener('notificationclick', function (event) {\n"
            . "    event.notification.close();\n"
            . "    var url = '/panel/notifikasi';\n"
            . "    event.waitUntil(clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (list) {\n"
            . "        for (var i = 0; i < list.length; i++) {\n"
            . "            if ('focus' in list[i]) { list[i].focus(); if ('navigate' in list[i]) { list[i].navigate(url); } return; }\n"
            . "        }\n"
            . "        if (clients.openWindow) { return clients.openWindow(url); }\n"
            . "    }));\n"
            . "});\n";

        return $this->response
            ->setContentType('application/javascript')
            ->setHeader('Cache-Control', 'public, max-age=3600')
            ->setHeader('Service-Worker-Allowed', '/')
            ->setBody($body);
    }

    private function json(array $payload, int $status = 200)
    {
        return $this->response->setJSON($payload)->setStatusCode($status);
    }
}

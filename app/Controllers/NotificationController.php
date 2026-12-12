<?php

namespace App\Controllers;

use App\Libraries\Notifier;
use App\Models\NotificationModel;
use App\Models\UserModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;
use Throwable;

/**
 * Inbox notifikasi pengguna yang login:
 *  - Daftar (GET panel/notifikasi)
 *  - Tandai dibaca per item / semua
 *  - Simpan / hapus OneSignal subscription ID perangkat ini (opt-in push)
 *
 * Route di grup `panel` filter `auth` saja — setiap user hanya melihat
 * dan mengubah notifikasi miliknya sendiri.
 */
class NotificationController extends Controller
{
    public function index()
    {
        helper(['url', 'form']);

        $userId   = (int) (session()->get('user_id') ?? 0);
        $model    = new NotificationModel();
        $items    = $model->forUser($userId, 100);
        $unread   = $model->unreadCount($userId);

        $userRow  = (new UserModel())->find($userId);
        $hasOsId  = trim((string) ($userRow['onesignal_id'] ?? '')) !== '';
        $hasFcm   = trim((string) ($userRow['fcm_token'] ?? '')) !== '';
        $osReady  = \App\Libraries\OneSignalClient::configured();

        return view('panel/notifications/index', [
            'title'              => 'Notifikasi — Tata Kelola',
            'pageHeading'        => 'Notifikasi',
            'activeMenu'         => 'notifications',
            'notifications'      => $items,
            'unreadCount'        => $unread,
            'onesignalEnabled'   => $osReady,
            'onesignalAppId'     => \App\Libraries\OneSignalClient::appId(),
            'onesignalSafariId'  => \App\Libraries\OneSignalClient::safariWebId(),
            'onesignalSubscribed' => $hasOsId,
            'fcmSubscribed'      => $hasFcm,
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
     * Simpan subscription ID OneSignal perangkat ini (dari SDK browser).
     * Hanya untuk user yang sedang login.
     */
    public function registerDevice()
    {
        helper(['url']);

        $userId = (int) (session()->get('user_id') ?? 0);
        if ($userId <= 0) {
            return $this->json(['ok' => false, 'message' => 'Sesi tidak valid.'], 401);
        }

        $subId = trim((string) $this->request->getPost('onesignal_id'));
        if ($subId === '' || mb_strlen($subId) > 100 || ! preg_match('/^[A-Za-z0-9\-_]+$/', $subId)) {
            return $this->json(['ok' => false, 'message' => 'ID perangkat tidak valid.'], 422);
        }

        try {
            Database::connect()->table('users')
                ->where('id', $userId)
                ->update(['onesignal_id' => $subId, 'updated_at' => date('Y-m-d H:i:s')]);
        } catch (Throwable $e) {
            log_message('error', 'Simpan onesignal_id gagal: ' . $e->getMessage());
            return $this->json(['ok' => false, 'message' => 'Gagal menyimpan perangkat.'], 500);
        }

        return $this->json(['ok' => true]);
    }

    public function unregisterDevice()
    {
        helper(['url']);

        $userId = (int) (session()->get('user_id') ?? 0);
        if ($userId <= 0) {
            return $this->json(['ok' => false, 'message' => 'Sesi tidak valid.'], 401);
        }

        try {
            Database::connect()->table('users')
                ->where('id', $userId)
                ->update(['onesignal_id' => null, 'updated_at' => date('Y-m-d H:i:s')]);
        } catch (Throwable $e) {
            log_message('error', 'Hapus onesignal_id gagal: ' . $e->getMessage());
            return $this->json(['ok' => false, 'message' => 'Gagal menghapus perangkat.'], 500);
        }

        return $this->json(['ok' => true]);
    }

    /**
     * Simpan registration token FCM perangkat ini (dari SDK browser).
     * Hanya untuk user yang sedang login. Token adalah kredensial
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

        try {
            Database::connect()->table('users')
                ->where('id', $userId)
                ->update(['fcm_token' => $token, 'updated_at' => date('Y-m-d H:i:s')]);
        } catch (Throwable $e) {
            log_message('error', 'Simpan fcm_token gagal: ' . $e->getMessage());
            return $this->json(['ok' => false, 'message' => 'Gagal menyimpan perangkat.'], 500);
        }

        return $this->json(['ok' => true]);
    }

    public function unregisterFcmDevice()
    {
        helper(['url']);

        $userId = (int) (session()->get('user_id') ?? 0);
        if ($userId <= 0) {
            return $this->json(['ok' => false, 'message' => 'Sesi tidak valid.'], 401);
        }

        try {
            Database::connect()->table('users')
                ->where('id', $userId)
                ->update(['fcm_token' => null, 'updated_at' => date('Y-m-d H:i:s')]);
        } catch (Throwable $e) {
            log_message('error', 'Hapus fcm_token gagal: ' . $e->getMessage());
            return $this->json(['ok' => false, 'message' => 'Gagal menghapus perangkat.'], 500);
        }

        return $this->json(['ok' => true]);
    }

    /**
     * Service worker FCM (Firebase compat) di scope root origin.
     * Disajikan dinamis dari PHP (bukan file statis) karena konfigurasi
     * Firebase di-inject dari .env per instalasi — tidak ada kredensial
     * yang ter-commit di repo. Tanpa authentication: file ini publik
     * seperti OneSignalSDKWorker.js, kontennya hanya config publik.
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
            . "    var title = n.title || 'Tata Kelola';\n"
            . "    var options = {\n"
            . "        body: n.body || '',\n"
            . "        icon: '/favicon.ico',\n"
            . "        data: (payload && payload.data) || {}\n"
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

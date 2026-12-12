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

    private function json(array $payload, int $status = 200)
    {
        return $this->response->setJSON($payload)->setStatusCode($status);
    }
}

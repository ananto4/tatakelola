<?php

namespace App\Libraries;

use App\Models\NotificationModel;
use App\Models\UserModel;
use Config\Database;
use Throwable;

/**
 * Pusat pembuatan notifikasi inbox + dispatch push opsional.
 *
 * Urutan dispatch (fail-silent, tidak pernah menggagalkan transaksi):
 *  1. FCM (bila user punya users.fcm_token dan FcmClient siap) —
 *     token ditolak FCM (invalid_token) dibersihkan dari DB.
 *  2. OneSignal (fallback server) bila user punya onesignal_id —
 *     tetap dikirim sampai kolom itu di-null-kan manual (migrasi
 *     bertahap; FCM dan OneSignal boleh aktif bersamaan).
 *
 * Kontrak:
 *  - Penerima selalu user_id (bukan employee_id). Helper di bawah
 *    memetakan employee_id / permission ke user_id; pegawai tanpa akun
 *    login dilewati (tidak ada inbox untuknya).
 *  - Kegagalan notifikasi TIDAK menggagalkan transaksi bisnis: semua
 *    pemanggilan dibungkus try/catch dan hanya masuk log.
 *  - Aktor tidak menerima notifikasi miliknya sendiri (anti-spam),
 *    kecuali dinyatakan lain.
 *  - Isi notifikasi tidak memuat NIP (teks masuk inbox terbatas).
 */
class Notifier
{
    /** @var list<int> */
    private array $queuedUserIds = [];

    /** @var array{title:string,body:string,url:string,type:string,data:array} */
    private array $queuedMessage = [];

    /**
     * Normalisasi URL relatif dari site_url() menjadi path relatif panel
     * (disimpan apa adanya; view yang menautkannya akan menambahkan base).
     */
    public static function relativePath(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        $path = parse_url($url, PHP_URL_PATH);
        return is_string($path) && $path !== '' ? ltrim($path, '/') : $url;
    }

    /**
     * user_id dari employee_id (null bila pegawai belum punya akun).
     */
    public static function userIdForEmployee(int $employeeId): ?int
    {
        if ($employeeId <= 0) {
            return null;
        }
        $row = Database::connect()->table('users')
            ->select('id')
            ->where('employee_id', $employeeId)
            ->where('is_active', 1)
            ->get()
            ->getRowArray();

        return $row ? (int) $row['id'] : null;
    }

    /**
     * Semua user_id aktif pemegang sebuah permission (termasuk admin).
     *
     * @return list<int>
     */
    public static function userIdsWithPermission(string $permission): array
    {
        $rows = Database::connect()->query(
            'SELECT DISTINCT ur.user_id
               FROM user_roles ur
               JOIN roles r ON r.id = ur.role_id
               JOIN users u ON u.id = ur.user_id AND u.is_active = 1
              WHERE r.code = ? OR EXISTS (
                  SELECT 1 FROM role_permissions rp
                  JOIN permissions p ON p.id = rp.permission_id
                 WHERE rp.role_id = r.id AND p.code = ?
              )',
            ['admin', $permission]
        )->getResultArray();

        return array_values(array_unique(array_map(
            static fn ($r) => (int) ($r['user_id'] ?? 0),
            array_filter($rows, static fn ($r) => (int) ($r['user_id'] ?? 0) > 0)
        )));
    }

    /**
     * Buat satu notifikasi inbox untuk satu user + push OneSignal bila
     * user terdaftar dan kredensial dikonfigurasi.
     *
     * @return int ID notifikasi (0 bila gagal/dilewati)
     */
    public static function notifyUser(
        int $userId,
        string $type,
        string $title,
        string $body,
        string $url = '',
        ?int $actorUserId = null,
        array $data = []
    ): int {
        if ($userId <= 0) {
            return 0;
        }
        if ($actorUserId !== null && $actorUserId === $userId) {
            return 0;
        }

        try {
            $model = new NotificationModel();
            $id    = (int) $model->insert([
                'user_id' => $userId,
                'type'    => mb_substr($type, 0, 40),
                'title'   => mb_substr($title, 0, 150),
                'body'    => $body !== '' ? mb_substr($body, 0, 500) : null,
                'url'     => $url !== '' ? mb_substr($url, 0, 500) : null,
                'is_read' => 0,
            ], true);

            self::pushIfConfigured($userId, $title, $body !== '' ? $body : $title, $url, array_merge($data, [
                'type'            => $type,
                'notification_id' => $id,
            ]));

            return $id;
        } catch (Throwable $e) {
            log_message('error', 'Notifier gagal (' . $type . '): ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Kirim ke banyak user. $userIds boleh berisi null/0 — dilewati.
     *
     * @param iterable<mixed> $userIds
     * @return int jumlah notifikasi terbuat
     */
    public static function notifyUsers(
        iterable $userIds,
        string $type,
        string $title,
        string $body,
        string $url = '',
        ?int $actorUserId = null,
        array $data = []
    ): int {
        $made = 0;
        foreach ($userIds as $uid) {
            if ($uid === null || (int) $uid <= 0) {
                continue;
            }
            if (self::notifyUser((int) $uid, $type, $title, $body, $url, $actorUserId, $data) > 0) {
                $made++;
            }
        }
        return $made;
    }

    /**
     * Penerima dari employee_id (unique, tanpa aktor).
     *
     * @param iterable<mixed> $employeeIds
     * @return int jumlah notifikasi terbuat
     */
    public static function notifyEmployees(
        iterable $employeeIds,
        string $type,
        string $title,
        string $body,
        string $url = '',
        ?int $actorUserId = null,
        array $data = []
    ): int {
        $userIds = [];
        foreach ($employeeIds as $eid) {
            $uid = self::userIdForEmployee((int) $eid);
            if ($uid !== null) {
                $userIds[] = $uid;
            }
        }
        return self::notifyUsers(array_unique($userIds), $type, $title, $body, $url, $actorUserId, $data);
    }

    /**
     * Penerima = semua pemegang permission (unique, tanpa aktor).
     */
    public static function notifyPermissionHolders(
        string $permission,
        string $type,
        string $title,
        string $body,
        string $url = '',
        ?int $actorUserId = null,
        array $data = []
    ): int {
        try {
            return self::notifyUsers(
                self::userIdsWithPermission($permission),
                $type, $title, $body, $url, $actorUserId, $data
            );
        } catch (Throwable $e) {
            log_message('error', 'Notifier permission (' . $permission . ') gagal: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Antrian batch untuk sesi absensi: kumpulkan employee_id peserta,
     * lalu flush() membuat satu notifikasi per peserta ber-akun.
     *
     * @param list<int> $userIds
     */
    public function queueForUsers(array $userIds, string $title, string $body, string $url, string $type, array $data = []): void
    {
        $this->queuedUserIds  = array_values(array_unique(array_filter(array_map('intval', $userIds), static fn ($v) => $v > 0)));
        $this->queuedMessage  = ['title' => $title, 'body' => $body, 'url' => $url, 'type' => $type, 'data' => $data];
    }

    public function flush(): int
    {
        if ($this->queuedUserIds === [] || $this->queuedMessage === []) {
            return 0;
        }
        $m    = $this->queuedMessage;
        $made = self::notifyUsers($this->queuedUserIds, $m['type'], $m['title'], $m['body'], $m['url'], null, $m['data']);
        $this->queuedUserIds = [];
        $this->queuedMessage = [];
        return $made;
    }

    /**
     * Kirim push uji FCM eksplisit ke satu user dan kembalikan statusnya:
     * 'sent' | 'invalid_token' | 'no_token' | 'not_configured' | 'failed'.
     * Berbeda dengan notifyUser(): tidak membuat baris inbox, hanya push,
     * agar tombol uji di Profil/Akun Pengguna melaporkan hasil kirim nyata.
     * Token invalid dibersihkan dari DB seperti dispatch biasa.
     */
    public static function sendFcmTest(int $userId): string
    {
        if ($userId <= 0) {
            return 'failed';
        }
        if (! FcmClient::configured()) {
            return 'not_configured';
        }

        try {
            $user  = (new UserModel())->find($userId);
            $token = trim((string) ($user['fcm_token'] ?? ''));
            if (! $user || $token === '') {
                return 'no_token';
            }

            helper('url');
            $status = FcmClient::sendToToken(
                $token,
                'Uji Notifikasi FCM',
                'Ini pesan uji dari Tata Kelola (' . date('d/m/Y H:i') . '). Abaikan bila tidak melakukan pengujian.',
                site_url('panel/notifikasi'),
                ['type' => 'fcm_test', 'test' => '1']
            );

            if ($status === 'invalid_token') {
                Database::connect()->table('users')
                    ->where('id', $userId)
                    ->update(['fcm_token' => null, 'updated_at' => date('Y-m-d H:i:s')]);
            }

            return $status;
        } catch (Throwable $e) {
            log_message('warning', 'Notifier uji FCM gagal user ' . $userId . ': ' . $e->getMessage());
            return 'failed';
        }
    }

    /**
     * Dispatch push bila kredensial siap. URL relatif diubah ke URL
     * absolut memakai baseURL .env. Urutan: FCM dulu (dengan pembersihan
     * token invalid), lalu OneSignal sebagai fallback server.
     */
    private static function pushIfConfigured(int $userId, string $title, string $body, string $url, array $data): void
    {
        try {
            if (! FcmClient::configured() && ! OneSignalClient::configured()) {
                return;
            }

            $user   = (new UserModel())->find($userId);
            $absUrl = $url;
            if ($url !== '' && ! preg_match('#^https?://#i', $url)) {
                helper('url');
                $absUrl = site_url(ltrim($url, '/'));
            }

            $sentViaFcm = false;
            if (FcmClient::configured()) {
                $fcmToken = trim((string) ($user['fcm_token'] ?? ''));
                if ($fcmToken !== '') {
                    $status = FcmClient::sendToToken($fcmToken, $title, $body, $absUrl, $data);
                    if ($status === 'sent') {
                        $sentViaFcm = true;
                    } elseif ($status === 'invalid_token') {
                        // Token perangkat sudah tidak valid — bersihkan
                        // agar tidak dicoba terus. Kegagalan bersih-bersih
                        // tidak menggagalkan notifikasi (inbox sudah dibuat).
                        Database::connect()->table('users')
                            ->where('id', $userId)
                            ->update(['fcm_token' => null, 'updated_at' => date('Y-m-d H:i:s')]);
                    }
                }
            }

            if (! $sentViaFcm && OneSignalClient::configured()) {
                $subId = trim((string) ($user['onesignal_id'] ?? ''));
                if ($subId !== '') {
                    OneSignalClient::sendToSubscription($subId, $title, $body, $absUrl, $data);
                }
            }
        } catch (Throwable $e) {
            log_message('warning', 'Notifier push gagal user ' . $userId . ': ' . $e->getMessage());
        }
    }
}

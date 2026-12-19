<?php

namespace App\Libraries;

use App\Models\NotificationModel;
use Config\Database;
use Throwable;

/**
 * Pusat pembuatan notifikasi inbox + dispatch push opsional.
 *
 * Urutan dispatch (fail-silent, tidak pernah menggagalkan transaksi):
 *  - Inbox disimpan dulu (sumber kebenaran), lalu push FCM dicoba
 *    sinkron ke SEMUA perangkat terdaftar user (tabel user_fcm_devices;
 *    registrasi lama users.fcm_token di-backfill migrasi 000073) bila
 *    FcmClient siap. Hasil agregat dicatat pada kolom push_* di baris
 *    inbox yang sama (pending|sent|failed|invalid_token|no_token|not_configured;
 *    baris lama pra-migrasi 000032 ditandai legacy) agar bisa di-retry
 *    terarah lewat `notifications:retry` — ini bukan outbox/antrean;
 *    push tetap best-effort sesudah insert. Perangkat dengan token
 *    ditolak FCM (invalid_token) dibersihkan dari tabel perangkat.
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
    /** Status push yang dicatat pada kolom notifications.push_status. */
    public const PUSH_PENDING        = 'pending';
    public const PUSH_SENT           = 'sent';
    public const PUSH_FAILED         = 'failed';
    public const PUSH_INVALID_TOKEN  = 'invalid_token';
    public const PUSH_NO_TOKEN       = 'no_token';
    public const PUSH_NOT_CONFIGURED = 'not_configured';
    /** Baris lama pra-pencatatan (migrasi 000032): sudah dicoba sekali, tidak di-retry. */
    public const PUSH_LEGACY         = 'legacy';

    /** Batas percobaan push total per notifikasi untuk retry. */
    public const PUSH_MAX_ATTEMPTS = 3;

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
     * Buat satu notifikasi inbox untuk satu user + push FCM bila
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

        $now = date('Y-m-d H:i:s');

        try {
            $model = new NotificationModel();
            $row   = [
                'user_id' => $userId,
                'type'    => mb_substr($type, 0, 40),
                'title'   => mb_substr($title, 0, 150) === '' ? 'Notifikasi' : mb_substr($title, 0, 150),
                'body'    => $body !== '' ? mb_substr($body, 0, 500) : null,
                'url'     => $url !== '' ? mb_substr($url, 0, 500) : null,
                'is_read' => 0,
            ];

            // Kolom push_* hanya ada sesudah migrasi 000032. Bila file
            // ter-upload sebelum migrate, fallback ke kolom inti agar
            // inbox (sumber kebenaran) tetap tersimpan.
            $id = 0;
            if (Database::connect()->fieldExists('push_status', 'notifications')) {
                $row['push_status']     = self::PUSH_PENDING;
                $row['push_attempts']   = 0;
                $row['push_last_error'] = null;
                $row['push_sent_at']    = null;
                $row['created_at']      = $now;
                $row['updated_at']      = $now;
                $id                     = (int) $model->insert($row, true);
            } else {
                $id = (int) $model->insert($row, true);
            }

            if ($id <= 0) {
                return 0;
            }

            $hasPushColumns = Database::connect()->fieldExists('push_status', 'notifications');
            $result         = self::attemptPush($userId, (string) $row['title'], $body !== '' ? $body : (string) $row['title'], $url, array_merge($data, [
                'type'            => $type,
                'notification_id' => $id,
            ]));
            if ($hasPushColumns) {
                self::recordPushResult($id, $result, 0);
            }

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
     * Kirim push uji FCM eksplisit ke SEMUA perangkat terdaftar satu user
     * dan kembalikan status agregat: 'sent' | 'invalid_token' | 'no_token'
     * | 'not_configured' | 'failed'. Berbeda dengan notifyUser(): tidak
     * membuat baris inbox, hanya push, agar tombol uji di Profil/Akun
     * Pengguna melaporkan hasil kirim nyata. Perangkat dengan token invalid
     * dibersihkan seperti dispatch biasa.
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
            $devices = Database::connect()->table('user_fcm_devices')
                ->select('id, token')
                ->where('user_id', $userId)
                ->orderBy('id', 'ASC')
                ->get()
                ->getResultArray();

            if ($devices === []) {
                return 'no_token';
            }

            helper('url');
            $sent     = 0;
            $invalid  = [];
            $other    = 0;
            foreach ($devices as $dev) {
                $status = FcmClient::sendToToken(
                    (string) $dev['token'],
                    'Uji Notifikasi FCM',
                    'Ini pesan uji dari Tata Kelola (' . date('d/m/Y H:i') . '). Abaikan bila tidak melakukan pengujian.',
                    site_url('panel/notifikasi'),
                    ['type' => 'fcm_test', 'test' => '1']
                );
                if ($status === 'sent') {
                    $sent++;
                } elseif ($status === 'invalid_token') {
                    $invalid[] = (int) $dev['id'];
                } else {
                    $other++;
                }
            }

            self::purgeInvalidDevices($invalid);

            if ($sent > 0) {
                return 'sent';
            }
            if ($invalid !== [] && $other === 0) {
                return 'invalid_token';
            }

            return 'failed';
        } catch (Throwable $e) {
            log_message('warning', 'Notifier uji FCM gagal user ' . $userId . ': ' . $e->getMessage());
            return 'failed';
        }
    }

    /**
     * Ulangi push untuk notifikasi yang belum terkirim.
     *
     * Kriteria: push_status pending|failed DAN push_attempts di bawah
     * batas ($maxAttempts, default PUSH_MAX_ATTEMPTS). Baris lama tanpa
     * penerapan (attempts 0) ikut terpilih. Status akhir sent /
     * invalid_token / no_token / not_configured tidak diulang lagi —
     * kecuali pengguna kemudian mendaftarkan perangkat baru dan barisnya
     * masih pending/failed; retry selalu membaca token TERKINI dari tabel
     * user_fcm_devices milik user.
     *
     * Dipakai command `notifications:retry`. Mengembalikan ringkasan
     * untuk dilaporkan ke CLI/audit; tidak melempar exception.
     *
     * @return array{scanned:int,sent:int,failed:int,invalid_token:int,no_token:int,not_configured:int,skipped_limit:int}
     */
    public static function retryFailedPushes(int $limit = 100, ?int $maxAttempts = null): array
    {
        $summary = [
            'scanned'        => 0,
            'sent'           => 0,
            'failed'         => 0,
            'invalid_token'  => 0,
            'no_token'       => 0,
            'not_configured' => 0,
            'skipped_limit'  => 0,
        ];

        $limit       = max(1, min(1000, $limit));
        $maxAttempts = $maxAttempts ?? self::PUSH_MAX_ATTEMPTS;
        $maxAttempts = max(1, $maxAttempts);

        try {
            $db = Database::connect();

            $rows = $db->table('notifications')
                ->select('id, user_id, type, title, body, url, push_attempts')
                ->whereIn('push_status', [self::PUSH_PENDING, self::PUSH_FAILED])
                ->where('push_attempts <', $maxAttempts)
                ->orderBy('created_at', 'ASC')
                ->orderBy('id', 'ASC')
                ->limit($limit)
                ->get()
                ->getResultArray();

            // Baris pending/failed yang sudah mencapai batas hanya untuk laporan.
            $summary['skipped_limit'] = (int) ($db->table('notifications')
                ->whereIn('push_status', [self::PUSH_PENDING, self::PUSH_FAILED])
                ->where('push_attempts >=', $maxAttempts)
                ->countAllResults() ?? 0);

            foreach ($rows as $row) {
                $summary['scanned']++;

                $notificationId = (int) ($row['id'] ?? 0);
                $userId         = (int) ($row['user_id'] ?? 0);
                $attemptsBefore = (int) ($row['push_attempts'] ?? 0);
                $title          = (string) ($row['title'] ?? '');
                $body           = trim((string) ($row['body'] ?? ''));
                $url            = (string) ($row['url'] ?? '');
                $type           = (string) ($row['type'] ?? '');

                $result = self::attemptPush($userId, $title, $body !== '' ? $body : $title, $url, [
                    'type'            => $type,
                    'notification_id' => $notificationId,
                    'retry'           => '1',
                ]);
                self::recordPushResult($notificationId, $result, $attemptsBefore);

                $status = $result['status'];
                if (isset($summary[$status])) {
                    $summary[$status]++;
                } else {
                    $summary['failed']++;
                }
            }
        } catch (Throwable $e) {
            log_message('error', 'Notifier retry push gagal: ' . $e->getMessage());
        }

        return $summary;
    }

    /**
     * Satu percobaan push FCM. Mengembalikan status rinci untuk dicatat
     * pemanggil; tidak pernah melempar exception dan tidak pernah
     * mencatat token ke log/penyimpanan selain membersihkan token
     * invalid dari users.fcm_token.
     *
     * @return array{status:string,error:?string}
     */
    private static function attemptPush(int $userId, string $title, string $body, string $url, array $data): array
    {
        $errorFor = static fn (string $status): ?string => match ($status) {
            self::PUSH_SENT           => null,
            self::PUSH_INVALID_TOKEN  => 'Semua token perangkat FCM ditolak (invalid_token); baris perangkat dibersihkan.',
            self::PUSH_NO_TOKEN       => 'Pengguna belum mendaftarkan perangkat push.',
            self::PUSH_NOT_CONFIGURED => 'FCM belum dikonfigurasi di server (fcm.* / service account).',
            self::PUSH_LEGACY         => 'Push lama sebelum pencatatan status; tidak di-retry.',
            default                   => 'Pengiriman push gagal.',
        };

        try {
            if (! FcmClient::configured()) {
                return ['status' => self::PUSH_NOT_CONFIGURED, 'error' => $errorFor(self::PUSH_NOT_CONFIGURED)];
            }

            $absUrl = $url;
            if ($url !== '' && ! preg_match('#^https?://#i', $url)) {
                helper('url');
                $absUrl = site_url(ltrim($url, '/'));
            }

            $devices = Database::connect()->table('user_fcm_devices')
                ->select('id, token')
                ->where('user_id', $userId)
                ->orderBy('id', 'ASC')
                ->get()
                ->getResultArray();

            if ($devices === []) {
                return ['status' => self::PUSH_NO_TOKEN, 'error' => $errorFor(self::PUSH_NO_TOKEN)];
            }

            // Kirim ke SEMUA perangkat terdaftar. Notifikasi dianggap
            // terkirim bila minimal satu perangkat sukses (penerima cukup
            // diberi tahu sekali); sisanya best-effort per perangkat.
            $sent         = 0;
            $invalidIds   = [];
            $failedOthers = 0;
            foreach ($devices as $dev) {
                $status = FcmClient::sendToToken((string) $dev['token'], $title, $body, $absUrl, $data);
                if ($status === 'sent') {
                    $sent++;
                } elseif ($status === 'invalid_token') {
                    $invalidIds[] = (int) $dev['id'];
                } else {
                    $failedOthers++;
                }
            }

            // Perangkat dengan token ditolak FCM tidak valid lagi — hapus
            // barisnya agar tidak dicoba terus. Kegagalan pembersihan tidak
            // menggagalkan notifikasi (inbox sudah dibuat).
            self::purgeInvalidDevices($invalidIds);

            if ($sent > 0) {
                return ['status' => self::PUSH_SENT, 'error' => null];
            }
            if ($invalidIds !== [] && $failedOthers === 0) {
                return ['status' => self::PUSH_INVALID_TOKEN, 'error' => $errorFor(self::PUSH_INVALID_TOKEN)];
            }

            return ['status' => self::PUSH_FAILED, 'error' => $errorFor(self::PUSH_FAILED)];
        } catch (Throwable $e) {
            log_message('warning', 'Notifier push gagal user ' . $userId . ': ' . $e->getMessage());

            return [
                'status' => self::PUSH_FAILED,
                'error'  => mb_substr('Pengiriman push gagal: ' . $e->getMessage(), 0, 255),
            ];
        }
    }

    /**
     * Hapus baris perangkat push yang token-nya ditolak FCM (invalid).
     */
    private static function purgeInvalidDevices(array $deviceIds): void
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $deviceIds),
            static fn (int $v): bool => $v > 0
        )));
        if ($ids === []) {
            return;
        }

        try {
            Database::connect()->table('user_fcm_devices')->whereIn('id', $ids)->delete();
        } catch (Throwable $e) {
            log_message('warning', 'Notifier gagal membersihkan perangkat invalid: ' . $e->getMessage());
        }
    }

    /**
     * Catat hasil satu percobaan push ke baris inbox. Kegagalan
     * pencatatan hanya masuk log — inbox tidak boleh hilang karenanya.
     *
     * @param array{status:string,error:?string} $result
     */
    private static function recordPushResult(int $notificationId, array $result, int $attemptsBefore): void
    {
        if ($notificationId <= 0) {
            return;
        }

        $status = (string) ($result['status'] ?? self::PUSH_FAILED);
        $error  = $result['error'] ?? null;
        $now    = date('Y-m-d H:i:s');

        $update = [
            'push_status'     => $status,
            'push_attempts'   => $attemptsBefore + 1,
            'push_last_error' => $status === self::PUSH_SENT ? null : ($error !== null && $error !== '' ? mb_substr($error, 0, 255) : 'Pengiriman push gagal.'),
            'updated_at'      => $now,
        ];

        if ($status === self::PUSH_SENT) {
            $update['push_sent_at'] = $now;
        }

        try {
            (new NotificationModel())->update($notificationId, $update);
        } catch (Throwable $e) {
            log_message('warning', 'Notifier gagal mencatat hasil push notifikasi ' . $notificationId . ': ' . $e->getMessage());
        }
    }
}

<?php

namespace App\Controllers;

use App\Libraries\FcmClient;
use App\Libraries\Notifier;
use CodeIgniter\Controller;
use Config\Database;

/**
 * Monitor Status FCM — dashboard kesehatan push notification.
 *
 * Menampilkan:
 * - Status konfigurasi FCM (web + server)
 * - Statistik push (berhasil/gagal/pending) per periode
 * - Statistik perangkat terdaftar
 * - Antrean push yang gagal dan perlu retry
 *
 * Akses: admin atau pemegang permission system.backup.
 */
class FcmMonitorController extends Controller
{
    public function index()
    {
        helper(['url']);

        $deny = $this->requireAccess();
        if ($deny !== null) {
            return $deny;
        }

        $db = Database::connect();

        // ---- Status konfigurasi ----
        $config = [
            'web_configured'    => FcmClient::webConfigured(),
            'server_configured' => FcmClient::configured(),
            'project_id'        => FcmClient::projectId() !== '' ? FcmClient::projectId() : null,
            'vapid_set'         => FcmClient::vapidPublicKey() !== '',
        ];

        // ---- Statistik push (30 hari terakhir) ----
        $since30 = date('Y-m-d H:i:s', strtotime('-30 days'));
        $since7  = date('Y-m-d H:i:s', strtotime('-7 days'));
        $today   = date('Y-m-d') . ' 00:00:00';

        $stats = [
            'today' => $this->pushStats($db, $today),
            'week'  => $this->pushStats($db, $since7),
            'month' => $this->pushStats($db, $since30),
        ];

        // ---- Statistik perangkat ----
        $devices = [
            'total'   => (int) $db->table('user_fcm_devices')->countAllResults(),
            'users'   => (int) $db->table('user_fcm_devices')->distinct()->countAllResults('user_id'),
        ];

        // ---- Push yang perlu retry (pending/failed, attempts < max) ----
        $retryQueue = $db->table('notifications')
            ->select('id, user_id, type, title, push_status, push_attempts, created_at')
            ->whereIn('push_status', [Notifier::PUSH_PENDING, Notifier::PUSH_FAILED])
            ->where('push_attempts <', Notifier::PUSH_MAX_ATTEMPTS)
            ->orderBy('created_at', 'DESC')
            ->limit(20)
            ->get()
            ->getResultArray();

        $retryCount = (int) $db->table('notifications')
            ->whereIn('push_status', [Notifier::PUSH_PENDING, Notifier::PUSH_FAILED])
            ->where('push_attempts <', Notifier::PUSH_MAX_ATTEMPTS)
            ->countAllResults();

        // ---- Status per type notifikasi (30 hari) ----
        $byType = $db->table('notifications')
            ->select('type, push_status, COUNT(*) as cnt')
            ->where('created_at >=', $since30)
            ->groupBy('type, push_status')
            ->get()
            ->getResultArray();

        // ---- Daftar pesan FCM: filter status + pencarian + paginasi ----
        $statusOptions = [
            Notifier::PUSH_SENT,
            Notifier::PUSH_PENDING,
            Notifier::PUSH_FAILED,
            Notifier::PUSH_INVALID_TOKEN,
            Notifier::PUSH_NO_TOKEN,
            Notifier::PUSH_NOT_CONFIGURED,
            Notifier::PUSH_LEGACY,
        ];

        $filters = [
            'status' => trim((string) ($this->request->getGet('status') ?? '')),
            'q'      => trim((string) ($this->request->getGet('q') ?? '')),
        ];
        if ($filters['status'] !== '' && ! in_array($filters['status'], $statusOptions, true)) {
            $filters['status'] = '';
        }

        $perPage = 25;
        $page    = max(1, (int) ($this->request->getGet('page') ?? 1));

        $messageTotal = (int) $this->messagesQuery($db, $filters)->countAllResults();
        $totalPages   = max(1, (int) ceil($messageTotal / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }

        $messages = $this->messagesQuery($db, $filters)
            ->select('n.id, n.user_id, u.username, u.email, n.type, n.title, n.body, n.url, n.push_status, n.push_attempts, n.push_last_error, n.push_sent_at, n.is_read, n.created_at')
            ->orderBy('n.id', 'DESC')
            ->limit($perPage, ($page - 1) * $perPage)
            ->get()
            ->getResultArray();

        // Hitungan per status (semua waktu) untuk ringkasan filter.
        $statusCounts = [];
        foreach ($db->table('notifications')->select('push_status, COUNT(*) AS cnt')->groupBy('push_status')->get()->getResultArray() as $r) {
            $statusCounts[(string) ($r['push_status'] ?? '')] = (int) $r['cnt'];
        }

        return view('panel/system/fcm_monitor', [
            'title'         => 'Monitor Status FCM',
            'pageHeading'   => 'Monitor Status FCM',
            'activeMenu'    => 'fcm_monitor',
            'config'        => $config,
            'stats'         => $stats,
            'devices'       => $devices,
            'retryQueue'    => $retryQueue,
            'retryCount'    => $retryCount,
            'byType'        => $byType,
            'messages'      => $messages,
            'messageTotal'  => $messageTotal,
            'page'          => $page,
            'perPage'       => $perPage,
            'totalPages'    => $totalPages,
            'filters'       => $filters,
            'statusOptions' => $statusOptions,
            'statusCounts'  => $statusCounts,
        ]);
    }

    /** Query builder dasar daftar pesan FCM (dipakai hitung total & ambil baris). */
    private function messagesQuery($db, array $filters)
    {
        $builder = $db->table('notifications n')
            ->join('users u', 'u.id = n.user_id', 'left');

        if (($filters['status'] ?? '') !== '') {
            $builder->where('n.push_status', $filters['status']);
        }
        if (($filters['q'] ?? '') !== '') {
            $q = $filters['q'];
            $builder->groupStart()
                ->like('n.title', $q)
                ->orLike('n.body', $q)
                ->orLike('n.type', $q)
                ->orLike('u.username', $q)
                ->groupEnd();
        }

        return $builder;
    }

    /** Retry semua push yang gagal (redirect dengan hasil). */
    public function retry()
    {
        helper(['url']);

        $deny = $this->requireAccess();
        if ($deny !== null) {
            return $deny;
        }

        $limit = (int) ($this->request->getPost('limit') ?? 100);
        $limit = max(1, min(500, $limit));

        $summary = Notifier::retryFailedPushes($limit);

        return redirect()->to(site_url('panel/system/fcm-monitor'))
            ->with('success', sprintf(
                'Retry selesai: %d dipindai, %d terkirim, %d gagal, %d token invalid.',
                $summary['scanned'], $summary['sent'], $summary['failed'], $summary['invalid_token']
            ));
    }

    /** Statistik push per periode. */
    private function pushStats($db, string $since): array
    {
        $hasColumns = $db->fieldExists('push_status', 'notifications');
        if (! $hasColumns) {
            return ['total' => 0, 'sent' => 0, 'failed' => 0, 'pending' => 0, 'other' => 0];
        }

        $base = $db->table('notifications')->where('created_at >=', $since);

        return [
            'total'   => (clone $base)->countAllResults(),
            'sent'    => (clone $base)->where('push_status', Notifier::PUSH_SENT)->countAllResults(),
            'failed'  => (clone $base)->where('push_status', Notifier::PUSH_FAILED)->countAllResults(),
            'pending' => (clone $base)->where('push_status', Notifier::PUSH_PENDING)->countAllResults(),
            'other'   => (clone $base)->whereNotIn('push_status', [
                Notifier::PUSH_SENT, Notifier::PUSH_FAILED, Notifier::PUSH_PENDING,
            ])->countAllResults(),
        ];
    }

    /** Cek akses: admin atau pemegang system.backup. */
    private function requireAccess(): ?\CodeIgniter\HTTP\RedirectResponse
    {
        if (can('system.backup', 'user.manage')) {
            return null;
        }

        return redirect()->to(site_url('panel'))->with('error', 'Anda tidak berhak membuka Monitor Status FCM.');
    }
}

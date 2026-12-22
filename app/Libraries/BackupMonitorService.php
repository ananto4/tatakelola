<?php

namespace App\Libraries;

use Config\Database;
use RuntimeException;
use Throwable;

/**
 * Service Monitor Backup — penerima laporan hasil cron sinkronisasi eksternal
 * (mis. sync-sipp.sh di VPS) via REST api/v1/backup/report.
 *
 * Prinsip (desain v3.1):
 * - Auto-register job: field `job` yang belum dikenal-insert ke backup_jobs
 *   dengan default; jenis cron baru tidak butuh perubahan kode/aplikasi.
 * - Idempoten: client_run_key (UUID per run) UNIQUE — POST ulang/retry hanya
 *   memperbarui run yang sama (targets diganti sesuai payload terbaru); flag
 *   `notified` TIDAK di-reset sehingga notifikasi tidak dobel.
 * - Agregat server-side: fail_count & target_total dihitung dari array targets
 *   — nilai deklarasi klien tidak dipercaya. Status 'ok' namun ada target
 *   fail dipaksa menjadi 'failed'.
 * - Staleness & periode laporan memakai runs.created_at (waktu terima server)
 *   — kebal perbedaan clock/zona waktu server pelapor.
 * - Retensi: run lama di-prune tiap report (env backup.retentionDays; nilai
 *   < 90 diabaikan — perlindungan minimum demi laporan tahunan).
 *
 * Notifikasi masalah & watchdog stale ditambahkan berlapis (lihat method
 * notifyProblem/watchdogCheck pada tahap berikutnya) — ingest di sini murni
 * penyimpanan agar mudah diuji terisolasi.
 */
class BackupMonitorService
{
    /** Status run yang sah. */
    public const STATUSES = ['ok', 'failed', 'skipped', 'error'];

    /** Batas entri target per report (payload abuse guard). */
    public const TARGET_LIMIT = 500;

    private const JOB_KEY_RE = '/^[a-z0-9][a-z0-9._-]{0,63}$/i';
    private const UUID_RE    = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    /**
     * Proses satu payload report (belum terverifikasi) dari API controller.
     *
     * @param array<string,mixed> $payload
     *
     * @return array<string,mixed> Ringkasan: run_id, job_id, job_key, job_new,
     *                             replaced, status, fail_count, target_total, pruned
     * @throws RuntimeException Payload tidak valid (API memetakan ke HTTP 422)
     */
    public static function handleReport(array $payload): array
    {
        $db = Database::connect();

        // ---- Validasi & normalisasi field scalar ----
        $jobKey = strtolower(trim((string) ($payload['job'] ?? '')));
        if (! preg_match(self::JOB_KEY_RE, $jobKey)) {
            throw new RuntimeException('Field "job" wajib diisi: huruf/angka/titik/strip-underscore, maksimum 64 karakter.');
        }

        $runKey = strtolower(trim((string) ($payload['run_key'] ?? '')));
        if (! preg_match(self::UUID_RE, $runKey)) {
            throw new RuntimeException('Field "run_key" wajib berupa UUID unik per eksekusi (kunci idempoten/retry).');
        }

        $status = (string) ($payload['status'] ?? 'ok');
        if (! in_array($status, self::STATUSES, true)) {
            throw new RuntimeException('Field "status" harus salah satu dari: ok | failed | skipped | error.');
        }

        $rawTargets = $payload['targets'] ?? [];
        if (! is_array($rawTargets)) {
            throw new RuntimeException('Field "targets" harus berupa array objek {source, dest, status, exit_code, message}.');
        }
        if (count($rawTargets) > self::TARGET_LIMIT) {
            throw new RuntimeException('Entri target melebihi batas ' . self::TARGET_LIMIT . ' per report.');
        }

        // ---- Normalisasi targets (entry tanpa source diabaikan, bukan fatal) ----
        $targets   = [];
        $failCount = 0;
        foreach ($rawTargets as $t) {
            if (! is_array($t)) {
                continue;
            }
            $source = mb_substr(trim((string) ($t['source'] ?? '')), 0, 255);
            if ($source === '') {
                continue;
            }
            $dest    = mb_substr(trim((string) ($t['dest'] ?? '')), 0, 255);
            $msg     = mb_substr(trim((string) ($t['message'] ?? '')), 0, 255);
            $tStatus = ((string) ($t['status'] ?? 'ok')) === 'fail' ? 'fail' : 'ok';
            $tExit   = $t['exit_code'] ?? null;

            if ($tStatus === 'fail') {
                $failCount++;
            }

            $targets[] = [
                'source_path' => $source,
                'dest_path'   => $dest !== '' ? $dest : null,
                'status'      => $tStatus,
                'exit_code'   => is_numeric($tExit) ? (int) $tExit : null,
                'message'     => $msg !== '' ? $msg : null,
            ];
        }
        $targetTotal = count($targets);

        // Sanity check server-side: klien mengaku OK tetapi ada target gagal.
        if ($status === 'ok' && $failCount > 0) {
            $status = 'failed';
        }

        $exitCode = $payload['exit_code'] ?? null;
        $host     = mb_substr(trim((string) ($payload['source_host'] ?? '')), 0, 150);
        $note     = mb_substr(trim((string) ($payload['note'] ?? '')), 0, 255);
        $now      = date('Y-m-d H:i:s');

        $db->transStart();

        // ---- Job: ambil atau auto-register ----
        $job    = $db->table('backup_jobs')->where('job_key', $jobKey)->get()->getRowArray();
        $jobNew = false;
        if ($job === null) {
            $db->table('backup_jobs')->insert([
                'job_key'    => $jobKey,
                'label'      => $jobKey,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $job    = ['id' => (int) $db->insertID()];
            $jobNew = true;
        }
        $jobId = (int) $job['id'];

        // ---- Run: idempoten lewat client_run_key ----
        $existing = $db->table('backup_runs')->where('client_run_key', $runKey)->get()->getRowArray();

        $runData = [
            'job_id'       => $jobId,
            'source_host'  => $host !== '' ? $host : null,
            'status'       => $status,
            'exit_code'    => is_numeric($exitCode) ? (int) $exitCode : null,
            'fail_count'   => $failCount,
            'target_total' => $targetTotal,
            'started_at'   => self::normalizeDateTime($payload['started_at'] ?? null),
            'finished_at'  => self::normalizeDateTime($payload['finished_at'] ?? null),
            'note'         => $note !== '' ? $note : null,
        ];

        $replaced = false;
        if ($existing !== null) {
            // Replay/run sama: perbarui baris (notified dipertahankan) + ganti targets.
            $runId = (int) $existing['id'];
            $db->table('backup_runs')->where('id', $runId)->update($runData);
            $db->table('backup_run_targets')->where('run_id', $runId)->delete();
            $replaced = true;
        } else {
            // client_run_key WAJIB ikut saat insert (kolom NOT NULL UNIQUE);
            // jalur update tidak menyentuhnya (kunci tetap sama).
            $runData['client_run_key'] = $runKey;
            $runData['created_at']     = $now;
            $db->table('backup_runs')->insert($runData);
            $runId = (int) $db->insertID();
        }

        if ($targets !== []) {
            $rows = [];
            foreach ($targets as $t) {
                $rows[] = $t + ['run_id' => $runId, 'created_at' => $now];
            }
            $db->table('backup_run_targets')->insertBatch($rows);
        }

        // ---- Retensi prune (proteksi laporan tahunan: minimum 90 hari) ----
        $days   = self::retentionDays();
        $cutoff = date('Y-m-d H:i:s', strtotime('-' . $days . ' days'));
        $pruned = 0;
        $old    = $db->table('backup_runs')->where('created_at <', $cutoff)->countAllResults();
        if ($old > 0) {
            $db->table('backup_runs')->where('created_at <', $cutoff)->delete();
            $pruned = $old; // targets ikut CASCADE
        }

        $db->transComplete();

        if ($db->transStatus() === false) {
            // Detail galat SQL hanya ke log server — klien cukup pesan generik.
            $err = is_callable([$db, 'error']) ? $db->error() : [];
            log_message('error', 'BackupMonitor trans gagal: ' . json_encode($err));

            throw new RuntimeException('Gagal menyimpan report backup (transaksi database di-rollback).');
        }

        // ---- Lapisan notifikasi (commit sudah aman): masalah run dikirim ke
        // pemegang backup.manage (+admin built-in Notifier). Ingest tidak boleh
        // gagalkan simpan gara-gara notifikasi — galat ditahan & di-log.
        $notified = false;
        try {
            $notified = self::maybeNotifyProblem($jobId, $runId, $status, $targets, $note);
        } catch (Throwable $e) {
            log_message('error', 'BackupMonitor notify gagal: ' . $e->getMessage());
        }

        return [
            'run_id'       => $runId,
            'job_id'       => $jobId,
            'job_key'      => $jobKey,
            'job_new'      => $jobNew,
            'replaced'     => $replaced,
            'status'       => $status,
            'fail_count'   => $failCount,
            'target_total' => $targetTotal,
            'pruned'       => $pruned,
            'notified'     => $notified,
        ];
    }

    /**
     * Normalisasi datetime longgar dari server pelapor ke 'Y-m-d H:i:s'.
     * Menerima 'YYYY-MM-DD HH:MM[:SS]' dan varian ISO 'T'; tidak sah => null.
     */
    private static function normalizeDateTime(mixed $value): ?string
    {
        $v = trim((string) ($value ?? ''));
        if ($v === '') {
            return null;
        }
        $ts = strtotime(str_replace('T', ' ', $v));

        return $ts === false ? null : date('Y-m-d H:i:s', $ts);
    }

    /** Hari retensi (env backup.retentionDays; < 90 diabaikan => default 400). */
    public static function retentionDays(): int
    {
        $v = (int) env('backup.retentionDays');

        return $v >= 90 ? $v : 400;
    }

    /** Satu run berdasarkan id (halaman detail panel). NULL bila tidak ada. */
    public static function findRun(int $runId): ?array
    {
        $row = Database::connect()->table('backup_runs')->where('id', $runId)->get()->getRowArray();

        return $row === null ? null : $row;
    }

    /** Baris target sebuah run (halaman detail panel), urut source_path. */
    public static function runTargets(int $runId): array
    {
        return Database::connect()->table('backup_run_targets')
            ->where('run_id', $runId)
            ->orderBy('source_path', 'ASC')
            ->get()->getResultArray();
    }

    /**
     * Ringkasan seluruh job + run terakhir masing-masing — dasar endpoint
     * GET api/v1/backup/status, kartu panel, dan watchdog.
     *
     * is_stale: job aktif tanpa report lebih dari stale_hours (job yang belum
     * pernah lapormu dihitung dari umurnya sejak registrasi). Job nonaktif
     * tidak pernah dianggap stale.
     *
     * @return list<array<string,mixed>>
     */
    public static function jobOverview(): array
    {
        $db   = Database::connect();
        $jobs = $db->table('backup_jobs')
            ->orderBy('label', 'ASC')
            ->orderBy('job_key', 'ASC')
            ->get()->getResultArray();

        $out = [];
        foreach ($jobs as $job) {
            $last = $db->table('backup_runs')
                ->where('job_id', (int) $job['id'])
                ->orderBy('created_at', 'DESC')
                ->orderBy('id', 'DESC')
                ->limit(1)
                ->get()->getRowArray();

            $hours    = max(1, (int) $job['stale_hours']);
            $isActive = (int) $job['is_active'] === 1;
            $isStale  = false;
            $secs     = null;

            if ($last !== null) {
                $lastTs  = strtotime((string) $last['created_at']);
                $secs    = $lastTs === false ? null : time() - $lastTs;
                $isStale = $isActive && $secs !== null && $secs > $hours * 3600;
            } else {
                // Terdaftar tapi belum pernah lapor: stale setelah masa tenggang
                // (= stale_hours sejak job dibuat) supaya job pra-registrasi
                // yang skripnya belum dipasang segera ketahuan.
                $age     = time() - (int) strtotime((string) $job['created_at']);
                $isStale = $isActive && $age > $hours * 3600;
            }

            $out[] = [
                'id'                 => (int) $job['id'],
                'job_key'            => (string) $job['job_key'],
                'label'              => (string) (($job['label'] ?? '') !== '' ? $job['label'] : $job['job_key']),
                'stale_hours'       => $hours,
                'is_active'         => $isActive,
                'last_status'       => $last['status'] ?? null,
                'last_run_at'       => $last['created_at'] ?? null,
                'last_fail_count'   => isset($last['fail_count']) ? (int) $last['fail_count'] : null,
                'last_target_total' => isset($last['target_total']) ? (int) $last['target_total'] : null,
                'seconds_since_last'=> $secs,
                'is_stale'          => $isStale,
            ];
        }

        return $out;
    }

    /**
     * Notifikasi masalah satu run (dipanggil tepat setelah commit ingest).
     *
     * Aturan (desain v3.1):
     * - Job nonaktif (is_active=0)  -> diam total (run tetap tercatat).
     * - Status failed/error         -> kirim.
     * - Status skipped              -> HANYA bila run sebelumnya (job sama)
     *   juga skipped (skip berurutan); skip tunggal = overlap wajar, diam.
     * - Flag run.notified           -> maks satu upaya notifikasi per run
     *   (replay/report ulang tidak dobel).
     *
     * Penerima: pemegang permission backup.manage + admin (built-in query
     * Notifier::userIdsWithPermission) via notifyPermissionHolders — inbox +
     * push FCM otomatis.
     *
     * @param list<array<string,mixed>> $targets target ternormalisasi run ini
     */
    public static function maybeNotifyProblem(int $jobId, int $runId, string $status, array $targets, ?string $note): bool
    {
        helper(['url']);
        $db = Database::connect();

        $job = $db->table('backup_jobs')->where('id', $jobId)->get()->getRowArray();
        if ($job === null || (int) ($job['is_active'] ?? 0) !== 1) {
            return false;
        }

        $run = $db->table('backup_runs')->where('id', $runId)->get()->getRowArray();
        if ($run === null || (int) ($run['notified'] ?? 0) === 1) {
            return false; // belum ada / sudah pernah dinotifikasi
        }

        $problem = null;
        if ($status === 'failed' || $status === 'error') {
            $problem = $status;
        } elseif ($status === 'skipped') {
            $prev = $db->table('backup_runs')
                ->where('job_id', $jobId)
                ->where('id !=', $runId)
                ->orderBy('created_at', 'DESC')
                ->orderBy('id', 'DESC')
                ->limit(1)
                ->get()->getRowArray();
            if ($prev !== null && ($prev['status'] ?? '') === 'skipped') {
                $problem = 'skipped';
            }
        }
        if ($problem === null) {
            return false;
        }

        $label = (string) (($job['label'] ?? '') !== '' ? $job['label'] : $job['job_key']);
        $when  = (string) ($run['created_at'] ?? '');

        if ($problem === 'error') {
            $title = 'Backup ERROR — ' . $label;
            $body  = 'Proses berhenti dengan galat' . (($note ?? '') !== '' ? ': ' . mb_substr((string) $note, 0, 120) : '')
                . ' pada ' . $when . '. Cron/skrip di server pelapor kemungkinan bermasalah.';
        } elseif ($problem === 'failed') {
            $fc = (int) ($run['fail_count'] ?? 0);
            $tt = (int) ($run['target_total'] ?? 0);
            $title = 'Backup GAGAL — ' . $label;
            $body  = $fc . '/' . $tt . ' target gagal pada ' . $when . '.';
            $failSrc = [];
            foreach ($targets as $t) {
                if (($t['status'] ?? '') === 'fail') {
                    $failSrc[] = (string) ($t['source_path'] ?? '');
                }
            }
            if ($failSrc !== []) {
                $shown = array_slice($failSrc, 0, 5);
                $body .= ' Target: ' . implode(', ', $shown)
                    . (count($failSrc) > 5 ? ' +' . (count($failSrc) - 5) . ' lagi' : '') . '.';
            }
        } else {
            $title = 'Backup SKIP berurutan — ' . $label;
            $body  = 'Dua eksekusi berturut-turut terlewati pada ' . $when
                . ' (proses sebelumnya mungkin masih berjalan/lama).';
        }

        Notifier::notifyPermissionHolders(
            'backup.manage',
            'backup.failed',
            $title,
            $body,
            site_url('panel/monitor-backup/' . $runId),
            null,
            ['backup_run_id' => $runId, 'backup_job_id' => $jobId]
        );

        // Tandai meski hasil kirim tak diketahui persis: satu upaya per run,
        // anti badai notifikasi saat replay beruntun.
        $db->table('backup_runs')->where('id', $runId)->update(['notified' => 1]);

        return true;
    }

    /**
     * Watchdog "backup bisu" — dipanggil dari reminder:dispatch (piggyback
     * cron yang sudah ada; TANPA entri cron baru). Job aktif yang belum
     * laporan hasil selama stale_hours dinotifikasi ke pemegang backup.manage
     * (+admin), cap 1 notif per 24 jam per job (last_stale_notified_at).
     *
     * Job yang terdaftar tapi BELUM PERNAH lapor dihitung dari umurnya sejak
     * registrasi — pra-registrasi dari panel pun segera ketahuan.
     *
     * @return array{checked:int,notified:int,candidates:int}
     */
    public static function watchdogCheck(bool $dryRun = false): array
    {
        helper(['url']);
        $db    = Database::connect();
        $jobs  = $db->table('backup_jobs')->where('is_active', 1)->get()->getResultArray();
        $now   = time();
        $stats = ['checked' => 0, 'notified' => 0, 'candidates' => 0];

        foreach ($jobs as $job) {
            $stats['checked']++;
            $hours = max(1, (int) $job['stale_hours']);

            $last = $db->table('backup_runs')
                ->where('job_id', (int) $job['id'])
                ->orderBy('created_at', 'DESC')
                ->orderBy('id', 'DESC')
                ->limit(1)
                ->get()->getRowArray();

            // Acuan umur: waktu terima run terakhir, atau sejak job dibuat.
            $refSrc = $last !== null ? (string) ($last['created_at'] ?? '') : (string) ($job['created_at'] ?? '');
            $refTs  = $refSrc === '' ? false : strtotime($refSrc);
            if ($refTs === false || ($now - $refTs) <= $hours * 3600) {
                continue; // masih dalam ambang / acuan tidak sah
            }

            // Cap harian per job.
            $lastNotif = ! empty($job['last_stale_notified_at']) ? strtotime((string) $job['last_stale_notified_at']) : 0;
            if ($lastNotif > 0 && ($now - $lastNotif) < 86400) {
                continue;
            }

            $stats['candidates']++;
            if ($dryRun) {
                continue; // hitung saja — tanpa kirim/tandai
            }

            $label = (string) (($job['label'] ?? '') !== '' ? $job['label'] : $job['job_key']);
            $ageH  = (int) floor(($now - $refTs) / 3600);

            $body = $last !== null
                ? 'Job "' . $label . '" belum melaporkan hasil selama ±' . $ageH . ' jam (terakhir diterima '
                    . $refSrc . '), melewati ambang ' . $hours . ' jam. Cron/skrip di server pelapor kemungkinan berhenti atau gagal mengirim report.'
                : 'Job "' . $label . '" terdaftar sejak ' . $refSrc . ' namun belum pernah menerima laporan apa pun (ambang '
                    . $hours . ' jam). Skrip pelapor mungkin belum dipasang.';

            Notifier::notifyPermissionHolders(
                'backup.manage',
                'backup.stale',
                'Backup tidak lapor — ' . $label,
                $body,
                site_url('panel/monitor-backup'),
                null,
                ['backup_job_id' => (int) $job['id']]
            );

            $db->table('backup_jobs')->where('id', (int) $job['id'])->update([
                'last_stale_notified_at' => date('Y-m-d H:i:s'),
                'updated_at'             => date('Y-m-d H:i:s'),
            ]);

            $stats['notified']++;
        }

        return $stats;
    }
}
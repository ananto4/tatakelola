<?php

namespace App\Libraries;

use Config\Database;
use RuntimeException;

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
}
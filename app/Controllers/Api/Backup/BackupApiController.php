<?php

namespace App\Controllers\Api\Backup;

use App\Libraries\BackupMonitorService;
use CodeIgniter\Controller;
use RuntimeException;
use Throwable;

/**
 * API Monitor Backup — penerima laporan hasil cron sinkronisasi dari server
 * lain (mis. sync-sipp.sh di VPS) serta ringkasan status untuk monitoring
 * eksternal.
 *
 * Auth Bearer token via filter 'backupauth' (env backup.api.token), bukan
 * sesi/CSRF browser. Stateless: 1 report = 1 request; idempoten per
 * client_run_key sehingga retry cron aman (tidak menduplikasi run/notif).
 *
 * Endpoint:
 *  POST api/v1/backup/report — simpan satu hasil eksekusi (job auto-register).
 *  GET  api/v1/backup/status — ringkasan job + run terakhir (read-only).
 */
class BackupApiController extends Controller
{
    /**
     * POST api/v1/backup/report — body JSON payload laporan.
     * 200 sukses; 422 payload tidak valid; 500 galat tak terduga (ter-log).
     */
    public function report()
    {
        $payload = $this->request->getJSON(true);
        if (! is_array($payload)) {
            return $this->respondError(422, 'Body harus objek JSON yang valid.');
        }

        try {
            $summary = BackupMonitorService::handleReport($payload);
        } catch (RuntimeException $e) {
            return $this->respondError(422, $e->getMessage());
        } catch (Throwable $e) {
            log_message('error', 'MonitorBackup report gagal: ' . $e->getMessage());

            return $this->respondError(500, 'Galat internal saat memproses report.');
        }

        return $this->response->setJSON([
            'status'       => 'ok',
            'run_id'       => $summary['run_id'],
            'job_key'      => $summary['job_key'],
            'job_new'      => $summary['job_new'],
            'replaced'     => $summary['replaced'],
            'run_status'   => $summary['status'],
            'fail_count'   => $summary['fail_count'],
            'target_total' => $summary['target_total'],
            'pruned'       => $summary['pruned'],
            'notified'     => $summary['notified'] ?? false,
            'received_at'  => date('c'),
        ]);
    }

    /**
     * GET api/v1/backup/status — ringkasan semua job + run terakhir
     * (untuk UptimeRobot/monitor eksternal; read-only).
     */
    public function status()
    {
        try {
            $jobs = BackupMonitorService::jobOverview();
        } catch (Throwable $e) {
            log_message('error', 'MonitorBackup status gagal: ' . $e->getMessage());

            return $this->respondError(500, 'Galat internal saat mengambil status.');
        }

        return $this->response->setJSON([
            'status' => 'ok',
            'time'   => date('c'),
            'jobs'   => $jobs,
        ]);
    }

    private function respondError(int $code, string $message)
    {
        return $this->response->setStatusCode($code)->setJSON([
            'status'  => 'error',
            'message' => $message,
        ]);
    }
}
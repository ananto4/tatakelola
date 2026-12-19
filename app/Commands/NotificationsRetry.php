<?php

namespace App\Commands;

use App\Libraries\AuditLog;
use App\Libraries\CronHeartbeat;
use App\Libraries\Notifier;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Throwable;

/**
 * Ulangi push FCM yang belum terkirim (push_status pending|failed).
 *
 * Ini BUKAN outbox/antrean wajib: push normal tetap dicoba sinkron
 * sesudah inbox disimpan. Command ini hanya jalur perbaikan bila
 * pengiriman pertama gagal (jaringan/FCM sesaat) — jalankan manual
 * atau lewat cron bila diinginkan, mis.:
 *   php spark notifications:retry
 *   php spark notifications:retry --limit=200 --max-attempts=5
 *
 * Baris lama sebelum migrasi 000032 (push_attempts=0, status pending)
 * ikut terpilih selama belum mencapai batas percobaan.
 */
class NotificationsRetry extends BaseCommand
{
    protected $group       = 'App';
    protected $name        = 'notifications:retry';
    protected $description = 'Ulangi push FCM yang pending/gagal (batas percobaan dapat diatur).';

    /**
     * @var array<string,string>
     */
    protected $options = [
        '--limit'        => 'Maksimum notifikasi yang diproses dalam satu jalan (default 100).',
        '--max-attempts' => 'Batas total percobaan per notifikasi (default 3).',
        '--heartbeat-interval' => 'Interval cron deteksi heartbeat dalam detik (default 60).',
        '--cron' => 'Tandai panggilan dari cron agar heartbeat tercatat.',
    ];

    public function run(array $params)
    {
        $limit       = $this->optionInt($params, 'limit', 100);
        $maxAttempts = $this->optionInt($params, 'max-attempts', Notifier::PUSH_MAX_ATTEMPTS);
        $heartbeatInterval=$this->optionInt($params,'heartbeat-interval',60);
        $isCron=self::optionBool($params,'cron');

        if ($isCron) {
            CronHeartbeat::touch('notifications:retry',$heartbeatInterval,true);
        }

        CLI::write('Memproses ulang push pending/gagal (limit=' . $limit . ', max-attempts=' . $maxAttempts . ')...');

        try {
            $summary = Notifier::retryFailedPushes($limit, $maxAttempts);
        } catch (Throwable $e) {
            CLI::error('Gagal menjalankan retry push: ' . $e->getMessage());
            log_message('error', 'notifications:retry gagal: ' . $e->getMessage());

            return EXIT_ERROR;
        }

        CLI::write('Dipindai          : ' . $summary['scanned']);
        CLI::write('Terkirim (sent)   : ' . $summary['sent'], $summary['sent'] > 0 ? 'green' : null);
        CLI::write('Gagal             : ' . $summary['failed'], $summary['failed'] > 0 ? 'yellow' : null);
        CLI::write('Token invalid     : ' . $summary['invalid_token'], $summary['invalid_token'] > 0 ? 'yellow' : null);
        CLI::write('Belum ada token   : ' . $summary['no_token']);
        CLI::write('FCM belum disiap  : ' . $summary['not_configured']);
        CLI::write('Dilewati (batas)  : ' . $summary['skipped_limit']);

        // Hanya catat audit bila ada yang benar-benar dipindai, agar
        // jalan kosong dari cron tidak mengotori log audit.
        if ($summary['scanned'] > 0) {
            AuditLog::record('notification.push_retry', 'notifications', null, [
                'limit'          => $limit,
                'max_attempts'   => $maxAttempts,
                'scanned'        => $summary['scanned'],
                'sent'           => $summary['sent'],
                'failed'         => $summary['failed'],
                'invalid_token'  => $summary['invalid_token'],
                'no_token'       => $summary['no_token'],
                'not_configured' => $summary['not_configured'],
                'skipped_limit'  => $summary['skipped_limit'],
            ]);
        }

        return EXIT_SUCCESS;
    }

    private static function optionBool(array $params, string $key): bool
    {
        if (! array_key_exists($key,$params) && ! array_key_exists('--'.$key,$params)) {
            return false;
        }
        $raw=$params[$key] ?? $params['--'.$key] ?? true;
        if ($raw === true) return true;
        if ($raw === false) return false;
        return strtolower((string) $raw) !== 'false' && (string) $raw !== '';
    }

    /**
     * @param array<string,mixed> $params
     */
    private function optionInt(array $params, string $key, int $default): int
    {
        $raw = $params['--' . $key] ?? $params[$key] ?? null;
        if ($raw === null || $raw === '' || $raw === true) {
            return $default;
        }

        $value = (int) $raw;

        return $value > 0 ? $value : $default;
    }
}

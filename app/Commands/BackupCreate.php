<?php

namespace App\Commands;

use App\Libraries\DatabaseBackup;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Throwable;

/**
 * `php spark backup:create` — cadangan terjadwal (cron) memakai
 * library yang sama dengan tombol UI dan backup pra-update.
 *
 * Contoh crontab (sekali sehari pukul 02.00):
 *   0 2 * * * cd /path/ke/app && php spark backup:create >> writable/logs/backup.log 2>&1
 */
class BackupCreate extends BaseCommand
{
    protected $group       = 'App';
    protected $name        = 'backup:create';
    protected $description = 'Buat cadangan database (.sql.gz + arsip writable/uploads) ke writable/backups/.';

    public function run(array $params)
    {
        $label = trim((string) ($params['label'] ?? ''));
        $allowNoFiles = isset($params['no-files']);

        $backup = new DatabaseBackup();
        if (! $backup->acquireLock()) {
            CLI::error('Proses backup/restore lain masih berjalan; backup dibatalkan.');

            return EXIT_ERROR;
        }

        try {
            $m = $backup->create('cron', $label !== '' ? $label : null, ! $allowNoFiles);
            CLI::write('Cadangan dibuat : ' . $m['filename'], 'green');
            CLI::write('Tabel / baris   : ' . $m['table_count'] . ' / ' . $m['row_count']);
            CLI::write('Ukuran          : ' . $m['size_bytes'] . ' byte (SHA-256 ' . $m['sha256'] . ')');
            if (! empty($m['notes'])) {
                CLI::write('Catatan         : ' . $m['notes'], 'yellow');
            }

            return EXIT_SUCCESS;
        } catch (Throwable $e) {
            CLI::error('Pembuatan cadangan gagal: ' . $e->getMessage());

            return EXIT_ERROR;
        } finally {
            $backup->releaseLock();
        }
    }
}

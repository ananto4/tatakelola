<?php

namespace App\Commands;

use App\Libraries\VersionCheck;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Throwable;

/**
 * `php spark update:check` — segarkan cache cek pembaruan Dashboard
 * (writable/cache/update_check.json) tanpa membuka UI.
 *
 * Contoh crontab (sekali per jam):
 *   0 * * * * cd /path/ke/app && php spark update:check >> writable/logs/update-check.log 2>&1
 */
class UpdateCheck extends BaseCommand
{
    protected $group       = 'App';
    protected $name        = 'update:check';
    protected $description = 'Segarkan cache cek pembaruan Dashboard (writable/cache/update_check.json).';

    public function run(array $params)
    {
        $checker = new VersionCheck();

        try {
            $info = $checker->check();
        } catch (Throwable $e) {
            CLI::error('Pengecekan pembaruan gagal: ' . $e->getMessage());

            return EXIT_ERROR;
        }

        $local  = $info['local'] ?? [];
        $remote = is_array($info['remote'] ?? null) ? $info['remote'] : null;

        CLI::write('Lokal   : v' . (string) ($local['name'] ?? '-') . ' (build ' . (string) ($local['build'] ?? '-') . ')');
        if ($remote !== null) {
            CLI::write('Remote  : v' . (string) ($remote['name'] ?? '-') . ' (build ' . (string) ($remote['build'] ?? '-') . ')');
        } else {
            CLI::write('Remote  : tidak diketahui (cek gagal; cache lama dipertahankan)');
        }

        if (! empty($info['has_update'])) {
            CLI::write('Pembaruan tersedia: ' . count($info['changelog'] ?? []) . ' rilis menunggu. Banner Dashboard akan menampilkannya.', 'green');
        } else {
            CLI::write('Sudah menggunakan versi terbaru.', 'green');
        }

        return EXIT_SUCCESS;
    }
}

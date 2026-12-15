<?php

namespace App\Controllers;

use App\Libraries\Updater;
use App\Libraries\VersionCheck;
use Throwable;

class UpdaterController extends BaseController
{
    public function index(): string
    {
        helper(['url', 'form']);

        $checker = new VersionCheck();
        $status  = null;
        $error   = null;

        try {
            $status = $checker->check();
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }

        return view('updater', [
            'local'  => $checker->localVersion(),
            'status' => $status,
            'error'  => $error,
        ]);
    }

    public function run()
    {
        try {
            $updater = new Updater();
            $result  = $updater->apply();

            if (! $result['updated']) {
                return redirect()->to('/updater')->with('message', 'Aplikasi sudah menggunakan versi terbaru.');
            }

            return redirect()->to('/updater')->with(
                'message',
                "Berhasil diperbarui ke versi {$result['version']} (build {$result['build']}). "
                . "{$result['files_count']} berkas diperbarui, {$result['removed_count']} berkas dihapus."
                . (! empty($result['backup']) ? " Backup pra-update: {$result['backup']}." : '')
                . (! empty($result['migration_error'])
                    ? ' PERINGATAN: migrasi pasca-update gagal (' . $result['migration_error']
                      . '). Pulihkan dari menu Backup Database bila aplikasi tidak normal.'
                    : '')
            );
        } catch (Throwable $e) {
            return redirect()->to('/updater')->with('error', 'Update gagal: ' . $e->getMessage());
        }
    }
}
<?php

declare(strict_types=1);

$root = dirname(__DIR__);
require $root . '/app/Libraries/Integrity.php';

use App\Libraries\Integrity;

$ref = $argv[1] ?? 'HEAD';
exec('git -C ' . escapeshellarg($root) . ' ls-tree -r -z --name-only ' . escapeshellarg($ref), $lines, $rc);
if ($rc !== 0) {
    fwrite(STDERR, "Gagal membaca commit {$ref}.\n");
    exit(1);
}

$all  = array_values(array_filter(explode("\0", implode("\n", $lines))));
$read = static function (string $path) use ($root, $ref): ?string {
    $cmd = 'git -C ' . escapeshellarg($root) . ' show ' . escapeshellarg("{$ref}:{$path}") . ' 2>/dev/null';
    $out = shell_exec($cmd);
    return is_string($out) ? $out : null;
};

$cfg = $read('app/Config/Release.php') ?? '';
preg_match_all('/-----BEGIN PUBLIC KEY-----.*?-----END PUBLIC KEY-----/s', $cfg, $k);

try {
    $signed = Integrity::verified(
        $read('version.json') ?? '',
        $read('integrity.json') ?? '',
        $read('version.sig') ?? '',
        $k[0]
    );
} catch (Throwable $e) {
    fwrite(STDERR, "DITOLAK: {$e->getMessage()}\nJalankan: php deploy/rilis.php \"catatan rilis\"\n");
    exit(1);
}

foreach ($all as $p) {
    if (in_array($p, Integrity::META, true) || str_starts_with($p, '.github/')) {
        continue;
    }
    $body = $read($p);
    if (! isset($signed['files'][$p]) || $body === null || Integrity::hash($body) !== $signed['files'][$p]) {
        fwrite(STDERR, "DITOLAK: Berkas {$p} berubah di luar rilis bertanda tangan.\n");
        exit(1);
    }
}

echo "Rilis bertanda tangan valid: v{$signed['name']} (build {$signed['build']}).\n";
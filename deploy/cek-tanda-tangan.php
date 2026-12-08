<?php

declare(strict_types=1);

$root = dirname(__DIR__);
require $root . '/app/Libraries/Integrity.php';

use App\Libraries\Integrity;

$ref = $argv[1] ?? 'HEAD';
if (! preg_match('/^[A-Za-z0-9_.\/^~-]+$/', $ref)) {
    fwrite(STDERR, "Commit tidak valid.\n");
    exit(2);
}

$spec = [
    0 => ['pipe', 'r'],
    1 => ['pipe', 'w'],
    2 => ['pipe', 'w'],
];

$lsProc = proc_open(['git', '-C', $root, 'ls-tree', '-r', '-z', '--name-only', $ref], $spec, $lsPipes);
if (! is_resource($lsProc)) {
    fwrite(STDERR, "Gagal menjalankan git ls-tree.\n");
    exit(2);
}
fclose($lsPipes[0]);
$lsStdout = stream_get_contents($lsPipes[1]);
fclose($lsPipes[1]);
fclose($lsPipes[2]);
$lsCode = proc_close($lsProc);

if ($lsCode !== 0 || ! is_string($lsStdout)) {
    fwrite(STDERR, "Gagal membaca isi commit {$ref}.\n");
    exit(2);
}

$all = array_values(array_filter(explode("\0", $lsStdout), static fn (string $p): bool => $p !== ''));

$read = static function (string $path) use ($root, $ref): ?string {
    $pSpec = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $proc = proc_open(['git', '-C', $root, 'show', "{$ref}:{$path}"], $pSpec, $pipes);
    if (! is_resource($proc)) {
        return null;
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($proc);

    return ($code === 0 && is_string($stdout)) ? $stdout : null;
};

$cfg = $read('app/Config/Release.php') ?? '';
preg_match_all('/-----BEGIN PUBLIC KEY-----.*?-----END PUBLIC KEY-----/s', $cfg, $k);

$bad    = [];
$signed = null;

try {
    $signed = Integrity::verified(
        $read('version.json') ?? '',
        $read('integrity.json') ?? '',
        $read('version.sig') ?? '',
        $k[0] ?? []
    );
} catch (Throwable $e) {
    fwrite(STDERR, "\nDITOLAK: tanda tangan rilis tidak sah ({$e->getMessage()}).\n");
}

if ($signed) {
    foreach ($all as $p) {
        if (in_array($p, Integrity::META, true) || str_starts_with($p, '.github/')) {
            continue;
        }
        $body = $read($p);
        if (! isset($signed['files'][$p])) {
            $bad[] = "  + {$p} (belum tercantum di integrity.json)";
        } elseif ($body === null || Integrity::hash($body) !== $signed['files'][$p]) {
            $bad[] = "  ~ {$p} (isi berbeda dengan yang ditandatangani)";
        }
    }

    foreach (array_diff(array_keys($signed['files']), $all) as $p) {
        $bad[] = "  - {$p} (tercantum di integrity.json tetapi tidak ada di commit)";
    }
}

if ($signed && ! $bad) {
    printf("Rilis bertanda tangan utuh: versi %s (build %d), %d berkas.\n", $signed['name'], $signed['build'], count($signed['files']));
    exit(0);
}

if ($bad) {
    fwrite(
        STDERR,
        "\nDITOLAK: berkas berikut tidak cocok dengan rilis bertanda tangan:\n"
        . implode("\n", array_slice($bad, 0, 30))
        . (count($bad) > 30 ? "\n  ... dan " . (count($bad) - 30) . " lainnya" : '')
        . "\n"
    );
}

fwrite(
    STDERR,
    "\nJalankan: php deploy/rilis.php \"catatan rilis\"\n"
    . "agar perubahan terbungkus sebagai rilis bertanda tangan yang valid.\n\n"
);
exit(1);
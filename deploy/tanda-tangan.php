<?php

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$root = dirname(__DIR__);
chdir($root);
require $root . '/app/Libraries/Integrity.php';

use App\Libraries\Integrity;

$keyPath = $argv[1] ?? '';
if ($keyPath === '' || ! is_file($keyPath)) {
    fwrite(STDERR, "Kunci privat tidak ditemukan.\n");
    exit(1);
}

$privPem = (string) file_get_contents($keyPath);
$privKey = openssl_pkey_get_private($privPem);
if (! $privKey) {
    fwrite(STDERR, "Kunci privat tidak valid.\n");
    exit(1);
}

$versionJson = (string) file_get_contents('version.json');
$ver         = json_decode($versionJson, true);
if (! is_array($ver) || empty($ver['build'])) {
    fwrite(STDERR, "version.json tidak valid.\n");
    exit(1);
}

exec('git ls-files -z', $out, $rc);
if ($rc !== 0) {
    fwrite(STDERR, "Gagal membaca daftar berkas git.\n");
    exit(1);
}

$all   = array_values(array_filter(explode("\0", implode("\n", $out))));
$files = [];

foreach ($all as $path) {
    if (in_array($path, Integrity::META, true) || str_starts_with($path, '.github/')) {
        continue;
    }
    if (is_file($path)) {
        $files[$path] = Integrity::hash((string) file_get_contents($path));
    }
}
ksort($files);

$integrityData = [
    'build' => (int) $ver['build'],
    'name'  => (string) ($ver['name'] ?? '1.0.0'),
    'files' => $files,
];

$integrityJson = json_encode($integrityData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
file_put_contents('integrity.json', $integrityJson);

$payload = Integrity::payload($versionJson, $integrityJson);
if (! openssl_sign($payload, $sig, $privKey, OPENSSL_ALGO_SHA256)) {
    fwrite(STDERR, "Gagal membuat tanda tangan digital.\n");
    exit(1);
}

file_put_contents('version.sig', base64_encode($sig) . "\n");
echo "Berhasil menandatangani " . count($files) . " berkas untuk build {$ver['build']}.\n";
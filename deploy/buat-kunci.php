<?php

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$home = getenv('USERPROFILE') ?: (getenv('HOME') ?: '');
if ($home === '' || ! is_dir($home)) {
    fwrite(STDERR, "Folder pengguna tidak ditemukan.\n");
    exit(1);
}

$dir  = rtrim($home, '\\/') . DIRECTORY_SEPARATOR . 'tatakelola-rilis';
$priv = $dir . DIRECTORY_SEPARATOR . 'rilis-private.pem';
$pub  = $dir . DIRECTORY_SEPARATOR . 'rilis-public.pem';

if (is_file($priv)) {
    echo "Kunci sudah ada di: {$priv}\n";
    echo "Kunci publik:\n" . file_get_contents($pub) . "\n";
    exit(0);
}

$opts = [
    'private_key_bits' => 3072,
    'private_key_type' => OPENSSL_KEYTYPE_RSA,
];

$key = @openssl_pkey_new($opts);
if (! $key) {
    $phpDir = dirname(PHP_BINARY);
    $candidates = [
        getenv('OPENSSL_CONF') ?: '',
        $phpDir . '/extras/ssl/openssl.cnf',
        $phpDir . '/extras/openssl/openssl.cnf',
        $phpDir . '/ssl/openssl.cnf',
        dirname($phpDir) . '/apache/conf/openssl.cnf',
        dirname($phpDir) . '/apache/bin/openssl.cnf',
        dirname($phpDir) . '/usr/ssl/openssl.cnf',
    ];

    foreach ($candidates as $cnf) {
        if ($cnf !== '' && is_file($cnf)) {
            $tryKey = @openssl_pkey_new($opts + ['config' => $cnf]);
            if ($tryKey) {
                $key = $tryKey;
                $opts['config'] = $cnf;
                break;
            }
        }
    }
}

if (! $key) {
    fwrite(STDERR, "Gagal membuat kunci RSA: " . (openssl_error_string() ?: 'openssl.cnf tidak ditemukan') . "\n");
    exit(1);
}

$exportOpts = isset($opts['config']) ? ['config' => $opts['config']] : [];
if (! openssl_pkey_export($key, $privPem, null, $exportOpts)) {
    fwrite(STDERR, "Gagal mengekspor kunci privat: " . openssl_error_string() . "\n");
    exit(1);
}

$pubPem = openssl_pkey_get_details($key)['key'];

if (! is_dir($dir)) {
    mkdir($dir, 0700, true);
}

file_put_contents($priv, $privPem);
@chmod($priv, 0600);
file_put_contents($pub, $pubPem);

echo "Kunci privat disimpan di: {$priv}\n";
echo "Salin kunci publik berikut ke app/Config/Release.php:\n\n{$pubPem}\n";
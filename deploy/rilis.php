<?php

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$root = dirname(__DIR__);
chdir($root);

$git = static function (string $args, ?int &$rc = null): array {
    exec('git ' . $args . ' 2>&1', $out, $rc);
    return $out;
};

$fail = static function (string $msg): void {
    fwrite(STDERR, "GAGAL: {$msg}\n");
    exit(1);
};

$note = trim((string) ($argv[1] ?? ''));
$next = trim((string) ($argv[2] ?? ''));

if ($note === '') {
    $fail('Gunakan: php deploy/rilis.php "Catatan perubahan" [nomor-versi]');
}

$last = trim(implode('', $git('log -1 --format=%H -- version.sig')));
$git('add -A');

$skip    = '#^(\.github/|\.gitignore$|version\.json$|integrity\.json$|version\.sig$|writable/|public/uploads/)#';
$changed = [];
$removed = [];

if ($last !== '') {
    foreach ($git('diff --cached --name-status -M ' . escapeshellarg($last)) as $line) {
        $p  = preg_split('/\t/', $line);
        $st = $p[0][0] ?? '';
        if ($st === 'R') {
            $removed[] = $p[1];
            $changed[] = $p[2];
        } elseif ($st === 'D') {
            $removed[] = $p[1];
        } elseif (isset($p[1])) {
            $changed[] = $p[1];
        }
    }
} else {
    $changed = $git('diff --cached --name-only');
}

$changed = array_values(array_filter(array_unique($changed), static fn ($f) => ! preg_match($skip, $f)));
$removed = array_values(array_filter(array_unique($removed), static fn ($f) => ! preg_match($skip, $f)));

// Selaraskan dengan allowlist Updater (app/Config/Release.php):
// rilis tidak boleh memasukkan jalur yang akan ditolak updater di
// server satker. README.md diizinkan (allowFiles); jalur root lain
// (composer.*, spark, deploy/, tests/, public/ di luar assets) dilewati
// dari daftar unduhan — berkasnya tetap ter-commit di git untuk
// pengembangan, hanya tidak ikut paket update. integrity.json tetap
// menandatangani seluruh repo; updater hanya mengunduh yang terdaftar.
$updaterAllowed = static function (string $f): bool {
    if (in_array($f, ['version.json', 'integrity.json', 'version.sig', 'README.md'], true)) {
        return true;
    }
    return str_starts_with($f, 'app/') || str_starts_with($f, 'public/assets/');
};
$changed = array_values(array_filter($changed, $updaterAllowed));
$removed = array_values(array_filter($removed, $updaterAllowed));

if (! $changed && ! $removed) {
    $fail('Tidak ada perubahan berkas untuk dirilis.');
}

// Cek sintaks PHP pada berkas yang berubah
foreach ($changed as $f) {
    if (str_ends_with($f, '.php') && is_file($f)) {
        exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($f) . ' 2>&1', $out, $rc);
        if ($rc !== 0) {
            $fail("Galat sintaks PHP pada {$f}");
        }
    }
}

$v = is_file('version.json')
    ? json_decode((string) file_get_contents('version.json'), true)
    : ['build' => 0, 'name' => '1.0.0', 'releases' => []];

$oldName = (string) ($v['name'] ?? '1.0.0');
if ($next === '') {
    $parts = array_map('intval', explode('.', $oldName) + [1, 0, 0]);
    $next  = $last === '' ? $oldName : "{$parts[0]}.{$parts[1]}." . ($parts[2] + 1);
}

$build = (int) ($v['build'] ?? 0) + 1;
$date  = date('Y-m-d');
$rel   = [
    'build'   => $build,
    'name'    => $next,
    'version' => $date,
    'notes'   => $note,
    'files'   => $changed,
];
if ($removed) {
    $rel['removed'] = $removed;
}

$v['build']    = $build;
$v['name']     = $next;
$v['version']  = $date;
$v['releases'] = array_merge([$rel], $v['releases'] ?? []);

file_put_contents(
    'version.json',
    json_encode($v, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n"
);

$home = getenv('USERPROFILE') ?: (getenv('HOME') ?: '');
$key  = getenv('RILIS_KEY') ?: rtrim($home, '\\/') . '/tatakelola-rilis/rilis-private.pem';
if (! is_file($key)) {
    $fail("Kunci privat tidak ditemukan di {$key}. Jalankan php deploy/buat-kunci.php dulu.");
}

$git('add -A');
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/deploy/tanda-tangan.php') . ' ' . escapeshellarg($key), $rc);
if ($rc !== 0) {
    $fail('Penandatanganan gagal.');
}

$git('add -A');
$git('commit -q -m ' . escapeshellarg("rilis: v{$next} (build {$build}) - {$note}"), $rc);
if ($rc !== 0) {
    $fail('Commit rilis gagal.');
}

echo "Rilis v{$next} (build {$build}) berhasil dibuat. Jalankan: git push -u origin main\n";
<?php

namespace App\Libraries;

use RuntimeException;

class Integrity
{
    public const META = ['version.json', 'integrity.json', 'version.sig'];

    public static function hash(string $content): string
    {
        return hash('sha256', str_replace("\r\n", "\n", $content));
    }

    public static function payload(string $versionJson, string $integrityJson): string
    {
        return self::hash($versionJson) . "\n" . self::hash($integrityJson);
    }

    /**
     * @param string[] $publicKeys
     * @return array{build:int,name:string,version:string,files:array<string,string>}
     */
    public static function verified(
        string $versionJson,
        string $integrityJson,
        string $versionSigB64,
        array $publicKeys
    ): array {
        if ($versionJson === '' || $integrityJson === '' || trim($versionSigB64) === '') {
            throw new RuntimeException('Metadata rilis atau tanda tangan tidak lengkap.');
        }

        $sig = base64_decode(trim($versionSigB64), true);
        if ($sig === false) {
            throw new RuntimeException('Format tanda tangan base64 tidak valid.');
        }

        $payload = self::payload($versionJson, $integrityJson);
        $valid   = false;

        foreach ($publicKeys as $pem) {
            $pem = trim($pem);
            if ($pem === '' || str_contains($pem, 'TEMPEL_KUNCI_PUBLIK')) {
                continue;
            }
            if (@openssl_verify($payload, $sig, $pem, OPENSSL_ALGO_SHA256) === 1) {
                $valid = true;
                break;
            }
        }

        if (! $valid) {
            throw new RuntimeException('Tanda tangan digital rilis tidak sah.');
        }

        $ver = json_decode($versionJson, true);
        $int = json_decode($integrityJson, true);

        if (! is_array($ver) || ! is_array($int) || ! isset($int['files']) || ! is_array($int['files'])) {
            throw new RuntimeException('Isi version.json atau integrity.json rusak.');
        }

        if ((int) ($ver['build'] ?? 0) !== (int) ($int['build'] ?? -1)) {
            throw new RuntimeException('Nomor build antara version.json dan integrity.json tidak cocok.');
        }

        return [
            'build'   => (int) $ver['build'],
            'name'    => (string) ($ver['name'] ?? '1.0.0'),
            'version' => (string) ($ver['version'] ?? ''),
            'files'   => $int['files'],
        ];
    }
}
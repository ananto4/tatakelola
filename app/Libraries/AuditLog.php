<?php

namespace App\Libraries;

use Config\Database;
use Throwable;

/**
 * Mencatat perubahan sensitif. Kegagalan mencatat tidak menggagalkan aksi
 * pengguna, tetapi selalu masuk log aplikasi.
 */
class AuditLog
{
    /**
     * @param array<string,mixed> $details
     */
    public static function record(string $action, ?string $targetType = null, int|string|null $targetId = null, array $details = []): void
    {
        try {
            $session = session();

            Database::connect()->table('audit_logs')->insert([
                'actor_user_id' => $session->get('user_id') ? (int) $session->get('user_id') : null,
                'actor_name'    => mb_substr((string) ($session->get('user_name') ?? ''), 0, 150) ?: null,
                'action'        => $action,
                'target_type'   => $targetType,
                'target_id'     => $targetId !== null ? (string) $targetId : null,
                'details'       => $details === [] ? null : json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'ip_address'    => service('request')->getIPAddress(),
                'created_at'    => date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $e) {
            log_message('error', 'Gagal mencatat audit (' . $action . '): ' . $e->getMessage());
        }
    }
}
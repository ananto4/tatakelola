<?php

/**
 * Helper notifikasi untuk layout panel: ID user yang sedang login dan
 * jumlah notifikasi yang belum dibaca (badge topbar). Dibaca langsung
 * dari sesi + model; aman dipanggil dari view mana pun di panel.
 */

use App\Models\NotificationModel;

if (! function_exists('current_user_id')) {
    function current_user_id(): int
    {
        $v = session()->get('user_id');
        return $v ? (int) $v : 0;
    }
}

if (! function_exists('unread_notifications_count')) {
    function unread_notifications_count(): int
    {
        $userId = current_user_id();
        if ($userId <= 0) {
            return 0;
        }
        try {
            return (new NotificationModel())->unreadCount($userId);
        } catch (Throwable $e) {
            // Tabel belum ada (belum migrasi): badge 0, bukan error 500.
            log_message('error', 'Hitung notifikasi gagal: ' . $e->getMessage());
            return 0;
        }
    }
}

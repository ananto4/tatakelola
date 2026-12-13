<?php

namespace App\Models;

use CodeIgniter\Model;

class NotificationModel extends Model
{
    protected $table            = 'notifications';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'user_id',
        'type',
        'title',
        'body',
        'url',
        'is_read',
        'read_at',
        'push_status',
        'push_attempts',
        'push_last_error',
        'push_sent_at',
    ];

    protected array $casts = [
        'id'            => 'integer',
        'user_id'       => 'integer',
        'is_read'       => 'boolean',
        'push_attempts' => 'integer',
    ];

    /**
     * Jumlah notifikasi yang belum dibaca milik satu user (badge topbar).
     */
    public function unreadCount(int $userId): int
    {
        if ($userId <= 0) {
            return 0;
        }

        return $this->where('user_id', $userId)->where('is_read', 0)->countAllResults();
    }

    /**
     * Daftar notifikasi terbaru milik satu user.
     *
     * @return list<array<string,mixed>>
     */
    public function forUser(int $userId, int $limit = 100): array
    {
        if ($userId <= 0) {
            return [];
        }

        return $this->where('user_id', $userId)
            ->orderBy('id', 'DESC')
            ->findAll(max(1, $limit));
    }

    /**
     * Tandai satu notifikasi sebagai dibaca HANYA bila milik user sendiri.
     * Mengembalikan jumlah baris terpengaruh (0 = bukan miliknya/tidak ada).
     */
    public function markRead(int $notificationId, int $userId): int
    {
        if ($notificationId <= 0 || $userId <= 0) {
            return 0;
        }

        $this->db->table($this->table)
            ->where('id', $notificationId)
            ->where('user_id', $userId)
            ->where('is_read', 0)
            ->update([
                'is_read'    => 1,
                'read_at'    => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);

        return $this->db->affectedRows();
    }

    /**
     * Tandai semua belum dibaca milik user sebagai dibaca.
     */
    public function markAllRead(int $userId): int
    {
        if ($userId <= 0) {
            return 0;
        }

        $now = date('Y-m-d H:i:s');
        $this->db->table($this->table)
            ->where('user_id', $userId)
            ->where('is_read', 0)
            ->update([
                'is_read'    => 1,
                'read_at'    => $now,
                'updated_at' => $now,
            ]);

        return $this->db->affectedRows();
    }
}

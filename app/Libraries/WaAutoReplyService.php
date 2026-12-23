<?php

namespace App\Libraries;

use Config\Database;

/**
 * Jawaban Otomatis Kustom WhatsApp — aturan exact-match kata kunci -> balasan
 * (gaya FAQ) yang dikelola admin dari panel Pengaturan WhatsApp (wa.manage).
 *
 * Urutan prioritas ketat (guardrail utama, lihat WaApiController::message):
 *   1. Percakapan/state machine aktif  — SELALU menang (aturan tidak boleh
 *      menyela alur tiket/cuti; jawaban angka kategori ditelan handleStep).
 *   2. Pemicu transaksi ("buat tiket", "ajukan cuti", ...).
 *   3. Intent sistem bawaan + angka menu 1-4 (cuti/helpdesk/keluar/data).
 *   4. ATURAN KUSTOM di sini — hanya mencapai titik ini bila 1-3 gagal cocok.
 *   5. Fallback terakhir: menu fitur bawaan (menuReply).
 *
 * Normalisasi identik dua arah (teks masuk webhook & keyword saat disimpan):
 * trim + huruf kecil + kerikan whitespace jadi satu spasi. v1 hanya exact
 * match penuh — "contains" sengaja belum ada demi keamanan kata bawaan.
 *
 * Keyword yang Bentrok Ditolak Saat Simpan (validate()): kata escape bawaan,
 * angka murni 1-9 (pintasan menu/jawaban kategori), pola intent layanan, dan
 * pola pemicu transaksi — constant di bawah SENGARNya mencerminkan
 * WaApiController; ubah salah sisi => wajib ubah sisi lain (ada E2E pengikat).
 */
class WaAutoReplyService
{
    /** Kata escape bawaan bot (batal sesi/pergangan ke menu). */
    public const ESCAPE_WORDS = ['batal', 'menu', 'bantuan', 'help', 'cancel'];

    /** Pola intent layanan bawaan — cermin persis WaApiController::resolveService. */
    public const SERVICE_PATTERNS = [
        'cuti'     => '/\bcuti\b|\blibur\b|annual|sisa cuti/',
        'helpdesk' => '/help\s?desk|\btik\b|insiden|kendala|error|issue|gangguan/',
        'keluar'   => '/keluar|\bsilk\b|izin keluar|pulang|exit/',
        'data'     => '/\bdata\b|profil|profile|biodata|pegawai|identitas/',
    ];

    /** Pola pemicu transaksi bawaan — cermin persis WaApiController::message. */
    public const TRIGGER_PATTERNS = [
        '/buat\s+tiket|tiket\s+baru|\bbuat\b|lapor\s+kendala|aduan|keluh\s+kesah/',
        '/ajukan.*cuti|cuti.*baru|ajuan\s+cuti|pengajuan\s+cuti|mau\s+cuti|izin\s+cuti|pengin\s+cuti/',
    ];

    public const MAX_KEYWORD = 100;
    public const MAX_REPLY   = 1000;

    /** Normalisasi pemicu: trim + huruf kecil + spasi tunggal. */
    public static function normalize(string $text): string
    {
        $t = mb_strtolower(trim($text));

        return (string) preg_replace('/\s+/u', ' ', $t);
    }

    /**
     * Validasi kandidat aturan sebelum simpan.
     *
     * @return list<string> daftar galat; kosong = valid.
     */
    public static function validate(string $keywordRaw, string $replyRaw): array
    {
        $kw    = self::normalize($keywordRaw);
        $reply = trim($replyRaw);
        $err   = [];

        if ($kw === '' || mb_strlen($kw) > self::MAX_KEYWORD) {
            $err[] = 'Keyword wajib diisi, maksimal ' . self::MAX_KEYWORD . ' karakter.';
        }
        if ($reply === '' || mb_strlen($reply) > self::MAX_REPLY) {
            $err[] = 'Balasan wajib diisi, maksimal ' . self::MAX_REPLY . ' karakter.';
        }
        if ($err !== []) {
            return $err;
        }

        // Angka murni dipesan untuk pintasan menu & jawaban kategori state machine.
        if (preg_match('/^\d+$/', $kw)) {
            $err[] = 'Keyword angka dipesan untuk pintasan menu (balas 1-4) dan jawaban dalam percakapan.';
        }
        if (in_array($kw, self::ESCAPE_WORDS, true)) {
            $err[] = 'Keyword "' . $kw . '" adalah kata bawaan bot (batal/menu/bantuan/help/cancel) — pilih kata lain.';
        }
        foreach (self::SERVICE_PATTERNS as $svc => $pattern) {
            if (preg_match($pattern, $kw)) {
                $err[] = 'Keyword bentrok dengan kata kunci layanan bawaan (' . $svc . ') — intent sistem selalu menang atas aturan kustom.';
                break;
            }
        }
        foreach (self::TRIGGER_PATTERNS as $pattern) {
            if (preg_match($pattern, $kw)) {
                $err[] = 'Keyword bentrok dengan pemicu transaksi bawaan ("buat tiket"/"ajukan cuti") — pilih kata lain.';
                break;
            }
        }

        return $err;
    }

    /** Seluruh aturan urut keyword (untuk tabel kelola panel). */
    public static function all(): array
    {
        return Database::connect()
            ->table('wa_auto_replies')
            ->orderBy('keyword', 'ASC')
            ->get()
            ->getResultArray();
    }

    /** Satu aturan berdasarkan id (null bila tidak ada). */
    public static function find(int $id): ?array
    {
        $row = Database::connect()
            ->table('wa_auto_replies')
            ->where('id', $id)
            ->get()
            ->getRowArray();

        return $row ?: null;
    }

    /**
     * Exact-match terhadap aturan AKTIF; yang cocok menaikkan hits (atomik di SQL).
     * Teks mentah dinormalisasi di dalam fungsi (normalisasi sama dengan simpan).
     * Dipanggil WaApiController HANYA setelah semua intent bawaan gagal cocok.
     */
    public static function match(string $textRaw): ?array
    {
        $normalized = self::normalize($textRaw);
        if ($normalized === '') {
            return null;
        }

        $db  = Database::connect();
        $row = $db->table('wa_auto_replies')
            ->where('keyword', $normalized)
            ->where('is_active', 1)
            ->get()
            ->getRowArray();

        if ($row === null) {
            return null;
        }

        $db->table('wa_auto_replies')
            ->where('id', (int) $row['id'])
            ->set('hits', 'hits + 1', false)
            ->update();

        return $row;
    }
}
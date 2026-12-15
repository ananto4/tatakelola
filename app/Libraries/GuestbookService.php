<?php

namespace App\Libraries;

use App\Models\GuestbookSessionModel;
use App\Models\GuestbookSettingModel;
use App\Models\GuestPurposeModel;
use App\Models\GuestVisitModel;
use Config\Database;
use RuntimeException;
use Throwable;

/**
 * Buku Tamu — logika inti (tanpa approval berjenjang).
 *
 * Alur yang diimplementasikan:
 *  1. Petugas mengaktifkan form publik (sesi bertoken + kedaluwarsa);
 *     QR di cetak PDF dari token aktif. Form publik hanya hidup
 *     selama sesi aktif — tanpa pilihan pegawai.
 *  2. Kiriman publik divalidasi GPS DI SERVER (haversine terhadap
 *     titik satker, radius default 100 m) sebelum masuk antrean.
 *  3. Petugas memproses antrean: memilih pegawai yang ditemui
 *     (atau tanpa pegawai — tetap dicatat) -> notifikasi inbox/FCM
 *     ke pegawai.
 *  4. Pegawai mengonfirmasi pertemuan -> notifikasi balik ke petugas
 *     yang menugaskan (dan pemegang guestbook.manage lain).
 * Petugas juga dapat mencatat manual (source=officer, tanpa GPS).
 */
class GuestbookService
{
    public const STATUS_WAITING   = 'menunggu';
    public const STATUS_ASSIGNED  = 'ditugaskan';
    public const STATUS_CONFIRMED = 'dikonfirmasi';
    public const STATUS_INSIDE    = 'di_dalam';
    public const STATUS_DONE      = 'selesai';
    public const STATUS_CANCELLED = 'batal';

    public const SOURCE_OFFICER = 'officer';
    public const SOURCE_PUBLIC  = 'publik';

    /** @var list<string> status yang dihitung sebagai "perlu diproses petugas" */
    public const PENDING_FOR_OFFICER = [self::STATUS_WAITING];

    /** Ambang default sesi form publik (menit). */
    private const SESSION_TTL_MINUTES = 480;

    /**
     * Waktu "sekarang" dalam zona aplikasi (Asia/Makassar).
     *
     * Kolom sesi disimpan sebagai DATETIME naive, jadi tulis & baca
     * WAJIB memakai zona yang sama. `date()`/`time()` polos mengikuti
     * zona default proses: benar di request web CI4 (CodeIgniter
     * memasang appTimezone), tapi salah bila service dipanggil dari
     * CLI/spark (TZ sistem, mis. UTC) — sesi 8 jam bisa langsung
     * dianggap kedaluwarsa. Karena itu semua konversi sesi di sini
     * eksplisit memakai app_timezone().
     */
    private function appNow(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone(app_timezone())))->format('Y-m-d H:i:s');
    }

    private function appNowPlusMinutes(int $minutes): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone(app_timezone())))
            ->modify('+' . $minutes . ' minutes')
            ->format('Y-m-d H:i:s');
    }

    /** Parse DATETIME naive tersimpan sebagai waktu zona aplikasi -> timestamp. */
    private function appTimestamp(string $value): int
    {
        return (new \DateTimeImmutable($value, new \DateTimeZone(app_timezone())))->getTimestamp();
    }

    // ------------------------------------------------------------------ setting

    /** @return array<string,mixed>|null */
    public function setting(): ?array
    {
        try {
            return (new GuestbookSettingModel())->settingRow();
        } catch (Throwable) {
            return null;
        }
    }

    public function radiusMeters(): int
    {
        $row = $this->setting();

        return max(10, (int) ($row['radius_m'] ?? 100));
    }

    // ------------------------------------------------------------------ sesi publik

    /**
     * Aktifkan form publik untuk petugas: satu token aktif per petugas
     * (token lama petugas yang sama dicabut). Mengembalikan token.
     */
    public function activate(int $officerUserId): string
    {
        $db   = Database::connect();
        $now  = $this->appNow();
        $expr = $this->appNowPlusMinutes(self::SESSION_TTL_MINUTES);

        // Cabut sesi aktif petugas ini.
        $db->table('guestbook_sessions')
            ->where('created_by', $officerUserId)
            ->where('revoked_at IS NULL', null, false)
            ->update(['revoked_at' => $now]);

        $token = bin2hex(random_bytes(24));
        (new GuestbookSessionModel())->insert([
            'token'      => $token,
            'created_by' => $officerUserId,
            'expires_at' => $expr,
            'created_at' => $now,
        ], true);

        AuditLog::record('guestbook.activate', 'guestbook', 0, ['expires_at' => $expr]);

        return $token;
    }

    public function deactivate(int $officerUserId): void
    {
        $now = $this->appNow();
        Database::connect()->table('guestbook_sessions')
            ->where('created_by', $officerUserId)
            ->where('revoked_at IS NULL', null, false)
            ->update(['revoked_at' => $now]);

        AuditLog::record('guestbook.deactivate', 'guestbook', 0, []);
    }

    /** @return array<string,mixed>|null baris sesi aktif bila token sah & belum kedaluwarsa */
    public function activeSession(string $token): ?array
    {
        if (preg_match('/^[a-f0-9]{48}$/', $token) !== 1) {
            return null;
        }
        try {
            $row = Database::connect()->table('guestbook_sessions')
                ->where('token', $token)
                ->where('revoked_at IS NULL', null, false)
                ->get()
                ->getRowArray();
        } catch (Throwable) {
            return null;
        }
        if (! $row || $this->appTimestamp((string) ($row['expires_at'] ?? '')) <= time()) {
            return null;
        }

        return $row;
    }

    /** Token aktif milik petugas ini (untuk tampilan/QR), null bila tidak ada. */
    public function officerActiveToken(int $officerUserId): ?string
    {
        try {
            $row = Database::connect()->table('guestbook_sessions')
                ->where('created_by', $officerUserId)
                ->where('revoked_at IS NULL', null, false)
                ->where('expires_at >', $this->appNow())
                ->orderBy('id', 'DESC')
                ->get()
                ->getRowArray();
        } catch (Throwable) {
            return null;
        }

        return $row ? (string) $row['token'] : null;
    }

    // ------------------------------------------------------------------ GPS

    public function haversineMeters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earth = 6371000.0;
        $dLat  = deg2rad($lat2 - $lat1);
        $dLng  = deg2rad($lng2 - $lng1);
        $a     = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return $earth * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /**
     * Validasi posisi kiriman publik terhadap titik satker.
     *
     * @return array{ok:bool,message:string,distance_m:?int}
     */
    public function validatePublicPosition(?float $lat, ?float $lng): array
    {
        $setting = $this->setting();
        if ($setting === null || $setting['latitude'] === null || $setting['longitude'] === null) {
            return ['ok' => false, 'message' => 'Titik lokasi buku tamu belum diatur admin. Hubungi petugas.', 'distance_m' => null];
        }
        if ($lat === null || $lng === null) {
            return ['ok' => false, 'message' => 'Lokasi tidak terbaca. Izinkan akses lokasi pada browser Anda lalu coba lagi.', 'distance_m' => null];
        }

        $distance = (int) round($this->haversineMeters(
            (float) $setting['latitude'],
            (float) $setting['longitude'],
            $lat,
            $lng
        ));
        $radius = $this->radiusMeters();

        if ($distance > $radius) {
            return [
                'ok'          => false,
                'message'     => sprintf('Anda berada ±%d meter dari kantor. Form hanya dapat diisi dalam radius %d meter — silakan mendekat ke lokasi lalu coba lagi.', $distance, $radius),
                'distance_m'  => $distance,
            ];
        }

        return ['ok' => true, 'message' => '', 'distance_m' => $distance];
    }

    // ------------------------------------------------------------------ kunjungan

    /**
     * Catat kunjungan baru ke antrean petugas.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed> baris tersimpan
     */
    public function createVisit(array $input, string $source, ?int $createdBy, ?string $ip): array
    {
        $visitorName = trim((string) ($input['visitor_name'] ?? ''));
        if ($visitorName === '') {
            throw new RuntimeException('Nama tamu wajib diisi.');
        }

        $purposeId   = isset($input['purpose_id']) ? max(0, (int) $input['purpose_id']) : 0;
        $purposeName = null;
        if ($purposeId > 0) {
            $p = (new GuestPurposeModel())->find($purposeId);
            if ($p) {
                $purposeName = (string) $p['name'];
            } else {
                $purposeId = 0;
            }
        }

        $row = [
            'visitor_name'  => mb_substr($visitorName, 0, 150),
            'visitor_type'  => in_array((string) ($input['visitor_type'] ?? ''), ['perorangan', 'rombongan', 'instansi'], true)
                ? (string) $input['visitor_type'] : 'perorangan',
            'organization'  => trim((string) ($input['organization'] ?? '')) !== '' ? mb_substr(trim((string) $input['organization']), 0, 150) : null,
            'address'       => trim((string) ($input['address'] ?? '')) !== '' ? mb_substr(trim((string) $input['address']), 0, 255) : null,
            'phone'         => trim((string) ($input['phone'] ?? '')) !== '' ? mb_substr(trim((string) $input['phone']), 0, 30) : null,
            'email'         => trim((string) ($input['email'] ?? '')) !== '' ? mb_substr(trim((string) $input['email']), 0, 150) : null,
            'purpose_id'    => $purposeId > 0 ? $purposeId : null,
            'purpose_name'  => $purposeName,
            'purpose_text'  => trim((string) ($input['purpose_text'] ?? '')) !== '' ? mb_substr(trim((string) $input['purpose_text']), 0, 1000) : null,
            'party_count'   => max(1, min(999, (int) ($input['party_count'] ?? 1))),
            'vehicle_plate' => trim((string) ($input['vehicle_plate'] ?? '')) !== '' ? mb_substr(trim((string) $input['vehicle_plate']), 0, 20) : null,
            'status'        => self::STATUS_WAITING,
            'source'        => $source,
            'source_ip'     => $ip,
            'latitude'      => $input['latitude'] ?? null,
            'longitude'     => $input['longitude'] ?? null,
            'distance_m'    => $input['distance_m'] ?? null,
            'created_by'    => $createdBy,
            'notes'         => trim((string) ($input['notes'] ?? '')) !== '' ? mb_substr(trim((string) $input['notes']), 0, 1000) : null,
        ];

        $model = new GuestVisitModel();
        $id    = (int) $model->insert($row, true);

        AuditLog::record($source === self::SOURCE_PUBLIC ? 'guestbook.public_submit' : 'guestbook.manual_create', 'guest_visit', $id, ['source' => $source]);

        return (array) $model->find($id);
    }

    /**
     * Petugas memilih pegawai yang ditemui (0 = tanpa pegawai, tetap dicatat).
     * Mengirim notifikasi ke pegawai (bila punya akun).
     *
     * @return array<string,mixed>
     */
    public function assignEmployee(int $visitId, int $employeeId, int $officerUserId): array
    {
        $model = new GuestVisitModel();
        $visit = $model->find($visitId);
        if (! $visit) {
            throw new RuntimeException('Kunjungan tidak ditemukan.');
        }
        if ((string) $visit['status'] !== self::STATUS_WAITING) {
            throw new RuntimeException('Kunjungan ini sudah diproses.');
        }

        $employeeName = null;
        $positionName = null;
        if ($employeeId > 0) {
            $emp = Database::connect()->table('employees e')
                ->select('e.full_name, e.front_title, e.back_title, p.name AS position_name')
                ->join('positions p', 'p.id = e.position_id', 'left')
                ->where('e.id', $employeeId)
                ->where('e.is_active', 1)
                ->get()
                ->getRowArray();
            if (! $emp) {
                throw new RuntimeException('Pegawai tidak ditemukan atau tidak aktif.');
            }
            $employeeName = trim(((string) ($emp['front_title'] ?? '')) . ' ' . (string) $emp['full_name'] . ' ' . trim((string) ($emp['back_title'] ?? '')));
            $positionName = (string) ($emp['position_name'] ?? '');
        }

        $now = date('Y-m-d H:i:s');
        $model->update($visitId, [
            'employee_id'            => $employeeId > 0 ? $employeeId : null,
            'employee_name'          => $employeeName,
            'employee_position_name' => $positionName,
            'assigned_by'            => $officerUserId,
            'assigned_at'            => $now,
            'status'                 => $employeeId > 0 ? self::STATUS_ASSIGNED : self::STATUS_CONFIRMED,
            'confirmed_at'           => $employeeId > 0 ? null : $now,
        ]);

        AuditLog::record('guestbook.assign', 'guest_visit', $visitId, ['employee_id' => $employeeId]);

        if ($employeeId > 0) {
            $this->notifyEmployeeAssigned($visitId, $employeeId, $officerUserId);
        }

        return (array) $model->find($visitId);
    }

    /**
     * Pegawai mengonfirmasi akan menerima tamu.
     *
     * @return array<string,mixed>
     */
    public function confirmVisit(int $visitId, int $employeeId, int $actorUserId): array
    {
        $model = new GuestVisitModel();
        $visit = $model->find($visitId);
        if (! $visit) {
            throw new RuntimeException('Kunjungan tidak ditemukan.');
        }
        if ((int) ($visit['employee_id'] ?? 0) !== $employeeId) {
            throw new RuntimeException('Kunjungan ini bukan untuk Anda.');
        }
        if ((string) $visit['status'] !== self::STATUS_ASSIGNED) {
            throw new RuntimeException('Kunjungan ini sudah dikonfirmasi atau selesai.');
        }

        $now = date('Y-m-d H:i:s');
        $model->update($visitId, [
            'status'       => self::STATUS_CONFIRMED,
            'confirmed_by' => $actorUserId,
            'confirmed_at' => $now,
        ]);

        AuditLog::record('guestbook.confirm', 'guest_visit', $visitId, []);

        // Notifikasi balik ke petugas yang menugaskan + semua pemegang guestbook.manage.
        $targets = [];
        if ((int) ($visit['assigned_by'] ?? 0) > 0) {
            $targets[] = (int) $visit['assigned_by'];
        }
        $targets = array_values(array_unique(array_merge($targets, Notifier::userIdsWithPermission('guestbook.manage'))));

        Notifier::notifyUsers(
            $targets,
            'guestbook.confirmed',
            'Tamu dikonfirmasi pegawai',
            sprintf('%s telah mengonfirmasi akan menerima tamu %s (%s).', (string) ($visit['employee_name'] ?? 'Pegawai'), (string) ($visit['visitor_name'] ?? ''), (string) ($visit['organization'] ?? '-')),
            'panel/buku-tamu',
            $actorUserId,
            ['visit_id' => (string) $visitId]
        );

        return (array) $model->find($visitId);
    }

    /** Tandai tamu masuk ruangan (oleh petugas). */
    public function checkIn(int $visitId, int $officerUserId): array
    {
        $model = new GuestVisitModel();
        $visit = $model->find($visitId);
        if (! $visit) {
            throw new RuntimeException('Kunjungan tidak ditemukan.');
        }
        if ((string) $visit['status'] === self::STATUS_DONE || (string) $visit['status'] === self::STATUS_CANCELLED) {
            throw new RuntimeException('Kunjungan sudah selesai/batal.');
        }

        $model->update($visitId, [
            'status'        => self::STATUS_INSIDE,
            'checked_in_at' => date('Y-m-d H:i:s'),
        ]);

        AuditLog::record('guestbook.checkin', 'guest_visit', $visitId, []);

        return (array) $model->find($visitId);
    }

    /** Tandai tamu pulang (oleh petugas). */
    public function checkOut(int $visitId, int $officerUserId): array
    {
        $model = new GuestVisitModel();
        $visit = $model->find($visitId);
        if (! $visit) {
            throw new RuntimeException('Kunjungan tidak ditemukan.');
        }
        if ((string) $visit['status'] === self::STATUS_DONE) {
            throw new RuntimeException('Kunjungan sudah selesai.');
        }

        $model->update($visitId, [
            'status'         => self::STATUS_DONE,
            'checked_out_at' => date('Y-m-d H:i:s'),
            'checked_out_by' => $officerUserId,
        ]);

        AuditLog::record('guestbook.checkout', 'guest_visit', $visitId, []);

        return (array) $model->find($visitId);
    }

    private function notifyEmployeeAssigned(int $visitId, int $employeeId, int $officerUserId): void
    {
        $visit = (new GuestVisitModel())->find($visitId);
        if (! $visit) {
            return;
        }
        $org = trim((string) ($visit['organization'] ?? ''));

        Notifier::notifyEmployees(
            [$employeeId],
            'guestbook.arrived',
            'Tamu menunggu Anda',
            sprintf('%s%s telah tiba dan menunggu ditemui.%s Silakan konfirmasi kehadiran tamu dari menu Buku Tamu.',
                (string) ($visit['visitor_name'] ?? 'Tamu'),
                $org !== '' ? ' dari ' . $org : '',
                ! empty($visit['purpose_name']) ? ' Keperluan: ' . (string) $visit['purpose_name'] . '.' : ''
            ),
            'panel/buku-tamu/kunjungan-saya',
            $officerUserId,
            ['visit_id' => (string) $visitId]
        );
    }

    // ------------------------------------------------------------------ hitungan antrean

    public function pendingOfficerCount(): int
    {
        try {
            return (int) Database::connect()->table('guest_visits')
                ->whereIn('status', self::PENDING_FOR_OFFICER)
                ->countAllResults();
        } catch (Throwable) {
            return 0;
        }
    }

    public function pendingForEmployee(int $employeeId): int
    {
        if ($employeeId <= 0) {
            return 0;
        }
        try {
            return (int) Database::connect()->table('guest_visits')
                ->where('employee_id', $employeeId)
                ->where('status', self::STATUS_ASSIGNED)
                ->countAllResults();
        } catch (Throwable) {
            return 0;
        }
    }
}

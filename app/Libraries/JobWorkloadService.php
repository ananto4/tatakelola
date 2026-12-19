<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Throwable;

/**
 * Logika bisnis Analisis Beban Kerja (ABK): periode perhitungan per unit
 * kerja, penempatan jabatan (berbasis anjab Disahkan), penyimpanan detail
 * volume/norma waktu, dan mesin perhitungan kebutuhan pegawai.
 *
 * Rumus:
 *   waktu_tersedia   = effective_minutes_per_year × (1 + allowance_percent / 100)
 *   kebutuhan        = total_beban_menit / waktu_tersedia   (desimal)
 *   kebutuhan_bulat  = ceil(kebutuhan)
 *   gap              = kebutuhan_bulat − pegawai_eksisting  (+ kurang, − lebih)
 *   rekomendasi      = kurang | cukup | lebih
 *
 * Seluruh metode publik yang mengubah data mengembalikan
 * ['ok' => bool, 'message' => string, ...data tambahan].
 */
class JobWorkloadService
{
    public const STATUS_LABELS = [
        'draft'     => 'Draft',
        'submitted' => 'Diajukan',
        'verified'  => 'Terverifikasi',
        'approved'  => 'Disahkan',
        'archived'  => 'Arsip',
    ];

    public const STATUS_BADGES = [
        'draft'     => 'badge badge-warning',
        'submitted' => 'badge badge-primary',
        'verified'  => 'badge badge-primary',
        'approved'  => 'badge badge-success',
        'archived'  => 'badge',
    ];

    public const TRANSITIONS = [
        'draft'     => ['submitted'],
        'submitted' => ['verified', 'draft'],
        'verified'  => ['approved', 'draft'],
    ];

    /** Peran (employees.system_role) yang boleh MENUJU status tertentu — sama dengan Anjab. */
    public const ROLES_FOR = [
        'submitted' => ['employee', 'hr_verifier', 'approver', 'admin'],
        'verified'  => ['hr_verifier', 'admin'],
        'approved'  => ['approver', 'admin'],
        'draft'     => ['hr_verifier', 'approver', 'admin'],
    ];

    public const ACTION_LABELS = [
        'submitted' => 'Ajukan',
        'verified'  => 'Verifikasi',
        'approved'  => 'Sahkan',
        'draft'     => 'Kembalikan ke Draft',
    ];

    public const DATA_SOURCES = [
        'estimate'   => 'Estimasi',
        'sampling'   => 'Sampling',
        'daily_log'  => 'Catatan Harian',
        'historical' => 'Data Historis',
    ];

    public const RECOMMENDATION_LABELS = [
        'kurang' => 'Kurang',
        'cukup'  => 'Cukup',
        'lebih'  => 'Lebih',
    ];

    public const RECOMMENDATION_BADGES = [
        'kurang' => 'badge badge-danger',
        'cukup'  => 'badge badge-success',
        'lebih'  => 'badge badge-warning',
    ];

    public const HISTORY_ENTITY = 'workload_period';

    private BaseConnection $db;

    public function __construct()
    {
        $this->db = Database::connect();
    }

    // ------------------------------------------------------------------
    // Periode
    // ------------------------------------------------------------------

    /** @return array{ok:bool,message:string,id?:int} */
    public function createPeriod(int $workUnitId, int $year, int $effectiveMinutes, float $allowancePercent, ?int $actorId): array
    {
        $workUnit = $this->db->table('work_units')->where('id', $workUnitId)->get()->getRowArray();
        if (! $workUnit) {
            return $this->fail('Unit kerja tidak ditemukan.');
        }
        if ($year < 2000 || $year > 2100) {
            return $this->fail('Tahun periode tidak valid (2000–2100).');
        }
        if ($effectiveMinutes < 60) {
            return $this->fail('Waktu kerja efektif minimal 60 menit per tahun.');
        }
        if ($allowancePercent < 0 || $allowancePercent > 100) {
            return $this->fail('Faktor kelonggaran harus 0–100%.');
        }

        $exists = $this->db->table('workload_periods')
            ->where('work_unit_id', $workUnitId)->where('year', $year)
            ->countAllResults();
        if ($exists > 0) {
            return $this->fail('Periode untuk unit kerja dan tahun tersebut sudah ada.');
        }

        $now = date('Y-m-d H:i:s');
        $this->db->transBegin();

        try {
            $this->db->table('workload_periods')->insert([
                'work_unit_id'              => $workUnitId,
                'year'                      => $year,
                'effective_minutes_per_year' => $effectiveMinutes,
                'allowance_percent'         => $allowancePercent,
                'status'                    => 'draft',
                'created_by'                => $actorId,
                'created_at'                => $now,
                'updated_at'                => $now,
            ]);
            $id = (int) $this->db->insertID();

            $this->recordHistory($id, null, 'draft', $actorId, 'Periode ABK dibuat.');
            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();
            log_message('error', 'JobWorkload createPeriod error: ' . $e->getMessage());

            return $this->fail('Terjadi kesalahan saat membuat periode ABK.');
        }

        return ['ok' => true, 'message' => 'Periode ABK berhasil dibuat.', 'id' => $id];
    }

    /** @return list<array<string,mixed>> */
    public function periods(?int $workUnitId = null, string $keyword = ''): array
    {
        $builder = $this->db->table('workload_periods wp')
            ->select('wp.*, wu.name AS work_unit_name, '
                . '(SELECT COUNT(*) FROM workload_positions p WHERE p.workload_period_id = wp.id) AS position_count, '
                . '(SELECT COALESCE(SUM(p.rounded_headcount), 0) FROM workload_positions p WHERE p.workload_period_id = wp.id) AS total_required, '
                . '(SELECT COALESCE(SUM(p.existing_headcount), 0) FROM workload_positions p WHERE p.workload_period_id = wp.id) AS total_existing')
            ->join('work_units wu', 'wu.id = wp.work_unit_id', 'left')
            ->orderBy('wp.year', 'DESC')->orderBy('wu.name', 'ASC');

        if ($workUnitId !== null && $workUnitId > 0) {
            $builder->where('wp.work_unit_id', $workUnitId);
        }
        if ($keyword !== '') {
            $builder->groupStart()->like('wu.name', $keyword)->orLike('wp.year', $keyword)->groupEnd();
        }

        return $builder->get()->getResultArray();
    }

    /** @return array<string,mixed>|null */
    public function loadPeriod(int $id): ?array
    {
        $period = $this->db->table('workload_periods wp')
            ->select('wp.*, wu.name AS work_unit_name, e.full_name AS creator_name, ap.full_name AS approver_name')
            ->join('work_units wu', 'wu.id = wp.work_unit_id', 'left')
            ->join('employees e', 'e.id = wp.created_by', 'left')
            ->join('employees ap', 'ap.id = wp.approved_by', 'left')
            ->where('wp.id', $id)
            ->get()->getRowArray();

        if (! $period) {
            return null;
        }

        $period['positions'] = $this->db->table('workload_positions p')
            ->select('p.*, pos.name AS position_name, pos.code AS position_code, ja.version AS anjab_version')
            ->join('positions pos', 'pos.id = p.position_id')
            ->join('job_analyses ja', 'ja.id = p.job_analysis_id', 'left')
            ->where('p.workload_period_id', $id)
            ->orderBy('pos.display_order', 'ASC')->orderBy('pos.name', 'ASC')
            ->get()->getResultArray();

        return $period;
    }

    /** @return array{ok:bool,message:string} */
    public function deletePeriod(int $id): array
    {
        $period = $this->db->table('workload_periods')->where('id', $id)->get()->getRowArray();
        if (! $period) {
            return $this->fail('Periode tidak ditemukan.');
        }
        if ($period['status'] !== 'draft') {
            return $this->fail('Hanya periode berstatus Draft yang dapat dihapus.');
        }

        $this->db->transBegin();
        try {
            $this->db->table('status_histories')
                ->where('entity_type', self::HISTORY_ENTITY)->where('entity_id', $id)->delete();
            $this->db->table('workload_periods')->where('id', $id)->delete(); // anak CASCADE
            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();
            log_message('error', 'JobWorkload deletePeriod error: ' . $e->getMessage());

            return $this->fail('Periode tidak dapat dihapus.');
        }

        return ['ok' => true, 'message' => 'Periode ABK berhasil dihapus.'];
    }

    /** @return array{ok:bool,message:string,problems?:list<string>} */
    public function transitionPeriod(int $id, string $to, ?int $actorId, string $role, string $notes = ''): array
    {
        $period = $this->db->table('workload_periods')->where('id', $id)->get()->getRowArray();
        if (! $period) {
            return $this->fail('Periode tidak ditemukan.');
        }

        $from = (string) $period['status'];

        if (! in_array($to, self::TRANSITIONS[$from] ?? [], true)) {
            return $this->fail('Perubahan status dari ' . (self::STATUS_LABELS[$from] ?? $from)
                . ' ke ' . (self::STATUS_LABELS[$to] ?? $to) . ' tidak diizinkan.');
        }
        if (! in_array($role, self::ROLES_FOR[$to] ?? [], true)) {
            return $this->fail('Peran Anda tidak berwenang melakukan tindakan "' . (self::ACTION_LABELS[$to] ?? $to) . '".');
        }

        $notes = trim($notes);
        if ($to === 'draft' && $notes === '') {
            return $this->fail('Catatan wajib diisi saat mengembalikan periode ke Draft.');
        }
        if ($to === 'submitted') {
            $problems = $this->validateForSubmit($id);
            if ($problems !== []) {
                return $this->fail('Periode ABK belum lengkap sehingga belum dapat diajukan.', ['problems' => $problems]);
            }
        }

        $now = date('Y-m-d H:i:s');
        $this->db->transBegin();

        try {
            $update = ['status' => $to, 'updated_at' => $now];
            if ($to === 'approved') {
                $update['approved_by'] = $actorId;
                $update['approved_at'] = $now;
            } elseif ($to === 'draft') {
                $update['approved_by'] = null;
                $update['approved_at'] = null;
            }

            $this->db->table('workload_periods')->where('id', $id)->update($update);
            $this->recordHistory($id, $from, $to, $actorId, $notes !== '' ? $notes : null);
            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();
            log_message('error', 'JobWorkload transition error: ' . $e->getMessage());

            return $this->fail('Terjadi kesalahan saat mengubah status periode.');
        }

        return ['ok' => true, 'message' => 'Status periode berubah menjadi ' . self::STATUS_LABELS[$to] . '.'];
    }

    /** @return list<string> */
    public function availableTransitions(string $status, string $role): array
    {
        $allowed = [];
        foreach (self::TRANSITIONS[$status] ?? [] as $to) {
            if (in_array($role, self::ROLES_FOR[$to] ?? [], true)) {
                $allowed[] = $to;
            }
        }

        return $allowed;
    }

    /** @return list<string> */
    public function validateForSubmit(int $id): array
    {
        $problems = [];

        $positions = $this->db->table('workload_positions')->where('workload_period_id', $id)->get()->getResultArray();
        if ($positions === []) {
            $problems[] = 'Belum ada jabatan yang dimasukkan ke periode.';
        }
        foreach ($positions as $p) {
            if ((float) $p['total_workload_minutes'] <= 0) {
                $pos = $this->db->table('positions')->select('name')->where('id', (int) $p['position_id'])->get()->getRowArray();
                $problems[] = 'Jabatan "' . (string) ($pos['name'] ?? $p['position_id']) . '" belum memiliki beban kerja terhitung.';
            }
        }

        return $problems;
    }

    /** @return list<array<string,mixed>> */
    public function history(int $id): array
    {
        return $this->db->table('status_histories h')
            ->select('h.*, e.full_name AS actor_name')
            ->join('employees e', 'e.id = h.changed_by', 'left')
            ->where('h.entity_type', self::HISTORY_ENTITY)
            ->where('h.entity_id', $id)
            ->orderBy('h.id', 'DESC')
            ->get()->getResultArray();
    }

    // ------------------------------------------------------------------
    // Jabatan dalam periode
    // ------------------------------------------------------------------

    /**
     * Jabatan pada unit kerja periode yang punya anjab Disahkan dan belum
     * dimasukkan ke periode ini.
     *
     * @return list<array<string,mixed>>
     */
    public function availablePositions(int $periodId): array
    {
        $period = $this->db->table('workload_periods')->select('work_unit_id')->where('id', $periodId)->get()->getRowArray();
        if (! $period) {
            return [];
        }

        return $this->db->table('positions pos')
            ->select('pos.id, pos.code, pos.name, pos.echelon_level, ja.id AS job_analysis_id, ja.version AS anjab_version')
            ->join('job_analyses ja', 'ja.id = (SELECT j2.id FROM job_analyses j2 WHERE j2.position_id = pos.id AND j2.status = \'approved\' ORDER BY j2.version DESC LIMIT 1)')
            ->where('pos.work_unit_id', (int) $period['work_unit_id'])
            ->where('pos.is_active', 1)
            ->where('NOT EXISTS (SELECT 1 FROM workload_positions p WHERE p.position_id = pos.id AND p.workload_period_id = ' . $periodId . ')', null, false)
            ->orderBy('pos.display_order', 'ASC')->orderBy('pos.name', 'ASC')
            ->get()->getResultArray();
    }

    /** @return array{ok:bool,message:string,id?:int} */
    public function addPosition(int $periodId, int $positionId): array
    {
        $period = $this->db->table('workload_periods')->where('id', $periodId)->get()->getRowArray();
        if (! $period) {
            return $this->fail('Periode tidak ditemukan.');
        }
        if ($period['status'] !== 'draft') {
            return $this->fail('Hanya periode berstatus Draft yang dapat diubah.');
        }

        $position = $this->db->table('positions')
            ->where('id', $positionId)->where('is_active', 1)->get()->getRowArray();
        if (! $position) {
            return $this->fail('Jabatan tidak ditemukan atau tidak aktif.');
        }
        if ((int) $position['work_unit_id'] !== (int) $period['work_unit_id']) {
            return $this->fail('Jabatan bukan bagian dari unit kerja periode ini.');
        }

        $anjab = $this->db->table('job_analyses')
            ->where('position_id', $positionId)->where('status', 'approved')
            ->orderBy('version', 'DESC')->get()->getRowArray();
        if (! $anjab) {
            return $this->fail('Jabatan belum memiliki Analisis Jabatan yang Disahkan. Lengkapi modul Anjab terlebih dahulu.');
        }

        $exists = $this->db->table('workload_positions')
            ->where('workload_period_id', $periodId)->where('position_id', $positionId)
            ->countAllResults();
        if ($exists > 0) {
            return $this->fail('Jabatan sudah ada dalam periode ini.');
        }

        $now = date('Y-m-d H:i:s');
        $this->db->transBegin();

        try {
            $existingHeadcount = $this->db->table('employees')
                ->where('position_id', $positionId)->where('is_active', 1)
                ->countAllResults();

            $this->db->table('workload_positions')->insert([
                'workload_period_id' => $periodId,
                'position_id'        => $positionId,
                'job_analysis_id'    => (int) $anjab['id'],
                'existing_headcount' => $existingHeadcount,
                'created_at'         => $now,
                'updated_at'         => $now,
            ]);
            $wlPosId = (int) $this->db->insertID();

            // Detail dari tugas-tugas anjab (nilai awal = default anjab, sumber = estimasi)
            $tasks = $this->db->table('job_analysis_tasks')
                ->where('job_analysis_id', (int) $anjab['id'])
                ->orderBy('sort_order', 'ASC')->orderBy('id', 'ASC')
                ->get()->getResultArray();

            foreach ($tasks as $t) {
                $volume = (float) $t['annual_output_volume'];
                $norm   = (float) $t['completion_time_minutes'];
                $this->db->table('workload_details')->insert([
                    'workload_position_id' => $wlPosId,
                    'job_analysis_task_id' => (int) $t['id'],
                    'volume'               => $volume,
                    'time_norm_minutes'    => $norm,
                    'workload_minutes'     => round($volume * $norm, 2),
                    'data_source'          => 'estimate',
                    'created_at'           => $now,
                    'updated_at'           => $now,
                ]);
            }

            $this->recalculate($wlPosId);
            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();
            log_message('error', 'JobWorkload addPosition error: ' . $e->getMessage());

            return $this->fail('Terjadi kesalahan saat menambahkan jabatan ke periode.');
        }

        return ['ok' => true, 'message' => 'Jabatan berhasil ditambahkan ke periode dan langsung dihitung.', 'id' => $wlPosId];
    }

    /** @return array{ok:bool,message:string} */
    public function removePosition(int $wlPosId): array
    {
        $row = $this->db->table('workload_positions p')
            ->join('workload_periods wp', 'wp.id = p.workload_period_id')
            ->where('p.id', $wlPosId)->get()->getRowArray();
        if (! $row) {
            return $this->fail('Data tidak ditemukan.');
        }
        if ($row['status'] !== 'draft') {
            return $this->fail('Hanya jabatan pada periode Draft yang dapat dihapus.');
        }

        $this->db->table('workload_positions')->where('id', $wlPosId)->delete(); // detail CASCADE

        return ['ok' => true, 'message' => 'Jabatan berhasil dihapus dari periode.'];
    }

    /**
     * Muat satu baris jabatan + detail per tugas + info anjab & periode.
     *
     * @return array<string,mixed>|null
     */
    public function loadPosition(int $wlPosId): ?array
    {
        $row = $this->db->table('workload_positions p')
            ->select('p.*, pos.name AS position_name, pos.code AS position_code, pos.echelon_level, '
                . 'wu.name AS work_unit_name, wp.year, wp.status AS period_status, '
                . 'wp.effective_minutes_per_year, wp.allowance_percent, ja.version AS anjab_version')
            ->join('positions pos', 'pos.id = p.position_id')
            ->join('work_units wu', 'wu.id = pos.work_unit_id', 'left')
            ->join('workload_periods wp', 'wp.id = p.workload_period_id')
            ->join('job_analyses ja', 'ja.id = p.job_analysis_id', 'left')
            ->where('p.id', $wlPosId)
            ->get()->getRowArray();

        if (! $row) {
            return null;
        }

        $row['details'] = $this->db->table('workload_details d')
            ->select('d.*, t.description AS task_description, t.is_main_task, t.output_name, t.output_unit')
            ->join('job_analysis_tasks t', 't.id = d.job_analysis_task_id')
            ->where('d.workload_position_id', $wlPosId)
            ->orderBy('t.sort_order', 'ASC')->orderBy('d.id', 'ASC')
            ->get()->getResultArray();

        return $row;
    }

    /**
     * Simpan detail (volume, norma waktu, sumber data), headcount eksisting,
     * dan catatan — lalu hitung ulang.
     *
     * @param array<string,mixed> $post
     * @return array{ok:bool,message:string}
     */
    public function savePosition(int $wlPosId, array $post): array
    {
        $row = $this->db->table('workload_positions p')
            ->join('workload_periods wp', 'wp.id = p.workload_period_id')
            ->where('p.id', $wlPosId)->get()->getRowArray();
        if (! $row) {
            return $this->fail('Data tidak ditemukan.');
        }
        if ($row['status'] !== 'draft') {
            return $this->fail('Hanya jabatan pada periode Draft yang dapat diubah.');
        }

        $now        = date('Y-m-d H:i:s');
        $details    = (array) ($post['details'] ?? []);
        $existing   = max(0, (int) ($post['existing_headcount'] ?? $row['existing_headcount']));
        $notesInput = trim((string) ($post['notes'] ?? ''));

        $this->db->transBegin();

        try {
            foreach (array_values($details) as $d) {
                if (! is_array($d) || empty($d['id'])) {
                    continue;
                }
                $detailId = (int) $d['id'];
                $belongs  = $this->db->table('workload_details')
                    ->where('id', $detailId)->where('workload_position_id', $wlPosId)
                    ->countAllResults();
                if ($belongs === 0) {
                    continue;
                }

                $volume = max(0.0, $this->num($d['volume'] ?? 0));
                $norm   = max(0.0, $this->num($d['time_norm_minutes'] ?? 0));
                $source = (string) ($d['data_source'] ?? 'estimate');
                if (! array_key_exists($source, self::DATA_SOURCES)) {
                    $source = 'estimate';
                }

                $this->db->table('workload_details')->where('id', $detailId)->update([
                    'volume'            => $volume,
                    'time_norm_minutes' => $norm,
                    'workload_minutes'  => round($volume * $norm, 2),
                    'data_source'       => $source,
                    'updated_at'        => $now,
                ]);
            }

            $this->db->table('workload_positions')->where('id', $wlPosId)->update([
                'existing_headcount' => $existing,
                'notes'              => $notesInput !== '' ? $notesInput : null,
                'updated_at'         => $now,
            ]);

            $this->recalculate($wlPosId);
            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();
            log_message('error', 'JobWorkload savePosition error: ' . $e->getMessage());

            return $this->fail('Terjadi kesalahan saat menyimpan detail ABK.');
        }

        return ['ok' => true, 'message' => 'Detail ABK tersimpan dan hasil perhitungan diperbarui.'];
    }

    // ------------------------------------------------------------------
    // Mesin perhitungan
    // ------------------------------------------------------------------

    /** Hitung ulang satu baris jabatan dari detail-nya. */
    public function recalculate(int $wlPosId): void
    {
        $pos = $this->db->table('workload_positions')->where('id', $wlPosId)->get()->getRowArray();
        if (! $pos) {
            return;
        }
        $period = $this->db->table('workload_periods')->where('id', (int) $pos['workload_period_id'])->get()->getRowArray();
        if (! $period) {
            return;
        }

        $total = (float) $this->db->table('workload_details')
            ->selectSum('workload_minutes')
            ->where('workload_position_id', $wlPosId)
            ->get()->getRowArray()['workload_minutes'] ?? 0.0;

        $available = (int) $period['effective_minutes_per_year'] * (1 + (float) $period['allowance_percent'] / 100);
        $required  = $available > 0 ? $total / $available : 0.0;
        $rounded   = (int) ceil($required);
        $existing  = (int) $pos['existing_headcount'];
        $gap       = $rounded - $existing;
        $recommendation = $gap > 0 ? 'kurang' : ($gap === 0 ? 'cukup' : 'lebih');

        $this->db->table('workload_positions')->where('id', $wlPosId)->update([
            'total_workload_minutes' => round($total, 2),
            'required_headcount'     => round($required, 2),
            'rounded_headcount'      => $rounded,
            'gap'                    => $gap,
            'recommendation'         => $recommendation,
            'updated_at'             => date('Y-m-d H:i:s'),
        ]);
    }

    /** Hitung ulang seluruh jabatan dalam periode. @return array{ok:bool,message:string} */
    public function recalculateAll(int $periodId): array
    {
        $ids = array_column(
            $this->db->table('workload_positions')->select('id')->where('workload_period_id', $periodId)->get()->getResultArray(),
            'id'
        );
        foreach ($ids as $id) {
            $this->recalculate((int) $id);
        }

        return ['ok' => true, 'message' => 'Perhitungan seluruh jabatan dalam periode diperbarui (' . count($ids) . ' jabatan).'];
    }

    // ------------------------------------------------------------------
    // Internal
    // ------------------------------------------------------------------

    private function recordHistory(int $id, ?string $old, string $new, ?int $actorId, ?string $notes): void
    {
        $this->db->table('status_histories')->insert([
            'entity_type' => self::HISTORY_ENTITY,
            'entity_id'   => $id,
            'old_status'  => $old,
            'new_status'  => $new,
            'changed_by'  => $actorId,
            'notes'       => $notes,
            'created_at'  => date('Y-m-d H:i:s'),
        ]);
    }

    private function num(mixed $value): float
    {
        return max(0.0, round((float) str_replace(',', '.', trim((string) $value)), 2));
    }

    /** @return array{ok:false,message:string} */
    private function fail(string $message, array $extra = []): array
    {
        return ['ok' => false, 'message' => $message] + $extra;
    }
}

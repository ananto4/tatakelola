<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Throwable;

/**
 * Logika bisnis Analisis Jabatan (Anjab): draft, penyimpanan isi, validasi
 * pengajuan, alur status, dan pembuatan versi baru.
 *
 * Seluruh metode publik yang mengubah data mengembalikan
 * ['ok' => bool, 'message' => string, ...data tambahan].
 */
class JobAnalysisService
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

    /** Status yang dianggap "sedang dikerjakan": hanya satu per jabatan. */
    public const WORKING_STATUSES = ['draft', 'submitted', 'verified'];

    public const TRANSITIONS = [
        'draft'     => ['submitted'],
        'submitted' => ['verified', 'draft'],
        'verified'  => ['approved', 'draft'],
    ];

    /**
     * Peran (employees.system_role) yang boleh MENUJU status tertentu.
     * Sesuaikan di sini bila kebijakan alur persetujuan berubah.
     */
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

    public const COMPONENT_TYPES = [
        'work_material'  => 'Bahan Kerja',
        'work_tool'      => 'Perangkat Kerja',
        'responsibility' => 'Tanggung Jawab',
        'authority'      => 'Wewenang',
        'hazard'         => 'Risiko Bahaya',
    ];

    /** Label kolom "purpose" menurut tipe komponen. */
    public const COMPONENT_PURPOSE_LABELS = [
        'work_material'  => 'Digunakan untuk',
        'work_tool'      => 'Digunakan untuk',
        'responsibility' => '',
        'authority'      => '',
        'hazard'         => 'Penyebab / akibat',
    ];

    public const REQUIREMENT_CATEGORIES = [
        'formal_education'    => 'Pendidikan Formal',
        'min_rank'            => 'Pangkat / Golongan Ruang Minimal',
        'experience'          => 'Pengalaman Kerja',
        'leadership_training' => 'Diklat Penjenjangan',
        'technical_training'  => 'Diklat Teknis',
        'knowledge'           => 'Pengetahuan Kerja',
        'skill'               => 'Keterampilan Kerja',
        'aptitude'            => 'Bakat Kerja',
        'temperament'         => 'Temperamen Kerja',
        'interest'            => 'Minat Kerja',
        'physical_effort'     => 'Upaya Fisik',
        'physical_condition'  => 'Kondisi Fisik',
        'job_function'        => 'Fungsi Pekerjaan',
    ];

    public const DEFAULT_ENVIRONMENT_ASPECTS = [
        'Tempat kerja', 'Suhu', 'Udara', 'Keadaan ruangan', 'Letak', 'Suara', 'Getaran',
    ];

    private BaseConnection $db;

    public function __construct()
    {
        $this->db = Database::connect();
    }

    // ------------------------------------------------------------------
    // Pembuatan & pembacaan
    // ------------------------------------------------------------------

    public function hasWorkingVersion(int $positionId): bool
    {
        return $this->db->table('job_analyses')
            ->where('position_id', $positionId)
            ->whereIn('status', self::WORKING_STATUSES)
            ->countAllResults() > 0;
    }

    /** @return array{ok:bool,message:string,id?:int} */
    public function createDraft(int $positionId, ?int $actorId): array
    {
        $position = $this->db->table('positions')
            ->where('id', $positionId)
            ->where('is_active', 1)
            ->get()->getRowArray();

        if (! $position) {
            return $this->fail('Jabatan tidak ditemukan atau tidak aktif.');
        }

        if ($this->hasWorkingVersion($positionId)) {
            return $this->fail('Jabatan ini masih memiliki anjab yang sedang diproses (Draft/Diajukan/Terverifikasi). Selesaikan atau hapus draft tersebut terlebih dahulu.');
        }

        $version = $this->nextVersion($positionId);
        $now     = date('Y-m-d H:i:s');

        $this->db->transBegin();

        try {
            $this->db->table('job_analyses')->insert([
                'position_id' => $positionId,
                'version'     => $version,
                'year'        => (int) date('Y'),
                'status'      => 'draft',
                'created_by'  => $actorId,
                'created_at'  => $now,
                'updated_at'  => $now,
            ]);
            $id = (int) $this->db->insertID();

            $this->recordHistory($id, null, 'draft', $actorId, 'Draft anjab versi ' . $version . ' dibuat.');
            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();
            log_message('error', 'JobAnalysis createDraft error: ' . $e->getMessage());

            return $this->fail('Terjadi kesalahan saat membuat draft anjab.');
        }

        return ['ok' => true, 'message' => 'Draft anjab berhasil dibuat.', 'id' => $id];
    }

    /**
     * Muat header + seluruh isi anjab.
     *
     * @return array<string,mixed>|null
     */
    public function load(int $id): ?array
    {
        $header = $this->db->table('job_analyses ja')
            ->select('ja.*, p.name AS position_name, p.code AS position_code, p.echelon_level, p.job_type, '
                . 'p.work_unit_id, wu.name AS work_unit_name, pp.name AS parent_position_name')
            ->join('positions p', 'p.id = ja.position_id')
            ->join('work_units wu', 'wu.id = p.work_unit_id', 'left')
            ->join('positions pp', 'pp.id = p.parent_position_id', 'left')
            ->where('ja.id', $id)
            ->get()->getRowArray();

        if (! $header) {
            return null;
        }

        // Tugas + tahapan
        $tasks = $this->db->table('job_analysis_tasks')
            ->where('job_analysis_id', $id)
            ->orderBy('sort_order', 'ASC')->orderBy('id', 'ASC')
            ->get()->getResultArray();

        $stepsByTask = [];
        if ($tasks !== []) {
            $steps = $this->db->table('job_analysis_task_steps')
                ->whereIn('job_analysis_task_id', array_column($tasks, 'id'))
                ->orderBy('sort_order', 'ASC')->orderBy('id', 'ASC')
                ->get()->getResultArray();

            foreach ($steps as $s) {
                $stepsByTask[(int) $s['job_analysis_task_id']][] = $s;
            }
        }
        foreach ($tasks as &$t) {
            $t['steps'] = $stepsByTask[(int) $t['id']] ?? [];
        }
        unset($t);
        $header['tasks'] = $tasks;

        // Komponen (per tipe)
        $header['components'] = [];
        $components = $this->db->table('job_analysis_components')
            ->where('job_analysis_id', $id)->orderBy('id', 'ASC')
            ->get()->getResultArray();
        foreach ($components as $c) {
            $header['components'][(string) $c['type']][] = $c;
        }

        // Syarat jabatan (per kategori)
        $header['requirements'] = [];
        $requirements = $this->db->table('job_analysis_requirements')
            ->where('job_analysis_id', $id)->orderBy('id', 'ASC')
            ->get()->getResultArray();
        foreach ($requirements as $r) {
            $header['requirements'][(string) $r['category']][] = $r;
        }

        $header['correlations'] = $this->db->table('job_analysis_correlations c')
            ->select('c.*, rp.name AS related_position_name')
            ->join('positions rp', 'rp.id = c.related_position_id', 'left')
            ->where('c.job_analysis_id', $id)->orderBy('c.id', 'ASC')
            ->get()->getResultArray();

        $header['environments'] = $this->db->table('job_analysis_environments')
            ->where('job_analysis_id', $id)->orderBy('id', 'ASC')
            ->get()->getResultArray();

        $header['existing_headcount'] = $this->db->table('employees')
            ->where('position_id', (int) $header['position_id'])
            ->where('is_active', 1)
            ->countAllResults();

        return $header;
    }

    /** @return list<array<string,mixed>> */
    public function history(int $id): array
    {
        return $this->db->table('status_histories h')
            ->select('h.*, e.full_name AS actor_name')
            ->join('employees e', 'e.id = h.changed_by', 'left')
            ->where('h.entity_type', 'job_analysis')
            ->where('h.entity_id', $id)
            ->orderBy('h.id', 'DESC')
            ->get()->getResultArray();
    }

    /** @return list<string> status tujuan yang boleh dipilih peran ini */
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

    // ------------------------------------------------------------------
    // Penyimpanan isi (hanya saat Draft)
    // ------------------------------------------------------------------

    /**
     * Simpan seluruh isi form. Anak-anak dihapus lalu ditulis ulang dalam satu
     * transaksi; aman karena draft belum dirujuk oleh ABK.
     *
     * @param array<string,mixed> $post
     * @return array{ok:bool,message:string}
     */
    public function saveContent(int $id, array $post): array
    {
        $ja = $this->db->table('job_analyses')->where('id', $id)->get()->getRowArray();
        if (! $ja) {
            return $this->fail('Data anjab tidak ditemukan.');
        }
        if ($ja['status'] !== 'draft') {
            return $this->fail('Hanya anjab berstatus Draft yang dapat diubah.');
        }

        $year = (int) ($post['year'] ?? 0);
        if ($year < 2000 || $year > 2100) {
            $year = (int) $ja['year'];
        }

        $effective = trim((string) ($post['effective_date'] ?? ''));
        $effective = $this->isDate($effective) ? $effective : null;
        $now       = date('Y-m-d H:i:s');

        $this->db->transBegin();

        try {
            $this->db->table('job_analyses')->where('id', $id)->update([
                'year'           => $year,
                'job_summary'    => $this->nullIfEmpty($post['job_summary'] ?? null),
                'effective_date' => $effective,
                'updated_at'     => $now,
            ]);

            $this->wipeChildren($id);
            $this->insertTasks($id, (array) ($post['tasks'] ?? []), $now);
            $this->insertComponents($id, (array) ($post['components'] ?? []), $now);
            $this->insertCorrelations($id, (array) ($post['correlations'] ?? []), $now);
            $this->insertEnvironments($id, (array) ($post['environments'] ?? []), $now);
            $this->insertRequirements($id, (array) ($post['requirements'] ?? []), $now);

            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();
            log_message('error', 'JobAnalysis saveContent error: ' . $e->getMessage());

            return $this->fail('Terjadi kesalahan saat menyimpan anjab.');
        }

        return ['ok' => true, 'message' => 'Draft anjab tersimpan.'];
    }

    /** @return list<string> daftar kekurangan; kosong berarti boleh diajukan */
    public function validateForSubmit(int $id): array
    {
        $ja = $this->db->table('job_analyses')->where('id', $id)->get()->getRowArray();
        if (! $ja) {
            return ['Data anjab tidak ditemukan.'];
        }

        $problems = [];

        if (trim((string) $ja['job_summary']) === '') {
            $problems[] = 'Ikhtisar jabatan belum diisi.';
        }

        $tasks = $this->db->table('job_analysis_tasks')
            ->where('job_analysis_id', $id)->orderBy('sort_order', 'ASC')
            ->get()->getResultArray();

        if ($tasks === []) {
            $problems[] = 'Minimal satu uraian tugas harus diisi.';
        }

        foreach ($tasks as $t) {
            if ((float) $t['annual_output_volume'] <= 0 || (float) $t['completion_time_minutes'] <= 0) {
                $problems[] = 'Tugas "' . mb_strimwidth((string) $t['description'], 0, 60, '…')
                    . '" belum memiliki jumlah hasil per tahun dan waktu penyelesaian (harus lebih dari 0).';
            }
        }

        $hasEducation = $this->db->table('job_analysis_requirements')
            ->where('job_analysis_id', $id)
            ->where('category', 'formal_education')
            ->countAllResults() > 0;

        if (! $hasEducation) {
            $problems[] = 'Syarat jabatan: pendidikan formal belum diisi.';
        }

        return $problems;
    }

    // ------------------------------------------------------------------
    // Alur status
    // ------------------------------------------------------------------

    /** @return array{ok:bool,message:string,problems?:list<string>} */
    public function transition(int $id, string $to, ?int $actorId, string $role, string $notes = ''): array
    {
        $ja = $this->db->table('job_analyses')->where('id', $id)->get()->getRowArray();
        if (! $ja) {
            return $this->fail('Data anjab tidak ditemukan.');
        }

        $from = (string) $ja['status'];

        if (! in_array($to, self::TRANSITIONS[$from] ?? [], true)) {
            return $this->fail('Perubahan status dari ' . (self::STATUS_LABELS[$from] ?? $from)
                . ' ke ' . (self::STATUS_LABELS[$to] ?? $to) . ' tidak diizinkan.');
        }

        if (! in_array($role, self::ROLES_FOR[$to] ?? [], true)) {
            return $this->fail('Peran Anda tidak berwenang melakukan tindakan "' . (self::ACTION_LABELS[$to] ?? $to) . '".');
        }

        $notes = trim($notes);

        if ($to === 'draft' && $notes === '') {
            return $this->fail('Catatan wajib diisi saat mengembalikan anjab ke Draft.');
        }

        if ($to === 'submitted') {
            $problems = $this->validateForSubmit($id);
            if ($problems !== []) {
                return $this->fail('Anjab belum lengkap sehingga belum dapat diajukan.', ['problems' => $problems]);
            }
        }

        $now = date('Y-m-d H:i:s');
        $this->db->transBegin();

        try {
            $update = ['status' => $to, 'updated_at' => $now];

            if ($to === 'approved') {
                $update['approved_by'] = $actorId;
                $update['approved_at'] = $now;
                if (empty($ja['effective_date'])) {
                    $update['effective_date'] = date('Y-m-d');
                }
            } elseif ($to === 'draft') {
                $update['approved_by'] = null;
                $update['approved_at'] = null;
            }

            $this->db->table('job_analyses')->where('id', $id)->update($update);
            $this->recordHistory($id, $from, $to, $actorId, $notes !== '' ? $notes : null);

            if ($to === 'approved') {
                // Versi Disahkan sebelumnya untuk jabatan yang sama menjadi Arsip.
                $olds = $this->db->table('job_analyses')
                    ->select('id, version')
                    ->where('position_id', (int) $ja['position_id'])
                    ->where('status', 'approved')
                    ->where('id !=', $id)
                    ->get()->getResultArray();

                foreach ($olds as $old) {
                    $this->db->table('job_analyses')->where('id', (int) $old['id'])
                        ->update(['status' => 'archived', 'updated_at' => $now]);
                    $this->recordHistory(
                        (int) $old['id'],
                        'approved',
                        'archived',
                        $actorId,
                        'Digantikan oleh anjab versi ' . $ja['version'] . '.'
                    );
                }
            }

            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();
            log_message('error', 'JobAnalysis transition error: ' . $e->getMessage());

            return $this->fail('Terjadi kesalahan saat mengubah status anjab.');
        }

        return ['ok' => true, 'message' => 'Status anjab berubah menjadi ' . self::STATUS_LABELS[$to] . '.'];
    }

    // ------------------------------------------------------------------
    // Versi baru & hapus
    // ------------------------------------------------------------------

    /** @return array{ok:bool,message:string,id?:int} */
    public function newVersion(int $sourceId, ?int $actorId): array
    {
        $src = $this->db->table('job_analyses')->where('id', $sourceId)->get()->getRowArray();
        if (! $src) {
            return $this->fail('Data anjab tidak ditemukan.');
        }
        if ($src['status'] !== 'approved') {
            return $this->fail('Versi baru hanya dapat dibuat dari anjab yang sudah Disahkan.');
        }
        if ($this->hasWorkingVersion((int) $src['position_id'])) {
            return $this->fail('Jabatan ini sudah memiliki draft/versi yang sedang diproses.');
        }

        $version = $this->nextVersion((int) $src['position_id']);
        $now     = date('Y-m-d H:i:s');

        $this->db->transBegin();

        try {
            $this->db->table('job_analyses')->insert([
                'position_id' => (int) $src['position_id'],
                'version'     => $version,
                'year'        => max((int) date('Y'), (int) $src['year']),
                'job_summary' => $src['job_summary'],
                'status'      => 'draft',
                'created_by'  => $actorId,
                'created_at'  => $now,
                'updated_at'  => $now,
            ]);
            $newId = (int) $this->db->insertID();

            // Tugas + tahapan (butuh pemetaan id lama -> baru)
            $oldTasks = $this->db->table('job_analysis_tasks')
                ->where('job_analysis_id', $sourceId)->orderBy('sort_order', 'ASC')
                ->get()->getResultArray();

            foreach ($oldTasks as $t) {
                $oldTaskId = (int) $t['id'];
                unset($t['id']);
                $t['job_analysis_id'] = $newId;
                $t['created_at']      = $now;
                $t['updated_at']      = $now;
                $this->db->table('job_analysis_tasks')->insert($t);
                $newTaskId = (int) $this->db->insertID();

                $steps = $this->db->table('job_analysis_task_steps')
                    ->where('job_analysis_task_id', $oldTaskId)
                    ->get()->getResultArray();

                foreach ($steps as $s) {
                    unset($s['id']);
                    $s['job_analysis_task_id'] = $newTaskId;
                    $s['created_at']           = $now;
                    $s['updated_at']           = $now;
                    $this->db->table('job_analysis_task_steps')->insert($s);
                }
            }

            foreach (['job_analysis_components', 'job_analysis_correlations', 'job_analysis_environments', 'job_analysis_requirements'] as $table) {
                $rows = $this->db->table($table)->where('job_analysis_id', $sourceId)->get()->getResultArray();
                foreach ($rows as $row) {
                    unset($row['id']);
                    $row['job_analysis_id'] = $newId;
                    $row['created_at']      = $now;
                    $row['updated_at']      = $now;
                    $this->db->table($table)->insert($row);
                }
            }

            $this->recordHistory(
                $newId,
                null,
                'draft',
                $actorId,
                'Dibuat sebagai versi ' . $version . ' (salinan dari versi ' . $src['version'] . ').'
            );

            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();
            log_message('error', 'JobAnalysis newVersion error: ' . $e->getMessage());

            return $this->fail('Terjadi kesalahan saat membuat versi baru anjab.');
        }

        return ['ok' => true, 'message' => 'Versi baru anjab berhasil dibuat sebagai Draft.', 'id' => $newId];
    }

    /** @return array{ok:bool,message:string} */
    public function delete(int $id): array
    {
        $ja = $this->db->table('job_analyses')->where('id', $id)->get()->getRowArray();
        if (! $ja) {
            return $this->fail('Data anjab tidak ditemukan.');
        }
        if ($ja['status'] !== 'draft') {
            return $this->fail('Hanya anjab berstatus Draft yang dapat dihapus.');
        }

        $this->db->transBegin();

        try {
            $this->db->table('status_histories')
                ->where('entity_type', 'job_analysis')->where('entity_id', $id)->delete();
            $this->db->table('job_analyses')->where('id', $id)->delete(); // anak ikut terhapus (CASCADE)
            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();
            log_message('error', 'JobAnalysis delete error: ' . $e->getMessage());

            return $this->fail('Anjab tidak dapat dihapus karena sudah dirujuk data lain.');
        }

        return ['ok' => true, 'message' => 'Draft anjab berhasil dihapus.'];
    }

    // ------------------------------------------------------------------
    // Internal
    // ------------------------------------------------------------------

    private function nextVersion(int $positionId): int
    {
        $last = $this->db->table('job_analyses')
            ->selectMax('version')
            ->where('position_id', $positionId)
            ->get()->getRowArray();

        return (int) ($last['version'] ?? 0) + 1;
    }

    private function recordHistory(int $id, ?string $old, string $new, ?int $actorId, ?string $notes): void
    {
        $this->db->table('status_histories')->insert([
            'entity_type' => 'job_analysis',
            'entity_id'   => $id,
            'old_status'  => $old,
            'new_status'  => $new,
            'changed_by'  => $actorId,
            'notes'       => $notes,
            'created_at'  => date('Y-m-d H:i:s'),
        ]);
    }

    private function wipeChildren(int $id): void
    {
        $taskIds = array_column(
            $this->db->table('job_analysis_tasks')->select('id')->where('job_analysis_id', $id)->get()->getResultArray(),
            'id'
        );

        if ($taskIds !== []) {
            $this->db->table('job_analysis_task_steps')->whereIn('job_analysis_task_id', $taskIds)->delete();
        }

        foreach ([
            'job_analysis_tasks', 'job_analysis_components', 'job_analysis_correlations',
            'job_analysis_environments', 'job_analysis_requirements',
        ] as $table) {
            $this->db->table($table)->where('job_analysis_id', $id)->delete();
        }
    }

    private function insertTasks(int $id, array $tasks, string $now): void
    {
        $order = 0;

        foreach (array_values($tasks) as $t) {
            if (! is_array($t)) {
                continue;
            }
            $description = trim((string) ($t['description'] ?? ''));
            if ($description === '') {
                continue;
            }

            $this->db->table('job_analysis_tasks')->insert([
                'job_analysis_id'         => $id,
                'sort_order'              => ++$order,
                'description'             => $description,
                'output_name'             => $this->nullIfEmpty($t['output_name'] ?? null),
                'output_unit'             => $this->nullIfEmpty($t['output_unit'] ?? null),
                'annual_output_volume'    => $this->num($t['annual_output_volume'] ?? 0),
                'completion_time_minutes' => $this->num($t['completion_time_minutes'] ?? 0),
                'is_main_task'            => ! empty($t['is_main_task']) ? 1 : 0,
                'created_at'              => $now,
                'updated_at'              => $now,
            ]);
            $taskId = (int) $this->db->insertID();

            $stepOrder = 0;
            foreach (array_values((array) ($t['steps'] ?? [])) as $s) {
                if (! is_array($s)) {
                    continue;
                }
                $stepDesc = trim((string) ($s['description'] ?? ''));
                if ($stepDesc === '') {
                    continue;
                }

                $this->db->table('job_analysis_task_steps')->insert([
                    'job_analysis_task_id' => $taskId,
                    'sort_order'           => ++$stepOrder,
                    'description'          => $stepDesc,
                    'duration_minutes'     => $this->num($s['duration_minutes'] ?? 0),
                    'created_at'           => $now,
                    'updated_at'           => $now,
                ]);
            }
        }
    }

    private function insertComponents(int $id, array $byType, string $now): void
    {
        foreach (self::COMPONENT_TYPES as $type => $_label) {
            foreach (array_values((array) ($byType[$type] ?? [])) as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $description = trim((string) ($row['description'] ?? ''));
                if ($description === '') {
                    continue;
                }

                $this->db->table('job_analysis_components')->insert([
                    'job_analysis_id' => $id,
                    'type'            => $type,
                    'description'     => $description,
                    'purpose'         => $this->nullIfEmpty($row['purpose'] ?? null),
                    'created_at'      => $now,
                    'updated_at'      => $now,
                ]);
            }
        }
    }

    private function insertCorrelations(int $id, array $rows, string $now): void
    {
        foreach (array_values($rows) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $positionId = (int) ($row['related_position_id'] ?? 0);
            $party      = $this->nullIfEmpty($row['related_party'] ?? null);
            $regarding  = $this->nullIfEmpty($row['regarding'] ?? null);

            if ($positionId === 0 && $party === null && $regarding === null) {
                continue;
            }

            $this->db->table('job_analysis_correlations')->insert([
                'job_analysis_id'     => $id,
                'related_position_id' => $positionId > 0 ? $positionId : null,
                'related_party'       => $party,
                'regarding'           => $regarding,
                'created_at'          => $now,
                'updated_at'          => $now,
            ]);
        }
    }

    private function insertEnvironments(int $id, array $rows, string $now): void
    {
        foreach (array_values($rows) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $aspect    = trim((string) ($row['aspect'] ?? ''));
            $condition = trim((string) ($row['condition'] ?? ''));

            if ($aspect === '' || $condition === '') {
                continue;
            }

            $this->db->table('job_analysis_environments')->insert([
                'job_analysis_id' => $id,
                'aspect'          => mb_substr($aspect, 0, 100),
                'condition'       => mb_substr($condition, 0, 255),
                'created_at'      => $now,
                'updated_at'      => $now,
            ]);
        }
    }

    private function insertRequirements(int $id, array $byCategory, string $now): void
    {
        foreach (self::REQUIREMENT_CATEGORIES as $category => $_label) {
            foreach (array_values((array) ($byCategory[$category] ?? [])) as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $description = trim((string) ($row['description'] ?? ''));
                if ($description === '') {
                    continue;
                }

                $this->db->table('job_analysis_requirements')->insert([
                    'job_analysis_id' => $id,
                    'category'        => $category,
                    'description'     => $description,
                    'created_at'      => $now,
                    'updated_at'      => $now,
                ]);
            }
        }
    }

    private function num(mixed $value): float
    {
        return max(0.0, round((float) str_replace(',', '.', trim((string) $value)), 2));
    }

    private function nullIfEmpty(mixed $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed === '' ? null : $trimmed;
    }

    private function isDate(string $value): bool
    {
        $d = \DateTime::createFromFormat('Y-m-d', $value);

        return $d !== false && $d->format('Y-m-d') === $value;
    }

    /** @return array{ok:false,message:string} */
    private function fail(string $message, array $extra = []): array
    {
        return ['ok' => false, 'message' => $message] + $extra;
    }
}
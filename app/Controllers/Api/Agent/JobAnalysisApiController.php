<?php

namespace App\Controllers\Api\Agent;

use App\Libraries\AuditLog;
use App\Libraries\JobAnalysisService;
use CodeIgniter\Controller;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

/**
 * API internal untuk Hermes Agent — Analisis Jabatan (Anjab).
 * Autentikasi ditangani filter `agentauth` (Bearer token); tanpa sesi/CSRF.
 *
 * Agent boleh: membuat draft, mengisi konten, mengajukan (submitted),
 * atau mengembalikan ke draft. Verifikasi & pengesahan tetap wewenang
 * manusia melalui panel.
 */
class JobAnalysisApiController extends Controller
{
    private ?JobAnalysisService $service = null;

    /** GET /api/v1/agent/anjab?status=&q=&position_id= */
    public function index(): ResponseInterface
    {
        $db     = Database::connect();
        $status = trim((string) ($this->request->getGet('status') ?? ''));
        $q      = trim((string) ($this->request->getGet('q') ?? ''));
        $posId  = (int) ($this->request->getGet('position_id') ?? 0);

        $builder = $db->table('job_analyses ja')
            ->select('ja.id, ja.position_id, ja.version, ja.year, ja.status, ja.effective_date, ja.updated_at, '
                . 'p.name AS position_name, p.code AS position_code, wu.name AS work_unit_name')
            ->join('positions p', 'p.id = ja.position_id')
            ->join('work_units wu', 'wu.id = p.work_unit_id', 'left')
            ->orderBy('ja.updated_at', 'DESC')
            ->limit(200);

        if (isset(JobAnalysisService::STATUS_LABELS[$status])) {
            $builder->where('ja.status', $status);
        }
        if ($posId > 0) {
            $builder->where('ja.position_id', $posId);
        }
        if ($q !== '') {
            $builder->groupStart()->like('p.name', $q)->orLike('p.code', $q)->groupEnd();
        }

        return $this->ok(['analyses' => $builder->get()->getResultArray()]);
    }

    /** GET /api/v1/agent/anjab/{id} — detail lengkap (tugas+tahapan, komponen, syarat, dll). */
    public function show(int $id): ResponseInterface
    {
        $analysis = $this->service()->load($id);

        if (! $analysis) {
            return $this->fail('Data anjab tidak ditemukan.', 404);
        }

        return $this->ok([
            'analysis' => $analysis,
            'history'  => $this->service()->history($id),
        ]);
    }

    /** POST /api/v1/agent/anjab — buat draft {position_id}. */
    public function store(): ResponseInterface
    {
        $input      = $this->input();
        $positionId = (int) ($input['position_id'] ?? 0);

        if ($positionId <= 0) {
            return $this->fail('position_id wajib diisi.', 400);
        }

        $result = $this->service()->createDraft($positionId, null);

        if (! $result['ok']) {
            return $this->fail($result['message'], 409);
        }

        AuditLog::record('job_analysis.create', 'job_analysis', (int) $result['id'], [
            'position_id' => $positionId,
            'source'      => 'agent_api',
        ]);

        return $this->ok($result, 201);
    }

    /** POST /api/v1/agent/anjab/{id}/update — isi konten (hanya draft). */
    public function update(int $id): ResponseInterface
    {
        $result = $this->service()->saveContent($id, $this->input());

        if (! $result['ok']) {
            $code = str_contains($result['message'], 'tidak ditemukan') ? 404 : 409;

            return $this->fail($result['message'], $code);
        }

        AuditLog::record('job_analysis.update', 'job_analysis', $id, ['source' => 'agent_api']);

        return $this->ok($result);
    }

    /** POST /api/v1/agent/anjab/{id}/status — {to: submitted|draft, notes?}. */
    public function transition(int $id): ResponseInterface
    {
        $input = $this->input();
        $to    = (string) ($input['to'] ?? '');
        $notes = trim((string) ($input['notes'] ?? ''));

        if (! in_array($to, ['submitted', 'draft'], true)) {
            return $this->fail(
                'Agent hanya boleh memindahkan status ke "submitted" atau "draft". '
                . 'Verifikasi dan pengesahan dilakukan melalui panel.',
                403
            );
        }

        $result = $this->service()->transition($id, $to, null, 'admin', $notes !== '' ? $notes : 'Via Agent API');

        if (! $result['ok']) {
            $payload = ['status' => 'error', 'message' => $result['message']];
            if (isset($result['problems'])) {
                $payload['problems'] = $result['problems'];
            }

            return $this->json($payload, 409);
        }

        AuditLog::record('job_analysis.' . $to, 'job_analysis', $id, ['source' => 'agent_api']);

        return $this->ok($result);
    }

    // ------------------------------------------------------------------

    private function service(): JobAnalysisService
    {
        return $this->service ??= new JobAnalysisService();
    }

    /** @return array<string,mixed> */
    private function input(): array
    {
        $json = $this->request->getJSON(true);

        return is_array($json) ? $json : (array) $this->request->getPost();
    }

    private function ok(array $data, int $code = 200): ResponseInterface
    {
        return $this->json(['status' => 'ok'] + $data, $code);
    }

    private function fail(string $message, int $code = 400): ResponseInterface
    {
        return $this->json(['status' => 'error', 'message' => $message], $code);
    }

    private function json(array $payload, int $code): ResponseInterface
    {
        return service('response')->setStatusCode($code)->setJSON($payload);
    }
}

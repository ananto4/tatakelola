<?php

namespace App\Controllers\Api\Agent;

use App\Libraries\AuditLog;
use App\Libraries\JobWorkloadService;
use CodeIgniter\Controller;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * API internal untuk Hermes Agent — Analisis Beban Kerja (ABK).
 * Autentikasi ditangani filter `agentauth` (Bearer token); tanpa sesi/CSRF.
 *
 * Agent boleh: membuat periode, menambah jabatan (berbasis anjab Disahkan),
 * menghitung ulang, dan mengajukan. Verifikasi & pengesahan tetap wewenang
 * manusia melalui panel.
 */
class WorkloadApiController extends Controller
{
    private ?JobWorkloadService $service = null;

    /** GET /api/v1/agent/abk/periode */
    public function periods(): ResponseInterface
    {
        return $this->ok(['periods' => $this->service()->periods()]);
    }

    /** GET /api/v1/agent/abk/periode/{id} */
    public function showPeriod(int $id): ResponseInterface
    {
        $period = $this->service()->loadPeriod($id);

        if (! $period) {
            return $this->fail('Data periode ABK tidak ditemukan.', 404);
        }

        return $this->ok([
            'period'  => $period,
            'history' => $this->service()->history($id),
        ]);
    }

    /** GET /api/v1/agent/abk/pposisi/{id} */
    public function positionDetail(int $id): ResponseInterface
    {
        $pos = $this->service()->loadPosition($id);

        if (! $pos) {
            return $this->fail('Data beban kerja jabatan tidak ditemukan.', 404);
        }

        return $this->ok(['position_workload' => $pos]);
    }

    /** POST /api/v1/agent/abk/periode — {work_unit_id, year, effective_minutes_per_year?, allowance_percent?}. */
    public function storePeriod(): ResponseInterface
    {
        $input  = $this->input();
        $result = $this->service()->createPeriod(
            (int) ($input['work_unit_id'] ?? 0),
            (int) ($input['year'] ?? 0),
            (int) ($input['effective_minutes_per_year'] ?? 75000),
            (float) ($input['allowance_percent'] ?? 0),
            null
        );

        if (! $result['ok']) {
            return $this->fail($result['message'], 409);
        }

        AuditLog::record('workload_period.create', 'workload_period', (int) $result['id'], ['source' => 'agent_api']);

        return $this->ok($result, 201);
    }

    /** POST /api/v1/agent/abk/periode/{id}/posisi — {position_id}. */
    public function addPosition(int $id): ResponseInterface
    {
        $input      = $this->input();
        $positionId = (int) ($input['position_id'] ?? 0);

        if ($positionId <= 0) {
            return $this->fail('position_id wajib diisi.', 400);
        }

        $result = $this->service()->addPosition($id, $positionId);

        if (! $result['ok']) {
            return $this->fail($result['message'], 409);
        }

        AuditLog::record('workload_position.add', 'workload_period', $id, [
            'position_id' => $positionId,
            'source'      => 'agent_api',
        ]);

        return $this->ok($result, 201);
    }

    /** POST /api/v1/agent/abk/periode/{id}/hitung — hitung ulang semua jabatan. */
    public function calculate(int $id): ResponseInterface
    {
        $result = $this->service()->recalculateAll($id);

        AuditLog::record('workload_period.calculate', 'workload_period', $id, ['source' => 'agent_api']);

        return $this->ok($result);
    }

    /** POST /api/v1/agent/abk/periode/{id}/status — {to: submitted|draft, notes?}. */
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

        $result = $this->service()->transitionPeriod($id, $to, null, 'admin', $notes !== '' ? $notes : 'Via Agent API');

        if (! $result['ok']) {
            $payload = ['status' => 'error', 'message' => $result['message']];
            if (isset($result['problems'])) {
                $payload['problems'] = $result['problems'];
            }

            return $this->json($payload, 409);
        }

        AuditLog::record('workload_period.' . $to, 'workload_period', $id, ['source' => 'agent_api']);

        return $this->ok($result);
    }

    // ------------------------------------------------------------------

    private function service(): JobWorkloadService
    {
        return $this->service ??= new JobWorkloadService();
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

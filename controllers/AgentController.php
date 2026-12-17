<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\AgentModel;

final class AgentController
{
    public function start(Request $request): Response
    {
        $prompt = trim((string) ($request->json()['prompt'] ?? ''));
        if ($prompt === '' || mb_strlen($prompt) > 4000) throw new HttpException(422, 'validation_error', 'Prompt wajib diisi dan maksimal 4000 karakter.');
        return Response::created(['id_run' => AgentModel::start((int) $request->user['id_cafe'], (int) $request->user['id_user'], $prompt), 'status' => 'running']);
    }

    public function show(Request $request): Response
    {
        $id = $this->runId($request); $run = AgentModel::show((int) $request->user['id_cafe'], $id);
        if (!$run) throw new HttpException(404, 'not_found', 'Riwayat AI tidak ditemukan.');
        return Response::ok($run);
    }

    public function logTool(Request $request): Response
    {
        $id = $this->runId($request); $d = $request->json();
        $tool = trim((string) ($d['nama_tool'] ?? '')); $status = $d['status'] ?? 'success';
        if ($tool === '' || mb_strlen($tool) > 80 || !in_array($status, ['success', 'error'], true)) throw new HttpException(422, 'validation_error', 'Nama tool atau status log tidak valid.');
        $input = $this->jsonField($d['input'] ?? null); $output = $this->jsonField($d['output'] ?? null);
        if (strlen((string) $input) > 20000 || strlen((string) $output) > 20000) throw new HttpException(422, 'validation_error', 'Ukuran input/output log maksimal 20 KB.');
        if (!AgentModel::log((int) $request->user['id_cafe'], $id, $tool, $input, $output, $status)) throw new HttpException(409, 'run_not_active', 'Proses AI tidak ditemukan atau sudah selesai.');
        return Response::created(['id_run' => $id, 'logged' => true]);
    }

    public function complete(Request $request): Response
    {
        $id = $this->runId($request); $d = $request->json(); $status = $d['status'] ?? 'completed';
        if (!in_array($status, ['completed', 'failed', 'waiting_approval'], true)) throw new HttpException(422, 'validation_error', 'Status akhir proses AI tidak valid.');
        $result = $d['hasil'] ?? null; if ($result !== null && (!is_string($result) || mb_strlen($result) > 20000)) throw new HttpException(422, 'validation_error', 'Hasil AI maksimal 20000 karakter.');
        if (!AgentModel::finish((int) $request->user['id_cafe'], $id, $status, $result)) throw new HttpException(409, 'run_not_active', 'Proses AI tidak ditemukan atau sudah selesai.');
        return Response::ok(['id_run' => $id, 'status' => $status]);
    }

    public function stockSummary(Request $request): Response { return Response::ok(AgentModel::stockSummary((int) $request->user['id_cafe'])); }

    public function salesSummary(Request $request): Response
    {
        $from = $_GET['from'] ?? date('Y-m-01'); $to = $_GET['to'] ?? date('Y-m-d');
        foreach ([$from, $to] as $date) if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))) throw new HttpException(422, 'validation_error', 'Rentang tanggal tidak valid.');
        if ($from > $to) throw new HttpException(422, 'validation_error', 'Tanggal from tidak boleh melewati tanggal to.');
        return Response::ok(AgentModel::salesSummary((int) $request->user['id_cafe'], $from, $to));
    }

    private function runId(Request $request): int
    {
        $id = filter_var($request->params['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id || $id < 1) throw new HttpException(422, 'validation_error', 'ID proses AI tidak valid.'); return $id;
    }

    private function jsonField(mixed $value): ?string
    {
        if ($value === null) return null;
        $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($encoded === false) throw new HttpException(422, 'validation_error', 'Input/output tool harus berupa JSON.'); return $encoded;
    }
}

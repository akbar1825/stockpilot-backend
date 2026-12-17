<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\ApprovalModel;

final class ApprovalController
{
    public function pending(Request $request): Response
    {
        return Response::ok(ApprovalModel::pending((int) $request->user['id_cafe']));
    }

    public function approve(Request $request): Response { return $this->decide($request, true); }
    public function reject(Request $request): Response { return $this->decide($request, false); }

    private function decide(Request $request, bool $approve): Response
    {
        $id = filter_var($request->params['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id || $id < 1) throw new HttpException(422, 'validation_error', 'ID persetujuan tidak valid.');
        $note = trim((string) ($request->json()['catatan'] ?? ''));
        if (mb_strlen($note) > 255) throw new HttpException(422, 'validation_error', 'Catatan maksimal 255 karakter.');
        $result = ApprovalModel::decide((int) $request->user['id_cafe'], (int) $request->user['id_user'], $id, $approve, $note ?: null);
        $error = $result['error'] ?? null;
        if ($error === 'not_found') throw new HttpException(404, 'not_found', 'Permintaan persetujuan tidak ditemukan.');
        if ($error === 'already_decided') throw new HttpException(409, 'approval_already_decided', 'Permintaan sudah diproses.');
        if ($error === 'linked_action_missing') throw new HttpException(409, 'linked_action_missing', 'Aksi terkait tidak ditemukan atau statusnya sudah berubah.');
        if ($error === 'unsupported_action') throw new HttpException(422, 'unsupported_action', 'Jenis aksi ini belum didukung.');
        return Response::ok($result);
    }
}

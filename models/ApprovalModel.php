<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class ApprovalModel
{
    public static function pending(int $idCafe): array
    {
        $stmt = Database::pdo()->prepare(
            "SELECT id_approval, id_run, jenis_tindakan, reference_id, ringkasan, status, created_at
             FROM approval_requests WHERE id_cafe = ? AND status = 'pending' ORDER BY created_at"
        );
        $stmt->execute([$idCafe]);
        return $stmt->fetchAll();
    }

    public static function decide(int $idCafe, int $idUser, int $idApproval, bool $approve, ?string $note): array
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'SELECT id_approval, id_run, jenis_tindakan, reference_id, status FROM approval_requests
                 WHERE id_approval = ? AND id_cafe = ? FOR UPDATE'
            );
            $stmt->execute([$idApproval, $idCafe]);
            $request = $stmt->fetch();
            if (!$request) { $pdo->rollBack(); return ['error' => 'not_found']; }
            if ($request['status'] !== 'pending') { $pdo->rollBack(); return ['error' => 'already_decided']; }

            $kind = $request['jenis_tindakan'];
            $referenceId = (int) ($request['reference_id'] ?? 0);
            if ($approve && $kind === 'close_cash') {
                $update = $pdo->prepare(
                    "UPDATE cash_sessions SET status = 'closed', waktu_tutup = NOW()
                     WHERE id_session = ? AND id_cafe = ? AND status = 'pending_close'"
                );
                $update->execute([$referenceId, $idCafe]);
                if (!$update->rowCount()) { $pdo->rollBack(); return ['error' => 'linked_action_missing']; }
            } elseif ($approve && $kind === 'purchase') {
                $update = $pdo->prepare(
                    "UPDATE purchases SET status = 'approved' WHERE id_purchase = ? AND id_cafe = ? AND status = 'draft'"
                );
                $update->execute([$referenceId, $idCafe]);
                if (!$update->rowCount()) { $pdo->rollBack(); return ['error' => 'linked_action_missing']; }
            } elseif (!$approve && $kind === 'close_cash') {
                $pdo->prepare('DELETE FROM cash_counts WHERE id_session = ?')->execute([$referenceId]);
                $pdo->prepare(
                    "UPDATE cash_sessions SET status = 'open', saldo_ekspektasi = NULL, saldo_aktual = NULL, selisih = NULL
                     WHERE id_session = ? AND id_cafe = ? AND status = 'pending_close'"
                )->execute([$referenceId, $idCafe]);
            } elseif (!$approve && $kind === 'purchase') {
                $pdo->prepare("UPDATE purchases SET status = 'cancelled' WHERE id_purchase = ? AND id_cafe = ? AND status = 'draft'")->execute([$referenceId, $idCafe]);
            } else {
                $pdo->rollBack();
                return ['error' => 'unsupported_action', 'jenis_tindakan' => $kind];
            }

            $newStatus = $approve ? 'executed' : 'rejected';
            $pdo->prepare('UPDATE approval_requests SET status = ?, approved_by = ? WHERE id_approval = ?')
                ->execute([$newStatus, $idUser, $idApproval]);
            if ($kind === 'purchase' && $request['id_run'] !== null) {
                $runStatus = $approve ? 'completed' : 'cancelled';
                $pdo->prepare('UPDATE agent_runs SET status = ? WHERE id_run = ? AND id_cafe = ? AND status = \'waiting_approval\'')
                    ->execute([$runStatus, (int) $request['id_run'], $idCafe]);
            }
            $action = $approve ? 'approved' : 'rejected';
            $log = $pdo->prepare('INSERT INTO approval_logs (id_approval, id_user, aksi, catatan) VALUES (?, ?, ?, ?)');
            $log->execute([$idApproval, $idUser, $action, $note]);
            if ($approve) $log->execute([$idApproval, $idUser, 'executed', 'Aksi terkait berhasil dijalankan oleh backend.']);
            $pdo->commit();

            return ['id_approval' => $idApproval, 'status' => $newStatus, 'jenis_tindakan' => $kind];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }
}

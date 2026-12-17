<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class CashSessionModel
{
    public static function open(int $idCafe, int $idUser, string $saldoAwal): ?array
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();

        try {
            // Kunci baris user supaya dua permintaan bersamaan tidak membuka dua sesi.
            $lock = $pdo->prepare(
                'SELECT id_user FROM users WHERE id_user = ? AND id_cafe = ? FOR UPDATE'
            );
            $lock->execute([$idUser, $idCafe]);
            if (!$lock->fetchColumn()) {
                $pdo->rollBack();
                return null;
            }

            $check = $pdo->prepare(
                "SELECT id_session FROM cash_sessions
                 WHERE id_cafe = ? AND id_user = ? AND status = 'open'
                 LIMIT 1"
            );
            $check->execute([$idCafe, $idUser]);

            if ($check->fetchColumn()) {
                $pdo->rollBack();
                return null;
            }

            $insert = $pdo->prepare(
                "INSERT INTO cash_sessions (id_cafe, id_user, waktu_buka, saldo_awal, status)
                 VALUES (?, ?, NOW(), ?, 'open')"
            );
            $insert->execute([$idCafe, $idUser, $saldoAwal]);

            $idSession = (int) $pdo->lastInsertId();

            $select = $pdo->prepare(
                'SELECT id_session, id_cafe, id_user, waktu_buka, saldo_awal, status
                 FROM cash_sessions WHERE id_session = ?'
            );
            $select->execute([$idSession]);
            $session = $select->fetch(PDO::FETCH_ASSOC);

            $pdo->commit();
            return $session ?: null;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function current(int $idCafe, int $idUser): ?array
    {
        $stmt = Database::pdo()->prepare(
            "SELECT id_session, id_cafe, id_user, waktu_buka, saldo_awal, saldo_ekspektasi, status
             FROM cash_sessions WHERE id_cafe = ? AND id_user = ? AND status = 'open'
             ORDER BY id_session DESC LIMIT 1"
        );
        $stmt->execute([$idCafe, $idUser]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public static function requestClose(int $idCafe, int $idUser, array $counts): array
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $sessionStmt = $pdo->prepare(
                "SELECT id_session, saldo_awal FROM cash_sessions
                 WHERE id_cafe = ? AND id_user = ? AND status = 'open'
                 ORDER BY id_session DESC LIMIT 1 FOR UPDATE"
            );
            $sessionStmt->execute([$idCafe, $idUser]);
            $session = $sessionStmt->fetch(PDO::FETCH_ASSOC);
            if (!$session) { $pdo->rollBack(); return ['error' => 'no_open_session']; }
            $idSession = (int) $session['id_session'];

            $cashSalesStmt = $pdo->prepare(
                "SELECT COALESCE(SUM(p.jumlah), 0) FROM payments p JOIN sales s ON s.id_sale = p.id_sale
                 WHERE s.id_session = ? AND s.status = 'paid' AND p.status = 'paid' AND p.metode = 'cash'"
            );
            $cashSalesStmt->execute([$idSession]);
            $cashSales = (float) $cashSalesStmt->fetchColumn();

            $cashRefundStmt = $pdo->prepare(
                "SELECT COALESCE(SUM(r.jumlah), 0) FROM refunds r JOIN sales s ON s.id_sale = r.id_sale
                 WHERE s.id_session = ? AND r.metode = 'cash'"
            );
            $cashRefundStmt->execute([$idSession]);
            $cashRefunds = (float) $cashRefundStmt->fetchColumn();

            $movementStmt = $pdo->prepare(
                "SELECT COALESCE(SUM(CASE WHEN jenis = 'cash_in' THEN jumlah ELSE -jumlah END), 0)
                 FROM cash_movements WHERE id_session = ?"
            );
            $movementStmt->execute([$idSession]);
            $movements = (float) $movementStmt->fetchColumn();

            $expected = round((float) $session['saldo_awal'] + $cashSales - $cashRefunds + $movements, 2);
            $actual = 0.0;
            $insertCount = $pdo->prepare('INSERT INTO cash_counts (id_session, nominal, jumlah_lembar, subtotal) VALUES (?, ?, ?, ?)');
            foreach ($counts as $count) {
                $nominal = (int) $count['nominal'];
                $quantity = (int) $count['jumlah_lembar'];
                $subtotal = $nominal * $quantity;
                $actual += $subtotal;
                $insertCount->execute([$idSession, $nominal, $quantity, number_format($subtotal, 2, '.', '')]);
            }
            $actual = round($actual, 2);
            $variance = round($actual - $expected, 2);

            $update = $pdo->prepare(
                "UPDATE cash_sessions SET saldo_ekspektasi = ?, saldo_aktual = ?, selisih = ?,
                 status = 'pending_close' WHERE id_session = ? AND status = 'open'"
            );
            $update->execute([$expected, $actual, $variance, $idSession]);

            $key = 'close-' . $idSession . '-' . bin2hex(random_bytes(8));
            $approval = $pdo->prepare(
                "INSERT INTO approval_requests (id_run, id_cafe, jenis_tindakan, reference_id, ringkasan, idempotency_key, status)
                 VALUES (NULL, ?, 'close_cash', ?, ?, ?, 'pending')"
            );
            $summary = 'Penutupan sesi #' . $idSession . '; ekspektasi Rp' . number_format($expected, 2, ',', '.') . ', aktual Rp' . number_format($actual, 2, ',', '.') . ', selisih Rp' . number_format($variance, 2, ',', '.');
            $approval->execute([$idCafe, $idSession, $summary, $key]);
            $idApproval = (int) $pdo->lastInsertId();

            $log = $pdo->prepare("INSERT INTO approval_logs (id_approval, id_user, aksi, catatan) VALUES (?, ?, 'created', ?)");
            $log->execute([$idApproval, $idUser, 'Kasir meminta persetujuan penutupan sesi.']);
            $pdo->commit();

            return [
                'id_session' => $idSession,
                'id_approval' => $idApproval,
                'saldo_ekspektasi' => number_format($expected, 2, '.', ''),
                'saldo_aktual' => number_format($actual, 2, '.', ''),
                'selisih' => number_format($variance, 2, '.', ''),
                'status' => 'pending_close',
            ];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }
}

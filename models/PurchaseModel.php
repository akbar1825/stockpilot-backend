<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class PurchaseModel
{
    public static function suppliers(int $idCafe): array
    {
        $stmt = Database::pdo()->prepare('SELECT id_supplier, nama_supplier, kontak FROM suppliers WHERE id_cafe = ? ORDER BY nama_supplier');
        $stmt->execute([$idCafe]);
        return $stmt->fetchAll();
    }

    public static function createSupplier(int $idCafe, string $name, ?string $contact): int
    {
        $stmt = Database::pdo()->prepare('INSERT INTO suppliers (id_cafe, nama_supplier, kontak) VALUES (?, ?, ?)');
        $stmt->execute([$idCafe, $name, $contact]);
        return (int) Database::pdo()->lastInsertId();
    }

    public static function createDraft(int $idCafe, int $idUser, int $supplierId, array $items, ?int $runId, string $idempotencyKey): array
    {
        $pdo = Database::pdo();
        // The schema's idempotency key is globally unique; hash cafe + client key to scope it safely.
        $storedKey = hash('sha256', $idCafe . ':' . $idempotencyKey);
        $existing = $pdo->prepare('SELECT id_approval, reference_id, status FROM approval_requests WHERE idempotency_key = ? AND id_cafe = ?');
        $existing->execute([$storedKey, $idCafe]);
        if ($previous = $existing->fetch()) return ['id_purchase' => (int) $previous['reference_id'], 'id_approval' => (int) $previous['id_approval'], 'approval_status' => $previous['status'], 'idempotent_replay' => true];

        $pdo->beginTransaction();
        try {
            $supplier = $pdo->prepare('SELECT id_supplier FROM suppliers WHERE id_supplier = ? AND id_cafe = ? FOR UPDATE');
            $supplier->execute([$supplierId, $idCafe]);
            if (!$supplier->fetchColumn()) { $pdo->rollBack(); return ['error' => 'supplier_not_found']; }

            if ($runId !== null) {
                $run = $pdo->prepare("SELECT id_run FROM agent_runs WHERE id_run = ? AND id_cafe = ? AND status IN ('running','waiting_approval') FOR UPDATE");
                $run->execute([$runId, $idCafe]);
                if (!$run->fetchColumn()) { $pdo->rollBack(); return ['error' => 'run_not_found']; }
            }
            $ingredientIds = array_values(array_unique(array_column($items, 'id_ingredient')));
            $marks = implode(',', array_fill(0, count($ingredientIds), '?'));
            $ingredientCheck = $pdo->prepare("SELECT id_ingredient FROM ingredients WHERE id_cafe = ? AND id_ingredient IN ($marks) FOR UPDATE");
            $ingredientCheck->execute(array_merge([$idCafe], $ingredientIds));
            if (count($ingredientCheck->fetchAll()) !== count($ingredientIds)) { $pdo->rollBack(); return ['error' => 'ingredient_not_found']; }

            $total = 0.0;
            foreach ($items as $item) $total += (float) $item['jumlah'] * (float) $item['harga_satuan'];
            $total = round($total, 2);
            $purchaseStmt = $pdo->prepare(
                "INSERT INTO purchases (id_cafe, id_supplier, tanggal, total, status) VALUES (?, ?, NOW(), ?, 'draft')"
            );
            $purchaseStmt->execute([$idCafe, $supplierId, number_format($total, 2, '.', '')]);
            $purchaseId = (int) $pdo->lastInsertId();

            $insertItem = $pdo->prepare('INSERT INTO purchase_items (id_purchase, id_ingredient, jumlah, harga_satuan) VALUES (?, ?, ?, ?)');
            foreach ($items as $item) $insertItem->execute([$purchaseId, $item['id_ingredient'], $item['jumlah'], $item['harga_satuan']]);

            $summary = 'Draft pembelian #' . $purchaseId . ' senilai Rp' . number_format($total, 2, ',', '.');
            $approval = $pdo->prepare(
                "INSERT INTO approval_requests (id_run, id_cafe, jenis_tindakan, reference_id, ringkasan, idempotency_key, status)
                 VALUES (?, ?, 'purchase', ?, ?, ?, 'pending')"
            );
            $approval->execute([$runId, $idCafe, $purchaseId, $summary, $storedKey]);
            $approvalId = (int) $pdo->lastInsertId();
            $log = $pdo->prepare("INSERT INTO approval_logs (id_approval, id_user, aksi, catatan) VALUES (?, ?, 'created', ?)");
            $log->execute([$approvalId, $idUser, 'Draft pembelian menunggu persetujuan owner.']);
            if ($runId !== null) $pdo->prepare("UPDATE agent_runs SET status = 'waiting_approval' WHERE id_run = ? AND id_cafe = ?")->execute([$runId, $idCafe]);
            $pdo->commit();

            return ['id_purchase' => $purchaseId, 'id_approval' => $approvalId, 'total' => number_format($total, 2, '.', ''), 'status' => 'draft', 'approval_status' => 'pending'];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    public static function all(int $idCafe): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT p.id_purchase, p.id_supplier, s.nama_supplier, p.tanggal, p.total, p.status
             FROM purchases p JOIN suppliers s ON s.id_supplier = p.id_supplier
             WHERE p.id_cafe = ? ORDER BY p.id_purchase DESC'
        );
        $stmt->execute([$idCafe]);
        return $stmt->fetchAll();
    }

    public static function receive(int $idCafe, int $purchaseId): array
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $purchaseStmt = $pdo->prepare('SELECT id_purchase, status FROM purchases WHERE id_purchase = ? AND id_cafe = ? FOR UPDATE');
            $purchaseStmt->execute([$purchaseId, $idCafe]);
            $purchase = $purchaseStmt->fetch();
            if (!$purchase) { $pdo->rollBack(); return ['error' => 'not_found']; }
            if ($purchase['status'] !== 'approved') { $pdo->rollBack(); return ['error' => 'not_approved']; }

            $itemStmt = $pdo->prepare('SELECT id_ingredient, jumlah, harga_satuan FROM purchase_items WHERE id_purchase = ? ORDER BY id_ingredient FOR UPDATE');
            $itemStmt->execute([$purchaseId]);
            $items = $itemStmt->fetchAll();
            if (!$items) { $pdo->rollBack(); return ['error' => 'empty_purchase']; }

            $ingredientStmt = $pdo->prepare('SELECT stok, harga_rata2 FROM ingredients WHERE id_ingredient = ? AND id_cafe = ? FOR UPDATE');
            $ingredientUpdate = $pdo->prepare('UPDATE ingredients SET stok = ?, harga_rata2 = ? WHERE id_ingredient = ? AND id_cafe = ?');
            $movementStmt = $pdo->prepare("INSERT INTO stock_movements (id_ingredient, jenis, jumlah, ref_type, ref_id) VALUES (?, 'purchase', ?, 'purchase', ?)");
            foreach ($items as $item) {
                $ingredientStmt->execute([(int) $item['id_ingredient'], $idCafe]);
                $ingredient = $ingredientStmt->fetch();
                if (!$ingredient) { $pdo->rollBack(); return ['error' => 'ingredient_not_found']; }
                $oldStock = (float) $ingredient['stok'];
                $quantity = (float) $item['jumlah'];
                $newStock = $oldStock + $quantity;
                $oldCost = (float) $ingredient['harga_rata2'];
                $unitCost = (float) $item['harga_satuan'];
                $newCost = $newStock > 0 ? (($oldStock * $oldCost) + ($quantity * $unitCost)) / $newStock : $unitCost;
                $ingredientUpdate->execute([number_format($newStock, 2, '.', ''), number_format($newCost, 4, '.', ''), (int) $item['id_ingredient'], $idCafe]);
                $movementStmt->execute([(int) $item['id_ingredient'], number_format($quantity, 2, '.', ''), $purchaseId]);
            }

            $pdo->prepare("UPDATE purchases SET status = 'received' WHERE id_purchase = ?")->execute([$purchaseId]);
            $pdo->commit();
            return ['id_purchase' => $purchaseId, 'status' => 'received', 'items_received' => count($items)];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }
}

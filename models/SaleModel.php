<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class SaleModel
{
    public static function history(int $idCafe, ?string $from, ?string $to): array
    {
        $sql = 'SELECT s.id_sale, s.nomor_transaksi, s.tanggal, s.subtotal, s.diskon, s.total, s.status, s.sumber, u.nama AS nama_kasir FROM sales s JOIN users u ON u.id_user = s.id_user WHERE s.id_cafe = ?';
        $params = [$idCafe];
        if ($from !== null) { $sql .= ' AND s.tanggal >= ?'; $params[] = $from . ' 00:00:00'; }
        if ($to !== null) { $sql .= ' AND s.tanggal < DATE_ADD(?, INTERVAL 1 DAY)'; $params[] = $to; }
        $sql .= ' ORDER BY s.tanggal DESC, s.id_sale DESC LIMIT 500';
        $stmt = Database::pdo()->prepare($sql); $stmt->execute($params); return $stmt->fetchAll();
    }

    public static function detail(int $idCafe, int $idSale): ?array
    {
        $pdo = Database::pdo();
        $sale = $pdo->prepare('SELECT s.id_sale, s.nomor_transaksi, s.tanggal, s.subtotal, s.diskon, s.total, s.status, s.sumber, s.id_session, u.nama AS nama_kasir FROM sales s JOIN users u ON u.id_user = s.id_user WHERE s.id_sale = ? AND s.id_cafe = ?');
        $sale->execute([$idSale, $idCafe]); $row = $sale->fetch(); if (!$row) return null;
        $items = $pdo->prepare('SELECT si.id_sale_item, si.id_variant, si.jumlah, si.harga_satuan, si.subtotal, v.nama_variant, m.nama_menu FROM sale_items si JOIN menu_variants v ON v.id_variant = si.id_variant JOIN menu_items m ON m.id_menu = v.id_menu WHERE si.id_sale = ? ORDER BY si.id_sale_item');
        $items->execute([$idSale]); $row['items'] = $items->fetchAll();
        $payments = $pdo->prepare('SELECT id_payment, metode, jumlah, status FROM payments WHERE id_sale = ? ORDER BY id_payment');
        $payments->execute([$idSale]); $row['payments'] = $payments->fetchAll(); return $row;
    }

    public static function createManual(int $idCafe, int $idUser, array $items, string $discount, string $paymentMethod): array
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $sessionStmt = $pdo->prepare(
                "SELECT id_session FROM cash_sessions
                 WHERE id_cafe = ? AND id_user = ? AND status = 'open'
                 ORDER BY id_session DESC LIMIT 1 FOR UPDATE"
            );
            $sessionStmt->execute([$idCafe, $idUser]);
            $idSession = $sessionStmt->fetchColumn();
            if (!$idSession) { $pdo->rollBack(); return ['error' => 'no_open_session']; }

            $lines = [];
            $requirements = [];
            $subtotal = 0.0;
            foreach ($items as $line) {
                $variantId = (int) $line['id_variant'];
                $quantity = (int) $line['jumlah'];
                $variantStmt = $pdo->prepare(
                    "SELECT v.id_variant, v.nama_variant, v.harga, m.nama_menu
                     FROM menu_variants v JOIN menu_items m ON m.id_menu = v.id_menu
                     WHERE v.id_variant = ? AND m.id_cafe = ? AND m.status = 'active' FOR UPDATE"
                );
                $variantStmt->execute([$variantId, $idCafe]);
                $variant = $variantStmt->fetch(PDO::FETCH_ASSOC);
                if (!$variant) { $pdo->rollBack(); return ['error' => 'invalid_variant']; }

                $recipeStmt = $pdo->prepare(
                    'SELECT ri.id_ingredient, ri.jumlah_pemakaian
                     FROM recipes r JOIN recipe_items ri ON ri.id_recipe = r.id_recipe
                     WHERE r.id_variant = ?'
                );
                $recipeStmt->execute([$variantId]);
                $recipeRows = $recipeStmt->fetchAll(PDO::FETCH_ASSOC);
                if (!$recipeRows) { $pdo->rollBack(); return ['error' => 'recipe_missing', 'id_variant' => $variantId]; }
                foreach ($recipeRows as $recipeRow) {
                    $ingredientId = (int) $recipeRow['id_ingredient'];
                    $needed = (float) $recipeRow['jumlah_pemakaian'] * $quantity;
                    $requirements[$ingredientId] = ($requirements[$ingredientId] ?? 0) + $needed;
                }

                $price = (float) $variant['harga'];
                $lineSubtotal = round($price * $quantity, 2);
                $subtotal += $lineSubtotal;
                $lines[] = [
                    'id_variant' => $variantId,
                    'jumlah' => $quantity,
                    'harga_satuan' => number_format($price, 2, '.', ''),
                    'subtotal' => number_format($lineSubtotal, 2, '.', ''),
                    'nama_menu' => $variant['nama_menu'],
                    'nama_variant' => $variant['nama_variant'],
                ];
            }

            ksort($requirements);
            foreach ($requirements as $ingredientId => $needed) {
                $stockStmt = $pdo->prepare(
                    'SELECT stok, nama_bahan FROM ingredients WHERE id_ingredient = ? AND id_cafe = ? FOR UPDATE'
                );
                $stockStmt->execute([$ingredientId, $idCafe]);
                $ingredient = $stockStmt->fetch(PDO::FETCH_ASSOC);
                if (!$ingredient) { $pdo->rollBack(); return ['error' => 'invalid_recipe_ingredient']; }
                if ((float) $ingredient['stok'] < $needed) {
                    $pdo->rollBack();
                    return ['error' => 'insufficient_stock', 'nama_bahan' => $ingredient['nama_bahan'], 'stok' => $ingredient['stok'], 'dibutuhkan' => number_format($needed, 2, '.', '')];
                }
            }

            $discountValue = (float) $discount;
            $subtotal = round($subtotal, 2);
            if ($discountValue > $subtotal) { $pdo->rollBack(); return ['error' => 'discount_exceeds_subtotal']; }
            $total = round($subtotal - $discountValue, 2);
            $number = 'SP' . date('ymdHis') . strtoupper(bin2hex(random_bytes(3)));

            $saleStmt = $pdo->prepare(
                "INSERT INTO sales (id_cafe, id_session, id_user, nomor_transaksi, sumber, tanggal, subtotal, diskon, total, status)
                 VALUES (?, ?, ?, ?, 'manual', NOW(), ?, ?, ?, 'paid')"
            );
            $saleStmt->execute([$idCafe, $idSession, $idUser, $number, $subtotal, $discountValue, $total]);
            $idSale = (int) $pdo->lastInsertId();

            $itemStmt = $pdo->prepare(
                'INSERT INTO sale_items (id_sale, id_variant, jumlah, harga_satuan, subtotal) VALUES (?, ?, ?, ?, ?)'
            );
            foreach ($lines as $line) $itemStmt->execute([$idSale, $line['id_variant'], $line['jumlah'], $line['harga_satuan'], $line['subtotal']]);

            $paymentStmt = $pdo->prepare(
                "INSERT INTO payments (id_sale, metode, jumlah, status) VALUES (?, ?, ?, 'paid')"
            );
            $paymentStmt->execute([$idSale, $paymentMethod, number_format($total, 2, '.', '')]);

            $stockUpdate = $pdo->prepare('UPDATE ingredients SET stok = stok - ? WHERE id_ingredient = ? AND id_cafe = ?');
            $movementStmt = $pdo->prepare(
                "INSERT INTO stock_movements (id_ingredient, jenis, jumlah, ref_type, ref_id)
                 VALUES (?, 'sale', ?, 'sale', ?)"
            );
            foreach ($requirements as $ingredientId => $needed) {
                $amount = number_format($needed, 2, '.', '');
                $stockUpdate->execute([$amount, $ingredientId, $idCafe]);
                $movementStmt->execute([$ingredientId, '-' . $amount, $idSale]);
            }

            $pdo->commit();
            return [
                'id_sale' => $idSale,
                'nomor_transaksi' => $number,
                'id_session' => (int) $idSession,
                'subtotal' => number_format($subtotal, 2, '.', ''),
                'diskon' => number_format($discountValue, 2, '.', ''),
                'total' => number_format($total, 2, '.', ''),
                'status' => 'paid',
                'items' => $lines,
            ];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }
}

<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class ReportModel
{
    public static function summary(int $cafe, string $from, string $to): array
    {
        $pdo = Database::pdo();
        $sales = $pdo->prepare("SELECT COUNT(*) AS jumlah_transaksi, COALESCE(SUM(total),0) AS total_penjualan FROM sales WHERE id_cafe = ? AND status = 'paid' AND tanggal >= ? AND tanggal < DATE_ADD(?, INTERVAL 1 DAY)");
        $sales->execute([$cafe, $from, $to]);
        $expenses = $pdo->prepare('SELECT COALESCE(SUM(jumlah),0) FROM expenses WHERE id_cafe = ? AND tanggal BETWEEN ? AND ?');
        $expenses->execute([$cafe, $from, $to]);
        $purchases = $pdo->prepare("SELECT COALESCE(SUM(total),0) FROM purchases WHERE id_cafe = ? AND status = 'received' AND tanggal >= ? AND tanggal < DATE_ADD(?, INTERVAL 1 DAY)");
        $purchases->execute([$cafe, $from, $to]);
        $row = $sales->fetch();
        return ['from' => $from, 'to' => $to, 'jumlah_transaksi' => (int) $row['jumlah_transaksi'], 'total_penjualan' => $row['total_penjualan'], 'pengeluaran_operasional' => $expenses->fetchColumn(), 'pembelian_bahan' => $purchases->fetchColumn()];
    }

    public static function sales(int $cafe, string $from, string $to): array
    {
        $q = Database::pdo()->prepare("SELECT DATE(tanggal) AS tanggal, COUNT(*) AS jumlah_transaksi, COALESCE(SUM(subtotal),0) AS subtotal, COALESCE(SUM(diskon),0) AS diskon, COALESCE(SUM(total),0) AS total FROM sales WHERE id_cafe = ? AND status = 'paid' AND tanggal >= ? AND tanggal < DATE_ADD(?, INTERVAL 1 DAY) GROUP BY DATE(tanggal) ORDER BY tanggal");
        $q->execute([$cafe, $from, $to]); return $q->fetchAll();
    }

    public static function stock(int $cafe): array
    {
        $q = Database::pdo()->prepare("SELECT id_ingredient, nama_bahan, satuan, stok, minimum_stok, harga_rata2, CASE WHEN stok <= minimum_stok THEN 1 ELSE 0 END AS perlu_dibeli FROM ingredients WHERE id_cafe = ? ORDER BY (stok <= minimum_stok) DESC, nama_bahan");
        $q->execute([$cafe]); return $q->fetchAll();
    }
}

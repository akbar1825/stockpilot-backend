<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class ExpenseModel
{
    public static function categories(int $cafe): array
    {
        $q = Database::pdo()->prepare('SELECT id_category, nama_category FROM expense_categories WHERE id_cafe = ? ORDER BY nama_category');
        $q->execute([$cafe]);
        return $q->fetchAll();
    }

    public static function createCategory(int $cafe, string $name): int
    {
        $q = Database::pdo()->prepare('INSERT INTO expense_categories (id_cafe, nama_category) VALUES (?, ?)');
        $q->execute([$cafe, $name]);
        return (int) Database::pdo()->lastInsertId();
    }

    public static function all(int $cafe, ?string $from, ?string $to): array
    {
        $sql = 'SELECT e.id_expense, e.id_category, c.nama_category, e.jumlah, e.metode_bayar, e.keterangan, e.tanggal, e.id_user FROM expenses e JOIN expense_categories c ON c.id_category = e.id_category WHERE e.id_cafe = ?';
        $args = [$cafe];
        if ($from !== null) { $sql .= ' AND e.tanggal >= ?'; $args[] = $from; }
        if ($to !== null) { $sql .= ' AND e.tanggal <= ?'; $args[] = $to; }
        $sql .= ' ORDER BY e.tanggal DESC, e.id_expense DESC';
        $q = Database::pdo()->prepare($sql); $q->execute($args);
        return $q->fetchAll();
    }

    public static function create(int $cafe, int $user, int $category, string $amount, string $method, ?string $note, string $date): ?int
    {
        $pdo = Database::pdo();
        $q = $pdo->prepare('INSERT INTO expenses (id_cafe, id_category, id_user, jumlah, metode_bayar, keterangan, tanggal) SELECT ?, id_category, ?, ?, ?, ?, ? FROM expense_categories WHERE id_category = ? AND id_cafe = ?');
        $q->execute([$cafe, $user, $amount, $method, $note, $date, $category, $cafe]);
        return $q->rowCount() ? (int) $pdo->lastInsertId() : null;
    }
}

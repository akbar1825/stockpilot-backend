<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class CatalogModel
{
    public static function categories(int $cafe): array
    {
        $stmt = Database::pdo()->prepare('SELECT id_category, nama_category FROM categories WHERE id_cafe = ? ORDER BY nama_category');
        $stmt->execute([$cafe]);
        return $stmt->fetchAll();
    }

    public static function saveCategory(int $cafe, string $name, ?int $id = null): int
    {
        $pdo = Database::pdo();
        if ($id === null) {
            $stmt = $pdo->prepare('INSERT INTO categories (id_cafe, nama_category) VALUES (?, ?)');
            $stmt->execute([$cafe, $name]);
            return (int) $pdo->lastInsertId();
        }
        $stmt = $pdo->prepare('UPDATE categories SET nama_category = ? WHERE id_category = ? AND id_cafe = ?');
        $stmt->execute([$name, $id, $cafe]);
        if ($stmt->rowCount() > 0) return 1;
        $check = $pdo->prepare('SELECT 1 FROM categories WHERE id_category = ? AND id_cafe = ?');
        $check->execute([$id, $cafe]);
        return $check->fetchColumn() ? 1 : 0;
    }

    public static function deleteCategory(int $cafe, int $id): int
    {
        $stmt = Database::pdo()->prepare('DELETE FROM categories WHERE id_category = ? AND id_cafe = ?');
        $stmt->execute([$id, $cafe]);
        return $stmt->rowCount();
    }

    public static function menus(int $cafe): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT m.id_menu, m.id_category, c.nama_category, m.nama_menu, m.status
             FROM menu_items m JOIN categories c ON c.id_category = m.id_category AND c.id_cafe = m.id_cafe
             WHERE m.id_cafe = ? ORDER BY m.nama_menu'
        );
        $stmt->execute([$cafe]);
        return $stmt->fetchAll();
    }

    public static function saveMenu(int $cafe, int $category, string $name, string $status, ?int $id = null): int
    {
        $pdo = Database::pdo();
        if ($id === null) {
            $stmt = $pdo->prepare(
                'INSERT INTO menu_items (id_cafe, id_category, nama_menu, status)
                 SELECT ?, id_category, ?, ? FROM categories WHERE id_category = ? AND id_cafe = ?'
            );
            $stmt->execute([$cafe, $name, $status, $category, $cafe]);
            return $stmt->rowCount() ? (int) $pdo->lastInsertId() : 0;
        }
        $stmt = $pdo->prepare(
            'UPDATE menu_items m JOIN categories c ON c.id_category = ? AND c.id_cafe = ?
             SET m.id_category = c.id_category, m.nama_menu = ?, m.status = ?
             WHERE m.id_menu = ? AND m.id_cafe = ?'
        );
        $stmt->execute([$category, $cafe, $name, $status, $id, $cafe]);
        if ($stmt->rowCount() > 0) return 1;
        $check = $pdo->prepare(
            'SELECT 1 FROM menu_items m JOIN categories c ON c.id_category = ? AND c.id_cafe = ?
             WHERE m.id_menu = ? AND m.id_cafe = ?'
        );
        $check->execute([$category, $cafe, $id, $cafe]);
        return $check->fetchColumn() ? 1 : 0;
    }

    public static function variants(int $cafe, int $menu): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT v.id_variant, v.id_menu, v.nama_variant, v.harga
             FROM menu_variants v JOIN menu_items m ON m.id_menu = v.id_menu
             WHERE m.id_cafe = ? AND m.id_menu = ? ORDER BY v.id_variant'
        );
        $stmt->execute([$cafe, $menu]);
        return $stmt->fetchAll();
    }

    public static function createVariant(int $cafe, int $menu, string $name, string $price): int
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            'INSERT INTO menu_variants (id_menu, nama_variant, harga)
             SELECT id_menu, ?, ? FROM menu_items WHERE id_menu = ? AND id_cafe = ?'
        );
        $stmt->execute([$name, $price, $menu, $cafe]);
        return $stmt->rowCount() ? (int) $pdo->lastInsertId() : 0;
    }

    public static function updateVariant(int $cafe, int $id, string $name, string $price): int
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            'UPDATE menu_variants v JOIN menu_items m ON m.id_menu = v.id_menu
             SET v.nama_variant = ?, v.harga = ? WHERE v.id_variant = ? AND m.id_cafe = ?'
        );
        $stmt->execute([$name, $price, $id, $cafe]);
        if ($stmt->rowCount() > 0) return 1;
        $check = $pdo->prepare(
            'SELECT 1 FROM menu_variants v JOIN menu_items m ON m.id_menu = v.id_menu
             WHERE v.id_variant = ? AND m.id_cafe = ?'
        );
        $check->execute([$id, $cafe]);
        return $check->fetchColumn() ? 1 : 0;
    }

    public static function ingredients(int $cafe): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT id_ingredient, nama_bahan, satuan, stok, minimum_stok, harga_rata2
             FROM ingredients WHERE id_cafe = ? ORDER BY nama_bahan'
        );
        $stmt->execute([$cafe]);
        return $stmt->fetchAll();
    }

    public static function saveIngredient(int $cafe, string $name, string $unit, string $min, string $price, ?int $id = null): int
    {
        $pdo = Database::pdo();
        if ($id === null) {
            $stmt = $pdo->prepare(
                'INSERT INTO ingredients (id_cafe, nama_bahan, satuan, minimum_stok, harga_rata2) VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->execute([$cafe, $name, $unit, $min, $price]);
            return (int) $pdo->lastInsertId();
        }
        $stmt = $pdo->prepare(
            'UPDATE ingredients SET nama_bahan = ?, satuan = ?, minimum_stok = ?, harga_rata2 = ?
             WHERE id_ingredient = ? AND id_cafe = ?'
        );
        $stmt->execute([$name, $unit, $min, $price, $id, $cafe]);
        if ($stmt->rowCount() > 0) return 1;
        $check = $pdo->prepare('SELECT 1 FROM ingredients WHERE id_ingredient = ? AND id_cafe = ?');
        $check->execute([$id, $cafe]);
        return $check->fetchColumn() ? 1 : 0;
    }

    public static function adjustStock(int $cafe, int $id, string $delta): ?string
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT stok FROM ingredients WHERE id_ingredient = ? AND id_cafe = ? FOR UPDATE');
            $stmt->execute([$id, $cafe]);
            $row = $stmt->fetch();
            if (!$row) { $pdo->rollBack(); return null; }

            $newStock = round((float) $row['stok'] + (float) $delta, 2);
            if ($newStock < 0) { $pdo->rollBack(); return 'negative'; }
            $formatted = number_format($newStock, 2, '.', '');

            $update = $pdo->prepare('UPDATE ingredients SET stok = ? WHERE id_ingredient = ? AND id_cafe = ?');
            $update->execute([$formatted, $id, $cafe]);
            $movement = $pdo->prepare(
                "INSERT INTO stock_movements (id_ingredient, jenis, jumlah, ref_type) VALUES (?, 'adjustment', ?, 'manual')"
            );
            $movement->execute([$id, $delta]);
            $pdo->commit();
            return $formatted;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    public static function recipe(int $cafe, int $variant): ?array
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            'SELECT r.id_recipe FROM recipes r JOIN menu_variants v ON v.id_variant = r.id_variant
             JOIN menu_items m ON m.id_menu = v.id_menu WHERE r.id_variant = ? AND m.id_cafe = ?'
        );
        $stmt->execute([$variant, $cafe]);
        $recipeId = $stmt->fetchColumn();
        if (!$recipeId) return null;

        $items = $pdo->prepare(
            'SELECT ri.id_ingredient, i.nama_bahan, i.satuan, ri.jumlah_pemakaian
             FROM recipe_items ri JOIN ingredients i ON i.id_ingredient = ri.id_ingredient
             WHERE ri.id_recipe = ? AND i.id_cafe = ? ORDER BY i.nama_bahan'
        );
        $items->execute([$recipeId, $cafe]);
        return ['id_recipe' => (int) $recipeId, 'id_variant' => $variant, 'items' => $items->fetchAll()];
    }

    public static function saveRecipe(int $cafe, int $variant, array $items): ?array
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $variantStmt = $pdo->prepare(
                'SELECT v.id_variant FROM menu_variants v JOIN menu_items m ON m.id_menu = v.id_menu
                 WHERE v.id_variant = ? AND m.id_cafe = ? FOR UPDATE'
            );
            $variantStmt->execute([$variant, $cafe]);
            if (!$variantStmt->fetch()) { $pdo->rollBack(); return null; }

            if ($items) {
                $marks = implode(',', array_fill(0, count($items), '?'));
                $ingredientStmt = $pdo->prepare("SELECT id_ingredient FROM ingredients WHERE id_cafe = ? AND id_ingredient IN ($marks)");
                $ingredientStmt->execute(array_merge([$cafe], array_column($items, 'id_ingredient')));
                if (count($ingredientStmt->fetchAll()) !== count($items)) { $pdo->rollBack(); return ['invalid_ingredients' => true]; }
            }

            $find = $pdo->prepare('SELECT id_recipe FROM recipes WHERE id_variant = ?');
            $find->execute([$variant]);
            $recipeId = $find->fetchColumn();
            if (!$recipeId) {
                $create = $pdo->prepare('INSERT INTO recipes (id_variant) VALUES (?)');
                $create->execute([$variant]);
                $recipeId = (int) $pdo->lastInsertId();
            }

            $pdo->prepare('DELETE FROM recipe_items WHERE id_recipe = ?')->execute([$recipeId]);
            $insert = $pdo->prepare('INSERT INTO recipe_items (id_recipe, id_ingredient, jumlah_pemakaian) VALUES (?, ?, ?)');
            foreach ($items as $item) $insert->execute([$recipeId, $item['id_ingredient'], $item['jumlah_pemakaian']]);
            $pdo->commit();
            return self::recipe($cafe, $variant);
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }
}

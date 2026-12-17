<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class UserModel
{
    public static function findByEmail(string $email): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        return $stmt->fetch() ?: null;
    }

    public static function create(int $idCafe, string $nama, string $email, string $hash, string $role): int
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO users (id_cafe, nama, email, password_hash, role) VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$idCafe, $nama, $email, $hash, $role]);
        return (int) Database::pdo()->lastInsertId();
    }

    public static function listByCafe(int $idCafe): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT id_user, nama, email, role, is_active, created_at FROM users WHERE id_cafe = ? ORDER BY id_user'
        );
        $stmt->execute([$idCafe]);
        return $stmt->fetchAll();
    }

    public static function setActive(int $idUser, int $idCafe, bool $active): bool
    {
        $stmt = Database::pdo()->prepare('UPDATE users SET is_active = ? WHERE id_user = ? AND id_cafe = ?');
        $stmt->execute([$active ? 1 : 0, $idUser, $idCafe]);
        if ($stmt->rowCount() > 0) return true;
        $check = Database::pdo()->prepare('SELECT 1 FROM users WHERE id_user = ? AND id_cafe = ?');
        $check->execute([$idUser, $idCafe]);
        return (bool) $check->fetchColumn();
    }

    public static function publicData(array $user): array
    {
        unset($user['password_hash']);
        return $user;
    }
}

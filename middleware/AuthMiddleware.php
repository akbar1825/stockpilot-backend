<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Jwt;
use App\Core\Request;

final class AuthMiddleware
{
    public static function handle(Request $request): void
    {
        $token = $request->bearerToken();
        if (!$token) throw new HttpException(401, 'unauthenticated', 'Token login tidak ditemukan.');
        $claims = Jwt::decode($token);
        if (!$claims || empty($claims['sub'])) throw new HttpException(401, 'invalid_token', 'Token tidak valid atau kedaluwarsa.');

        $stmt = Database::pdo()->prepare(
            'SELECT id_user, id_cafe, nama, email, role, is_active FROM users WHERE id_user = ? LIMIT 1'
        );
        $stmt->execute([(int) $claims['sub']]);
        $user = $stmt->fetch();
        if (!$user || !(int) $user['is_active']) throw new HttpException(401, 'account_disabled', 'Akun tidak ditemukan atau dinonaktifkan.');

        $request->user = [
            'id_user' => (int) $user['id_user'],
            'id_cafe' => (int) $user['id_cafe'],
            'nama' => $user['nama'],
            'email' => $user['email'],
            'role' => $user['role'],
        ];
    }
}

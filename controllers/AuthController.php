<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Env;
use App\Core\HttpException;
use App\Core\Jwt;
use App\Core\Request;
use App\Core\Response;
use App\Models\UserModel;

final class AuthController
{
    public function register(Request $request): Response
    {
        $data = $request->json();
        $nama = trim((string) ($data['nama'] ?? ''));
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        $password = (string) ($data['password'] ?? '');
        $namaCafe = trim((string) ($data['nama_cafe'] ?? ''));
        $errors = [];
        if ($nama === '' || mb_strlen($nama) > 100) $errors['nama'][] = 'wajib diisi dan maksimal 100 karakter';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) $errors['email'][] = 'format email tidak valid dan maksimal 150 karakter';
        if (strlen($password) < 8 || strlen($password) > 72) $errors['password'][] = 'minimal 8 dan maksimal 72 karakter';
        if ($namaCafe === '' || mb_strlen($namaCafe) > 120) $errors['nama_cafe'][] = 'wajib diisi dan maksimal 120 karakter';
        if ($errors) throw new HttpException(422, 'validation_error', 'Data yang dikirim tidak valid.', $errors);
        if (UserModel::findByEmail($email)) throw new HttpException(409, 'email_taken', 'Email sudah terdaftar.');

        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('INSERT INTO cafes (nama_cafe) VALUES (?)');
            $stmt->execute([$namaCafe]);
            $idCafe = (int) $pdo->lastInsertId();
            $idUser = UserModel::create($idCafe, $nama, $email, password_hash($password, PASSWORD_BCRYPT), 'owner');
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }

        return Response::created(['id_user' => $idUser, 'id_cafe' => $idCafe, 'role' => 'owner']);
    }

    public function login(Request $request): Response
    {
        $data = $request->json();
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        $password = (string) ($data['password'] ?? '');
        if ($email === '' || $password === '') {
            throw new HttpException(422, 'validation_error', 'Email dan password wajib diisi.', [
                'email' => $email === '' ? ['wajib diisi'] : [],
                'password' => $password === '' ? ['wajib diisi'] : [],
            ]);
        }
        $user = UserModel::findByEmail($email);
        if (!$user || !password_verify($password, $user['password_hash'])) {
            throw new HttpException(401, 'invalid_credentials', 'Email atau password salah.');
        }
        if (!(int) $user['is_active']) throw new HttpException(401, 'account_disabled', 'Akun dinonaktifkan.');

        $now = time();
        $ttl = max(60, (int) Env::get('JWT_TTL_MINUTES', '480') * 60);
        $token = Jwt::encode(['sub' => (int) $user['id_user'], 'iat' => $now, 'exp' => $now + $ttl]);
        return Response::ok(['token' => $token, 'user' => UserModel::publicData($user)]);
    }

    public function profile(Request $request): Response
    {
        $stmt = Database::pdo()->prepare(
            'SELECT u.id_user, u.id_cafe, u.nama, u.email, u.role, u.is_active, c.nama_cafe
             FROM users u JOIN cafes c ON c.id_cafe = u.id_cafe WHERE u.id_user = ?'
        );
        $stmt->execute([(int) $request->user['id_user']]);
        return Response::ok($stmt->fetch() ?: []);
    }
}

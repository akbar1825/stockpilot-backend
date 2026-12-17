<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\UserModel;

final class UserController
{
    public function index(Request $request): Response
    {
        return Response::ok(UserModel::listByCafe((int) $request->user['id_cafe']));
    }

    public function store(Request $request): Response
    {
        $data = $request->json();
        $name = trim((string) ($data['nama'] ?? ''));
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        $password = (string) ($data['password'] ?? '');
        $details = [];
        if ($name === '' || mb_strlen($name) > 100) $details['nama'][] = 'wajib diisi dan maksimal 100 karakter';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) $details['email'][] = 'format email tidak valid dan maksimal 150 karakter';
        if (strlen($password) < 8 || strlen($password) > 72) $details['password'][] = 'minimal 8 dan maksimal 72 karakter';
        if ($details) throw new HttpException(422, 'validation_error', 'Data yang dikirim tidak valid.', $details);
        if (UserModel::findByEmail($email)) throw new HttpException(409, 'email_taken', 'Email sudah terdaftar.');

        $id = UserModel::create((int) $request->user['id_cafe'], $name, $email, password_hash($password, PASSWORD_BCRYPT), 'cashier');
        return Response::created(['id_user' => $id, 'role' => 'cashier']);
    }

    public function setActive(Request $request): Response
    {
        $id = filter_var($request->params['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id || $id < 1) throw new HttpException(422, 'validation_error', 'ID pengguna tidak valid.');
        $active = $request->json()['is_active'] ?? null;
        if (!is_bool($active)) throw new HttpException(422, 'validation_error', 'is_active harus bernilai true atau false.');
        if (!UserModel::setActive($id, (int) $request->user['id_cafe'], $active)) {
            throw new HttpException(404, 'not_found', 'Pengguna tidak ditemukan.');
        }
        return Response::ok(['id_user' => $id, 'is_active' => $active]);
    }
}

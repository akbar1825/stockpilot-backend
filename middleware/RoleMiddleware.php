<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\HttpException;
use App\Core\Request;

final class RoleMiddleware
{
    public static function only(string ...$roles): \Closure
    {
        return static function (Request $request) use ($roles): void {
            if (!$request->user || !in_array($request->user['role'], $roles, true)) {
                throw new HttpException(403, 'forbidden', 'Peran Anda tidak memiliki akses ke fitur ini.');
            }
        };
    }
}

<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;

final class HealthController
{
    public function index(Request $request): Response
    {
        Database::pdo()->query('SELECT 1');
        return Response::ok([
            'status' => 'ok',
            'service' => 'stockpilot-backend',
            'database' => 'ok',
            'time' => date(DATE_ATOM),
        ]);
    }
}

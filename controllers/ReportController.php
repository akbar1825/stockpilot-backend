<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\ReportModel;

final class ReportController
{
    public function summary(Request $request): Response { [$from, $to] = $this->range(); return Response::ok(ReportModel::summary((int) $request->user['id_cafe'], $from, $to)); }
    public function sales(Request $request): Response { [$from, $to] = $this->range(); return Response::ok(ReportModel::sales((int) $request->user['id_cafe'], $from, $to)); }
    public function stock(Request $request): Response { return Response::ok(ReportModel::stock((int) $request->user['id_cafe'])); }

    private function range(): array
    {
        $from = $_GET['from'] ?? date('Y-m-01'); $to = $_GET['to'] ?? date('Y-m-d');
        foreach ([$from, $to] as $value) if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) || !checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))) throw new HttpException(422, 'validation_error', 'Rentang tanggal tidak valid.');
        if ($from > $to) throw new HttpException(422, 'validation_error', 'Tanggal from tidak boleh melewati tanggal to.');
        return [$from, $to];
    }
}

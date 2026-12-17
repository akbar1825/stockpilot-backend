<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\CashSessionModel;

final class CashSessionController
{
    public function open(Request $request): Response
    {
        $raw = $request->json()['saldo_awal'] ?? null;
        if (!is_numeric($raw) || !is_finite((float) $raw) || (float) $raw < 0 || abs((float) $raw - round((float) $raw, 2)) > 0.0000001) {
            throw new HttpException(422, 'validation_error', 'Saldo awal harus angka nol atau lebih dengan maksimal 2 angka desimal.', ['saldo_awal' => ['nilai tidak valid']]);
        }
        $session = CashSessionModel::open(
            (int) $request->user['id_cafe'],
            (int) $request->user['id_user'],
            number_format((float) $raw, 2, '.', '')
        );
        if ($session === null) throw new HttpException(409, 'cash_session_already_open', 'Masih ada sesi kas yang terbuka.');
        return Response::created($session);
    }

    public function current(Request $request): Response
    {
        $session = CashSessionModel::current((int) $request->user['id_cafe'], (int) $request->user['id_user']);
        return Response::ok($session);
    }

    public function requestClose(Request $request): Response
    {
        $counts = $request->json()['counts'] ?? null;
        if (!is_array($counts) || count($counts) < 1 || count($counts) > 30) {
            throw new HttpException(422, 'validation_error', 'counts harus berisi daftar pecahan uang.');
        }
        $clean = [];
        foreach ($counts as $index => $count) {
            if (!is_array($count)) throw new HttpException(422, 'validation_error', 'Format pecahan tidak valid.', ['counts' => [$index]]);
            $nominal = filter_var($count['nominal'] ?? null, FILTER_VALIDATE_INT);
            $quantity = filter_var($count['jumlah_lembar'] ?? null, FILTER_VALIDATE_INT);
            if (!$nominal || $nominal < 1 || !$quantity || $quantity < 0 || $quantity > 100000) {
                throw new HttpException(422, 'validation_error', 'Nominal atau jumlah lembar tidak valid.', ['counts' => [$index]]);
            }
            if ($quantity > 0) $clean[] = ['nominal' => $nominal, 'jumlah_lembar' => $quantity];
        }
        if (!$clean) throw new HttpException(422, 'validation_error', 'Jumlah lembar harus lebih dari 0.');

        $result = CashSessionModel::requestClose((int) $request->user['id_cafe'], (int) $request->user['id_user'], $clean);
        if (($result['error'] ?? null) === 'no_open_session') throw new HttpException(409, 'no_open_session', 'Tidak ada sesi kas yang sedang terbuka.');
        return Response::created($result);
    }
}

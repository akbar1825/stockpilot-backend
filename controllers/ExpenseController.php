<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\ExpenseModel;

final class ExpenseController
{
    public function categories(Request $request): Response { return Response::ok(ExpenseModel::categories((int) $request->user['id_cafe'])); }

    public function createCategory(Request $request): Response
    {
        $name = trim((string) ($request->json()['nama_category'] ?? ''));
        if ($name === '' || mb_strlen($name) > 80) throw new HttpException(422, 'validation_error', 'Nama kategori wajib diisi, maksimal 80 karakter.');
        return Response::created(['id_category' => ExpenseModel::createCategory((int) $request->user['id_cafe'], $name)]);
    }

    public function index(Request $request): Response
    {
        [$from, $to] = $this->dateRange($request);
        return Response::ok(ExpenseModel::all((int) $request->user['id_cafe'], $from, $to));
    }

    public function create(Request $request): Response
    {
        $d = $request->json();
        $category = filter_var($d['id_category'] ?? null, FILTER_VALIDATE_INT);
        $amount = $d['jumlah'] ?? null;
        $method = $d['metode_bayar'] ?? 'transfer';
        $note = trim((string) ($d['keterangan'] ?? ''));
        $date = $d['tanggal'] ?? date('Y-m-d');
        if (!$category || $category < 1 || !is_numeric($amount) || !is_finite((float) $amount) || (float) $amount <= 0 || abs((float) $amount - round((float) $amount, 2)) > 0.0000001) throw new HttpException(422, 'validation_error', 'Kategori atau jumlah pengeluaran tidak valid.');
        if (!in_array($method, ['cash', 'transfer', 'qris', 'debit'], true)) throw new HttpException(422, 'validation_error', 'Metode bayar tidak valid.');
        if (mb_strlen($note) > 255 || !is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))) throw new HttpException(422, 'validation_error', 'Keterangan atau tanggal tidak valid.');
        $id = ExpenseModel::create((int) $request->user['id_cafe'], (int) $request->user['id_user'], $category, number_format((float) $amount, 2, '.', ''), $method, $note ?: null, $date);
        if (!$id) throw new HttpException(404, 'not_found', 'Kategori pengeluaran tidak ditemukan di kafe ini.');
        return Response::created(['id_expense' => $id]);
    }

    private function dateRange(Request $request): array
    {
        $q = $_GET;
        $from = $q['from'] ?? null; $to = $q['to'] ?? null;
        foreach (['from' => $from, 'to' => $to] as $key => $value) {
            if ($value !== null && (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) || !checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4)))) throw new HttpException(422, 'validation_error', "Parameter tanggal $key tidak valid.");
        }
        if ($from && $to && $from > $to) throw new HttpException(422, 'validation_error', 'Tanggal from tidak boleh melewati tanggal to.');
        return [$from, $to];
    }
}

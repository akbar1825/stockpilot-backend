<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\SaleModel;

final class SaleController
{
    public function index(Request $request): Response
    {
        $from = $_GET['from'] ?? null; $to = $_GET['to'] ?? null;
        foreach ([$from, $to] as $date) if ($date !== null && (!is_string($date) || !preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $date) || !checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4)))) throw new HttpException(422, 'validation_error', 'Tanggal filter tidak valid.');
        if ($from && $to && $from > $to) throw new HttpException(422, 'validation_error', 'Tanggal from tidak boleh melewati tanggal to.');
        return Response::ok(SaleModel::history((int) $request->user['id_cafe'], $from, $to));
    }

    public function show(Request $request): Response
    {
        $id = filter_var($request->params['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id || $id < 1) throw new HttpException(422, 'validation_error', 'ID transaksi tidak valid.');
        $sale = SaleModel::detail((int) $request->user['id_cafe'], $id);
        if (!$sale) throw new HttpException(404, 'not_found', 'Transaksi tidak ditemukan.');
        return Response::ok($sale);
    }

    public function createManual(Request $request): Response
    {
        $data = $request->json();
        $items = $data['items'] ?? null;
        if (!is_array($items) || count($items) < 1 || count($items) > 100) {
            throw new HttpException(422, 'validation_error', 'items harus berisi 1 sampai 100 baris.');
        }

        $clean = [];
        foreach ($items as $index => $item) {
            if (!is_array($item)) throw new HttpException(422, 'validation_error', 'Format item tidak valid.', ['items' => [$index]]);
            $variant = filter_var($item['id_variant'] ?? null, FILTER_VALIDATE_INT);
            $quantity = filter_var($item['jumlah'] ?? null, FILTER_VALIDATE_INT);
            if (!$variant || $variant < 1 || !$quantity || $quantity < 1 || $quantity > 10000) {
                throw new HttpException(422, 'validation_error', 'ID varian atau jumlah tidak valid.', ['items' => [$index]]);
            }
            $clean[] = ['id_variant' => $variant, 'jumlah' => $quantity];
        }

        $discount = $data['diskon'] ?? 0;
        if (!is_numeric($discount) || !is_finite((float) $discount) || (float) $discount < 0 || abs((float) $discount - round((float) $discount, 2)) > 0.0000001) {
            throw new HttpException(422, 'validation_error', 'Diskon harus angka nol atau lebih dengan maksimal 2 desimal.');
        }
        $method = $data['metode_bayar'] ?? null;
        if (!in_array($method, ['cash', 'qris', 'debit', 'transfer'], true)) {
            throw new HttpException(422, 'validation_error', 'Metode pembayaran tidak valid.', ['metode_bayar' => ['pilih cash, qris, debit, atau transfer']]);
        }

        $result = SaleModel::createManual(
            (int) $request->user['id_cafe'],
            (int) $request->user['id_user'],
            $clean,
            number_format((float) $discount, 2, '.', ''),
            $method
        );
        if (isset($result['error'])) {
            $code = $result['error'];
            if ($code === 'no_open_session') throw new HttpException(409, $code, 'Buka sesi kasir sebelum membuat transaksi.');
            if ($code === 'invalid_variant') throw new HttpException(422, $code, 'Varian tidak aktif atau tidak ditemukan di kafe ini.');
            if ($code === 'recipe_missing') throw new HttpException(422, $code, 'Resep varian belum tersedia.', ['id_variant' => [$result['id_variant']]]);
            if ($code === 'invalid_recipe_ingredient') throw new HttpException(422, $code, 'Resep memuat bahan yang tidak ada di kafe ini.');
            if ($code === 'insufficient_stock') throw new HttpException(422, $code, 'Stok bahan tidak mencukupi.', $result);
            if ($code === 'discount_exceeds_subtotal') throw new HttpException(422, $code, 'Diskon tidak boleh melebihi subtotal.');
        }
        return Response::created($result);
    }
}

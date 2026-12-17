<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\PurchaseModel;

final class PurchaseController
{
    public function suppliers(Request $request): Response
    {
        return Response::ok(PurchaseModel::suppliers((int) $request->user['id_cafe']));
    }

    public function createSupplier(Request $request): Response
    {
        $data = $request->json();
        $name = trim((string) ($data['nama_supplier'] ?? ''));
        $contact = trim((string) ($data['kontak'] ?? ''));
        if ($name === '' || mb_strlen($name) > 120) throw new HttpException(422, 'validation_error', 'Nama supplier wajib diisi, maksimal 120 karakter.');
        if (mb_strlen($contact) > 100) throw new HttpException(422, 'validation_error', 'Kontak maksimal 100 karakter.');
        $id = PurchaseModel::createSupplier((int) $request->user['id_cafe'], $name, $contact ?: null);
        return Response::created(['id_supplier' => $id]);
    }

    public function index(Request $request): Response
    {
        return Response::ok(PurchaseModel::all((int) $request->user['id_cafe']));
    }

    public function createDraft(Request $request): Response
    {
        $data = $request->json();
        $supplierId = filter_var($data['id_supplier'] ?? null, FILTER_VALIDATE_INT);
        if (!$supplierId || $supplierId < 1) throw new HttpException(422, 'validation_error', 'id_supplier tidak valid.');
        $items = $data['items'] ?? null;
        if (!is_array($items) || count($items) < 1 || count($items) > 100) throw new HttpException(422, 'validation_error', 'items harus berisi 1 sampai 100 bahan.');
        $clean = [];
        foreach ($items as $index => $item) {
            if (!is_array($item)) throw new HttpException(422, 'validation_error', 'Format item pembelian tidak valid.', ['items' => [$index]]);
            $ingredientId = filter_var($item['id_ingredient'] ?? null, FILTER_VALIDATE_INT);
            $quantity = $item['jumlah'] ?? null;
            $price = $item['harga_satuan'] ?? null;
            if (!$ingredientId || $ingredientId < 1 || !is_numeric($quantity) || !is_finite((float) $quantity) || (float) $quantity <= 0 || !is_numeric($price) || !is_finite((float) $price) || (float) $price < 0) {
                throw new HttpException(422, 'validation_error', 'ID bahan, jumlah, atau harga tidak valid.', ['items' => [$index]]);
            }
            $clean[] = ['id_ingredient' => $ingredientId, 'jumlah' => number_format((float) $quantity, 2, '.', ''), 'harga_satuan' => number_format((float) $price, 4, '.', '')];
        }
        $key = trim((string) ($data['idempotency_key'] ?? ''));
        if ($key === '') $key = 'manual-' . bin2hex(random_bytes(16));
        if (mb_strlen($key) > 80) throw new HttpException(422, 'validation_error', 'idempotency_key maksimal 80 karakter.');
        $runId = isset($data['id_run']) ? filter_var($data['id_run'], FILTER_VALIDATE_INT) : null;
        if ($runId === false || $runId === 0) throw new HttpException(422, 'validation_error', 'id_run tidak valid.');

        $result = PurchaseModel::createDraft((int) $request->user['id_cafe'], (int) $request->user['id_user'], $supplierId, $clean, $runId ? (int) $runId : null, $key);
        if (($result['error'] ?? null) === 'supplier_not_found') throw new HttpException(404, 'not_found', 'Supplier tidak ditemukan di kafe ini.');
        if (($result['error'] ?? null) === 'ingredient_not_found') throw new HttpException(422, 'invalid_ingredient', 'Salah satu bahan tidak ditemukan di kafe ini.');
        if (($result['error'] ?? null) === 'run_not_found') throw new HttpException(404, 'run_not_found', 'Proses AI tidak ditemukan atau bukan milik kafe ini.');
        return Response::created($result);
    }

    public function receive(Request $request): Response
    {
        $id = filter_var($request->params['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id || $id < 1) throw new HttpException(422, 'validation_error', 'ID pembelian tidak valid.');
        $result = PurchaseModel::receive((int) $request->user['id_cafe'], $id);
        $error = $result['error'] ?? null;
        if ($error === 'not_found') throw new HttpException(404, 'not_found', 'Pembelian tidak ditemukan.');
        if ($error === 'not_approved') throw new HttpException(409, 'purchase_not_approved', 'Pembelian harus disetujui sebelum stok diterima.');
        if ($error === 'empty_purchase') throw new HttpException(409, 'empty_purchase', 'Pembelian tidak memiliki item.');
        if ($error === 'ingredient_not_found') throw new HttpException(409, 'ingredient_not_found', 'Bahan pada pembelian tidak ditemukan di kafe ini.');
        return Response::ok($result);
    }
}

<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\CatalogModel;

final class CatalogController
{
    private function cafe(Request $request): int { return (int) $request->user['id_cafe']; }

    private function id(Request $request, string $key = 'id'): int
    {
        $id = filter_var($request->params[$key] ?? null, FILTER_VALIDATE_INT);
        if (!$id || $id < 1) throw new HttpException(422, 'validation_error', 'ID tidak valid.');
        return $id;
    }

    private function text(array $data, string $key, int $max): string
    {
        $value = trim((string) ($data[$key] ?? ''));
        if ($value === '' || mb_strlen($value) > $max) {
            throw new HttpException(422, 'validation_error', 'Data yang dikirim tidak valid.', [$key => ['wajib diisi dan maksimal ' . $max . ' karakter']]);
        }
        return $value;
    }

    private function number(array $data, string $key, bool $positive = false): string
    {
        $value = $data[$key] ?? null;
        if (!is_numeric($value) || !is_finite((float) $value) || ($positive ? (float) $value <= 0 : (float) $value < 0) || abs((float) $value - round((float) $value, 2)) > 0.0000001) {
            throw new HttpException(422, 'validation_error', 'Data angka tidak valid.', [$key => ['harus angka dengan maksimal 2 angka desimal']]);
        }
        return number_format((float) $value, 2, '.', '');
    }

    public function categories(Request $request): Response { return Response::ok(CatalogModel::categories($this->cafe($request))); }
    public function createCategory(Request $request): Response
    {
        $id = CatalogModel::saveCategory($this->cafe($request), $this->text($request->json(), 'nama_category', 80));
        return Response::created(['id_category' => $id]);
    }
    public function updateCategory(Request $request): Response
    {
        $ok = CatalogModel::saveCategory($this->cafe($request), $this->text($request->json(), 'nama_category', 80), $this->id($request));
        if (!$ok) throw new HttpException(404, 'not_found', 'Kategori tidak ditemukan.');
        return Response::ok(['id_category' => $this->id($request)]);
    }
    public function deleteCategory(Request $request): Response
    {
        try { $deleted = CatalogModel::deleteCategory($this->cafe($request), $this->id($request)); }
        catch (\PDOException $e) {
            if ($e->getCode() === '23000') throw new HttpException(409, 'category_in_use', 'Kategori masih dipakai menu.');
            throw $e;
        }
        if (!$deleted) throw new HttpException(404, 'not_found', 'Kategori tidak ditemukan.');
        return Response::ok(['deleted' => true]);
    }

    public function menus(Request $request): Response { return Response::ok(CatalogModel::menus($this->cafe($request))); }
    public function createMenu(Request $request): Response
    {
        $data = $request->json();
        $category = filter_var($data['id_category'] ?? null, FILTER_VALIDATE_INT);
        if (!$category || $category < 1) throw new HttpException(422, 'validation_error', 'Kategori tidak valid.', ['id_category' => ['harus ID positif']]);
        $status = $this->menuStatus($data);
        $id = CatalogModel::saveMenu($this->cafe($request), $category, $this->text($data, 'nama_menu', 120), $status);
        if (!$id) throw new HttpException(422, 'invalid_category', 'Kategori tidak ditemukan di kafe ini.');
        return Response::created(['id_menu' => $id]);
    }
    public function updateMenu(Request $request): Response
    {
        $data = $request->json();
        $category = filter_var($data['id_category'] ?? null, FILTER_VALIDATE_INT);
        if (!$category || $category < 1) throw new HttpException(422, 'validation_error', 'Kategori tidak valid.');
        $ok = CatalogModel::saveMenu($this->cafe($request), $category, $this->text($data, 'nama_menu', 120), $this->menuStatus($data), $this->id($request));
        if (!$ok) throw new HttpException(404, 'not_found', 'Menu atau kategori tidak ditemukan di kafe ini.');
        return Response::ok(['id_menu' => $this->id($request)]);
    }
    public function variants(Request $request): Response { return Response::ok(CatalogModel::variants($this->cafe($request), $this->id($request, 'id_menu'))); }
    public function createVariant(Request $request): Response
    {
        $data = $request->json();
        $id = CatalogModel::createVariant($this->cafe($request), $this->id($request, 'id_menu'), $this->text($data, 'nama_variant', 60), $this->number($data, 'harga'));
        if (!$id) throw new HttpException(404, 'not_found', 'Menu tidak ditemukan di kafe ini.');
        return Response::created(['id_variant' => $id]);
    }
    public function updateVariant(Request $request): Response
    {
        $data = $request->json();
        $ok = CatalogModel::updateVariant($this->cafe($request), $this->id($request), $this->text($data, 'nama_variant', 60), $this->number($data, 'harga'));
        if (!$ok) throw new HttpException(404, 'not_found', 'Varian tidak ditemukan di kafe ini.');
        return Response::ok(['id_variant' => $this->id($request)]);
    }

    public function ingredients(Request $request): Response { return Response::ok(CatalogModel::ingredients($this->cafe($request))); }
    public function createIngredient(Request $request): Response
    {
        $data = $request->json();
        $id = CatalogModel::saveIngredient($this->cafe($request), $this->text($data, 'nama_bahan', 100), $this->text($data, 'satuan', 20), $this->number($data, 'minimum_stok'), $this->number($data, 'harga_rata2'));
        return Response::created(['id_ingredient' => $id]);
    }
    public function updateIngredient(Request $request): Response
    {
        $data = $request->json();
        $ok = CatalogModel::saveIngredient($this->cafe($request), $this->text($data, 'nama_bahan', 100), $this->text($data, 'satuan', 20), $this->number($data, 'minimum_stok'), $this->number($data, 'harga_rata2'), $this->id($request));
        if (!$ok) throw new HttpException(404, 'not_found', 'Bahan tidak ditemukan.');
        return Response::ok(['id_ingredient' => $this->id($request)]);
    }
    public function adjustStock(Request $request): Response
    {
        $delta = $request->json()['jumlah'] ?? null;
        if (!is_numeric($delta) || !is_finite((float) $delta) || (float) $delta == 0 || abs((float) $delta - round((float) $delta, 2)) > 0.0000001) {
            throw new HttpException(422, 'validation_error', 'Jumlah harus angka selain 0 dengan maksimal 2 angka desimal.', ['jumlah' => ['nilai tidak valid']]);
        }
        $stock = CatalogModel::adjustStock($this->cafe($request), $this->id($request), number_format((float) $delta, 2, '.', ''));
        if ($stock === null) throw new HttpException(404, 'not_found', 'Bahan tidak ditemukan.');
        if ($stock === 'negative') throw new HttpException(422, 'insufficient_stock', 'Penyesuaian tidak boleh membuat stok negatif.');
        return Response::ok(['id_ingredient' => $this->id($request), 'stok' => $stock]);
    }
    public function recipe(Request $request): Response
    {
        $variant = $this->id($request, 'id_variant');
        return Response::ok(CatalogModel::recipe($this->cafe($request), $variant) ?? ['id_variant' => $variant, 'items' => []]);
    }
    public function saveRecipe(Request $request): Response
    {
        $items = $request->json()['items'] ?? null;
        if (!is_array($items) || count($items) > 100) throw new HttpException(422, 'validation_error', 'items harus berupa daftar maksimal 100 bahan.');
        $clean = [];
        $seen = [];
        foreach ($items as $index => $item) {
            if (!is_array($item)) throw new HttpException(422, 'validation_error', 'Format item resep tidak valid.', ['items' => [$index]]);
            $id = filter_var($item['id_ingredient'] ?? null, FILTER_VALIDATE_INT);
            if (!$id || $id < 1 || isset($seen[$id])) throw new HttpException(422, 'validation_error', 'ID bahan tidak valid atau duplikat.', ['items' => [$index]]);
            $qty = $item['jumlah_pemakaian'] ?? null;
            if (!is_numeric($qty) || !is_finite((float) $qty) || (float) $qty <= 0 || abs((float) $qty - round((float) $qty, 2)) > 0.0000001) {
                throw new HttpException(422, 'validation_error', 'Jumlah pemakaian harus lebih dari 0 dengan maksimal 2 angka desimal.', ['items' => [$index]]);
            }
            $seen[$id] = true;
            $clean[] = ['id_ingredient' => $id, 'jumlah_pemakaian' => number_format((float) $qty, 2, '.', '')];
        }
        $variant = $this->id($request, 'id_variant');
        $result = CatalogModel::saveRecipe($this->cafe($request), $variant, $clean);
        if ($result === null) throw new HttpException(404, 'not_found', 'Varian tidak ditemukan di kafe ini.');
        if (isset($result['invalid_ingredients'])) throw new HttpException(422, 'invalid_ingredient', 'Ada bahan yang tidak ditemukan di kafe ini.');
        return Response::ok($result);
    }

    private function menuStatus(array $data): string
    {
        $status = $data['status'] ?? 'active';
        if (!in_array($status, ['active', 'inactive'], true)) throw new HttpException(422, 'validation_error', 'Status menu harus active atau inactive.', ['status' => ['nilai tidak diizinkan']]);
        return $status;
    }
}

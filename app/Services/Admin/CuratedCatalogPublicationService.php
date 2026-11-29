<?php

namespace App\Services\Admin;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\CartService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class CuratedCatalogPublicationService
{
    public function __construct(private ProductImageService $images) {}

    public function publish(array $ids): array
    {
        $result = ['published' => 0, 'already_active' => 0, 'blocked' => []];
        foreach ($ids as $id) {
            $outcome = DB::transaction(fn () => $this->publishOne((int) $id), attempts: 3);
            if (isset($result[$outcome])) {
                $result[$outcome]++;
            } else {
                $result['blocked'][$id] = $outcome;
            }
        }

        return $result;
    }

    private function publishOne(int $id): string
    {
        // Match the inventory lock order: variants, product, category.
        $variants = ProductVariant::query()->where('product_id', $id)->orderBy('id')->lockForUpdate()->get();
        $product = Product::query()->whereKey($id)->lockForUpdate()->first();
        $checkpoint = DB::table('woocommerce_imports')->where('product_id', $id)->where('curated', true)->first();
        if ($product === null || $checkpoint === null) {
            return 'Produto indisponível para publicação em lote.';
        }
        $category = Category::query()->whereKey($product->category_id)->sharedLock()->first();
        if ($category === null || ! $category->is_active) {
            return 'Ative a categoria do produto.';
        }
        if ($product->material_purity !== '925' || CartService::decimalToCents($product->base_price) <= 0) {
            return 'Confirme Prata 925 e um preço positivo por unidade.';
        }

        $variant = $variants->first();
        if ($variants->count() !== 1 || $variant->sku !== $checkpoint->sku || trim($variant->label) === ''
            || CartService::decimalToCents($variant->price_override ?? $product->base_price) <= 0) {
            return 'Revise individualmente a variação original e seu preço.';
        }
        if ($variant->stock_quantity <= 0) {
            return 'Informe um estoque positivo na variação.';
        }

        $primary = $product->primaryImage()->first();
        if ($primary === null || ! $this->images->isManagedPath($primary->path)
            || ! Storage::disk(config('store.images.disk'))->exists($primary->path)) {
            return 'Adicione uma foto principal válida.';
        }

        if ($product->is_active) {
            return $variant->is_active ? 'already_active' : 'Revise a variação inativa do produto já publicado.';
        }

        if (! $variant->is_active) {
            $variant->update(['is_active' => true]);
        }
        $product->update(['is_active' => true]);

        return 'published';
    }
}

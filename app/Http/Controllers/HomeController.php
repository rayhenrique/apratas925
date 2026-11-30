<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\StoreSetting;
use App\Services\CartService;
use App\Services\LegalDocuments;
use App\View\Composers\StorefrontLayoutComposer;
use Database\Seeders\StoreSettingSeeder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(CartService $cartService, StorefrontLayoutComposer $layoutComposer): View
    {
        $representativeImage = Product::query()
            ->select('product_images.path')
            ->join('product_images', 'product_images.product_id', '=', 'products.id')
            ->whereColumn('products.category_id', 'categories.id')
            ->active()
            ->whereHas('variants', fn (Builder $query): Builder => $query->active()->inStock())
            ->where('product_images.is_primary', true)
            ->orderByDesc('products.id')
            ->orderBy('product_images.sort_order')
            ->orderBy('product_images.id')
            ->limit(1);

        $categories = Category::query()
            ->active()
            ->addSelect(['product_cover_path' => $representativeImage])
            ->ordered()
            ->orderBy('id')
            ->get();

        $categoriesById = $categories->keyBy('id');

        $featuredProducts = Product::query()
            ->active()
            ->featured()
            ->whereIn('category_id', $categoriesById->keys())
            ->with([
                'primaryImage',
                'variants' => fn (HasMany $query) => $query->active()->orderBy('id'),
            ])
            ->withExists(['variants as in_stock' => fn (Builder $query): Builder => $query->active()->inStock()])
            ->orderByDesc('in_stock')
            ->orderByDesc('id')
            ->limit(9)
            ->get();

        $featuredProducts->each(static function (Product $product) use ($categoriesById): void {
            $product->setRelation('category', $categoriesById->get($product->category_id));
        });

        $storeSettings = $layoutComposer->resolveStoreSettings();
        $whatsappUrl = $this->buildConciergeWhatsappUrl($storeSettings);

        $heroProduct = $featuredProducts->first(fn (Product $product): bool => $product->isAvailableForSale() && $product->primaryImage?->storefrontUrl() !== null);
        if ($heroProduct === null) {
            $fallbackCategory = $categories->first(fn (Category $category): bool => ProductImage::storefrontUrlForPath($category->product_cover_path) !== null);
            if ($fallbackCategory !== null) {
                $heroProduct = $fallbackCategory->products()
                    ->availableForSale()
                    ->whereRelation('primaryImage', 'path', $fallbackCategory->product_cover_path)
                    ->with('primaryImage')
                    ->orderByDesc('id')
                    ->first();
            }
        }

        return view('home', [
            'categories' => $categories,
            'featuredProducts' => $featuredProducts
                ->filter(fn (Product $product): bool => $product->in_stock && ! $product->is($heroProduct))
                ->take(8)->values(),
            'heroProduct' => $heroProduct,
            'storeSettings' => $storeSettings,
            'cartSummary' => $cartService->summary(),
            'whatsappConciergeUrl' => $whatsappUrl,
            'organizationData' => LegalDocuments::organizationData($storeSettings, $whatsappUrl),
            'mercadoPagoEnabled' => (bool) config('store.checkout.mercado_pago_enabled', false),
        ]);
    }

    private function buildConciergeWhatsappUrl(StoreSetting $storeSettings): ?string
    {
        if (! (bool) config('store.checkout.whatsapp_enabled', true)) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', (string) $storeSettings->whatsapp_number) ?? '';

        if (preg_match('/^[1-9]\d{11,14}$/', $digits) !== 1) {
            return null;
        }

        if (app()->environment('production') && StoreSettingSeeder::isPlaceholderWhatsapp($digits)) {
            return null;
        }

        $message = 'Olá! Gostaria de ajuda para escolher uma joia em Prata 925 na A. Pratas 925.';

        return 'https://wa.me/'.$digits.'?text='.rawurlencode($message);
    }
}

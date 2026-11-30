<?php

namespace App\Http\Controllers;

use App\Http\Requests\Catalog\ProductCatalogRequest;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\StoreSetting;
use App\Services\CartService;
use App\Services\StorefrontAudience;
use App\View\Composers\StorefrontLayoutComposer;
use Database\Seeders\StoreSettingSeeder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class ProductController extends Controller
{
    /**
     * Expressão SQL canônica do preço efetivo mínimo exibido nos cards:
     * 1) menor preço efetivo entre variações ativas com estoque (> 0);
     * 2) caso todas estejam esgotadas, menor preço efetivo entre variações ativas;
     * 3) fallback para products.base_price quando não há variações ativas.
     * Preserva price_override = 0.00 via COALESCE.
     */
    private const EFFECTIVE_MIN_PRICE_SQL = <<<'SQL'
        COALESCE(
            (SELECT MIN(COALESCE(pv_avail.price_override, products.base_price))
             FROM product_variants AS pv_avail
             WHERE pv_avail.product_id = products.id
               AND pv_avail.is_active = 1
               AND pv_avail.deleted_at IS NULL
               AND pv_avail.stock_quantity > 0),
            (SELECT MIN(COALESCE(pv_any.price_override, products.base_price))
             FROM product_variants AS pv_any
             WHERE pv_any.product_id = products.id
               AND pv_any.is_active = 1
               AND pv_any.deleted_at IS NULL),
            products.base_price
        )
    SQL;

    public function index(
        ProductCatalogRequest $request,
        CartService $cartService,
        StorefrontLayoutComposer $layoutComposer,
    ): View {
        $searchTerm = $request->escapedSearchTerm();
        $categorySlug = $request->categorySlug();
        $sort = $request->sortOption();

        $categories = $layoutComposer->resolveCategories();
        $categoriesById = $categories->keyBy('id');
        $activeCategory = $categorySlug !== null ? $categories->firstWhere('slug', $categorySlug) : null;
        if ($activeCategory !== null && StorefrontAudience::enabled()) {
            request()->attributes->set('audience_category_id', $activeCategory->id);
        }

        $query = Product::query()
            ->active()
            ->whereIn('category_id', $categoriesById->keys())
            ->with([
                'primaryImage',
                'variants' => fn (HasMany $variantQuery) => $variantQuery->active()->orderBy('id'),
            ]);

        if ($categorySlug !== null) {
            if ($activeCategory === null) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where('category_id', $activeCategory->id);
            }
        }

        if ($searchTerm !== null) {
            $like = "%{$searchTerm}%";

            $query->where(function (Builder $searchQuery) use ($like): void {
                $searchQuery->where('name', 'like', $like)
                    ->orWhere('short_description', 'like', $like)
                    ->orWhere('description', 'like', $like)
                    ->orWhereHas(
                        'category',
                        fn (Builder $categoryQuery): Builder => $categoryQuery->active()->where('name', 'like', $like)
                    )
                    ->orWhereHas(
                        'variants',
                        fn (Builder $variantQuery): Builder => $variantQuery->active()->where('sku', 'like', $like)
                    );
            });
        }

        match ($sort) {
            'recentes' => $query->orderByDesc('products.id'),
            'menor_preco' => $query->orderByRaw(self::EFFECTIVE_MIN_PRICE_SQL.' ASC')->orderBy('products.id'),
            'maior_preco' => $query->orderByRaw(self::EFFECTIVE_MIN_PRICE_SQL.' DESC')->orderBy('products.id'),
            'nome' => $query->orderBy('products.name')->orderBy('products.id'),
            default => $query->orderByDesc('products.is_featured')->orderByDesc('products.id'),
        };

        $products = $query->paginate(12)->withQueryString();
        $products->getCollection()->each(static function (Product $product) use ($categoriesById): void {
            $product->setRelation('category', $categoriesById->get($product->category_id));
        });

        $storeSettings = $layoutComposer->resolveStoreSettings();

        return view('products.index', [
            'products' => $products,
            'categories' => $categories,
            'activeCategory' => $activeCategory,
            'filters' => [
                'q' => $request->validated('q'),
                'categoria' => $categorySlug,
                'ordenar' => $sort,
            ],
            'storeSettings' => $storeSettings,
            'cartSummary' => $cartService->summary(),
            'whatsappConciergeUrl' => $this->buildWhatsappUrl(
                $storeSettings,
                'Olá! Gostaria de ajuda para escolher uma joia em Prata 925 na A. Pratas 925.'
            ),
            'mercadoPagoEnabled' => (bool) config('store.checkout.mercado_pago_enabled', false),
        ]);
    }

    public function show(
        string $slug,
        Request $request,
        CartService $cartService,
        StorefrontLayoutComposer $layoutComposer,
    ): View {
        $categories = $layoutComposer->resolveCategories();
        $categoriesById = $categories->keyBy('id');

        $product = Product::query()
            ->active()
            ->where('slug', $slug)
            ->whereIn('category_id', $categoriesById->keys())
            ->with([
                'images' => fn (HasMany $imageQuery) => $imageQuery
                    ->reorder()
                    ->orderByDesc('is_primary')
                    ->orderBy('sort_order')
                    ->orderBy('id'),
                'variants' => fn (HasMany $variantQuery) => $variantQuery->active()->orderBy('id'),
            ])
            ->firstOrFail();

        if (StorefrontAudience::enabled()) {
            $request->attributes->set('audience_product_id', $product->id);
        }

        $product->setRelation('category', $categoriesById->get($product->category_id));
        $product->setRelation('primaryImage', $product->images->firstWhere('is_primary', true));

        $storeSettings = $layoutComposer->resolveStoreSettings();

        $relatedProducts = Product::query()
            ->active()
            ->where('category_id', $product->category_id)
            ->whereKeyNot($product->id)
            ->with([
                'primaryImage',
                'variants' => fn (HasMany $variantQuery) => $variantQuery->active()->orderBy('id'),
            ])
            ->orderByDesc('is_featured')
            ->orderByDesc('id')
            ->limit(4)
            ->get();

        $relatedProducts->each(static function (Product $related) use ($categoriesById): void {
            $related->setRelation('category', $categoriesById->get($related->category_id));
        });

        $galleryImages = $this->buildGalleryImages($product);
        $variantOptions = $this->buildVariantOptions($product);
        $defaultVariant = $variantOptions->firstWhere('in_stock', true);

        return view('products.show', [
            'product' => $product,
            'categories' => $categories,
            'storeSettings' => $storeSettings,
            'cartSummary' => $cartService->summary(),
            'galleryImages' => $galleryImages,
            'variantOptions' => $variantOptions,
            'defaultVariantId' => $defaultVariant['id'] ?? null,
            'relatedProducts' => $relatedProducts,
            'whatsappConciergeUrl' => $this->buildWhatsappUrl(
                $storeSettings,
                'Olá! Gostaria de ajuda para escolher uma joia em Prata 925 na A. Pratas 925.'
            ),
            'whatsappProductUrl' => $this->buildWhatsappUrl(
                $storeSettings,
                "Olá! Gostaria de tirar dúvidas sobre a peça {$product->name} (Prata {$product->material_purity}) na A. Pratas 925."
            ),
            'mercadoPagoEnabled' => (bool) config('store.checkout.mercado_pago_enabled', false),
        ]);
    }

    private function buildWhatsappUrl(StoreSetting $storeSettings, string $message): ?string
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

        return 'https://wa.me/'.$digits.'?text='.rawurlencode($message);
    }

    /**
     * @return Collection<int, array{id: int, url: string, alt: string, is_primary: bool}>
     */
    private function buildGalleryImages(Product $product): Collection
    {
        return $product->images
            ->filter(function (ProductImage $image): bool {
                $path = trim((string) $image->path);

                if ($path === '' || str_contains($path, '..')) {
                    return false;
                }

                return trim($image->publicUrl()) !== '';
            })
            ->values()
            ->map(fn (ProductImage $image): array => [
                'id' => (int) $image->id,
                'url' => $image->publicUrl(),
                'alt' => trim((string) $image->alt_text) !== ''
                    ? trim((string) $image->alt_text)
                    : "{$product->name} — Prata {$product->material_purity}",
                'is_primary' => (bool) $image->is_primary,
            ]);
    }

    /**
     * @return Collection<int, array{
     *     id: int,
     *     label: string,
     *     sku: string,
     *     price: string,
     *     price_formatted: string,
     *     stock_quantity: int,
     *     in_stock: bool,
     *     low_stock: bool,
     *     max_quantity: int
     * }>
     */
    private function buildVariantOptions(Product $product): Collection
    {
        $lowStockThreshold = max(1, (int) config('store.admin.low_stock_threshold', 3));
        $maxUnitsPerOrder = max(1, (int) config('store.orders.max_units_per_order', 50));

        return $product->variants
            ->filter(fn (ProductVariant $variant): bool => $variant->is_active && ! $variant->trashed())
            ->values()
            ->map(function (ProductVariant $variant) use ($product, $lowStockThreshold, $maxUnitsPerOrder): array {
                $rawPrice = $variant->price_override !== null
                    ? (string) $variant->price_override
                    : (string) $product->base_price;

                try {
                    $cents = CartService::decimalToCents($rawPrice);
                } catch (\InvalidArgumentException) {
                    $cents = CartService::decimalToCents((string) $product->base_price);
                }

                $decimalPrice = CartService::centsToDecimal($cents);
                $stock = max(0, (int) $variant->stock_quantity);
                $inStock = $stock > 0;

                return [
                    'id' => (int) $variant->id,
                    'label' => (string) $variant->label,
                    'sku' => (string) $variant->sku,
                    'price' => $decimalPrice,
                    'price_formatted' => $this->formatCentsAsBrl($cents),
                    'stock_quantity' => $stock,
                    'in_stock' => $inStock,
                    'low_stock' => $inStock && $stock <= $lowStockThreshold,
                    'max_quantity' => $inStock ? min($stock, $maxUnitsPerOrder) : 0,
                ];
            });
    }

    private function formatCentsAsBrl(int $cents): string
    {
        $sign = $cents < 0 ? '- ' : '';
        $abs = abs($cents);
        $intPart = intdiv($abs, 100);
        $decPart = str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
        $intFormatted = number_format($intPart, 0, ',', '.');

        return "{$sign}R$ {$intFormatted},{$decPart}";
    }
}

<?php

namespace App\Services\Admin;

use App\Exceptions\Admin\AdminDomainException;
use App\Exceptions\Admin\ProductImageException;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\CartService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class AdminCatalogService
{
    public const UNVERIFIED_MATERIAL = 'A confirmar';

    public function __construct(private readonly ProductImageService $images) {}

    /**
     * @param  array{q?: string|null, status?: string|null, trashed?: string|null, ordenar?: string|null}  $filters
     */
    public function paginateCategories(array $filters, int $perPage = 15): LengthAwarePaginator
    {
        $query = Category::query()->withCount('products');

        $trashed = $filters['trashed'] ?? 'without';
        if ($trashed === 'only') {
            $query->onlyTrashed();
        } elseif ($trashed === 'with') {
            $query->withTrashed();
        }

        $search = isset($filters['q']) ? trim((string) $filters['q']) : '';
        if ($search !== '') {
            $escaped = $this->escapeLike($search);
            $query->where(function (Builder $builder) use ($escaped): void {
                $builder->where('name', 'like', "%{$escaped}%")
                    ->orWhere('slug', 'like', "%{$escaped}%");
            });
        }

        $status = $filters['status'] ?? '';
        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        return (match ($filters['ordenar'] ?? 'sort_order') {
            'name_asc' => $query->orderBy('name')->orderBy('id'),
            'recent' => $query->orderByDesc('id'),
            default => $query->orderBy('sort_order')->orderBy('name')->orderBy('id'),
        })->paginate($perPage)->withQueryString();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createCategory(array $data): Category
    {
        return $this->saveCategory($data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateCategory(Category $category, array $data): Category
    {
        return $this->saveCategory($data, $category);
    }

    /** @param array<string, mixed> $data */
    private function saveCategory(array $data, ?Category $category = null): Category
    {
        $disk = Storage::disk(config('store.images.disk', 'public'));
        $newCover = null;
        $coverBinary = null;
        if (isset($data['cover'])) {
            try {
                $image = $this->images->validateUploadedImage(
                    $data['cover'],
                    convertToWebp: true,
                    resizeTo: (int) config('store.images.max_display_edge', 2400),
                );
            } catch (ProductImageException $exception) {
                throw ValidationException::withMessages(['cover' => $exception->getMessage()]);
            }
            $newCover = 'categories/'.Str::uuid().'.webp';
            $coverBinary = $image['sanitized_binary'];
        }

        try {
            if ($newCover !== null && ! $disk->put($newCover, $coverBinary)) {
                throw ValidationException::withMessages(['cover' => 'Não foi possível salvar a capa. Tente novamente.']);
            }

            return DB::transaction(function () use ($category, $data, $disk, $newCover): Category {
                $saved = $category === null ? new Category : Category::query()->lockForUpdate()->findOrFail($category->id);
                $previousCover = $saved->cover_path;
                $saved->fill([
                    'name' => trim((string) $data['name']),
                    'slug' => Str::slug((string) $data['slug']),
                    'description' => isset($data['description']) && trim((string) $data['description']) !== ''
                        ? trim((string) $data['description'])
                        : null,
                    'is_active' => (bool) ($data['is_active'] ?? ($category === null)),
                    'sort_order' => max(0, (int) ($data['sort_order'] ?? 0)),
                ]);
                if ($newCover !== null || ($data['remove_cover'] ?? false)) {
                    $saved->cover_path = $newCover;
                }
                $saved->save();
                if ($previousCover !== null && $previousCover !== $saved->cover_path && preg_match('#^categories/[a-f0-9-]+\.webp$#D', $previousCover)) {
                    DB::afterCommit(static fn () => $disk->delete($previousCover));
                }

                return $saved;
            }, attempts: 3);
        } catch (Throwable $exception) {
            if ($newCover !== null) {
                try {
                    if (! Category::withTrashed()->useWritePdo()->where('cover_path', $newCover)->exists() && $disk->exists($newCover) && ! $disk->delete($newCover)) {
                        Log::warning('O disco público recusou a remoção da capa não vinculada.', ['path' => $newCover]);
                    }
                } catch (Throwable $cleanupException) {
                    Log::warning('Não foi possível limpar a capa após a falha do cadastro.', [
                        'path' => $newCover,
                        'exception_class' => $cleanupException::class,
                    ]);
                }
            }
            throw $exception;
        }
    }

    public function toggleCategoryStatus(Category $category): Category
    {
        return DB::transaction(function () use ($category): Category {
            $locked = Category::query()
                ->whereKey($category->id)
                ->lockForUpdate()
                ->firstOrFail();

            $locked->is_active = ! $locked->is_active;
            $locked->save();

            return $locked;
        }, attempts: 3);
    }

    public function softDeleteCategory(Category $category): void
    {
        DB::transaction(function () use ($category): void {
            // Adquire `Category FOR UPDATE` como primeira operação da transação (sem abrir ReadView prévia
            // e sem adquirir lock em `products` após `categories`, preservando o DAG global `Product -> Category`).
            // Todas as transações concorrentes que detinham `Category FOR SHARE` já commitaram antes deste ponto.
            $locked = Category::query()
                ->whereKey($category->id)
                ->lockForUpdate()
                ->firstOrFail();

            $hasActiveProducts = Product::query()
                ->useWritePdo()
                ->where('category_id', $locked->id)
                ->exists();

            if ($hasActiveProducts) {
                throw new AdminDomainException(
                    'Não é possível excluir uma categoria que possui produtos ativos ou cadastrados. Mova ou exclua os produtos antes.'
                );
            }

            $locked->delete();
        }, attempts: 3);
    }

    public function restoreCategory(int $categoryId): Category
    {
        return DB::transaction(function () use ($categoryId): Category {
            $locked = Category::withTrashed()
                ->whereKey($categoryId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->trashed()) {
                $locked->restore();
            }

            return $locked->fresh();
        }, attempts: 3);
    }

    /**
     * @param  array{q?: string|null, category_id?: int|string|null, status?: string|null, featured?: string|null, trashed?: string|null, ordenar?: string|null}  $filters
     */
    public function paginateProducts(array $filters, int $perPage = 15): LengthAwarePaginator
    {
        $query = Product::query()
            ->with(['category' => fn ($q) => $q->withTrashed(), 'primaryImage'])
            ->withCount('variants')
            ->withSum('variants as total_stock', 'stock_quantity');

        $curated = ($filters['curated'] ?? null) === '1';
        $trashed = $curated ? 'without' : ($filters['trashed'] ?? 'without');
        if ($trashed === 'only') {
            $query->onlyTrashed();
        } elseif ($trashed === 'with') {
            $query->withTrashed();
        }

        $search = isset($filters['q']) ? trim((string) $filters['q']) : '';
        if ($search !== '') {
            $escaped = $this->escapeLike($search);
            $query->where(function (Builder $builder) use ($escaped): void {
                $builder->where('name', 'like', "%{$escaped}%")
                    ->orWhere('slug', 'like', "%{$escaped}%")
                    ->orWhereHas('variants', fn (Builder $vq) => $vq->where('sku', 'like', "%{$escaped}%"));
            });
        }

        if (! empty($filters['category_id'])) {
            $query->where('category_id', (int) $filters['category_id']);
        }

        if ($curated) {
            $query->whereExists(fn ($checkpoint) => $checkpoint->select('product_id')
                ->from('woocommerce_imports')->where('curated', true)->whereColumn('product_id', 'products.id'));
        }
        $status = $curated ? 'inactive' : ($filters['status'] ?? '');
        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        $featured = $filters['featured'] ?? '';
        if ($featured === '1') {
            $query->where('is_featured', true);
        } elseif ($featured === '0') {
            $query->where('is_featured', false);
        }

        return (match ($filters['ordenar'] ?? 'recent') {
            'name_asc' => $query->orderBy('name')->orderBy('id'),
            'price_asc' => $query->orderBy('base_price')->orderBy('id'),
            'price_desc' => $query->orderByDesc('base_price')->orderBy('id'),
            default => $query->orderByDesc('id'),
        })->paginate($perPage)->withQueryString();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createProduct(array $data): Product
    {
        return $this->images->saveProductWithUploads(function () use ($data): Product {
            $category = Category::withTrashed()
                ->whereKey((int) $data['category_id'])
                ->sharedLock()
                ->first();

            if (! $category instanceof Category || $category->trashed()) {
                throw new AdminDomainException('A categoria selecionada não existe ou foi removida.');
            }

            return Product::query()->create([
                'category_id' => $category->id,
                'name' => trim((string) $data['name']),
                'slug' => Str::slug((string) $data['slug']),
                'short_description' => isset($data['short_description']) && trim((string) $data['short_description']) !== ''
                    ? trim((string) $data['short_description'])
                    : null,
                'description' => isset($data['description']) && trim((string) $data['description']) !== ''
                    ? trim((string) $data['description'])
                    : null,
                'material_purity' => trim((string) ($data['material_purity'] ?? '925')) ?: '925',
                'base_price' => $this->normalizeDecimalPrice((string) $data['base_price']),
                'is_active' => (bool) ($data['is_active'] ?? true),
                'is_featured' => (bool) ($data['is_featured'] ?? false),
            ]);
        }, $data['images'] ?? [], isset($data['primary_image']) ? (int) $data['primary_image'] : null);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateProduct(Product $product, array $data): Product
    {
        return $this->images->saveProductWithUploads(function () use ($product, $data): Product {
            $lockedProduct = Product::query()
                ->whereKey($product->id)
                ->lockForUpdate()
                ->firstOrFail();

            $category = Category::withTrashed()
                ->whereKey((int) $data['category_id'])
                ->sharedLock()
                ->first();

            if (! $category instanceof Category || $category->trashed()) {
                throw new AdminDomainException('A categoria selecionada não existe ou foi removida.');
            }

            if (($data['is_active'] ?? false) && trim((string) ($data['material_purity'] ?? '')) === self::UNVERIFIED_MATERIAL) {
                throw new AdminDomainException('Confirme o material da peça antes de publicar o produto.');
            }

            $lockedProduct->update([
                'category_id' => $category->id,
                'name' => trim((string) $data['name']),
                'slug' => Str::slug((string) $data['slug']),
                'short_description' => isset($data['short_description']) && trim((string) $data['short_description']) !== ''
                    ? trim((string) $data['short_description'])
                    : null,
                'description' => isset($data['description']) && trim((string) $data['description']) !== ''
                    ? trim((string) $data['description'])
                    : null,
                'material_purity' => trim((string) ($data['material_purity'] ?? '925')) ?: '925',
                'base_price' => $this->normalizeDecimalPrice((string) $data['base_price']),
                'is_active' => (bool) ($data['is_active'] ?? false),
                'is_featured' => (bool) ($data['is_featured'] ?? false),
            ]);

            return $lockedProduct->fresh(['category']);
        }, $data['images'] ?? [], isset($data['primary_image']) ? (int) $data['primary_image'] : null);
    }

    public function toggleProductStatus(Product $product): Product
    {
        return DB::transaction(function () use ($product): Product {
            $locked = Product::query()
                ->whereKey($product->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->is_active) {
                if ($locked->material_purity === self::UNVERIFIED_MATERIAL) {
                    throw new AdminDomainException('Confirme o material da peça antes de publicar o produto.');
                }

                $category = Category::withTrashed()
                    ->whereKey($locked->category_id)
                    ->sharedLock()
                    ->first();

                if (! $category instanceof Category || $category->trashed()) {
                    throw new AdminDomainException('Não é possível ativar um produto cuja categoria está excluída.');
                }
            }

            $locked->is_active = ! $locked->is_active;
            $locked->save();

            return $locked;
        }, attempts: 3);
    }

    public function softDeleteProduct(Product $product): void
    {
        DB::transaction(function () use ($product): void {
            $locked = Product::query()
                ->whereKey($product->id)
                ->lockForUpdate()
                ->firstOrFail();

            $locked->delete();
        }, attempts: 3);
    }

    public function restoreProduct(int $productId): Product
    {
        return DB::transaction(function () use ($productId): Product {
            $locked = Product::withTrashed()
                ->whereKey($productId)
                ->lockForUpdate()
                ->firstOrFail();

            $category = Category::withTrashed()
                ->whereKey($locked->category_id)
                ->sharedLock()
                ->first();

            if (! $category instanceof Category || $category->trashed()) {
                throw new AdminDomainException('Não é possível restaurar este produto enquanto sua categoria estiver excluída.');
            }

            if ($locked->trashed()) {
                $locked->restore();
            }

            return $locked->fresh(['category']);
        }, attempts: 3);
    }

    /**
     * @param  array{q?: string|null, product_id?: int|string|null, status?: string|null, stock?: string|null, trashed?: string|null, ordenar?: string|null}  $filters
     */
    public function paginateVariants(array $filters, int $perPage = 20): LengthAwarePaginator
    {
        $lowStockThreshold = max(1, (int) config('store.admin.low_stock_threshold', 3));

        $query = ProductVariant::query()
            ->with(['product' => fn ($q) => $q->withTrashed()->with(['category' => fn ($cq) => $cq->withTrashed()])]);

        $trashed = $filters['trashed'] ?? 'without';
        if ($trashed === 'only') {
            $query->onlyTrashed();
        } elseif ($trashed === 'with') {
            $query->withTrashed();
        }

        $search = isset($filters['q']) ? trim((string) $filters['q']) : '';
        if ($search !== '') {
            $escaped = $this->escapeLike($search);
            $query->where(function (Builder $builder) use ($escaped): void {
                $builder->where('sku', 'like', "%{$escaped}%")
                    ->orWhere('label', 'like', "%{$escaped}%")
                    ->orWhereHas('product', fn (Builder $pq) => $pq->withTrashed()->where('name', 'like', "%{$escaped}%"));
            });
        }

        if (! empty($filters['product_id'])) {
            $query->where('product_id', (int) $filters['product_id']);
        }

        $status = $filters['status'] ?? '';
        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        $stockFilter = $filters['stock'] ?? '';
        if ($stockFilter === 'low') {
            $query->where('stock_quantity', '<=', $lowStockThreshold);
        } elseif ($stockFilter === 'out') {
            $query->where('stock_quantity', 0);
        } elseif ($stockFilter === 'in_stock') {
            $query->where('stock_quantity', '>', 0);
        }

        return (match ($filters['ordenar'] ?? 'stock_asc') {
            'sku_asc' => $query->orderBy('sku')->orderBy('id'),
            'recent' => $query->orderByDesc('id'),
            default => $query->orderBy('stock_quantity')->orderBy('id'),
        })->paginate($perPage)->withQueryString();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createVariant(Product $product, array $data, bool $preserveSku = false): ProductVariant
    {
        return DB::transaction(function () use ($product, $data, $preserveSku): ProductVariant {
            $lockedProduct = Product::withTrashed()
                ->whereKey($product->id)
                ->sharedLock()
                ->first();

            if (! $lockedProduct instanceof Product || $lockedProduct->trashed()) {
                throw new AdminDomainException('Não é possível criar variação para um produto excluído.');
            }

            $priceOverride = isset($data['price_override']) && trim((string) $data['price_override']) !== ''
                ? $this->normalizeDecimalPrice((string) $data['price_override'])
                : null;

            $initialStock = max(0, (int) ($data['stock_quantity'] ?? 0));
            if ($initialStock > InventoryService::MAX_STOCK_QUANTITY) {
                throw new AdminDomainException('Estoque inicial excede o limite permitido.');
            }

            return ProductVariant::query()->create([
                'product_id' => $lockedProduct->id,
                'label' => trim((string) $data['label']),
                'sku' => $preserveSku ? (string) $data['sku'] : Str::upper(trim((string) $data['sku'])),
                'price_override' => $priceOverride,
                'stock_quantity' => $initialStock,
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);
        }, attempts: 3);
    }

    /**
     * Atualiza atributos cadastrais da variação sem jamais sobrescrever `stock_quantity` diretamente.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateVariant(Product $product, ProductVariant $variant, array $data): ProductVariant
    {
        return DB::transaction(function () use ($product, $variant, $data): ProductVariant {
            $lockedVariant = ProductVariant::query()
                ->whereKey($variant->id)
                ->where('product_id', $product->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedProduct = Product::withTrashed()
                ->whereKey($product->id)
                ->sharedLock()
                ->first();

            if (! $lockedProduct instanceof Product || $lockedProduct->trashed()) {
                throw new AdminDomainException('Não é possível atualizar variação de um produto excluído.');
            }

            $priceOverride = isset($data['price_override']) && trim((string) $data['price_override']) !== ''
                ? $this->normalizeDecimalPrice((string) $data['price_override'])
                : null;

            $lockedVariant->update([
                'label' => trim((string) $data['label']),
                'sku' => strcasecmp($lockedVariant->sku, trim((string) $data['sku'])) === 0
                    ? $lockedVariant->sku
                    : Str::upper(trim((string) $data['sku'])),
                'price_override' => $priceOverride,
                'is_active' => (bool) ($data['is_active'] ?? false),
            ]);

            return $lockedVariant->fresh();
        }, attempts: 3);
    }

    public function softDeleteVariant(Product $product, ProductVariant $variant): void
    {
        DB::transaction(function () use ($product, $variant): void {
            $lockedVariant = ProductVariant::query()
                ->whereKey($variant->id)
                ->where('product_id', $product->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedVariant->delete();
        }, attempts: 3);
    }

    public function restoreVariant(int $productId, int $variantId): ProductVariant
    {
        return DB::transaction(function () use ($productId, $variantId): ProductVariant {
            $lockedVariant = ProductVariant::withTrashed()
                ->whereKey($variantId)
                ->where('product_id', $productId)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedProduct = Product::withTrashed()
                ->whereKey($productId)
                ->sharedLock()
                ->first();

            if (! $lockedProduct instanceof Product || $lockedProduct->trashed()) {
                throw new AdminDomainException('Não é possível restaurar uma variação enquanto seu produto estiver excluído.');
            }

            if ($lockedVariant->trashed()) {
                $lockedVariant->restore();
            }

            return $lockedVariant->fresh();
        }, attempts: 3);
    }

    private function normalizeDecimalPrice(string $rawPrice): string
    {
        $normalizedInput = str_replace(',', '.', trim($rawPrice));
        $cents = CartService::decimalToCents($normalizedInput);

        if ($cents < 0) {
            throw new AdminDomainException('O preço não pode ser negativo.');
        }

        return CartService::centsToDecimal($cents);
    }

    private function escapeLike(string $term): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term);
    }
}

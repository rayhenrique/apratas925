<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Exceptions\Orders\OrderDomainException;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'category_id',
        'name',
        'slug',
        'short_description',
        'description',
        'material_purity',
        'base_price',
        'is_active',
        'is_featured',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category_id' => 'integer',
            'base_price' => 'decimal:2',
            'is_active' => 'boolean',
            'is_featured' => 'boolean',
            'deleted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::forceDeleting(function (Product $product): void {
            $variantIds = $product->variants()->withTrashed()->pluck('id');

            if ($variantIds->isEmpty()) {
                return;
            }

            $hasPendingReservation = OrderItem::query()
                ->whereIn('product_variant_id', $variantIds)
                ->whereHas('order', function (Builder $orderQuery): void {
                    $orderQuery
                        ->whereIn('status', [
                            OrderStatus::AwaitingWhatsApp->value,
                            OrderStatus::PendingPayment->value,
                        ])
                        ->whereNotNull('stock_reserved_at')
                        ->whereNull('stock_restored_at');
                })
                ->lockForUpdate()
                ->exists();

            if ($hasPendingReservation) {
                throw new OrderDomainException(
                    'Não é permitido excluir permanentemente um produto que possui variações com reservas pendentes.'
                );
            }
        });
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return HasMany<ProductImage, $this>
     */
    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasOne<ProductImage, $this>
     */
    public function primaryImage(): HasOne
    {
        return $this->hasOne(ProductImage::class)
            ->where('is_primary', true)
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /**
     * @return HasMany<ProductVariant, $this>
     */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    /**
     * @param  Builder<Product>  $query
     * @return Builder<Product>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @param  Builder<Product>  $query
     * @return Builder<Product>
     */
    public function scopeFeatured(Builder $query): Builder
    {
        return $query->where('is_featured', true);
    }

    /**
     * @param  Builder<Product>  $query
     * @return Builder<Product>
     */
    public function scopeAvailableForSale(Builder $query, int $minQuantity = 1): Builder
    {
        $required = max(1, $minQuantity);

        return $query->active()
            ->whereHas('category', fn (Builder $categoryQuery): Builder => $categoryQuery->active())
            ->whereHas(
                'variants',
                fn (Builder $variantQuery): Builder => $variantQuery->active()->inStock($required)
            );
    }

    public function isAvailableForSale(int $quantity = 1): bool
    {
        if ($quantity <= 0 || ! $this->is_active || $this->trashed()) {
            return false;
        }

        $category = $this->relationLoaded('category')
            ? $this->getRelation('category')
            : $this->category()->first();

        if (! $category instanceof Category || ! $category->is_active || $category->trashed()) {
            return false;
        }

        if ($this->relationLoaded('variants')) {
            return $this->getRelation('variants')->contains(
                fn (ProductVariant $variant): bool => $variant->is_active
                    && ! $variant->trashed()
                    && $variant->hasStock($quantity)
            );
        }

        return $this->variants()->active()->inStock($quantity)->exists();
    }
}

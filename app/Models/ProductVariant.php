<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Exceptions\Orders\OrderDomainException;
use Database\Factories\ProductVariantFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductVariant extends Model
{
    /** @use HasFactory<ProductVariantFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'product_id',
        'label',
        'sku',
        'price_override',
        'stock_quantity',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'product_id' => 'integer',
            'price_override' => 'decimal:2',
            'stock_quantity' => 'integer',
            'is_active' => 'boolean',
            'deleted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::forceDeleting(function (ProductVariant $variant): void {
            $hasPendingReservation = OrderItem::query()
                ->where('product_variant_id', $variant->id)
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
                    'Não é permitido excluir permanentemente uma variação com reservas de pedido pendentes.'
                );
            }
        });
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * Retorna o preço efetivo preservando precisão decimal e valores zero (`0.00`).
     *
     * @return Attribute<string|null, never>
     */
    protected function effectivePrice(): Attribute
    {
        return Attribute::make(
            get: function (): ?string {
                if ($this->price_override !== null) {
                    return $this->price_override;
                }

                $product = $this->relationLoaded('product')
                    ? $this->getRelation('product')
                    : $this->product()->first();

                return $product?->base_price;
            },
        );
    }

    /**
     * @param  Builder<ProductVariant>  $query
     * @return Builder<ProductVariant>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @param  Builder<ProductVariant>  $query
     * @return Builder<ProductVariant>
     */
    public function scopeInStock(Builder $query, int $minQuantity = 1): Builder
    {
        return $query->where('stock_quantity', '>=', max(1, $minQuantity));
    }

    /**
     * @param  Builder<ProductVariant>  $query
     * @return Builder<ProductVariant>
     */
    public function scopeAvailableForSale(Builder $query, int $minQuantity = 1): Builder
    {
        return $query->active()
            ->inStock($minQuantity)
            ->whereHas('product', function (Builder $productQuery): void {
                $productQuery->active()
                    ->whereHas('category', fn (Builder $categoryQuery): Builder => $categoryQuery->active());
            });
    }

    public function hasStock(int $quantity = 1): bool
    {
        return $quantity > 0 && $this->stock_quantity >= $quantity;
    }

    public function isAvailableForSale(int $quantity = 1): bool
    {
        if (! $this->is_active || $this->trashed() || ! $this->hasStock($quantity)) {
            return false;
        }

        $product = $this->relationLoaded('product')
            ? $this->getRelation('product')
            : $this->product()->first();

        if (! $product instanceof Product || ! $product->is_active || $product->trashed()) {
            return false;
        }

        $category = $product->relationLoaded('category')
            ? $product->getRelation('category')
            : $product->category()->first();

        return $category instanceof Category && $category->is_active && ! $category->trashed();
    }
}

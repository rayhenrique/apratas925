<?php

namespace App\Models;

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

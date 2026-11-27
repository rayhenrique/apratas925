<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductVariant>
 */
class ProductVariantFactory extends Factory
{
    protected static int $sequence = 1;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $seq = self::$sequence++;

        return [
            'product_id' => Product::factory(),
            'label' => "Aro {$seq}",
            'sku' => sprintf('AP-VAR-%05d', $seq),
            'price_override' => null,
            'stock_quantity' => 5,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
        ]);
    }

    public function outOfStock(): static
    {
        return $this->state(fn (array $attributes): array => [
            'stock_quantity' => 0,
        ]);
    }

    public function withPriceOverride(string $price): static
    {
        return $this->state(fn (array $attributes): array => [
            'price_override' => $price,
        ]);
    }

    public function zeroPrice(): static
    {
        return $this->state(fn (array $attributes): array => [
            'price_override' => '0.00',
        ]);
    }
}

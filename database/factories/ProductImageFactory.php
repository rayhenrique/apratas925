<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductImage>
 */
class ProductImageFactory extends Factory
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
            'path' => "products/joia-prata-{$seq}.webp",
            'alt_text' => "Foto da joia em Prata 925 {$seq}",
            'is_primary' => false,
            'sort_order' => $seq,
        ];
    }

    public function primary(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_primary' => true,
            'sort_order' => 0,
        ]);
    }
}

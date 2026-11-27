<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    protected static int $sequence = 1;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $seq = self::$sequence++;

        return [
            'category_id' => Category::factory(),
            'name' => "Joia Prata 925 Modelo {$seq}",
            'slug' => "joia-prata-925-modelo-{$seq}",
            'short_description' => "Peça minimalista em Prata 925 legítima ({$seq}).",
            'description' => "Acabamento fino em Prata 925 com certificado de autenticidade ({$seq}).",
            'material_purity' => '925',
            'base_price' => '149.90',
            'is_active' => true,
            'is_featured' => false,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
        ]);
    }

    public function featured(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_featured' => true,
        ]);
    }
}

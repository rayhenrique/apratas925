<?php

namespace Database\Factories;

use App\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Category>
 */
class CategoryFactory extends Factory
{
    protected static int $sequence = 1;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $seq = self::$sequence++;

        return [
            'name' => "Categoria Prata {$seq}",
            'slug' => "categoria-prata-{$seq}",
            'description' => "Joias selecionadas da categoria {$seq} em Prata 925 legítima.",
            'is_active' => true,
            'sort_order' => $seq,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
        ]);
    }
}

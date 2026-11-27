<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrderItem>
 */
class OrderItemFactory extends Factory
{
    protected static int $sequence = 1;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $seq = self::$sequence++;
        $unitPrice = '149.90';
        $quantity = 2;

        return [
            'order_id' => Order::factory(),
            'product_variant_id' => ProductVariant::factory(),
            'product_name' => "Joia Prata 925 Modelo {$seq}",
            'variant_label' => 'Aro 16',
            'sku' => sprintf('AP-ITEM-%05d', $seq),
            'unit_price' => $unitPrice,
            'quantity' => $quantity,
            'line_total' => self::multiplyDecimal($unitPrice, $quantity),
        ];
    }

    public function withoutVariant(): static
    {
        return $this->state(fn (array $attributes): array => [
            'product_variant_id' => null,
        ]);
    }

    private static function multiplyDecimal(string $unitPrice, int $quantity): string
    {
        [$integerPart, $decimalPart] = array_pad(explode('.', $unitPrice), 2, '00');
        $cents = ((int) $integerPart * 100) + (int) substr(str_pad($decimalPart, 2, '0'), 0, 2);
        $totalCents = $cents * $quantity;

        return sprintf('%d.%02d', intdiv($totalCents, 100), $totalCents % 100);
    }
}

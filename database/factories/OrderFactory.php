<?php

namespace Database\Factories;

use App\Enums\CheckoutChannel;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    protected static int $sequence = 1;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $seq = self::$sequence++;

        return [
            'order_number' => sprintf('AP-%06d', $seq),
            'user_id' => User::factory(),
            'customer_name' => "Compradora {$seq}",
            'customer_email' => "compradora.{$seq}@apratas925.test",
            'customer_phone' => sprintf('551198%07d', $seq),
            'shipping_zip' => '01001-000',
            'shipping_street' => 'Praça da Sé',
            'shipping_number' => (string) (100 + $seq),
            'shipping_complement' => null,
            'shipping_neighborhood' => 'Sé',
            'shipping_city' => 'São Paulo',
            'shipping_state' => 'SP',
            'checkout_channel' => CheckoutChannel::WhatsApp,
            'status' => OrderStatus::AwaitingWhatsApp,
            'subtotal_amount' => '149.90',
            'shipping_amount' => '0.00',
            'total_amount' => '149.90',
            'tracking_code' => null,
            'stock_reserved_at' => null,
            'reserved_until' => null,
            'stock_restored_at' => null,
            'whatsapp_sent_at' => now(),
            'paid_at' => null,
            'cancelled_at' => null,
            'cancellation_reason' => null,
            'notes' => null,
        ];
    }

    public function withActiveReservation(int $hours = 24): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => OrderStatus::AwaitingWhatsApp,
            'stock_reserved_at' => now(),
            'reserved_until' => now()->addHours($hours),
            'stock_restored_at' => null,
        ]);
    }

    public function guest(): static
    {
        return $this->state(fn (array $attributes): array => [
            'user_id' => null,
        ]);
    }

    public function viaWhatsApp(): static
    {
        return $this->state(fn (array $attributes): array => [
            'checkout_channel' => CheckoutChannel::WhatsApp,
            'status' => OrderStatus::AwaitingWhatsApp,
            'whatsapp_sent_at' => now(),
        ]);
    }

    public function viaMercadoPago(): static
    {
        return $this->state(fn (array $attributes): array => [
            'checkout_channel' => CheckoutChannel::MercadoPago,
            'status' => OrderStatus::PendingPayment,
            'whatsapp_sent_at' => null,
        ]);
    }

    public function paid(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => OrderStatus::Paid,
            'reserved_until' => null,
            'paid_at' => now(),
        ]);
    }

    public function shipped(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => OrderStatus::Shipped,
            'reserved_until' => null,
            'paid_at' => now()->subDay(),
            'tracking_code' => 'BR92500012345',
        ]);
    }

    public function delivered(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => OrderStatus::Delivered,
            'reserved_until' => null,
            'paid_at' => now()->subDays(4),
            'tracking_code' => 'BR92500012345',
        ]);
    }

    public function cancelled(string $reason = 'Pedido cancelado.'): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => OrderStatus::Cancelled,
            'reserved_until' => null,
            'stock_restored_at' => now(),
            'cancelled_at' => now(),
            'cancellation_reason' => $reason,
        ]);
    }

    public function expiredReservation(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => OrderStatus::AwaitingWhatsApp,
            'stock_reserved_at' => now()->subHours(26),
            'reserved_until' => now()->subHours(2),
            'stock_restored_at' => null,
        ]);
    }
}

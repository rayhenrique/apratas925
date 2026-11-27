<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\PaymentTransaction;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PaymentTransaction>
 */
class PaymentTransactionFactory extends Factory
{
    protected static int $sequence = 1;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $seq = self::$sequence++;

        return [
            'order_id' => Order::factory()->viaMercadoPago(),
            'gateway' => 'mercado_pago',
            'external_reference' => sprintf('AP-REF-%06d', $seq),
            'provider_payment_id' => null,
            'payment_method' => null,
            'status' => 'pending',
            'amount' => '149.90',
            'payload' => null,
            'processed_at' => null,
        ];
    }

    public function approved(?string $providerPaymentId = null): static
    {
        $seq = self::$sequence++;

        return $this->state(fn (array $attributes): array => [
            'provider_payment_id' => $providerPaymentId ?? sprintf('MP-PAY-%08d', $seq),
            'payment_method' => 'pix',
            'status' => 'approved',
            'processed_at' => now(),
        ]);
    }

    public function rejected(): static
    {
        $seq = self::$sequence++;

        return $this->state(fn (array $attributes): array => [
            'provider_payment_id' => sprintf('MP-REJ-%08d', $seq),
            'payment_method' => 'credit_card',
            'status' => 'rejected',
            'processed_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function withPayload(array $payload): static
    {
        return $this->state(fn (array $attributes): array => [
            'payload' => $payload,
        ]);
    }
}

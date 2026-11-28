<?php

namespace Tests\Feature;

use App\Enums\CheckoutChannel;
use App\Enums\OrderStatus;
use App\Exceptions\Orders\InvalidOrderTransitionException;
use App\Exceptions\Orders\OrderDomainException;
use App\Exceptions\Orders\OrderIdempotencyConflictException;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\CartService;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class Phase4BOrderServiceTest extends TestCase
{
    use RefreshDatabase;

    private function sampleCustomerPayload(array $overrides = []): array
    {
        return array_merge([
            'customer_name' => 'Ana Carolina Silva',
            'customer_email' => 'ana.silva@apratas925.test',
            'customer_phone' => '5511988887777',
            'shipping_zip' => '01310-100',
            'shipping_street' => 'Avenida Paulista',
            'shipping_number' => '1578',
            'shipping_complement' => 'Conjunto 42',
            'shipping_neighborhood' => 'Bela Vista',
            'shipping_city' => 'São Paulo',
            'shipping_state' => 'sp',
            'notes' => 'Embalar para presente.',
        ], $overrides);
    }

    public function test_creates_whatsapp_order_consolidates_duplicates_reserves_stock_and_persists_immutable_snapshots(): void
    {
        config()->set('store.orders.reservation_hours', 24);

        $category = Category::factory()->create();
        $product = Product::factory()->for($category)->create([
            'name' => 'Anel Aparador Cravejado',
            'base_price' => '129.90',
        ]);
        $variantA = ProductVariant::factory()->for($product)->create([
            'label' => 'Aro 16',
            'sku' => 'AP-APAR-16',
            'price_override' => null,
            'stock_quantity' => 5,
        ]);
        $zeroVariant = ProductVariant::factory()->for($product)->zeroPrice()->create([
            'label' => 'Brinde Flanela Mágica',
            'sku' => 'AP-BRINDE-01',
            'stock_quantity' => 3,
        ]);

        $orderService = app(OrderService::class);

        // Envia variantA duplicada (2 + 1 = 3 unidades) + item com price_override = 0.00
        $order = $orderService->createWhatsAppOrder($this->sampleCustomerPayload([
            'items' => [
                ['variant_id' => $zeroVariant->id, 'quantity' => 1, 'expected_unit_price' => '0.00'],
                ['variant_id' => $variantA->id, 'quantity' => 2, 'expected_unit_price' => '129.90'],
                ['variant_id' => $variantA->id, 'quantity' => 1, 'expected_unit_price' => '129.90'],
            ],
        ]));

        $this->assertMatchesRegularExpression('/^AP-\d{8}-[A-Z2-9]{6}$/', $order->order_number);
        $this->assertNull($order->user_id);
        $this->assertSame(CheckoutChannel::WhatsApp, $order->checkout_channel);
        $this->assertSame(OrderStatus::AwaitingWhatsApp, $order->status);
        $this->assertSame('SP', $order->shipping_state);
        $this->assertSame('389.70', $order->subtotal_amount);
        $this->assertSame('0.00', $order->shipping_amount);
        $this->assertSame('389.70', $order->total_amount);
        $this->assertNotNull($order->stock_reserved_at);
        $this->assertNotNull($order->reserved_until);
        $this->assertNull($order->stock_restored_at);
        $this->assertCount(2, $order->items);

        // Estoque reservado imediatamente
        $this->assertSame(2, $variantA->fresh()->stock_quantity);
        $this->assertSame(2, $zeroVariant->fresh()->stock_quantity);

        // Alterar nome/preço/SKU do produto/variação NÃO altera os snapshots imutáveis do pedido
        $product->update(['name' => 'Nome Alterado Depois', 'base_price' => '999.00']);
        $variantA->update(['label' => 'Aro 99', 'sku' => 'SKU-NOVO']);

        $savedItemA = $order->fresh('items')->items->firstWhere('product_variant_id', $variantA->id);
        $savedZero = $order->fresh('items')->items->firstWhere('product_variant_id', $zeroVariant->id);

        $this->assertSame('Anel Aparador Cravejado', $savedItemA->product_name);
        $this->assertSame('Aro 16', $savedItemA->variant_label);
        $this->assertSame('AP-APAR-16', $savedItemA->sku);
        $this->assertSame('129.90', $savedItemA->unit_price);
        $this->assertSame(3, $savedItemA->quantity);
        $this->assertSame('389.70', $savedItemA->line_total);
        $this->assertSame('0.00', $savedZero->unit_price);
        $this->assertSame('0.00', $savedZero->line_total);
    }

    public function test_cart_to_order_integration_rejects_unconfirmed_price_change_and_clears_cart_after_confirmation(): void
    {
        $category = Category::factory()->create();
        $product = Product::factory()->for($category)->create(['base_price' => '100.00']);
        $variant = ProductVariant::factory()->for($product)->create(['stock_quantity' => 4]);

        $cartService = app(CartService::class);
        $orderService = app(OrderService::class);

        $cartService->add($variant->id, 2);

        // Admin altera o preço enquanto o item já está no carrinho
        $product->update(['base_price' => '120.00']);

        try {
            $orderService->createWhatsAppOrderFromCart($cartService, $this->sampleCustomerPayload());
            $this->fail('Deveria rejeitar alteração de preço não confirmada.');
        } catch (OrderDomainException $e) {
            $this->assertStringContainsString('preço', $e->getMessage());
        }

        // Rollback integral: nenhum pedido criado, estoque intacto e itens preservados no carrinho
        $this->assertSame(0, Order::query()->count());
        $this->assertSame(4, $variant->fresh()->stock_quantity);
        $this->assertSame(2, $cartService->summary()['items_count']);

        // Comprador confirma os novos preços -> pedido é criado com R$ 240,00 e carrinho limpo
        $cartService->acknowledgeCurrentPrices();
        $payloadWithIdempotency = $this->sampleCustomerPayload([
            'idempotency_key' => 'idem-from-cart-replay-01',
        ]);
        $order = $orderService->createWhatsAppOrderFromCart($cartService, $payloadWithIdempotency);

        $this->assertSame('240.00', $order->total_amount);
        $this->assertSame(2, $variant->fresh()->stock_quantity);
        $this->assertSame(0, $cartService->summary()['items_count']);

        // Replay idempotente APÓS limpeza do carrinho (e mesmo após adicionar item de nova compra!)
        $cartService->add($variant->id, 1);
        $replayed = $orderService->createWhatsAppOrderFromCart($cartService, $payloadWithIdempotency);

        $this->assertSame($order->id, $replayed->id);
        $this->assertSame(2, $variant->fresh()->stock_quantity);
        $this->assertSame(1, $cartService->summary()['items_count']);
    }

    public function test_confirm_payment_blocks_overdue_reservation_without_scheduler_and_persists_expiration_without_rollback(): void
    {
        $variant = ProductVariant::factory()->create(['stock_quantity' => 3]);
        $orderService = app(OrderService::class);

        $order = $orderService->createWhatsAppOrder($this->sampleCustomerPayload([
            'items' => [['variant_id' => $variant->id, 'quantity' => 2]],
        ]));
        $this->assertSame(1, $variant->fresh()->stock_quantity);

        // Reserva venceu, mas o scheduler ainda não rodou
        Order::query()->whereKey($order->id)->update([
            'reserved_until' => now()->subSecond(),
        ]);

        try {
            $orderService->confirmPayment($order);
            $this->fail('Não deve confirmar reserva vencida.');
        } catch (InvalidOrderTransitionException $e) {
            $this->assertStringContainsString('venceu', $e->getMessage());
        }

        // Expiração e restauração de estoque foram persistidas (sem rollback indevido!)
        $expiredOrder = $order->fresh();
        $this->assertSame(OrderStatus::Cancelled, $expiredOrder->status);
        $this->assertNotNull($expiredOrder->stock_restored_at);
        $this->assertStringContainsString('Reserva expirada automaticamente', (string) $expiredOrder->cancellation_reason);
        $this->assertSame(3, $variant->fresh()->stock_quantity);
    }

    public function test_prevents_decimal_10_2_overflow_and_rolls_back_completely_on_any_item_failure(): void
    {
        $category = Category::factory()->create();
        $expensiveProduct = Product::factory()->for($category)->create(['base_price' => '60000000.00']);
        $expensiveVariant = ProductVariant::factory()->for($expensiveProduct)->create(['stock_quantity' => 5]);

        $normalProduct = Product::factory()->for($category)->create(['base_price' => '150.00']);
        $availableVariant = ProductVariant::factory()->for($normalProduct)->create(['stock_quantity' => 5]);
        $scarceVariant = ProductVariant::factory()->for($normalProduct)->create(['stock_quantity' => 1]);

        $orderService = app(OrderService::class);

        // 1. Overflow decimal(10, 2) (2 * 60.000.000,00 = 120.000.000,00 > 99.999.999,99)
        try {
            $orderService->createWhatsAppOrder($this->sampleCustomerPayload([
                'items' => [
                    ['variant_id' => $expensiveVariant->id, 'quantity' => 2],
                ],
            ]));
            $this->fail('Deveria impedir overflow de decimal(10,2).');
        } catch (OrderDomainException $e) {
            $this->assertStringContainsString('excede o limite', $e->getMessage());
        }

        $this->assertSame(5, $expensiveVariant->fresh()->stock_quantity);
        $this->assertSame(0, Order::query()->count());

        // 2. Falha parcial no segundo item reverte integralmente tudo (incluindo availableVariant)
        try {
            $orderService->createWhatsAppOrder($this->sampleCustomerPayload([
                'items' => [
                    ['variant_id' => $availableVariant->id, 'quantity' => 3],
                    ['variant_id' => $scarceVariant->id, 'quantity' => 2],
                ],
            ]));
            $this->fail('Deveria falhar por estoque insuficiente na segunda variação.');
        } catch (OrderDomainException $e) {
            $this->assertStringContainsString('Estoque insuficiente', $e->getMessage());
        }

        $this->assertSame(5, $availableVariant->fresh()->stock_quantity);
        $this->assertSame(1, $scarceVariant->fresh()->stock_quantity);
        $this->assertSame(0, Order::query()->count());
        $this->assertSame(0, OrderItem::query()->count());
    }

    public function test_idempotency_key_returns_same_order_blocks_divergent_payload_and_protects_third_party_orders(): void
    {
        $buyerA = User::factory()->customer()->create();
        $buyerB = User::factory()->customer()->create();

        $variant = ProductVariant::factory()->create(['stock_quantity' => 10]);
        $orderService = app(OrderService::class);

        $payload = $this->sampleCustomerPayload([
            'idempotency_key' => 'idem-checkout-0001',
            'items' => [
                ['variant_id' => $variant->id, 'quantity' => 2],
            ],
        ]);

        $first = $orderService->createWhatsAppOrder($payload, buyer: $buyerA);
        $replay = $orderService->createWhatsAppOrder($payload, buyer: $buyerA);

        $this->assertSame($first->id, $replay->id);
        $this->assertSame($first->order_number, $replay->order_number);
        $this->assertSame(1, Order::query()->count());
        $this->assertSame(8, $variant->fresh()->stock_quantity);

        // Mesmo comprador + mesma chave + payload divergente -> conflito
        $divergentPayload = $payload;
        $divergentPayload['items'] = [['variant_id' => $variant->id, 'quantity' => 3]];

        try {
            $orderService->createWhatsAppOrder($divergentPayload, buyer: $buyerA);
            $this->fail('Deveria rejeitar payload divergente para mesma idempotency_key.');
        } catch (OrderIdempotencyConflictException $e) {
            $this->assertStringContainsString('divergentes', $e->getMessage());
        }

        // Terceiro (outro usuário ou sessão visitante distinta) NÃO acessa o pedido de buyerA
        try {
            $orderService->createWhatsAppOrder($payload, buyer: $buyerB);
            $this->fail('Deveria rejeitar reutilização de idempotency_key por outro comprador.');
        } catch (OrderIdempotencyConflictException $e) {
            $this->assertStringNotContainsString($first->order_number, $e->getMessage());
        }

        try {
            $orderService->createWhatsAppOrder($payload, buyer: null, buyerSessionId: 'sessao-visitante-terceiro');
            $this->fail('Visitante não deve acessar pedido de terceiro via idempotency_key.');
        } catch (OrderIdempotencyConflictException) {
            $this->assertSame(1, Order::query()->count());
        }
    }

    public function test_confirmation_cancellation_expiration_and_status_transitions_obey_strict_contract(): void
    {
        $variant = ProductVariant::factory()->create(['stock_quantity' => 5]);
        $orderService = app(OrderService::class);

        // Fluxo 1: Confirmação não baixa novamente + permite envio e entrega + bloqueia cancelamento pós-pagamento
        $orderPaid = $orderService->createWhatsAppOrder($this->sampleCustomerPayload([
            'items' => [['variant_id' => $variant->id, 'quantity' => 2]],
        ]));
        $this->assertSame(3, $variant->fresh()->stock_quantity);

        $confirmedOnce = $orderService->confirmPayment($orderPaid);
        $confirmedTwice = $orderService->confirmPayment($orderPaid);

        $this->assertSame(OrderStatus::Paid, $confirmedOnce->status);
        $this->assertSame($confirmedOnce->id, $confirmedTwice->id);
        $this->assertNull($confirmedOnce->reserved_until);
        $this->assertNotNull($confirmedOnce->paid_at);
        $this->assertSame(3, $variant->fresh()->stock_quantity);

        // Cancelar pedido pago é fora de escopo e não restaura estoque
        try {
            $orderService->cancelOrder($confirmedOnce, 'Tentativa inválida');
            $this->fail('Não deve cancelar pedido pago.');
        } catch (InvalidOrderTransitionException) {
            $this->assertSame(3, $variant->fresh()->stock_quantity);
        }

        // Não pode pular de Paid direto para Delivered sem Shipped
        try {
            $orderService->markAsDelivered($confirmedOnce);
            $this->fail('Não deve marcar entregue antes de enviado.');
        } catch (InvalidOrderTransitionException) {
            $this->assertSame(OrderStatus::Paid, $confirmedOnce->fresh()->status);
        }

        $shipped = $orderService->markAsShipped($confirmedOnce, 'BR123456789SP');
        $this->assertSame(OrderStatus::Shipped, $shipped->status);
        $this->assertSame('BR123456789SP', $shipped->tracking_code);

        $delivered = $orderService->markAsDelivered($shipped);
        $this->assertSame(OrderStatus::Delivered, $delivered->status);

        // Fluxo 2: Cancelamento restaura estoque exatamente uma vez e impede reabertura
        $orderToCancel = $orderService->createWhatsAppOrder($this->sampleCustomerPayload([
            'items' => [['variant_id' => $variant->id, 'quantity' => 2]],
        ]));
        $this->assertSame(1, $variant->fresh()->stock_quantity);

        $cancelled = $orderService->cancelOrder($orderToCancel, 'Desistência do cliente.');
        $this->assertSame(OrderStatus::Cancelled, $cancelled->status);
        $this->assertSame('Desistência do cliente.', $cancelled->cancellation_reason);
        $this->assertNotNull($cancelled->stock_restored_at);
        $this->assertSame(3, $variant->fresh()->stock_quantity);

        // Repetir cancelamento ou expirar depois não restaura novamente
        $orderService->cancelOrder($cancelled);
        $this->assertFalse($orderService->expireOrder($cancelled, now()->addDays(2)));
        $this->assertSame(3, $variant->fresh()->stock_quantity);

        // Não reabre pedido cancelado
        foreach ([OrderStatus::Paid, OrderStatus::Shipped, OrderStatus::Delivered, OrderStatus::AwaitingWhatsApp] as $target) {
            try {
                $orderService->transitionStatus($cancelled, $target);
                $this->fail("Não deveria permitir transição de cancelado para {$target->value}.");
            } catch (InvalidOrderTransitionException) {
                $this->assertSame(OrderStatus::Cancelled, $cancelled->fresh()->status);
            }
        }
    }

    public function test_expiration_command_expires_batches_idempotently_and_restores_soft_deleted_variants_while_blocking_force_delete(): void
    {
        $product = Product::factory()->create();
        $variant = ProductVariant::factory()->for($product)->create(['stock_quantity' => 4]);
        $orderService = app(OrderService::class);

        $order1 = $orderService->createWhatsAppOrder($this->sampleCustomerPayload([
            'items' => [['variant_id' => $variant->id, 'quantity' => 1]],
        ]));
        $order2 = $orderService->createWhatsAppOrder($this->sampleCustomerPayload([
            'items' => [['variant_id' => $variant->id, 'quantity' => 2]],
        ]));
        $activeOrder = $orderService->createWhatsAppOrder($this->sampleCustomerPayload([
            'items' => [['variant_id' => $variant->id, 'quantity' => 1]],
        ]));

        $this->assertSame(0, $variant->fresh()->stock_quantity);

        // Exclusão física (forceDelete) da variação ou produto com reservas pendentes é bloqueada
        try {
            $variant->forceDelete();
            $this->fail('Deveria impedir forceDelete de variação com reserva pendente.');
        } catch (OrderDomainException $e) {
            $this->assertStringContainsString('reservas de pedido pendentes', $e->getMessage());
        }

        try {
            $product->forceDelete();
            $this->fail('Deveria impedir forceDelete de produto com reserva pendente.');
        } catch (OrderDomainException $e) {
            $this->assertStringContainsString('reservas pendentes', $e->getMessage());
        }

        // Soft delete é permitido e a expiração ainda restaura o estoque da variação soft-deleted!
        $variant->delete();
        $this->assertTrue($variant->fresh()->trashed());

        Order::query()->whereIn('id', [$order1->id, $order2->id])->update([
            'reserved_until' => now()->subMinutes(5),
        ]);

        // Executa comando Artisan em lotes pequenos (--chunk=1) e reexecuta para provar idempotência
        Artisan::call('orders:expire-reservations', ['--chunk' => 1]);
        Artisan::call('orders:expire-reservations', ['--chunk' => 1]);

        $this->assertSame(OrderStatus::Cancelled, $order1->fresh()->status);
        $this->assertSame(OrderStatus::Cancelled, $order2->fresh()->status);
        $this->assertStringContainsString('Reserva expirada automaticamente', (string) $order1->fresh()->cancellation_reason);
        $this->assertSame(OrderStatus::AwaitingWhatsApp, $activeOrder->fresh()->status);

        // 1 + 2 = 3 unidades restauradas exatamente uma vez na variação soft-deleted
        $this->assertSame(3, ProductVariant::withTrashed()->findOrFail($variant->id)->stock_quantity);

        // Proteção contra sobreposição do comando
        $overlapLock = Cache::lock('orders:expire-reservations', 60);
        $this->assertTrue($overlapLock->get());
        try {
            $exitCode = Artisan::call('orders:expire-reservations');
            $this->assertSame(0, $exitCode);
        } finally {
            $overlapLock->release();
        }

        // Após cancelar também a última reserva pendente, forceDelete passa a ser permitido
        $orderService->cancelOrder($activeOrder, 'Encerrando última reserva.');
        $this->assertSame(4, ProductVariant::withTrashed()->findOrFail($variant->id)->stock_quantity);

        ProductVariant::withTrashed()->findOrFail($variant->id)->forceDelete();
        $this->assertNull(ProductVariant::withTrashed()->find($variant->id));
    }
}

<?php

namespace Tests\Feature;

use App\Enums\CheckoutChannel;
use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\StoreSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class Phase5DCartCheckoutAccountTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        RateLimiter::clear('checkout-submissions');
        RateLimiter::clear('checkout-page');
        RateLimiter::clear('guest-order-lookup');
    }

    public function test_cart_renders_editorial_layout_handles_price_change_and_never_presents_partial_subtotal_as_valid_final_total(): void
    {
        StoreSetting::query()->create([
            'whatsapp_number' => '5511988887777',
            'free_shipping_label' => 'Frete Grátis para Todo o Brasil',
        ]);

        // Empty state first
        $emptyResponse = $this->get(route('cart.index'));
        $emptyResponse->assertOk()
            ->assertSee('Seu carrinho está vazio.')
            ->assertSee('Explorar catálogo')
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertSee('<meta name="referrer" content="no-referrer">', false)
            ->assertDontSee('property="og:title"', false);

        $category = Category::factory()->create(['name' => 'Anéis', 'slug' => 'aneis']);
        $availableProduct = Product::factory()->for($category)->create([
            'name' => 'Anel Liso Polido',
            'slug' => 'anel-liso-polido',
            'base_price' => '120.00',
        ]);
        ProductImage::query()->create([
            'product_id' => $availableProduct->id,
            'path' => 'products/anel-liso.jpg',
            'alt_text' => 'Anel Liso Polido',
            'is_primary' => true,
            'sort_order' => 1,
        ]);
        $variantOk = ProductVariant::factory()->for($availableProduct)->create([
            'label' => 'Aro 16',
            'sku' => 'ANL-16',
            'stock_quantity' => 5,
        ]);

        $blockedProduct = Product::factory()->for($category)->create([
            'name' => 'Anel Raro',
            'slug' => 'anel-raro',
            'base_price' => '250.00',
        ]);
        $variantBlocked = ProductVariant::factory()->for($blockedProduct)->create([
            'label' => 'Aro 18',
            'sku' => 'ANL-18',
            'stock_quantity' => 3,
        ]);

        $this->post(route('cart.items.store'), [
            'product_variant_id' => $variantOk->id,
            'quantity' => 1,
        ])->assertRedirect(route('cart.index'));

        $this->post(route('cart.items.store'), [
            'product_variant_id' => $variantBlocked->id,
            'quantity' => 3,
        ])->assertRedirect(route('cart.index'));

        // Simula alteração de preço e redução de estoque depois de adicionados
        $availableProduct->update(['base_price' => '145.00']);
        $variantBlocked->update(['stock_quantity' => 1]);

        $response = $this->get(route('cart.index'));
        $response->assertOk();
        $response->assertSee('/storage/products/anel-liso.jpg', false);
        $response->assertSee('Preço atualizado');
        $response->assertSee('R$ 145,00');
        $response->assertSee('Subtotal parcial (itens válidos)');
        $response->assertSee('Aguardando ajuste');
        $response->assertSee('Não incluído no total');
        $response->assertSee('Ajustar para 1');
        $response->assertDontSee('Finalizar Pedido');
        $response->assertDontSee('Ir para o Checkout');

        // Ajuste SSR sem JS resolve o bloqueio e libera o checkout
        $this->patch(route('cart.items.update', $variantBlocked->id), ['quantity' => 1])
            ->assertRedirect(route('cart.index'));

        $resolvedResponse = $this->get(route('cart.index'));
        $resolvedResponse->assertOk();
        $resolvedResponse->assertSee('R$ 395,00');
        $resolvedResponse->assertSee('Ir para o Checkout');
        $resolvedResponse->assertDontSee('Aguardando ajuste');
    }

    public function test_checkout_guest_and_authenticated_flows_preserve_security_idempotency_and_privacy_headers(): void
    {
        config([
            'store.checkout.whatsapp_enabled' => true,
            'store.checkout.mercado_pago_enabled' => false,
        ]);

        StoreSetting::query()->create([
            'whatsapp_number' => '5511976543210',
            'free_shipping_label' => 'Frete Grátis para Todo o Brasil',
        ]);

        $category = Category::factory()->create(['name' => 'Correntes', 'slug' => 'correntes']);
        $product = Product::factory()->for($category)->create([
            'name' => 'Corrente Elo Português 50cm',
            'slug' => 'corrente-elo-50',
            'base_price' => '190.00',
        ]);
        $variant = ProductVariant::factory()->for($product)->create([
            'label' => '50cm',
            'sku' => 'COR-50',
            'stock_quantity' => 4,
        ]);

        $this->post(route('cart.items.store'), [
            'product_variant_id' => $variant->id,
            'quantity' => 1,
        ])->assertRedirect(route('cart.index'));

        $checkoutGet = $this->get(route('checkout.index'));
        $checkoutGet->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertSee('autocomplete="postal-code"', false)
            ->assertSee('inputmode="tel"', false)
            ->assertSee('confirm_prices', false)
            ->assertSee('Finalizar pelo WhatsApp')
            ->assertDontSee('Mercado Pago')
            ->assertDontSee('PIX')
            ->assertDontSee('property="og:title"', false);

        $checkoutKey = (string) $checkoutGet->viewData('checkoutKey');
        $snapshotHash = (string) $checkoutGet->viewData('priceSnapshotHash');

        $payload = [
            'checkout_key' => $checkoutKey,
            'price_snapshot_hash' => $snapshotHash,
            'confirm_prices' => '1',
            'customer_name' => 'Mariana Costa',
            'customer_email' => 'mariana.teste@apratas925.test',
            'customer_phone' => '(11) 98888-1234',
            'shipping_zip' => '01310-100',
            'shipping_state' => 'SP',
            'shipping_city' => 'São Paulo',
            'shipping_neighborhood' => 'Bela Vista',
            'shipping_street' => 'Avenida Paulista',
            'shipping_number' => '1000',
            'shipping_complement' => 'Conjunto 10',
            'notes' => 'Entregar em horário comercial',
        ];

        $submit = $this->post(route('checkout.store'), $payload);
        $redirectUrl = (string) $submit->headers->get('Location');
        $this->assertMatchesRegularExpression('#/pedidos/acompanhar/[a-f0-9]{64}$#', $redirectUrl);

        // Replay idempotente retorna o mesmo destino sem duplicar pedido
        $replay = $this->post(route('checkout.store'), $payload);
        $this->assertSame($redirectUrl, (string) $replay->headers->get('Location'));
        $this->assertSame(1, Order::query()->count());

        $guestShow = $this->get($redirectUrl);
        $guestShow->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertSee('Pagamento pendente de confirmação')
            ->assertSee('Continuar pelo WhatsApp')
            ->assertSee('Se o WhatsApp não abrir')
            ->assertSee('Copiar link de acompanhamento')
            ->assertDontSee('Pagamento confirmado')
            ->assertDontSee('mariana.teste@apratas925.test')
            ->assertDontSee('Entregar em horário comercial')
            ->assertDontSee('property="og:title"', false);
    }

    public function test_account_orders_and_auth_pages_render_editorial_views_and_respect_order_policy(): void
    {
        StoreSetting::query()->create([
            'whatsapp_number' => '5511976543210',
            'free_shipping_label' => 'Frete Grátis para Todo o Brasil',
        ]);

        // Auth views (login, cadastro, esqueci-minha-senha, redefinir-senha)
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertSee('Entrar')
            ->assertDontSee('property="og:title"', false);

        $this->get(route('register'))
            ->assertOk()
            ->assertSee('Criar conta');

        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('Recuperar senha');

        $this->get(route('password.reset', ['token' => 'sample-token', 'email' => 'cliente@apratas925.test']))
            ->assertOk()
            ->assertSee('Redefinir senha');

        $customer = User::factory()->customer()->create();
        $otherCustomer = User::factory()->customer()->create();

        // Estado vazio na conta
        $this->actingAs($customer)
            ->get(route('account.orders.index'))
            ->assertOk()
            ->assertSee('Você ainda não possui pedidos registrados.')
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false);

        // Pedido pago com rastreio do cliente
        $paidOrder = Order::query()->create([
            'user_id' => $customer->id,
            'order_number' => 'AP-2026-000900',
            'status' => OrderStatus::Shipped,
            'checkout_channel' => CheckoutChannel::WhatsApp,
            'customer_name' => 'Cliente Teste',
            'customer_email' => $customer->email,
            'customer_phone' => '5511988887777',
            'shipping_zip' => '01310-100',
            'shipping_street' => 'Rua Augusta',
            'shipping_number' => '500',
            'shipping_neighborhood' => 'Consolação',
            'shipping_city' => 'São Paulo',
            'shipping_state' => 'SP',
            'subtotal_amount' => '180.00',
            'shipping_amount' => '0.00',
            'total_amount' => '180.00',
            'tracking_code' => 'BR123456789SP',
            'paid_at' => now()->subDay(),
            'shipped_at' => now(),
        ]);

        OrderItem::query()->create([
            'order_id' => $paidOrder->id,
            'product_variant_id' => null,
            'product_name' => 'Pulseira Veneziana 18cm',
            'variant_label' => '18cm',
            'sku' => 'PUL-18',
            'unit_price' => '180.00',
            'quantity' => 1,
            'line_total' => '180.00',
        ]);

        $otherOrder = Order::query()->create([
            'user_id' => $otherCustomer->id,
            'order_number' => 'AP-2026-000901',
            'status' => OrderStatus::AwaitingWhatsApp,
            'checkout_channel' => CheckoutChannel::WhatsApp,
            'customer_name' => 'Outro Cliente',
            'customer_email' => $otherCustomer->email,
            'customer_phone' => '5511977776666',
            'shipping_zip' => '01310-100',
            'shipping_street' => 'Rua Teste',
            'shipping_number' => '10',
            'shipping_neighborhood' => 'Centro',
            'shipping_city' => 'São Paulo',
            'shipping_state' => 'SP',
            'subtotal_amount' => '90.00',
            'shipping_amount' => '0.00',
            'total_amount' => '90.00',
        ]);

        $this->actingAs($customer)
            ->get(route('account.orders.index'))
            ->assertOk()
            ->assertSee('AP-2026-000900')
            ->assertSee('BR123456789SP')
            ->assertDontSee('AP-2026-000901');

        $this->actingAs($customer)
            ->get(route('account.orders.show', $paidOrder))
            ->assertOk()
            ->assertSee('Pagamento confirmado')
            ->assertSee('BR123456789SP')
            ->assertSee('Copiar código')
            ->assertDontSee('Copiar link de acompanhamento');

        // BOLA/IDOR bloqueado pela OrderPolicy
        $this->actingAs($customer)
            ->get(route('account.orders.show', $otherOrder))
            ->assertForbidden();
    }

    public function test_view_composer_does_not_regress_home_or_catalog_query_budgets(): void
    {
        StoreSetting::query()->create([
            'whatsapp_number' => '5511976543210',
            'free_shipping_label' => 'Frete Grátis para Todo o Brasil',
        ]);

        $cat = Category::factory()->create(['name' => 'Anéis', 'slug' => 'aneis']);
        $prod = Product::factory()->featured()->for($cat)->create();
        ProductVariant::factory()->for($prod)->create(['stock_quantity' => 5]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('home'))->assertOk();
        $homeQueries = count(DB::getQueryLog());
        DB::disableQueryLog();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('products.index'))->assertOk();
        $catalogQueries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(10, $homeQueries);
        $this->assertLessThanOrEqual(12, $catalogQueries);
    }
}

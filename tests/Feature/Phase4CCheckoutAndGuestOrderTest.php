<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Exceptions\Orders\WhatsAppCheckoutException;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\LegalDocuments;
use App\Services\OrderService;
use App\Services\WhatsAppCheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class Phase4CCheckoutAndGuestOrderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        RateLimiter::clear('checkout-submissions');
        RateLimiter::clear('guest-order-lookup');
    }

    /**
     * @return array<string, mixed>
     */
    private function validCheckoutForm(string $checkoutKey, string $priceSnapshotHash, array $overrides = []): array
    {
        return array_merge([
            'checkout_key' => $checkoutKey,
            'price_snapshot_hash' => $priceSnapshotHash,
            'confirm_prices' => '1',
            'customer_name' => 'Beatriz Oliveira',
            'customer_email' => 'beatriz.oliveira@apratas925.test',
            'customer_phone' => '(11) 98765-4321',
            'shipping_zip' => '01310-100',
            'shipping_street' => 'Avenida Paulista',
            'shipping_number' => '1578',
            'shipping_complement' => 'Apto 101',
            'shipping_neighborhood' => 'Bela Vista',
            'shipping_city' => 'São Paulo',
            'shipping_state' => 'sp',
            'notes' => 'Observação interna confidencial.',
        ], $overrides);
    }

    private function seedStoreWhatsapp(string $number = '5511976543210'): void
    {
        StoreSetting::query()->delete();
        StoreSetting::factory()->create([
            'whatsapp_number' => $number,
            'free_shipping_label' => 'Frete Grátis para Todo o Brasil',
        ]);
    }

    public function test_guest_checkout_creates_order_redirects_to_256_bit_token_page_and_builds_minimized_whatsapp_url(): void
    {
        $this->seedStoreWhatsapp('5511976543210');

        $category = Category::factory()->create();
        $product = Product::factory()->for($category)->create([
            'name' => 'Corrente Veneziana Prata 925',
            'base_price' => '159.90',
        ]);
        $variant = ProductVariant::factory()->for($product)->create([
            'label' => '45cm',
            'sku' => 'AP-VEN-45',
            'stock_quantity' => 5,
        ]);

        $this->post(route('cart.items.store'), [
            'product_variant_id' => $variant->id,
            'quantity' => 2,
        ])->assertRedirect(route('cart.index'));

        $checkoutGet = $this->get(route('checkout.index'));
        $checkoutGet->assertOk();
        $this->assertStringContainsString('no-store', (string) $checkoutGet->headers->get('Cache-Control'));
        $checkoutGet->assertHeader('Referrer-Policy', 'no-referrer');

        $checkoutKey = (string) $checkoutGet->viewData('checkoutKey');
        $snapshotHash = (string) $checkoutGet->viewData('priceSnapshotHash');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $checkoutKey);

        // Tenta adulterar user_id, buyer_context, status e preços no payload (devem ser ignorados)
        $otherUser = User::factory()->customer()->create();
        $submit = $this->post(route('checkout.store'), $this->validCheckoutForm($checkoutKey, $snapshotHash, [
            'user_id' => $otherUser->id,
            'buyer_context' => 'forjado',
            'status' => OrderStatus::Paid->value,
            'unit_price' => '0.01',
            'total_amount' => '0.02',
        ]));

        $order = Order::query()->firstOrFail();
        $this->assertNull($order->user_id);
        $this->assertSame(OrderStatus::AwaitingWhatsApp, $order->status);
        $this->assertSame('319.80', $order->total_amount);
        $this->assertSame('5511987654321', $order->customer_phone);
        $this->assertSame('01310-100', $order->shipping_zip);
        $this->assertSame('Avenida Paulista', $order->shipping_street);
        $this->assertSame(3, $variant->fresh()->stock_quantity);
        $this->assertNotNull($order->guest_token_hash);
        $this->assertNull($order->whatsapp_sent_at);

        // Carrinho foi limpo após o commit
        $this->assertSame(0, $this->get(route('cart.index'))->viewData('cartSummary')['items_count']);

        // Extrai o token da URL de redirecionamento e valida entropia de 256 bits (64 hex) + armazenamento apenas do hash
        $redirectLocation = (string) $submit->headers->get('Location');
        $this->assertMatchesRegularExpression('#/pedidos/acompanhar/([a-f0-9]{64})$#', $redirectLocation);
        preg_match('#/pedidos/acompanhar/([a-f0-9]{64})$#', $redirectLocation, $matches);
        $plainToken = $matches[1];
        $this->assertNotSame($plainToken, $order->guest_token_hash);
        $this->assertSame(hash('sha256', $plainToken), $order->guest_token_hash);

        // Mudar o nome/preço no catálogo depois NÃO altera a mensagem WhatsApp (usa snapshots persistidos)
        $product->update(['name' => 'Nome Novo Catálogo', 'base_price' => '999.00']);

        $guestPage = $this->get($redirectLocation);
        $guestPage->assertOk();
        $this->assertStringContainsString('no-store', (string) $guestPage->headers->get('Cache-Control'));
        $guestPage->assertHeader('Referrer-Policy', 'no-referrer');
        $guestPage->assertSee($order->order_number);
        $guestPage->assertSee('Corrente Veneziana Prata 925');
        $guestPage->assertDontSee('Observação interna confidencial.');
        $guestPage->assertDontSee('beatriz.oliveira@apratas925.test');
        $guestPage->assertDontSee('Avenida Paulista');

        // Abertura da página / botão WhatsApp NÃO altera status nem marca pagamento/envio
        $this->assertSame(OrderStatus::AwaitingWhatsApp, $order->fresh()->status);
        $this->assertNull($order->fresh()->whatsapp_sent_at);

        $waUrl = (string) $guestPage->viewData('whatsappUrl');
        $this->assertStringStartsWith('https://wa.me/5511976543210?text=', $waUrl);

        $decodedText = rawurldecode(substr($waUrl, strlen('https://wa.me/5511976543210?text=')));
        $this->assertStringContainsString($order->order_number, $decodedText);
        $this->assertStringContainsString('2x Corrente Veneziana Prata 925 (45cm)', $decodedText);
        $this->assertStringContainsString('R$ 159,90', $decodedText);
        $this->assertStringContainsString('R$ 319,80', $decodedText);
        $this->assertStringContainsString('Frete: Grátis (R$ 0,00)', $decodedText);

        // Minimização de PII na URL do WhatsApp
        $this->assertStringNotContainsString('beatriz.oliveira@apratas925.test', $decodedText);
        $this->assertStringNotContainsString('987654321', $decodedText);
        $this->assertStringNotContainsString('Avenida Paulista', $decodedText);
        $this->assertStringNotContainsString('01310-100', $decodedText);
        $this->assertStringNotContainsString($plainToken, $decodedText);
    }

    public function test_approved_documents_keep_guest_checkout_and_record_separate_versions(): void
    {
        $this->seedStoreWhatsapp();
        config(['legal.approved' => true]);
        StoreSetting::query()->sole()->update(['business_details' => [
            'trade_name' => 'Loja de teste', 'owner' => 'Fornecedor de teste', 'email' => 'loja@example.test',
            'street' => 'Rua de teste', 'number' => 'S/N', 'district' => 'Bairro de teste',
            'city' => 'Município de teste', 'state' => 'SP', 'postal_code' => '01000-000', 'country' => 'Brasil',
        ]]);
        $variant = ProductVariant::factory()->create(['stock_quantity' => 5, 'is_active' => true]);
        $this->post(route('cart.items.store'), ['product_variant_id' => $variant->id, 'quantity' => 1])->assertRedirect();
        $checkout = $this->get(route('checkout.index'))->assertOk();
        $fields = $this->validCheckoutForm($checkout->viewData('checkoutKey'), $checkout->viewData('priceSnapshotHash'), [
            'terms_version' => LegalDocuments::VERSION, 'privacy_version' => LegalDocuments::VERSION,
            'accept_terms' => '1',
        ]);
        $this->post(route('checkout.store'), $fields)->assertSessionHasErrors('acknowledge_privacy');
        $this->post(route('checkout.store'), $fields + ['acknowledge_privacy' => '1'])->assertSessionHasNoErrors()->assertRedirect();
        $order = Order::query()->sole();
        $this->assertNull($order->user_id);
        $this->assertSame(LegalDocuments::VERSION, $order->terms_version);
        $this->assertSame(LegalDocuments::VERSION, $order->privacy_version);
        $this->assertNotNull($order->terms_accepted_at);
        $this->assertNotNull($order->privacy_acknowledged_at);
        $message = app(WhatsAppCheckoutService::class)->buildMessage($order);
        $this->assertStringNotContainsString($order->customer_name, $message);
    }

    public function test_authenticated_checkout_uses_order_policy_and_has_no_guest_token(): void
    {
        $this->seedStoreWhatsapp('5511976543210');

        $customer = User::factory()->customer()->create([
            'name' => 'Camila Santos',
            'email' => 'camila@apratas925.test',
            'phone' => '5521988887777',
        ]);
        $otherCustomer = User::factory()->customer()->create();
        $variant = ProductVariant::factory()->create(['stock_quantity' => 4]);

        $this->actingAs($customer);
        $this->post(route('cart.items.store'), [
            'product_variant_id' => $variant->id,
            'quantity' => 1,
        ]);

        $checkoutGet = $this->get(route('checkout.index'));
        $checkoutKey = (string) $checkoutGet->viewData('checkoutKey');
        $snapshotHash = (string) $checkoutGet->viewData('priceSnapshotHash');

        $response = $this->post(route('checkout.store'), $this->validCheckoutForm($checkoutKey, $snapshotHash));

        $order = Order::query()->firstOrFail();
        $this->assertSame($customer->id, $order->user_id);
        $this->assertNull($order->guest_token_hash);
        $response->assertRedirect(route('account.orders.show', $order));

        $orderShow = $this->get(route('account.orders.show', $order));
        $orderShow->assertOk();
        $orderShow->assertHeader('Referrer-Policy', 'no-referrer');
        $orderShow->assertDontSee('Observação interna confidencial.');
        $this->assertNotEmpty($orderShow->viewData('whatsappUrl'));

        // Outro cliente autenticado é bloqueado pela OrderPolicy (403)
        $this->actingAs($otherCustomer)
            ->get(route('account.orders.show', $order))
            ->assertForbidden();
    }

    public function test_checkout_validates_inputs_empty_cart_price_changes_stock_loss_and_preserves_cart_on_failure(): void
    {
        $this->seedStoreWhatsapp('5511976543210');

        // Carrinho vazio redireciona de volta para /carrinho
        $this->get(route('checkout.index'))->assertRedirect(route('cart.index'));

        $product = Product::factory()->create(['base_price' => '100.00']);
        $variant = ProductVariant::factory()->for($product)->create(['stock_quantity' => 3]);

        $this->post(route('cart.items.store'), [
            'product_variant_id' => $variant->id,
            'quantity' => 2,
        ]);

        $checkoutGet = $this->get(route('checkout.index'))->assertOk();
        $checkoutKey = (string) $checkoutGet->viewData('checkoutKey');
        $snapshotHash = (string) $checkoutGet->viewData('priceSnapshotHash');

        // Validações de telefone BR, CEP, UF e confirmação explícita de preços
        $invalidSubmit = $this->from(route('checkout.index'))
            ->post(route('checkout.store'), $this->validCheckoutForm($checkoutKey, $snapshotHash, [
                'confirm_prices' => '0',
                'customer_phone' => '0000000000',
                'shipping_zip' => '00000-000',
                'shipping_state' => 'XX',
            ]));

        $invalidSubmit->assertRedirect(route('checkout.index'));
        $invalidSubmit->assertSessionHasErrors(['confirm_prices', 'customer_phone', 'shipping_zip', 'shipping_state']);
        $this->assertSame(0, Order::query()->count());
        $this->assertSame(2, $this->get(route('cart.index'))->viewData('cartSummary')['items_count']);

        // Mudança de preço APÓS exibir o resumo no GET /checkout rejeita o POST e preserva o carrinho
        $product->update(['base_price' => '135.00']);

        $priceChangedSubmit = $this->post(route('checkout.store'), $this->validCheckoutForm($checkoutKey, $snapshotHash));
        $priceChangedSubmit->assertRedirect(route('checkout.index'));
        $priceChangedSubmit->assertSessionHasErrors('checkout');
        $this->assertSame(0, Order::query()->count());
        $this->assertSame(3, $variant->fresh()->stock_quantity);
        $this->assertSame(2, $this->get(route('cart.index'))->viewData('cartSummary')['items_count']);

        // Reabre o checkout com o novo preço, mas o estoque cai para 1 antes de enviar -> falha e preserva carrinho
        $freshCheckout = $this->get(route('checkout.index'))->assertOk();
        $freshKey = (string) $freshCheckout->viewData('checkoutKey');
        $freshHash = (string) $freshCheckout->viewData('priceSnapshotHash');

        $variant->update(['stock_quantity' => 1]);

        $stockFailedSubmit = $this->post(route('checkout.store'), $this->validCheckoutForm($freshKey, $freshHash));
        $stockFailedSubmit->assertRedirect(route('cart.index'));
        $this->assertSame(0, Order::query()->count());
        $this->assertSame(1, $variant->fresh()->stock_quantity);
    }

    public function test_duplicate_submit_and_retry_after_cart_clearance_preserve_later_cart_and_keep_guest_link_valid(): void
    {
        $this->seedStoreWhatsapp('5511976543210');

        $v1 = ProductVariant::factory()->create(['stock_quantity' => 5]);
        $v2 = ProductVariant::factory()->create(['stock_quantity' => 5]);

        $this->post(route('cart.items.store'), ['product_variant_id' => $v1->id, 'quantity' => 2]);

        $checkoutGet = $this->get(route('checkout.index'))->assertOk();
        $checkoutKey = (string) $checkoutGet->viewData('checkoutKey');
        $snapshotHash = (string) $checkoutGet->viewData('priceSnapshotHash');
        $formPayload = $this->validCheckoutForm($checkoutKey, $snapshotHash);

        // 1o envio (sucesso, limpa carrinho)
        $firstResponse = $this->post(route('checkout.store'), $formPayload);
        $firstLocation = (string) $firstResponse->headers->get('Location');
        $this->assertSame(1, Order::query()->count());
        $this->assertSame(3, $v1->fresh()->stock_quantity);

        // Visitante inicia uma 2a compra adicionando v2 ao carrinho
        $this->post(route('cart.items.store'), ['product_variant_id' => $v2->id, 'quantity' => 1]);
        $this->assertSame(1, $this->get(route('cart.index'))->viewData('cartSummary')['items_count']);

        // Retry / perda de resposta da 1a compra com o MESMO checkout_key:
        // Retorna a mesma URL válida, NÃO duplica pedido, NÃO invalida o link anterior e NÃO apaga v2 do carrinho!
        $retryResponse = $this->post(route('checkout.store'), $formPayload);
        $retryLocation = (string) $retryResponse->headers->get('Location');

        $this->assertSame($firstLocation, $retryLocation);
        $this->assertSame(1, Order::query()->count());
        $this->assertSame(3, $v1->fresh()->stock_quantity);
        $this->assertSame(1, $this->get(route('cart.index'))->viewData('cartSummary')['items_count']);

        $this->get($firstLocation)->assertOk();

        // Outra sessão (outro comprador) tentando usar o mesmo checkoutKey não acessa o pedido
        $this->flushSession();
        $foreignAttempt = $this->post(route('checkout.store'), $formPayload);
        $foreignAttempt->assertRedirect(route('checkout.index'));
        $this->assertSame(1, Order::query()->count());
    }

    public function test_guest_token_rejects_invalid_expired_and_revoked_tokens_and_blocks_placeholder_whatsapp_in_production(): void
    {
        $this->seedStoreWhatsapp('5511976543210');

        $variant = ProductVariant::factory()->create(['stock_quantity' => 5]);
        $orderService = app(OrderService::class);

        $order = $orderService->createWhatsAppOrder([
            'customer_name' => 'Helena Costa',
            'customer_email' => 'helena@apratas925.test',
            'customer_phone' => '5511988881111',
            'shipping_zip' => '01310-100',
            'shipping_street' => 'Rua Augusta',
            'shipping_number' => '500',
            'shipping_neighborhood' => 'Consolação',
            'shipping_city' => 'São Paulo',
            'shipping_state' => 'SP',
            'items' => [['variant_id' => $variant->id, 'quantity' => 1]],
        ]);

        $validToken = (string) $order->plainGuestToken();
        $this->get(route('orders.guest.show', ['token' => $validToken]))->assertOk();

        // Token inválido ou tentativa usando order_number no lugar do token -> 404 com headers de privacidade
        $invalidResp = $this->get(route('orders.guest.show', ['token' => str_repeat('a', 64)]));
        $invalidResp->assertNotFound();
        $invalidResp->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString('no-store', (string) $invalidResp->headers->get('Cache-Control'));

        $this->get('/pedidos/acompanhar/'.$order->order_number)->assertNotFound();

        // Token expirado -> 404
        Order::query()->whereKey($order->id)->update([
            'guest_token_expires_at' => now()->subMinute(),
        ]);
        $this->get(route('orders.guest.show', ['token' => $validToken]))->assertNotFound();

        // Restaura expiração e revoga explicitamente -> 404
        Order::query()->whereKey($order->id)->update([
            'guest_token_expires_at' => now()->addDays(5),
        ]);
        $this->get(route('orders.guest.show', ['token' => $validToken]))->assertOk();

        $orderService->revokeGuestAccessToken($order);
        $this->get(route('orders.guest.show', ['token' => $validToken]))->assertNotFound();

        // Número inválido em StoreSetting lança WhatsAppCheckoutException
        $this->seedStoreWhatsapp('123');
        $waService = app(WhatsAppCheckoutService::class);
        try {
            $waService->buildCheckoutUrl($order->fresh('items'));
            $this->fail('Deveria rejeitar número de WhatsApp inválido.');
        } catch (WhatsAppCheckoutException $e) {
            $this->assertStringContainsString('inválido', $e->getMessage());
        }

        // Placeholder é permitido em local/testing, mas bloqueado em production
        $this->seedStoreWhatsapp('5500000000000');
        $this->assertStringStartsWith('https://wa.me/5500000000000', $waService->buildCheckoutUrl($order->fresh('items')));

        $originalEnv = app()['env'];
        app()['env'] = 'production';
        try {
            $this->expectException(WhatsAppCheckoutException::class);
            $waService->buildCheckoutUrl($order->fresh('items'));
        } finally {
            app()['env'] = $originalEnv;
        }
    }

    public function test_rate_limiting_and_pending_orders_cap_protect_checkout_against_abuse(): void
    {
        config()->set('store.orders.max_pending_per_buyer', 2);
        $this->seedStoreWhatsapp('5511976543210');

        $customer = User::factory()->customer()->create();
        $variant = ProductVariant::factory()->create(['stock_quantity' => 20]);
        $this->actingAs($customer);

        // Cria 2 pedidos pendentes com sucesso
        for ($i = 1; $i <= 2; $i++) {
            $this->post(route('cart.items.store'), ['product_variant_id' => $variant->id, 'quantity' => 1]);
            $get = $this->get(route('checkout.index'));
            $this->post(
                route('checkout.store'),
                $this->validCheckoutForm((string) $get->viewData('checkoutKey'), (string) $get->viewData('priceSnapshotHash'))
            )->assertRedirect();
        }

        // 3o pedido pendente é bloqueado pelo limite de pedidos pendentes por comprador, preservando carrinho
        $this->post(route('cart.items.store'), ['product_variant_id' => $variant->id, 'quantity' => 1]);
        $thirdGet = $this->get(route('checkout.index'));
        $blockedPending = $this->post(
            route('checkout.store'),
            $this->validCheckoutForm((string) $thirdGet->viewData('checkoutKey'), (string) $thirdGet->viewData('priceSnapshotHash'))
        );
        $blockedPending->assertRedirect(route('checkout.index'));
        $blockedPending->assertSessionHasErrors('checkout');
        $this->assertSame(2, Order::query()->count());

        // Rate limiting HTTP em POST /checkout (limite de 8/min por ator)
        for ($attempt = 0; $attempt < 6; $attempt++) {
            $this->post(route('checkout.store'), []);
        }
        $this->post(route('checkout.store'), [])->assertStatus(429);
    }
}

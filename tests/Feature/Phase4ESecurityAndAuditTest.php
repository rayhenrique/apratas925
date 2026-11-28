<?php

namespace Tests\Feature;

use App\Enums\CheckoutChannel;
use App\Exceptions\Admin\ProductImageException;
use App\Exceptions\Orders\OrderDomainException;
use App\Logging\CustomizeSanitizedLogger;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\Admin\ProductImageService;
use App\Services\CartService;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class Phase4ESecurityAndAuditTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        RateLimiter::clear('checkout-page');
        RateLimiter::clear('checkout-submissions');
        RateLimiter::clear('guest-order-lookup');
        RateLimiter::clear('auth-login');
        RateLimiter::clear('auth-register');
        RateLimiter::clear('auth-password-reset');
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
        $this->tempFiles = [];

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validCheckoutForm(string $checkoutKey, string $priceSnapshotHash, array $overrides = []): array
    {
        return array_merge([
            'checkout_key' => $checkoutKey,
            'price_snapshot_hash' => $priceSnapshotHash,
            'confirm_prices' => '1',
            'customer_name' => 'Camila Rocha',
            'customer_email' => 'camila.rocha@apratas925.test',
            'customer_phone' => '(11) 98765-4321',
            'shipping_zip' => '01310-100',
            'shipping_street' => 'Avenida Paulista',
            'shipping_number' => '1578',
            'shipping_complement' => 'Sala 12',
            'shipping_neighborhood' => 'Bela Vista',
            'shipping_city' => 'São Paulo',
            'shipping_state' => 'SP',
            'notes' => 'Caixa para presente.',
        ], $overrides);
    }

    private function seedValidWhatsapp(string $number = '5511976543210'): void
    {
        StoreSetting::query()->delete();
        StoreSetting::factory()->create([
            'whatsapp_number' => $number,
            'free_shipping_label' => 'Frete Grátis para Todo o Brasil',
        ]);
    }

    public function test_checkout_attempts_ttl_expires_stale_attempts_while_preserving_committed_order_replay(): void
    {
        config()->set('store.orders.checkout_attempt_ttl_minutes', 5);
        $this->seedValidWhatsapp();

        $variant = ProductVariant::factory()->create(['stock_quantity' => 6]);

        // 1. Tentativa NÃO concluída expira após o TTL configurável (5 min)
        $this->post(route('cart.items.store'), ['product_variant_id' => $variant->id, 'quantity' => 1]);
        $staleGet = $this->get(route('checkout.index'))->assertOk();
        $staleKey = (string) $staleGet->viewData('checkoutKey');
        $staleHash = (string) $staleGet->viewData('priceSnapshotHash');

        $this->travel(6)->minutes();

        $expiredSubmit = $this->post(route('checkout.store'), $this->validCheckoutForm($staleKey, $staleHash));
        $expiredSubmit->assertRedirect(route('checkout.index'))
            ->assertSessionHasErrors('checkout');
        $this->assertSame(0, Order::query()->count());
        $this->assertSame(6, $variant->fresh()->stock_quantity);

        $this->travelBack();

        // 2. Pedido JÁ concluído continua aceitando replay legítimo mesmo após o TTL da tentativa
        $freshGet = $this->get(route('checkout.index'))->assertOk();
        $validKey = (string) $freshGet->viewData('checkoutKey');
        $validHash = (string) $freshGet->viewData('priceSnapshotHash');
        $payload = $this->validCheckoutForm($validKey, $validHash);

        $firstSubmit = $this->post(route('checkout.store'), $payload);
        $firstLocation = (string) $firstSubmit->headers->get('Location');
        $this->assertSame(1, Order::query()->count());
        $this->assertSame(5, $variant->fresh()->stock_quantity);

        $this->travel(45)->minutes();

        $replaySubmit = $this->post(route('checkout.store'), $payload);
        $this->assertSame($firstLocation, (string) $replaySubmit->headers->get('Location'));
        $this->assertSame(1, Order::query()->count());
        $this->assertSame(5, $variant->fresh()->stock_quantity);

        $this->travelBack();
    }

    public function test_non_scalar_array_payloads_are_rejected_without_http_500_across_public_auth_checkout_and_admin(): void
    {
        $this->seedValidWhatsapp();
        $admin = User::factory()->admin()->create();

        // Home e Catálogo com query params em array nunca geram HTTP 500
        $this->get('/?q[]=anel')->assertOk();
        $this->getJson('/produtos?q[]=anel&categoria[]=colares&ordenar[]=nome&page[]=1')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['q', 'categoria', 'ordenar', 'page']);

        // Auth com payloads não escalares -> 422 limpo, nunca 500
        $this->postJson(route('login.store'), [
            'email' => ['array@apratas925.test'],
            'password' => ['senha'],
        ])->assertStatus(422)->assertJsonValidationErrors(['email', 'password']);

        $this->postJson(route('register.store'), [
            'name' => ['Nome Array'],
            'email' => ['novo@apratas925.test'],
            'phone' => ['5511999998888'],
            'password' => ['Prata925!Segura'],
        ])->assertStatus(422)->assertJsonValidationErrors(['name', 'email', 'phone', 'password']);

        $this->postJson(route('password.email'), [
            'email' => ['reset@apratas925.test'],
        ])->assertStatus(422)->assertJsonValidationErrors(['email']);

        $this->get('/redefinir-senha/token-qualquer?email[]=array')->assertOk();

        $this->postJson(route('password.store'), [
            'token' => ['tok'],
            'email' => ['reset@apratas925.test'],
            'password' => ['NovaSenha925!'],
        ])->assertStatus(422)->assertJsonValidationErrors(['token', 'email', 'password']);

        // Checkout com campos obrigatórios e opcionais (`notes`, `shipping_complement`) em array -> 422, nunca 500
        $this->postJson(route('checkout.store'), [
            'checkout_key' => ['not-a-string'],
            'price_snapshot_hash' => ['not-a-string'],
            'confirm_prices' => ['1'],
            'customer_name' => ['Maria'],
            'customer_email' => ['maria@apratas925.test'],
            'customer_phone' => ['11988887777'],
            'shipping_zip' => ['01310100'],
            'shipping_street' => ['Rua A'],
            'shipping_number' => ['10'],
            'shipping_complement' => ['Apto'],
            'shipping_neighborhood' => ['Centro'],
            'shipping_city' => ['São Paulo'],
            'shipping_state' => ['SP'],
            'notes' => ['Nota em array não deve virar null'],
        ])->assertStatus(422)->assertJsonValidationErrors([
            'checkout_key',
            'price_snapshot_hash',
            'confirm_prices',
            'customer_name',
            'customer_email',
            'customer_phone',
            'shipping_zip',
            'shipping_street',
            'shipping_number',
            'shipping_complement',
            'shipping_neighborhood',
            'shipping_city',
            'shipping_state',
            'notes',
        ]);

        // Admin com campo nullable (`description`) em array -> 422, nunca aceito silenciosamente como null
        $this->actingAs($admin)
            ->postJson(route('admin.categories.store'), [
                'name' => 'Pulseiras',
                'description' => ['array-invalido'],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['description']);
    }

    public function test_guest_token_recovers_deterministically_after_session_persistence_failure_without_rotating_hash(): void
    {
        $this->seedValidWhatsapp();
        $variant = ProductVariant::factory()->create(['stock_quantity' => 4]);

        $this->post(route('cart.items.store'), ['product_variant_id' => $variant->id, 'quantity' => 1]);
        $checkoutGet = $this->get(route('checkout.index'))->assertOk();
        $checkoutKey = (string) $checkoutGet->viewData('checkoutKey');
        $snapshotHash = (string) $checkoutGet->viewData('priceSnapshotHash');

        // Captura o estado da sessão ANTES do POST /checkout (exatamente o que o navegador já tinha salvo após GET /checkout)
        $prePostSessionSnapshot = session()->all();

        $form = $this->validCheckoutForm($checkoutKey, $snapshotHash);
        $firstResponse = $this->post(route('checkout.store'), $form);
        $firstLocation = (string) $firstResponse->headers->get('Location');

        $order = Order::query()->firstOrFail();
        $originalTokenHash = (string) $order->guest_token_hash;
        $this->assertNotEmpty($originalTokenHash);

        // Simula falha catastrófica entre o commit do MySQL e a gravação da sessão do POST /checkout:
        // restaura a sessão para o estado anterior ao POST (sem `checkout.guest_tokens`)
        $this->flushSession();
        $this->withSession($prePostSessionSnapshot);
        $this->assertNull(session('checkout.guest_tokens'));

        // Visitante reenvia o mesmo POST /checkout: recupera a MESMA URL sem rotacionar o hash nem duplicar o pedido
        $recoveredResponse = $this->post(route('checkout.store'), $form);
        $recoveredLocation = (string) $recoveredResponse->headers->get('Location');

        $this->assertSame($firstLocation, $recoveredLocation);
        $this->assertSame($originalTokenHash, $order->fresh()->guest_token_hash);
        $this->assertSame(1, Order::query()->count());
        $this->get($recoveredLocation)->assertOk();

        // Se o token visitante for revogado, o replay nunca reexpõe o token
        app(OrderService::class)->revokeGuestAccessToken($order);
        $this->flushSession();
        $this->withSession($prePostSessionSnapshot);

        $this->post(route('checkout.store'), $form)->assertNotFound();
    }

    public function test_feature_flags_and_whatsapp_destination_are_enforced_before_reserving_stock(): void
    {
        $variant = ProductVariant::factory()->create(['stock_quantity' => 3]);
        $this->seedValidWhatsapp('5511976543210');

        $this->post(route('cart.items.store'), ['product_variant_id' => $variant->id, 'quantity' => 2]);

        // 1. CHECKOUT_WHATSAPP_ENABLED=false bloqueia carrinho, GET /checkout, POST /checkout e OrderService sem baixar estoque
        config()->set('store.checkout.whatsapp_enabled', false);

        $this->assertFalse(app(CartService::class)->summary()['can_checkout']);
        $this->get(route('checkout.index'))
            ->assertRedirect(route('cart.index'))
            ->assertSessionHasErrors('cart');

        $orderService = app(OrderService::class);
        try {
            $orderService->createWhatsAppOrder([
                'customer_name' => 'Cliente Flag Off',
                'customer_email' => 'flag@apratas925.test',
                'customer_phone' => '5511988887777',
                'shipping_zip' => '01310-100',
                'shipping_street' => 'Av Paulista',
                'shipping_number' => '100',
                'shipping_neighborhood' => 'Bela Vista',
                'shipping_city' => 'São Paulo',
                'shipping_state' => 'SP',
                'items' => [['variant_id' => $variant->id, 'quantity' => 2]],
            ]);
            $this->fail('Deveria bloquear criação de pedido com CHECKOUT_WHATSAPP_ENABLED=false.');
        } catch (OrderDomainException $e) {
            $this->assertStringContainsString('indisponível', $e->getMessage());
        }

        $this->assertSame(0, Order::query()->count());
        $this->assertSame(3, $variant->fresh()->stock_quantity);

        // 2. Reativa WhatsApp, mas configura número inválido em StoreSetting -> falha ANTES de reservar estoque
        config()->set('store.checkout.whatsapp_enabled', true);
        $this->seedValidWhatsapp('123');

        $this->get(route('checkout.index'))
            ->assertRedirect(route('cart.index'))
            ->assertSessionHasErrors('cart');

        try {
            $orderService->createWhatsAppOrder([
                'customer_name' => 'Cliente WA Inválido',
                'customer_email' => 'wainv@apratas925.test',
                'customer_phone' => '5511988887777',
                'shipping_zip' => '01310-100',
                'shipping_street' => 'Av Paulista',
                'shipping_number' => '100',
                'shipping_neighborhood' => 'Bela Vista',
                'shipping_city' => 'São Paulo',
                'shipping_state' => 'SP',
                'items' => [['variant_id' => $variant->id, 'quantity' => 2]],
            ]);
            $this->fail('Deveria rejeitar WhatsApp inválido antes de reservar estoque.');
        } catch (OrderDomainException $e) {
            $this->assertStringContainsString('WhatsApp', $e->getMessage());
        }

        $this->assertSame(0, Order::query()->count());
        $this->assertSame(3, $variant->fresh()->stock_quantity);

        // 3. Canal Mercado Pago rejeitado enquanto CHECKOUT_MERCADO_PAGO_ENABLED=false
        $this->seedValidWhatsapp('5511976543210');
        $this->assertFalse((bool) config('store.checkout.mercado_pago_enabled'));

        try {
            $orderService->createWhatsAppOrder([
                'checkout_channel' => CheckoutChannel::MercadoPago->value,
                'customer_name' => 'Cliente MP Off',
                'customer_email' => 'mp@apratas925.test',
                'customer_phone' => '5511988887777',
                'shipping_zip' => '01310-100',
                'shipping_street' => 'Av Paulista',
                'shipping_number' => '100',
                'shipping_neighborhood' => 'Bela Vista',
                'shipping_city' => 'São Paulo',
                'shipping_state' => 'SP',
                'items' => [['variant_id' => $variant->id, 'quantity' => 1]],
            ]);
            $this->fail('Deveria bloquear canal mercado_pago desativado.');
        } catch (OrderDomainException $e) {
            $this->assertStringContainsString('Mercado Pago', $e->getMessage());
        }

        $this->assertSame(0, Order::query()->count());
        $this->assertSame(3, $variant->fresh()->stock_quantity);
    }

    public function test_image_service_enforces_pixel_and_memory_caps_strips_residual_bytes_and_preserves_alpha(): void
    {
        Storage::fake('public');

        $category = Category::factory()->create();
        $product = Product::factory()->for($category)->create();
        $imageService = app(ProductImageService::class);

        // 1. Limite de pixels bloqueia imagem antes da decodificação GD
        config()->set('store.images.max_pixels', 90_000); // ex.: máximo 300x300
        $largeTmp = tempnam(sys_get_temp_dir(), 'ap925_px_');
        $this->assertNotFalse($largeTmp);
        $this->tempFiles[] = $largeTmp;

        $largeImg = imagecreatetruecolor(400, 300); // 120.000 px > 90.000 px
        imagepng($largeImg, $largeTmp);
        unset($largeImg);

        try {
            $imageService->store($product, new UploadedFile($largeTmp, 'grande.png', 'image/png', null, true));
            $this->fail('Deveria bloquear imagem acima de max_pixels.');
        } catch (ProductImageException $e) {
            $this->assertStringContainsString('pixels', $e->getMessage());
        }

        config()->set('store.images.max_pixels', 12_500_000);

        // 2. Orçamento de memória bloqueia antes da decodificação GD
        config()->set('store.images.max_memory_bytes', 2_500_000);
        try {
            $imageService->store($product, new UploadedFile($largeTmp, 'mem.png', 'image/png', null, true));
            $this->fail('Deveria bloquear imagem acima de max_memory_bytes.');
        } catch (ProductImageException $e) {
            $this->assertStringContainsString('memória', $e->getMessage());
        }
        config()->set('store.images.max_memory_bytes', 64 * 1024 * 1024);

        // 3. Reencodificação remove bytes residuais/comentários anexados ao JPEG
        $jpegWithPayloadTmp = tempnam(sys_get_temp_dir(), 'ap925_poly_');
        $this->assertNotFalse($jpegWithPayloadTmp);
        $this->tempFiles[] = $jpegWithPayloadTmp;

        $jpgCanvas = imagecreatetruecolor(180, 180);
        imagejpeg($jpgCanvas, $jpegWithPayloadTmp, 92);
        unset($jpgCanvas);
        file_put_contents($jpegWithPayloadTmp, 'RESIDUAL_META_MARKER_925', FILE_APPEND);
        $this->assertStringContainsString('RESIDUAL_META_MARKER_925', (string) file_get_contents($jpegWithPayloadTmp));

        $storedJpg = $imageService->store(
            $product,
            new UploadedFile($jpegWithPayloadTmp, 'foto.jpg', 'image/jpeg', null, true),
        );
        $sanitizedBytes = (string) Storage::disk('public')->get($storedJpg->path);
        $this->assertStringNotContainsString('RESIDUAL_META_MARKER_925', $sanitizedBytes);

        // 4. Reencodificação PNG preserva canal alfa (transparência)
        $alphaTmp = tempnam(sys_get_temp_dir(), 'ap925_alpha_');
        $this->assertNotFalse($alphaTmp);
        $this->tempFiles[] = $alphaTmp;

        $pngAlpha = imagecreatetruecolor(150, 150);
        imagealphablending($pngAlpha, false);
        imagesavealpha($pngAlpha, true);
        $transparent = imagecolorallocatealpha($pngAlpha, 0, 0, 0, 127);
        $opaqueSilver = imagecolorallocatealpha($pngAlpha, 200, 200, 205, 0);
        imagefilledrectangle($pngAlpha, 0, 0, 150, 150, (int) $transparent);
        imagefilledrectangle($pngAlpha, 50, 50, 100, 100, (int) $opaqueSilver);
        imagepng($pngAlpha, $alphaTmp);
        unset($pngAlpha);

        $storedPng = $imageService->store(
            $product,
            new UploadedFile($alphaTmp, 'transparente.png', 'image/png', null, true),
        );
        $reloadedPng = imagecreatefromstring((string) Storage::disk('public')->get($storedPng->path));
        $this->assertInstanceOf(\GdImage::class, $reloadedPng);

        $cornerColors = imagecolorsforindex($reloadedPng, (int) imagecolorat($reloadedPng, 10, 10));
        $centerColors = imagecolorsforindex($reloadedPng, (int) imagecolorat($reloadedPng, 75, 75));
        unset($reloadedPng);

        $this->assertGreaterThanOrEqual(120, $cornerColors['alpha']);
        $this->assertSame(0, $centerColors['alpha']);

        // 5. Path traversal rejeitado por isManagedPath
        $this->assertFalse($imageService->isManagedPath('../products/1/00000000-0000-0000-0000-000000000000.jpg'));
        $this->assertFalse($imageService->isManagedPath('products/1/../../evil.jpg'));
        $this->assertFalse($imageService->isManagedPath('products\\1\\00000000-0000-0000-0000-000000000000.jpg'));
    }

    public function test_logs_redact_tokens_secrets_and_pii_and_order_blocks_model_level_physical_delete(): void
    {
        $testLogPath = storage_path('logs/phase4e-audit-test.log');
        File::delete($testLogPath);

        config()->set('logging.channels.audit_test', [
            'driver' => 'single',
            'path' => $testLogPath,
            'level' => 'debug',
            'replace_placeholders' => true,
            'tap' => [CustomizeSanitizedLogger::class],
        ]);

        $rawGuestToken = str_repeat('ab12cd34', 8);
        $rawResetToken = 'reset_secret_token_987654';

        try {
            Log::channel('audit_test')->error(
                "Falha em /pedidos/acompanhar/{$rawGuestToken} e /redefinir-senha/{$rawResetToken} MERCADO_PAGO_ACCESS_TOKEN=APP_USR-SECRET999",
                [
                    'checkout_key' => 'ck_secret_123456',
                    'password' => 'SuperSecreta925!',
                    'customer_phone' => '5511988887777',
                    'customer_email' => 'privado@apratas925.test',
                    'exception' => new RuntimeException("Erro abrindo /pedidos/acompanhar/{$rawGuestToken}"),
                ],
            );

            $logContents = File::get($testLogPath);

            $this->assertStringContainsString('/pedidos/acompanhar/[REDACTED]', $logContents);
            $this->assertStringContainsString('/redefinir-senha/[REDACTED]', $logContents);
            $this->assertStringContainsString('MERCADO_PAGO_ACCESS_TOKEN=[REDACTED]', $logContents);
            $this->assertStringContainsString('[REDACTED_PII]', $logContents);
            $this->assertStringNotContainsString($rawGuestToken, $logContents);
            $this->assertStringNotContainsString($rawResetToken, $logContents);
            $this->assertStringNotContainsString('APP_USR-SECRET999', $logContents);
            $this->assertStringNotContainsString('ck_secret_123456', $logContents);
            $this->assertStringNotContainsString('SuperSecreta925!', $logContents);
            $this->assertStringNotContainsString('5511988887777', $logContents);
            $this->assertStringNotContainsString('privado@apratas925.test', $logContents);
        } finally {
            File::delete($testLogPath);
        }

        // Cabeçalhos sensíveis em rotas de autenticação e redefinição de senha
        $resetPage = $this->get(route('password.reset', ['token' => 'tok-check']));
        $resetPage->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString('no-store', (string) $resetPage->headers->get('Cache-Control'));

        // Bloqueio de exclusão física de Order também na camada Eloquent
        $order = Order::factory()->guest()->create();
        $this->expectException(OrderDomainException::class);
        $order->delete();
    }
}

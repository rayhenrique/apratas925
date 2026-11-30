<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StoreSetting;
use App\Models\User;
use App\View\Composers\StorefrontLayoutComposer;
use Database\Seeders\CatalogDemoSeeder;
use Database\Seeders\StoreSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Phase6MvpHomologationTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $tempFiles = [];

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

    private function createSyntheticStudioImage(string $filename = 'anel-homologacao.png'): UploadedFile
    {
        $tmp = tempnam(sys_get_temp_dir(), 'ap925_6_');
        $this->assertNotFalse($tmp);
        $this->tempFiles[] = $tmp;

        $img = imagecreatetruecolor(400, 500);
        $this->assertInstanceOf(\GdImage::class, $img);
        $bg = imagecolorallocate($img, 246, 245, 241);
        imagefill($img, 0, 0, (int) $bg);
        imagepng($img, $tmp);
        unset($img);

        return new UploadedFile($tmp, $filename, 'image/png', null, true);
    }

    public function test_admin_settings_upsert_and_category_transactions_invalidate_cache_strictly_after_commit_across_all_touchpoints(): void
    {
        $previousCacheStore = config('cache.default');

        try {
            config(['cache.default' => 'file']);
            Cache::store('file')->flush();

            // 1. Aquece o cache vazio antes dos seeders (Query Builder insertOrIgnore / insertGetId)
            $this->get(route('cart.index'))->assertOk();
            $this->assertSame('__empty__', Cache::get(StorefrontLayoutComposer::SETTINGS_CACHE_KEY));
            $this->assertSame([], Cache::get(StorefrontLayoutComposer::CATEGORIES_CACHE_KEY));

            config([
                'store.whatsapp_number' => '5511977776666',
                'store.free_shipping_label' => 'Frete Inicial Homologação',
                'store.seed_demo_catalog' => true,
            ]);

            $this->seed(StoreSettingSeeder::class);
            $this->seed(CatalogDemoSeeder::class);

            // Os seeders com Query Builder invalidaram o cache após commit
            $this->get(route('home'))
                ->assertOk()
                ->assertSee('wa.me/5511977776666', false)
                ->assertSee('Frete Inicial Homologação')
                ->assertSee('Anéis');

            // Aquece explicitamente o cache de categorias via StorefrontLayoutComposer antes do teste de rollback
            $this->get(route('cart.index'))->assertOk()->assertSee('Anéis');

            $product = Product::query()->where('is_active', true)->firstOrFail();
            $variant = ProductVariant::query()
                ->where('product_id', $product->id)
                ->where('stock_quantity', '>', 0)
                ->firstOrFail();

            // 2. Verifica segurança de rollback: mutação revertida NÃO invalida o cache comitado nem polui leitores
            $category = Category::query()->where('slug', 'aneis')->firstOrFail();
            DB::beginTransaction();
            $category->update(['name' => 'Categoria Não Comitada']);
            $cachedBeforeCommit = Cache::get(StorefrontLayoutComposer::CATEGORIES_CACHE_KEY);
            $this->assertIsArray($cachedBeforeCommit);
            $this->assertSame('Anéis', collect($cachedBeforeCommit)->firstWhere('slug', 'aneis')['name'] ?? null);
            DB::rollBack();

            $this->get(route('products.index'))->assertOk()->assertSee('Anéis')->assertDontSee('Categoria Não Comitada');

            // 3. Aquece Catálogo, PDP, Sacola e Checkout com o número antigo (5511977776666)
            $this->get(route('products.show', $product->slug))
                ->assertOk()
                ->assertSee('wa.me/5511977776666', false);

            $this->post(route('cart.items.store'), [
                'product_variant_id' => $variant->id,
                'quantity' => 1,
            ])->assertRedirect(route('cart.index'));

            $this->get(route('checkout.index'))
                ->assertOk()
                ->assertSee('wa.me/5511977776666', false)
                ->assertSee('Frete Inicial Homologação');

            // 4. Admin altera WhatsApp e texto de frete via PUT /admin/configuracoes (DB::table('store_settings')->upsert)
            $admin = User::factory()->admin()->create();
            $this->actingAs($admin)
                ->put(route('admin.settings.update'), [
                    'whatsapp_number' => '+55 (21) 98888-5544',
                    'free_shipping_label' => 'Frete Grátis Expresso Nacional',
                ])
                ->assertRedirect(route('admin.settings.edit'));

            auth()->logout();

            // 5. Reflexo imediato na Home, Catálogo, PDP, Sacola, Checkout e Atendimento pós-pedido
            $this->get(route('home'))
                ->assertOk()
                ->assertSee('wa.me/5521988885544', false)
                ->assertDontSee('wa.me/5511977776666', false)
                ->assertSee('Frete Grátis Expresso Nacional');

            $this->get(route('products.index', ['q' => 'produto-inexistente-xyz']))
                ->assertOk()
                ->assertSee('wa.me/5521988885544', false)
                ->assertSee('Frete Grátis Expresso Nacional');

            $this->get(route('products.show', $product->slug))
                ->assertOk()
                ->assertSee('wa.me/5521988885544', false)
                ->assertSee('Frete Grátis Expresso Nacional');

            $checkoutGet = $this->get(route('checkout.index'));
            $checkoutGet->assertOk()
                ->assertSee('wa.me/5521988885544', false)
                ->assertSee('Frete Grátis Expresso Nacional');

            $checkoutHtml = (string) $checkoutGet->getContent();
            preg_match('/name="checkout_key"\s+value="([^"]+)"/', $checkoutHtml, $keyMatch);
            preg_match('/name="price_snapshot_hash"\s+value="([^"]+)"/', $checkoutHtml, $hashMatch);

            $orderRedirect = $this->post(route('checkout.store'), [
                'checkout_key' => $keyMatch[1],
                'price_snapshot_hash' => $hashMatch[1],
                'confirm_prices' => '1',
                'customer_name' => 'Helena Costa',
                'customer_email' => 'helena.costa@apratas925.test',
                'customer_phone' => '(21) 99777-1234',
                'shipping_zip' => '22041-001',
                'shipping_street' => 'Avenida Atlântica',
                'shipping_number' => '1500',
                'shipping_complement' => 'Apto 402',
                'shipping_neighborhood' => 'Copacabana',
                'shipping_city' => 'Rio de Janeiro',
                'shipping_state' => 'RJ',
            ]);

            $targetLocation = (string) $orderRedirect->headers->get('Location');
            $this->assertStringContainsString('/pedidos/acompanhar/', $targetLocation);

            $this->get($targetLocation)
                ->assertOk()
                ->assertSee('wa.me/5521988885544', false)
                ->assertDontSee('wa.me/5511977776666', false);
        } finally {
            Cache::store('file')->flush();
            config(['cache.default' => $previousCacheStore]);
        }
    }

    public function test_full_e2e_mvp_journey_admin_to_visitor_and_customer_fulfillment_snapshots_idor_and_alpine_escaping(): void
    {
        Storage::fake('public');

        StoreSetting::query()->create([
            'whatsapp_number' => '5511987654321',
            'free_shipping_label' => 'Frete Grátis para Todo o Brasil',
        ]);

        $admin = User::factory()->admin()->create();
        $customerA = User::factory()->customer()->create(['email' => 'cliente.a@apratas925.test']);
        $customerB = User::factory()->customer()->create(['email' => 'cliente.b@apratas925.test']);

        // 1. Admin cadastra categoria, produto (com apóstrofo no nome), imagem, variação e ajusta estoque
        $this->actingAs($admin)->post(route('admin.categories.store'), [
            'name' => 'Coleção Autoral',
            'slug' => 'colecao-autoral',
            'description' => 'Joias autorais em Prata 925.',
            'sort_order' => 1,
            'is_active' => '1',
        ])->assertRedirect();

        $category = Category::query()->where('slug', 'colecao-autoral')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.products.store'), [
            'category_id' => $category->id,
            'name' => "Anel d'Ávila Solitário <925>",
            'slug' => 'anel-davila-solitario-925',
            'short_description' => "Acabamento d'água polido em Prata 925.",
            'description' => 'Peça maciça em Prata 925 legítima.',
            'material_purity' => '925',
            'base_price' => '210.00',
            'is_active' => '1',
            'is_featured' => '1',
        ])->assertRedirect();

        $product = Product::query()->where('slug', 'anel-davila-solitario-925')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.products.images.store', $product), [
            'image' => $this->createSyntheticStudioImage('anel-davila-1.png'),
            'alt_text' => "Vista d'Ávila frontal",
            'is_primary' => '1',
            'sort_order' => 1,
        ])->assertRedirect();

        $this->actingAs($admin)->post(route('admin.products.variants.store', $product), [
            'label' => "Aro 16 d'Ávila",
            'sku' => 'AP-6E2E-16',
            'price_override' => '179.90',
            'stock_quantity' => 2,
            'is_active' => '1',
        ])->assertRedirect();

        $variant = ProductVariant::query()->where('sku', 'AP-6E2E-16')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.products.variants.adjust-stock', [$product, $variant]), [
            'direction' => 'increment',
            'quantity' => 1,
            'reason' => 'Entrada de lote homologação',
        ])->assertRedirect();

        $this->assertSame(3, $variant->fresh()->stock_quantity);

        auth()->logout();

        // 2. Visitante pesquisa, abre PDP (valida escape seguro @js e HTML), adiciona 2 unidades e finaliza via WhatsApp
        $this->get(route('products.index', ['q' => 'Ávila']))
            ->assertOk()
            ->assertSee('R$ 179,90');

        $pdpHtml = (string) $this->get(route('products.show', $product->slug))->assertOk()->getContent();
        $this->assertStringNotContainsString("Anel d'Ávila Solitário <925>", $pdpHtml); // <925> deve estar escapado em HTML/JSON
        $this->assertStringContainsString('\u0027', $pdpHtml); // apóstrofo serializado com segurança via @js

        $this->post(route('cart.items.store'), [
            'product_variant_id' => $variant->id,
            'quantity' => 2,
        ])->assertRedirect(route('cart.index'));

        $this->get(route('cart.index'))
            ->assertOk()
            ->assertSee('R$ 359,80')
            ->assertSee('Frete Grátis (R$ 0,00)');

        $checkoutResponse = $this->get(route('checkout.index'))->assertOk();
        $checkoutHtml = (string) $checkoutResponse->getContent();
        preg_match('/name="checkout_key"\s+value="([^"]+)"/', $checkoutHtml, $keyMatch);
        preg_match('/name="price_snapshot_hash"\s+value="([^"]+)"/', $checkoutHtml, $hashMatch);

        $guestOrderRedirect = $this->post(route('checkout.store'), [
            'checkout_key' => $keyMatch[1],
            'price_snapshot_hash' => $hashMatch[1],
            'confirm_prices' => '1',
            'customer_name' => 'Mariana Vasconcelos',
            'customer_email' => 'mariana.vasconcelos@apratas925.test',
            'customer_phone' => '(11) 98765-1122',
            'shipping_zip' => '01310-100',
            'shipping_street' => 'Rua Segredo Privado',
            'shipping_number' => '999',
            'shipping_complement' => 'Cobertura',
            'shipping_neighborhood' => 'Bela Vista',
            'shipping_city' => 'São Paulo',
            'shipping_state' => 'SP',
            'notes' => 'Entregar na portaria',
        ]);

        $guestTrackingUrl = (string) $guestOrderRedirect->headers->get('Location');
        $this->assertStringContainsString('/pedidos/acompanhar/', $guestTrackingUrl);

        // Estoque reservado imediatamente (3 -> 1) e pedido criado com frete 0.00
        $this->assertSame(1, $variant->fresh()->stock_quantity);
        $guestOrder = Order::query()->latest('id')->firstOrFail();
        $this->assertSame(OrderStatus::AwaitingWhatsApp, $guestOrder->status);
        $this->assertSame('0.00', (string) $guestOrder->shipping_amount);
        $this->assertSame('359.80', (string) $guestOrder->total_amount);

        // 3. Admin altera o preço da variação depois do pedido -> snapshot do pedido permanece imutável (179.90 / 359.80)
        $this->actingAs($admin)->put(route('admin.products.variants.update', [$product, $variant]), [
            'label' => "Aro 16 d'Ávila",
            'sku' => 'AP-6E2E-16',
            'price_override' => '299.90',
            'is_active' => '1',
        ])->assertRedirect();
        auth()->logout();

        $guestTrackingHtml = (string) $this->get($guestTrackingUrl)
            ->assertOk()
            ->assertHeader('Cache-Control', 'max-age=0, must-revalidate, no-cache, no-store, private')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->getContent();

        $matched = preg_match('/https:\/\/wa\.me\/5511987654321\?text=([^"]+)/', $guestTrackingHtml, $waMatch);
        $this->assertSame(1, $matched);
        $decodedWaMessage = rawurldecode(html_entity_decode($waMatch[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $this->assertStringContainsString($guestOrder->order_number, $decodedWaMessage);
        $this->assertStringNotContainsString('Mariana (São Paulo/SP)', $decodedWaMessage);
        $this->assertStringContainsString('R$ 179,90', $decodedWaMessage);
        $this->assertStringContainsString('Total: R$ 359,80', $decodedWaMessage);
        $this->assertStringNotContainsString('Rua Segredo Privado', $decodedWaMessage);
        $this->assertStringNotContainsString('01310-100', $decodedWaMessage);
        $this->assertStringNotContainsString('mariana.vasconcelos', $decodedWaMessage);

        // 4. Admin confirma pagamento (sem nova baixa), registra rastreio, envia, entrega e adiciona nota interna
        $this->actingAs($admin)->post(route('admin.orders.confirm-payment', $guestOrder))->assertRedirect();
        $this->assertSame(1, $variant->fresh()->stock_quantity);

        $this->actingAs($admin)->patch(route('admin.orders.update-tracking', $guestOrder), [
            'tracking_code' => 'BR925HOMOLOGBR',
        ])->assertRedirect();
        $this->actingAs($admin)->patch(route('admin.orders.update-internal-notes', $guestOrder), [
            'internal_notes' => 'Nota estritamente confidencial da equipe interna',
        ])->assertRedirect();
        $this->actingAs($admin)->post(route('admin.orders.mark-shipped', $guestOrder))->assertRedirect();
        $this->actingAs($admin)->post(route('admin.orders.mark-delivered', $guestOrder))->assertRedirect();

        auth()->logout();

        // Visitante vê status Entregue e código de rastreio, mas NUNCA vê notas internas
        $this->get($guestTrackingUrl)
            ->assertOk()
            ->assertSee('Entregue')
            ->assertSee('BR925HOMOLOGBR')
            ->assertDontSee('Nota estritamente confidencial da equipe interna');

        // 5. Cliente A compra a última unidade disponível (1 -> 0); Cliente B não pode acessar pedido de A nem do visitante
        $this->actingAs($customerA)->post(route('cart.items.store'), [
            'product_variant_id' => $variant->id,
            'quantity' => 1,
        ])->assertRedirect(route('cart.index'));

        $custCheckoutHtml = (string) $this->actingAs($customerA)->get(route('checkout.index'))->assertOk()->getContent();
        preg_match('/name="checkout_key"\s+value="([^"]+)"/', $custCheckoutHtml, $cKey);
        preg_match('/name="price_snapshot_hash"\s+value="([^"]+)"/', $custCheckoutHtml, $cHash);

        $this->actingAs($customerA)->post(route('checkout.store'), [
            'checkout_key' => $cKey[1],
            'price_snapshot_hash' => $cHash[1],
            'confirm_prices' => '1',
            'customer_name' => 'Cliente Autenticado A',
            'customer_email' => 'cliente.a@apratas925.test',
            'customer_phone' => '(11) 97777-8899',
            'shipping_zip' => '04538-132',
            'shipping_street' => 'Av. Brigadeiro Faria Lima',
            'shipping_number' => '3477',
            'shipping_neighborhood' => 'Itaim Bibi',
            'shipping_city' => 'São Paulo',
            'shipping_state' => 'SP',
        ])->assertRedirect();

        $this->assertSame(0, $variant->fresh()->stock_quantity);
        $customerOrder = Order::query()->where('user_id', $customerA->id)->firstOrFail();

        $this->actingAs($customerA)->get(route('account.orders.show', $customerOrder))
            ->assertOk()
            ->assertSee($customerOrder->order_number)
            ->assertSee('R$ 299,90');

        // Isolamento estrito IDOR/BOLA e bloqueio administrativo para clientes
        $this->actingAs($customerB)->get(route('account.orders.show', $customerOrder))->assertForbidden();
        $this->actingAs($customerB)->get(route('account.orders.show', $guestOrder))->assertForbidden();
        $this->actingAs($customerB)->get(route('admin.dashboard'))->assertForbidden();

        // 6. Cancelamento restaura estoque exatamente uma vez; revogação do token visitante invalida o link público
        $this->actingAs($admin)->post(route('admin.orders.cancel', $customerOrder), [
            'reason' => 'Solicitação do cliente antes do pagamento',
        ])->assertRedirect();
        $this->assertSame(1, $variant->fresh()->stock_quantity);

        $this->actingAs($admin)->post(route('admin.orders.cancel', $customerOrder), [
            'reason' => 'Tentativa duplicada de cancelamento',
        ])->assertRedirect();
        $this->assertSame(1, $variant->fresh()->stock_quantity);

        $this->actingAs($admin)->post(route('admin.orders.revoke-guest-token', $guestOrder))->assertRedirect();
        auth()->logout();

        $this->get($guestTrackingUrl)->assertNotFound();
    }
}

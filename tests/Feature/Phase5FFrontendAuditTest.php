<?php

namespace Tests\Feature;

use App\Enums\CheckoutChannel;
use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\StoreSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Phase5FFrontendAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_price_sorting_matches_effective_minimum_displayed_card_price(): void
    {
        $category = Category::factory()->create(['name' => 'Anéis', 'slug' => 'aneis', 'is_active' => true]);

        // Produto A: variante esgotada mais barata (90.00) deve ser ignorada em favor da variante em estoque (210.00)
        $productOutStockCheap = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Anel Esgotado Barato',
            'slug' => 'anel-esgotado-barato',
            'base_price' => '250.00',
            'is_active' => true,
        ]);
        ProductVariant::factory()->create([
            'product_id' => $productOutStockCheap->id,
            'label' => 'Tam 14',
            'sku' => 'AP-5F-A1',
            'price_override' => '90.00',
            'stock_quantity' => 0,
            'is_active' => true,
        ]);
        ProductVariant::factory()->create([
            'product_id' => $productOutStockCheap->id,
            'label' => 'Tam 16',
            'sku' => 'AP-5F-A2',
            'price_override' => '210.00',
            'stock_quantity' => 4,
            'is_active' => true,
        ]);

        // Produto B: price_override = 0.00 em estoque deve ser preservado como 0.00 (não cair para base_price 180.00)
        $productZeroOverride = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Berloque Cortesia',
            'slug' => 'berloque-cortesia',
            'base_price' => '180.00',
            'is_active' => true,
        ]);
        ProductVariant::factory()->create([
            'product_id' => $productZeroOverride->id,
            'label' => 'Único',
            'sku' => 'AP-5F-B1',
            'price_override' => '0.00',
            'stock_quantity' => 2,
            'is_active' => true,
        ]);

        // Produto C: todas as variantes ativas esgotadas -> usa menor preço efetivo das ativas (140.00)
        $productAllSoldOut = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Colar Esgotado',
            'slug' => 'colar-esgotado',
            'base_price' => '300.00',
            'is_active' => true,
        ]);
        ProductVariant::factory()->create([
            'product_id' => $productAllSoldOut->id,
            'label' => '45cm',
            'sku' => 'AP-5F-C1',
            'price_override' => '140.00',
            'stock_quantity' => 0,
            'is_active' => true,
        ]);
        ProductVariant::factory()->create([
            'product_id' => $productAllSoldOut->id,
            'label' => '50cm',
            'sku' => 'AP-5F-C2',
            'price_override' => '160.00',
            'stock_quantity' => 0,
            'is_active' => true,
        ]);

        // Produto D: sem variantes ativas -> fallback para base_price (175.00), ignorando variante inativa (50.00)
        $productBaseFallback = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Pulseira Base',
            'slug' => 'pulseira-base',
            'base_price' => '175.00',
            'is_active' => true,
        ]);
        ProductVariant::factory()->create([
            'product_id' => $productBaseFallback->id,
            'label' => '18cm Inativa',
            'sku' => 'AP-5F-D1',
            'price_override' => '50.00',
            'stock_quantity' => 5,
            'is_active' => false,
        ]);

        $ascResponse = $this->get(route('products.index', ['ordenar' => 'menor_preco']));
        $ascResponse->assertOk()
            ->assertSeeInOrder([
                'Berloque Cortesia',
                'R$ 0,00',
                'Colar Esgotado',
                'R$ 140,00',
                'Pulseira Base',
                'R$ 175,00',
                'Anel Esgotado Barato',
                'R$ 210,00',
            ]);

        $descResponse = $this->get(route('products.index', ['ordenar' => 'maior_preco']));
        $descResponse->assertOk()
            ->assertSeeInOrder([
                'Anel Esgotado Barato',
                'Pulseira Base',
                'Colar Esgotado',
                'Berloque Cortesia',
            ]);
    }

    public function test_storefront_layout_composer_eliminates_duplicate_queries_preserves_cart_nav_and_invalidates_cache(): void
    {
        Cache::flush();

        $catRing = Category::factory()->create(['name' => 'Anéis Reais', 'slug' => 'aneis-reais', 'is_active' => true]);
        $catChain = Category::factory()->create(['name' => 'Correntes Reais', 'slug' => 'correntes-reais', 'is_active' => true]);
        $settings = StoreSetting::query()->create([
            'whatsapp_number' => '5511988887777',
            'free_shipping_label' => 'Frete Grátis Inicial 5F',
        ]);

        $product = Product::factory()->create([
            'category_id' => $catRing->id,
            'name' => 'Anel Solitário 5F',
            'slug' => 'anel-solitario-5f',
            'base_price' => '199.90',
            'is_active' => true,
            'is_featured' => true,
        ]);
        ProductImage::factory()->create([
            'product_id' => $product->id,
            'path' => 'products/anel-5f.jpg',
            'is_primary' => true,
        ]);
        ProductVariant::factory()->create([
            'product_id' => $product->id,
            'label' => 'Tam 16',
            'sku' => 'AP-5F-SOL-16',
            'stock_quantity' => 5,
            'is_active' => true,
        ]);

        // Cold cache na Home: categories consultada exatamente 1 vez (não duplicada entre Controller e Composer)
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Anéis Reais')
            ->assertSee('Correntes Reais')
            ->assertSee('Frete Grátis Inicial 5F');
        $homeColdQueries = collect(DB::getQueryLog())->pluck('query');
        $categoriesColdCount = $homeColdQueries->filter(fn (string $sql): bool => str_contains($sql, 'categories'))->count();
        $this->assertSame(1, $categoriesColdCount);

        // 1º acesso ao PDP (popula cache de active_categories): 1 query em categories (antes eram 3) e 1 em product_images
        DB::flushQueryLog();
        $this->get(route('products.show', $product->slug))
            ->assertOk()
            ->assertSee('Anel Solitário 5F')
            ->assertSee('Anéis Reais');
        $pdpColdQueries = collect(DB::getQueryLog())->pluck('query');
        $this->assertSame(1, $pdpColdQueries->filter(fn (string $sql): bool => str_contains($sql, 'categories'))->count());
        $this->assertSame(1, $pdpColdQueries->filter(fn (string $sql): bool => str_contains($sql, 'product_images'))->count());

        // 2º acesso ao PDP (warm cache): 0 queries em categories
        DB::flushQueryLog();
        $this->get(route('products.show', $product->slug))->assertOk();
        $pdpWarmQueries = collect(DB::getQueryLog())->pluck('query');
        $this->assertSame(0, $pdpWarmQueries->filter(fn (string $sql): bool => str_contains($sql, 'categories'))->count());

        // Sacola e Minha Conta mantêm navegação completa de categorias
        $this->get(route('cart.index'))
            ->assertOk()
            ->assertSee('Anéis Reais')
            ->assertSee('Correntes Reais');

        $customer = User::factory()->customer()->create();
        $this->actingAs($customer)
            ->get(route('account.orders.index'))
            ->assertOk()
            ->assertSee('Anéis Reais')
            ->assertSee('Correntes Reais');

        // Invalidação automática de cache ao atualizar Category ou StoreSetting
        $catRing->update(['name' => 'Anéis Esculturais']);
        $settings->update(['free_shipping_label' => 'Frete Grátis Atualizado 5F']);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Anéis Esculturais')
            ->assertSee('Frete Grátis Atualizado 5F');

        // Driver serializado (file) com serializable_classes=false do Laravel 13 não pode gerar __PHP_Incomplete_Class
        $previousCacheStore = config('cache.default');
        try {
            config(['cache.default' => 'file']);
            Cache::store('file')->flush();

            $this->get(route('products.show', $product->slug))->assertOk()->assertSee('Anéis Esculturais');
            // 2ª requisição lê do cache serializado em disco
            $this->get(route('products.show', $product->slug))->assertOk()->assertSee('Anéis Esculturais');
            $this->get(route('products.index'))->assertOk()->assertSee('Anéis Esculturais');
        } finally {
            Cache::store('file')->flush();
            config(['cache.default' => $previousCacheStore]);
        }
    }

    public function test_admin_orders_present_expired_reservations_and_expired_guest_tokens_clearly(): void
    {
        $admin = User::factory()->admin()->create();
        $rawSecretToken = 'guest-secret-token-5f-expired';
        $secretHash = hash('sha256', $rawSecretToken);

        $expiredOrder = Order::factory()->create([
            'order_number' => 'AP-2026-5FEXP1',
            'user_id' => null,
            'status' => OrderStatus::AwaitingWhatsApp,
            'checkout_channel' => CheckoutChannel::WhatsApp,
            'stock_reserved_at' => now()->subHours(26),
            'reserved_until' => now()->subHours(2),
        ]);
        $expiredOrder->forceFill([
            'guest_token_hash' => $secretHash,
            'guest_token_expires_at' => now()->subMinutes(45),
        ])->save();

        $this->actingAs($admin)
            ->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSee('AP-2026-5FEXP1')
            ->assertSee('Reserva vencida');

        $this->actingAs($admin)
            ->get(route('admin.orders.show', $expiredOrder))
            ->assertOk()
            ->assertSee('Reserva de estoque vencida')
            ->assertSee('Reserva vencida — confirmação bloqueada')
            ->assertSee('Expirado')
            ->assertDontSee('Revogar Link de Acompanhamento Visitante')
            ->assertDontSee($secretHash)
            ->assertDontSee($rawSecretToken);
    }

    public function test_seo_sitemap_robots_canonical_json_ld_and_sensitive_pages_privacy(): void
    {
        $robotsTxt = file_get_contents(public_path('robots.txt'));
        $this->assertIsString($robotsTxt);
        $this->assertStringContainsString('Disallow: /admin', $robotsTxt);
        $this->assertStringContainsString('Disallow: /checkout', $robotsTxt);
        $this->assertStringContainsString('Disallow: /carrinho', $robotsTxt);
        $this->assertStringContainsString('Sitemap: https://apratas925.com/sitemap.xml', $robotsTxt);

        $activeCategory = Category::factory()->create(['name' => 'Brincos', 'slug' => 'brincos', 'is_active' => true]);
        $inactiveCategory = Category::factory()->create(['name' => 'Ocultos', 'slug' => 'ocultos', 'is_active' => false]);

        $activeProduct = Product::factory()->create([
            'category_id' => $activeCategory->id,
            'name' => 'Brinco Gota Prata 925',
            'slug' => 'brinco-gota-prata-925',
            'short_description' => 'Brinco minimalista em Prata 925.',
            'base_price' => '159.00',
            'is_active' => true,
        ]);
        ProductVariant::factory()->create([
            'product_id' => $activeProduct->id,
            'label' => 'Par Padrão',
            'sku' => 'AP-BR-GOTA-1',
            'price_override' => '149.90',
            'stock_quantity' => 3,
            'is_active' => true,
        ]);
        ProductVariant::factory()->create([
            'product_id' => $activeProduct->id,
            'label' => 'Par Maior',
            'sku' => 'AP-BR-GOTA-2',
            'price_override' => '179.90',
            'stock_quantity' => 0,
            'is_active' => true,
        ]);

        $inactiveProduct = Product::factory()->create([
            'category_id' => $activeCategory->id,
            'slug' => 'brinco-inativo',
            'is_active' => false,
        ]);
        $deletedProduct = Product::factory()->create([
            'category_id' => $activeCategory->id,
            'slug' => 'brinco-deletado',
            'is_active' => true,
        ]);
        $deletedProduct->delete();

        // Sitemap XML inclui apenas rotas públicas indexáveis e ativos não deletados
        $sitemap = $this->get(route('sitemap'));
        $sitemap->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertSee(route('home'), false)
            ->assertSee(route('products.index'), false)
            ->assertSee(route('products.index', ['categoria' => $activeCategory->slug]), false)
            ->assertSee(route('products.show', $activeProduct->slug), false)
            ->assertDontSee($inactiveCategory->slug)
            ->assertDontSee($inactiveProduct->slug)
            ->assertDontSee($deletedProduct->slug)
            ->assertDontSee('/admin')
            ->assertDontSee('/checkout')
            ->assertDontSee('/carrinho');

        // Home possui canonical e JSON-LD válido sem aggregateRating inventado
        $homeHtml = $this->get(route('home'))->assertOk()->getContent();
        $this->assertIsString($homeHtml);
        $this->assertStringContainsString('<link rel="canonical" href="'.route('home').'">', $homeHtml);
        $this->assertMatchesRegularExpression('/<script type="application\/ld\+json">(.+?)<\/script>/s', $homeHtml);
        preg_match('/<script type="application\/ld\+json">(.+?)<\/script>/s', $homeHtml, $homeLdMatch);
        $homeLd = json_decode($homeLdMatch[1], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('OnlineStore', $homeLd['@graph'][0]['@type']);
        $this->assertSame('WebSite', $homeLd['@graph'][1]['@type']);
        $this->assertStringNotContainsString('aggregateRating', $homeHtml);

        // PDP sem imagem: JSON-LD Product válido, sem chave image inventada e sem aggregateRating
        $pdpHtmlWithoutImage = $this->get(route('products.show', $activeProduct->slug))->assertOk()->getContent();
        $this->assertIsString($pdpHtmlWithoutImage);
        $this->assertStringContainsString('<link rel="canonical" href="'.route('products.show', $activeProduct->slug).'">', $pdpHtmlWithoutImage);
        $this->assertStringContainsString('<meta property="og:type" content="product">', $pdpHtmlWithoutImage);
        $this->assertStringNotContainsString('property="og:image"', $pdpHtmlWithoutImage);
        preg_match('/<script type="application\/ld\+json">(.+?)<\/script>/s', $pdpHtmlWithoutImage, $pdpLdMatch);
        $pdpLd = json_decode($pdpLdMatch[1], true, 512, JSON_THROW_ON_ERROR);
        $productNode = $pdpLd['@graph'][0];
        $this->assertSame('Product', $productNode['@type']);
        $this->assertArrayNotHasKey('image', $productNode);
        $this->assertArrayNotHasKey('aggregateRating', $productNode);
        $this->assertArrayNotHasKey('review', $productNode);
        $this->assertCount(2, $productNode['offers']);
        $this->assertSame('149.90', $productNode['offers'][0]['price']);
        $this->assertSame('https://schema.org/InStock', $productNode['offers'][0]['availability']);
        $this->assertSame('179.90', $productNode['offers'][1]['price']);
        $this->assertSame('https://schema.org/OutOfStock', $productNode['offers'][1]['availability']);

        // PDP com imagem cadastrada inclui og:image e image no JSON-LD
        ProductImage::factory()->create([
            'product_id' => $activeProduct->id,
            'path' => 'products/brinco-gota.webp',
            'is_primary' => true,
        ]);
        $pdpHtmlWithImage = $this->get(route('products.show', $activeProduct->slug))->assertOk()->getContent();
        $this->assertIsString($pdpHtmlWithImage);
        $this->assertStringContainsString('property="og:image"', $pdpHtmlWithImage);
        preg_match('/<script type="application\/ld\+json">(.+?)<\/script>/s', $pdpHtmlWithImage, $pdpImgLdMatch);
        $pdpImgLd = json_decode($pdpImgLdMatch[1], true, 512, JSON_THROW_ON_ERROR);
        $this->assertNotEmpty($pdpImgLd['@graph'][0]['image']);

        // Busca e ordenação no catálogo aplicam noindex, follow e canonical limpo
        $this->get(route('products.index', ['q' => 'gota']))
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex, follow">', false)
            ->assertSee('<link rel="canonical" href="'.route('products.index').'">', false);

        // Páginas sensíveis aplicam noindex, nofollow + no-referrer + zero canonical/OG/JSON-LD
        foreach ([route('cart.index'), route('login'), route('register')] as $sensitiveUrl) {
            $this->get($sensitiveUrl)
                ->assertOk()
                ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
                ->assertSee('<meta name="referrer" content="no-referrer">', false)
                ->assertDontSee('rel="canonical"', false)
                ->assertDontSee('application/ld+json', false)
                ->assertDontSee('property="og:title"', false);
        }
    }

    public function test_vite_manifest_splits_gsap_animations_and_transactional_views_do_not_trigger_gsap(): void
    {
        $manifestPath = public_path('build/manifest.json');
        $this->assertFileExists($manifestPath);

        /** @var array<string, array<string, mixed>> $manifest */
        $manifest = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
        $this->assertArrayHasKey('resources/js/app.js', $manifest);

        $appEntry = $manifest['resources/js/app.js'];
        $this->assertNotEmpty($appEntry['dynamicImports'] ?? []);
        $this->assertContains('resources/js/animations.js', $appEntry['dynamicImports']);

        $appBundlePath = public_path('build/'.$appEntry['file']);
        $this->assertFileExists($appBundlePath);
        $this->assertLessThan(90000, filesize($appBundlePath));

        // Páginas transacionais/autenticação/admin não possuem elementos [data-anim]
        $this->get(route('cart.index'))->assertOk()->assertDontSee('data-anim=', false);
        $this->get(route('login'))->assertOk()->assertDontSee('data-anim=', false);
        $this->get(route('register'))->assertOk()->assertDontSee('data-anim=', false);
    }
}

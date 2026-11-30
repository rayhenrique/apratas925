<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\StoreSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class Phase5BEditorialHomeTest extends TestCase
{
    use RefreshDatabase;

    public function test_editorial_home_renders_all_seven_sections_with_real_data_and_respects_feature_flags(): void
    {
        config([
            'store.checkout.whatsapp_enabled' => true,
            'store.checkout.mercado_pago_enabled' => false,
        ]);

        StoreSetting::query()->create([
            'whatsapp_number' => '5511988887777',
            'free_shipping_label' => 'Frete Grátis para Todo o Brasil',
        ]);

        $rings = Category::query()->create([
            'name' => 'Anéis',
            'slug' => 'aneis',
            'description' => 'Anéis autorais em Prata 925.',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $chains = Category::query()->create([
            'name' => 'Correntes',
            'slug' => 'correntes',
            'description' => 'Correntes venezianas em Prata 925.',
            'is_active' => true,
            'sort_order' => 2,
        ]);

        $heroFeatured = Product::query()->create([
            'category_id' => $rings->id,
            'name' => 'Anel Solitário Minimal',
            'slug' => 'anel-solitario-minimal',
            'description' => 'Acabamento polido em Prata 925.',
            'base_price' => '189.90',
            'is_featured' => true,
            'is_active' => true,
        ]);

        ProductImage::query()->create([
            'product_id' => $heroFeatured->id,
            'path' => 'products/anel-solitario-minimal.jpg',
            'alt_text' => 'Anel Solitário Minimal em Prata 925',
            'is_primary' => true,
            'sort_order' => 1,
        ]);

        $variant16 = ProductVariant::query()->create([
            'product_id' => $heroFeatured->id,
            'label' => 'Aro 16',
            'sku' => 'ANL-MIN-16',
            'price_override' => null,
            'stock_quantity' => 4,
            'is_active' => true,
        ]);

        ProductVariant::query()->create([
            'product_id' => $heroFeatured->id,
            'label' => 'Aro 18',
            'sku' => 'ANL-MIN-18',
            'price_override' => '219.90',
            'stock_quantity' => 2,
            'is_active' => true,
        ]);

        $soldOutFeatured = Product::query()->create([
            'category_id' => $chains->id,
            'name' => 'Corrente Veneziana 45cm',
            'slug' => 'corrente-veneziana-45cm',
            'description' => 'Malha clássica em Prata 925.',
            'base_price' => '149.00',
            'is_featured' => true,
            'is_active' => true,
        ]);

        ProductVariant::query()->create([
            'product_id' => $soldOutFeatured->id,
            'label' => '45cm',
            'sku' => 'COR-VEN-45',
            'price_override' => null,
            'stock_quantity' => 0,
            'is_active' => true,
        ]);

        $this->post(route('cart.items.store'), [
            'product_variant_id' => $variant16->id,
            'quantity' => 1,
        ])->assertRedirect(route('cart.index'));

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->get(route('home'));

        $queriesCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $response->assertOk();
        $response->assertViewHasAll([
            'categories',
            'featuredProducts',
            'heroProduct',
            'storeSettings',
            'cartSummary',
            'whatsappConciergeUrl',
            'mercadoPagoEnabled',
        ]);

        // 1. Announcement bar & Sticky Header + Quick Search + Cart Drawer
        $response->assertSee('Frete Grátis para Todo o Brasil');
        $response->assertSee('Prata 925 Legítima');
        $response->assertSee('A. Pratas 925');
        $response->assertSee('Encontre sua joia em Prata 925');
        $response->assertSee('Sua Sacola');
        $response->assertSee('R$ 189,90');
        $response->assertSee('R$ 0,00');
        $response->assertSee(route('checkout.index'), false);
        $response->assertSee(route('cart.index'), false);

        // 2. Hero + Categories + Featured Product Cards (photo & fallback + price range + out of stock)
        $response->assertSee('id="hero-heading"', false);
        $response->assertSee('id="categories-heading"', false);
        $response->assertSee('id="featured-heading"', false);
        $response->assertSee('Anéis');
        $response->assertSee('Correntes');
        $response->assertSee('Anel Solitário Minimal');
        $response->assertDontSee('Corrente Veneziana 45cm');
        $response->assertViewHas('heroProduct', fn (Product $product): bool => $product->is($heroFeatured));
        $response->assertViewHas('featuredProducts', fn ($products): bool => $products->isEmpty());
        $response->assertSee('/storage/products/anel-solitario-minimal.jpg', false);
        $response->assertSee('A.925');

        // 3. Brand Pillars, Concierge WhatsApp & Footer
        $response->assertSee('id="pillars-heading"', false);
        $response->assertSee('Finalização via WhatsApp');
        $pillars = Str::between($response->getContent(), '<section aria-labelledby="pillars-heading"', '</section>');
        $this->assertSame(3, preg_match_all('/<svg width="18" height="18"[^>]*aria-hidden="true"/', $pillars));
        $response->assertSee('id="concierge-heading"', false);
        $response->assertSee('https://wa.me/5511988887777', false);
        $response->assertSee('Todos os direitos reservados');

        // Feature flag: Mercado Pago disabled => zero promises or payment method claims
        $response->assertDontSee('Mercado Pago');
        $response->assertDontSee('PIX');
        $response->assertDontSee('Cartão de Crédito');

        $this->assertLessThanOrEqual(10, $queriesCount, 'A Home editorial deve evitar consultas N+1.');
    }

    public function test_editorial_home_handles_worst_case_break_ui_data_safely_and_without_n_plus_one(): void
    {
        StoreSetting::query()->create([
            'whatsapp_number' => '5511999998888',
            'free_shipping_label' => 'Frete Grátis Nacional Sem Valor Mínimo Para Todo O Território Brasileiro',
        ]);

        $longCategory = Category::query()->create([
            'name' => 'Coleção Extraordinariamente Longa De Joias Autorais Em Prata 925 Polida À Mão',
            'slug' => 'colecao-extraordinariamente-longa',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $shortCategory = Category::query()->create([
            'name' => 'A',
            'slug' => 'a',
            'is_active' => true,
            'sort_order' => 2,
        ]);

        $xssProduct = Product::query()->create([
            'category_id' => $longCategory->id,
            'name' => 'Anel <script>alert("xss")</script> Extraordinariamente Extenso Com Acabamento Escovado Artesanal 925',
            'slug' => 'anel-extenso-escovado',
            'base_price' => '999999.99',
            'is_featured' => true,
            'is_active' => true,
        ]);

        ProductVariant::query()->create([
            'product_id' => $xssProduct->id,
            'label' => 'Aro-16-Super-Longo-Sem-Quebra-De-Palavra',
            'sku' => 'ANL-EXT-01',
            'price_override' => '999999.99',
            'stock_quantity' => 9999,
            'is_active' => true,
        ]);

        $minimalProduct = Product::query()->create([
            'category_id' => $shortCategory->id,
            'name' => 'X',
            'slug' => 'x',
            'base_price' => '0.00',
            'is_featured' => true,
            'is_active' => true,
        ]);

        ProductVariant::query()->create([
            'product_id' => $minimalProduct->id,
            'label' => 'Único',
            'sku' => 'X-01',
            'price_override' => '0.00',
            'stock_quantity' => 0,
            'is_active' => true,
        ]);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->get(route('home'));

        $queriesCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $response->assertOk();
        $response->assertDontSee('<script>alert("xss")</script>', false);
        $response->assertSee('R$ 999.999,99');
        $response->assertDontSee('Esgotado');
        $this->assertLessThanOrEqual(10, $queriesCount);
    }

    public function test_editorial_home_renders_clean_empty_states_without_categories_or_featured_products(): void
    {
        $response = $this->get(route('home'));

        $response->assertOk();
        $response->assertSee('Prata 925. Para todos os dias.');
        $response->assertSee('No momento, não há outras joias em destaque.');
        $response->assertSee('monograma-escuro.webp');
        $response->assertSee(route('products.index'), false);
    }

    public function test_collection_cover_can_be_uploaded_replaced_and_removed_and_rejects_invalid_files(): void
    {
        $disk = Storage::fake('public');
        $admin = User::factory()->admin()->create();
        $fields = ['name' => 'Brincos', 'slug' => 'brincos', 'is_active' => '1', 'sort_order' => '1'];

        $this->actingAs($admin)->post(route('admin.categories.store'), $fields + [
            'cover' => UploadedFile::fake()->createWithContent('falsa.webp', 'arquivo inválido'),
        ])->assertSessionHasErrors('cover');
        $this->assertDatabaseMissing('categories', ['slug' => 'brincos']);

        $this->post(route('admin.categories.store'), $fields + [
            'cover' => UploadedFile::fake()->image('capa.png', 180, 145),
        ])->assertSessionHasNoErrors();
        $category = Category::query()->where('slug', 'brincos')->firstOrFail();
        $oldCover = $category->cover_path;
        $disk->assertExists($oldCover);
        $this->assertSame(IMAGETYPE_WEBP, getimagesizefromstring($disk->get($oldCover))[2]);
        $this->get(route('home'))->assertSee($category->coverUrl(), false);

        $this->put(route('admin.categories.update', $category), $fields + [
            'cover' => UploadedFile::fake()->image('substituta.jpg', 200, 180),
        ])->assertSessionHasNoErrors();
        $category->refresh();
        $this->assertNotSame($oldCover, $category->cover_path);
        $disk->assertExists($category->cover_path);
        $disk->assertMissing($oldCover);

        $newCover = $category->cover_path;
        $this->put(route('admin.categories.update', $category), $fields + ['remove_cover' => '1'])->assertSessionHasNoErrors();
        $this->assertNull($category->fresh()->cover_path);
        $disk->assertMissing($newCover);
    }

    public function test_editorial_home_hides_whatsapp_links_when_whatsapp_checkout_is_disabled(): void
    {
        config([
            'store.checkout.whatsapp_enabled' => false,
            'store.checkout.mercado_pago_enabled' => false,
        ]);

        StoreSetting::query()->create([
            'whatsapp_number' => '5511988887777',
            'free_shipping_label' => 'Frete Grátis para Todo o Brasil',
        ]);

        $response = $this->get(route('home'));

        $response->assertOk();
        $response->assertDontSee('https://wa.me/', false);
        $response->assertSee('Conhecer as joias');
    }

    public function test_editorial_home_preserves_progressive_enhancement_and_motion_accessibility_contracts(): void
    {
        $response = $this->get(route('home'));

        $response->assertOk();
        $response->assertSee('href="#main-content"', false);
        $response->assertSee('<noscript>', false);
        $response->assertSee('action="'.route('products.index').'"', false);
        $response->assertSee('name="q"', false);
        $response->assertSee('viewport-fit=cover', false);

        $animationsJs = file_get_contents(resource_path('js/animations.js'));
        $appCss = file_get_contents(resource_path('css/app.css'));

        $this->assertIsString($animationsJs);
        $this->assertIsString($appCss);
        $this->assertStringContainsString('prefers-reduced-motion: reduce', $animationsJs);
        $this->assertStringContainsString('ScrollTrigger', $animationsJs);
        $this->assertStringNotContainsString('pin:', $animationsJs);
        $this->assertStringNotContainsString('ScrollSmoother', $animationsJs);
        $this->assertStringContainsString('--ease-drawer', $appCss);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\CartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Phase4ACatalogAndCartTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_prepares_expected_data_excludes_inactive_and_soft_deleted_and_avoids_n_plus_one(): void
    {
        StoreSetting::factory()->create([
            'whatsapp_number' => '5511977776666',
            'free_shipping_label' => 'Frete Grátis Nacional',
        ]);

        $activeCat = Category::factory()->create(['name' => 'Anéis', 'slug' => 'aneis', 'sort_order' => 1]);
        $inactiveCat = Category::factory()->inactive()->create(['name' => 'Inativa']);
        $deletedCat = Category::factory()->create(['name' => 'Deletada']);
        $deletedCat->delete();

        $featuredAvailable = Product::factory()->featured()->for($activeCat)->create([
            'name' => 'Anel Destaque Disponível',
            'slug' => 'anel-destaque-disponivel',
        ]);
        ProductVariant::factory()->for($featuredAvailable)->create(['stock_quantity' => 5]);
        ProductImage::factory()->primary()->for($featuredAvailable)->create();

        $featuredOutOfStock = Product::factory()->featured()->for($activeCat)->create([
            'name' => 'Anel Destaque Esgotado',
            'slug' => 'anel-destaque-esgotado',
        ]);
        ProductVariant::factory()->for($featuredOutOfStock)->outOfStock()->create();

        // Não deve aparecer na Home
        Product::factory()->featured()->inactive()->for($activeCat)->create(['name' => 'Destaque Inativo']);
        Product::factory()->featured()->for($inactiveCat)->create(['name' => 'Destaque Cat Inativa']);
        $deletedFeatured = Product::factory()->featured()->for($activeCat)->create(['name' => 'Destaque Deletado']);
        $deletedFeatured->delete();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->get(route('home'));
        $queriesCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $response->assertOk()
            ->assertViewHasAll(['categories', 'featuredProducts', 'storeSettings', 'cartSummary'])
            ->assertSee('Frete Grátis Nacional')
            ->assertSee('Anéis')
            ->assertSee('Anel Destaque Disponível')
            ->assertSee('Anel Destaque Esgotado')
            ->assertSee('Esgotado')
            ->assertDontSee('Inativa')
            ->assertDontSee('Deletada')
            ->assertDontSee('Destaque Inativo')
            ->assertDontSee('Destaque Cat Inativa')
            ->assertDontSee('Destaque Deletado');

        $this->assertLessThanOrEqual(10, $queriesCount);
    }

    public function test_catalog_supports_search_category_filter_deterministic_sorting_pagination_and_excludes_unavailable(): void
    {
        $rings = Category::factory()->create(['name' => 'Anéis', 'slug' => 'aneis', 'sort_order' => 1]);
        $chains = Category::factory()->create(['name' => 'Correntes', 'slug' => 'correntes', 'sort_order' => 2]);
        $inactiveCat = Category::factory()->inactive()->create(['name' => 'Oculta', 'slug' => 'oculta']);

        $p1 = Product::factory()->for($rings)->create([
            'name' => 'Anel Solitário 100% Prata',
            'slug' => 'anel-solitario-100-prata',
            'base_price' => '199.90',
        ]);
        ProductVariant::factory()->for($p1)->create(['sku' => 'SKU-ANEL-100', 'stock_quantity' => 4]);

        $p2 = Product::factory()->for($chains)->create([
            'name' => 'Corrente Veneziana Clássica',
            'slug' => 'corrente-veneziana-classica',
            'base_price' => '99.90',
        ]);
        ProductVariant::factory()->for($p2)->outOfStock()->create(['sku' => 'SKU-COR-001']);

        // Inativos / deletados nunca aparecem
        Product::factory()->inactive()->for($rings)->create(['name' => 'Anel Inativo Oculto']);
        Product::factory()->for($inactiveCat)->create(['name' => 'Anel Categoria Inativa']);
        $softDeleted = Product::factory()->for($rings)->create(['name' => 'Anel Deletado Oculto']);
        $softDeleted->delete();

        // Busca com wildcard % literal não deve casar com tudo
        $this->get(route('products.index', ['q' => '100%']))
            ->assertOk()
            ->assertSee('Anel Solitário 100% Prata')
            ->assertDontSee('Corrente Veneziana Clássica')
            ->assertDontSee('Anel Inativo Oculto')
            ->assertDontSee('Anel Categoria Inativa')
            ->assertDontSee('Anel Deletado Oculto');

        // Busca por SKU de variação ativa
        $this->get(route('products.index', ['q' => 'SKU-COR-001']))
            ->assertOk()
            ->assertSee('Corrente Veneziana Clássica')
            ->assertSee('Esgotado')
            ->assertDontSee('Anel Solitário 100% Prata');

        // Filtro por categoria + ordenação menor preço
        $this->get(route('products.index', ['categoria' => 'aneis', 'ordenar' => 'menor_preco']))
            ->assertOk()
            ->assertSee('Anel Solitário 100% Prata')
            ->assertDontSee('Corrente Veneziana Clássica');

        // Paginação (12 por página)
        for ($i = 1; $i <= 13; $i++) {
            $extra = Product::factory()->for($rings)->create([
                'name' => sprintf('Anel Extra %02d', $i),
                'slug' => "anel-extra-{$i}",
            ]);
            ProductVariant::factory()->for($extra)->create();
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $page1 = $this->get(route('products.index', ['ordenar' => 'nome']));
        $catalogQueries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $page1->assertOk();
        $this->assertCount(12, $page1->viewData('products')->items());
        $this->get(route('products.index', ['ordenar' => 'nome', 'page' => 2]))
            ->assertOk();

        $this->assertLessThanOrEqual(12, $catalogQueries);
    }

    public function test_product_detail_by_slug_shows_active_product_including_out_of_stock_and_404_for_inactive_or_deleted(): void
    {
        $activeCat = Category::factory()->create(['slug' => 'brincos']);
        $inactiveCat = Category::factory()->inactive()->create(['slug' => 'cat-off']);

        $activeProduct = Product::factory()->for($activeCat)->create([
            'name' => 'Brinco Prata Gota',
            'slug' => 'brinco-prata-gota',
        ]);
        ProductVariant::factory()->for($activeProduct)->outOfStock()->create(['label' => 'Único']);

        $inactiveProduct = Product::factory()->inactive()->for($activeCat)->create(['slug' => 'brinco-inativo']);
        $catInactiveProduct = Product::factory()->for($inactiveCat)->create(['slug' => 'brinco-cat-inativa']);
        $deletedProduct = Product::factory()->for($activeCat)->create(['slug' => 'brinco-deletado']);
        $deletedProduct->delete();

        $this->get(route('products.show', $activeProduct->slug))
            ->assertOk()
            ->assertSee('Brinco Prata Gota')
            ->assertSee('Produto esgotado no momento.');

        $this->get(route('products.show', $inactiveProduct->slug))->assertNotFound();
        $this->get(route('products.show', $catInactiveProduct->slug))->assertNotFound();
        $this->get(route('products.show', $deletedProduct->slug))->assertNotFound();
    }

    public function test_cart_supports_guest_and_authenticated_add_update_remove_clear_and_ignores_client_price_manipulation(): void
    {
        $category = Category::factory()->create();
        $product = Product::factory()->for($category)->create(['base_price' => '19.99']);
        $variant = ProductVariant::factory()->for($product)->create([
            'price_override' => null,
            'stock_quantity' => 5,
        ]);

        // Visitante adiciona manipulando preço e frete no payload (devem ser ignorados)
        $this->post(route('cart.items.store'), [
            'product_variant_id' => $variant->id,
            'quantity' => 2,
            'unit_price' => '0.01',
            'shipping_amount' => '99.00',
            'total_amount' => '0.02',
        ])->assertRedirect(route('cart.index'));

        // Soma mais 1 unidade (quantidade acumulada = 3; 19.99 * 3 = 59.97 sem float)
        $this->post(route('cart.items.store'), [
            'product_variant_id' => $variant->id,
            'quantity' => 1,
        ])->assertRedirect(route('cart.index'));

        // Estoque no banco NÃO deve ser baixado nesta fase
        $this->assertSame(5, $variant->fresh()->stock_quantity);

        $cartView = $this->get(route('cart.index'));
        $cartView->assertOk();
        $summary = $cartView->viewData('cartSummary');

        $this->assertSame(3, $summary['items_count']);
        $this->assertSame('59.97', $summary['subtotal_amount']);
        $this->assertSame('0.00', $summary['shipping_amount']);
        $this->assertSame('59.97', $summary['total_amount']);
        $this->assertTrue($summary['can_checkout']);

        // Atualizar quantidade para 2
        $this->patch(route('cart.items.update', $variant->id), ['quantity' => 2])
            ->assertRedirect(route('cart.index'));
        $this->assertSame('39.98', $this->get(route('cart.index'))->viewData('cartSummary')['total_amount']);

        // Remover item
        $this->delete(route('cart.items.destroy', $variant->id))
            ->assertRedirect(route('cart.index'));
        $this->assertSame(0, $this->get(route('cart.index'))->viewData('cartSummary')['items_count']);

        // Usuário autenticado
        $customer = User::factory()->customer()->create();
        $this->actingAs($customer)
            ->post(route('cart.items.store'), [
                'product_variant_id' => $variant->id,
                'quantity' => 1,
            ])
            ->assertRedirect(route('cart.index'));

        $this->assertSame('19.99', $this->get(route('cart.index'))->viewData('cartSummary')['total_amount']);

        $this->delete(route('cart.clear'))->assertRedirect(route('cart.index'));
        $this->assertSame(0, $this->get(route('cart.index'))->viewData('cartSummary')['distinct_items_count']);
    }

    public function test_cart_validates_invalid_quantities_stock_limits_and_three_level_availability(): void
    {
        $activeCat = Category::factory()->create();
        $inactiveCat = Category::factory()->inactive()->create();
        $deletedCat = Category::factory()->create();
        $deletedCat->delete();

        $product = Product::factory()->for($activeCat)->create();
        $validVariant = ProductVariant::factory()->for($product)->create(['stock_quantity' => 3]);
        $outOfStock = ProductVariant::factory()->for($product)->outOfStock()->create();
        $inactiveVar = ProductVariant::factory()->for($product)->inactive()->create(['stock_quantity' => 5]);
        $deletedVar = ProductVariant::factory()->for($product)->create(['stock_quantity' => 5]);
        $deletedVar->delete();

        $inactiveProdVar = ProductVariant::factory()->for(Product::factory()->inactive()->for($activeCat))->create(['stock_quantity' => 5]);
        $inactiveCatVar = ProductVariant::factory()->for(Product::factory()->for($inactiveCat))->create(['stock_quantity' => 5]);
        $deletedCatVar = ProductVariant::factory()->for(Product::factory()->for($deletedCat))->create(['stock_quantity' => 5]);

        // Quantidade inválida
        $this->post(route('cart.items.store'), [
            'product_variant_id' => $validVariant->id,
            'quantity' => 0,
        ])->assertSessionHasErrors('quantity');

        $this->post(route('cart.items.store'), [
            'product_variant_id' => $validVariant->id,
            'quantity' => -2,
        ])->assertSessionHasErrors('quantity');

        // Estoque insuficiente simples e acumulado
        $this->post(route('cart.items.store'), [
            'product_variant_id' => $validVariant->id,
            'quantity' => 4,
        ])->assertSessionHasErrors('quantity');

        $this->post(route('cart.items.store'), [
            'product_variant_id' => $validVariant->id,
            'quantity' => 2,
        ])->assertRedirect(route('cart.index'));

        $this->post(route('cart.items.store'), [
            'product_variant_id' => $validVariant->id,
            'quantity' => 2,
        ])->assertSessionHasErrors('quantity');

        // Esgotado e indisponível nos 3 níveis
        foreach ([$outOfStock, $inactiveVar, $deletedVar, $inactiveProdVar, $inactiveCatVar, $deletedCatVar] as $blocked) {
            $this->post(route('cart.items.store'), [
                'product_variant_id' => $blocked->id,
                'quantity' => 1,
            ])->assertSessionHasErrors('product_variant_id');
        }
    }

    public function test_cart_reports_price_stock_and_availability_changes_without_silent_removal(): void
    {
        $category = Category::factory()->create();
        $p1 = Product::factory()->for($category)->create(['name' => 'Anel A', 'base_price' => '0.10']);
        $p2 = Product::factory()->for($category)->create(['name' => 'Anel B', 'base_price' => '0.20']);

        $v1 = ProductVariant::factory()->for($p1)->create(['price_override' => null, 'stock_quantity' => 5]);
        $v2 = ProductVariant::factory()->for($p2)->create(['price_override' => null, 'stock_quantity' => 4]);

        $this->post(route('cart.items.store'), ['product_variant_id' => $v1->id, 'quantity' => 1]);
        $this->post(route('cart.items.store'), ['product_variant_id' => $v2->id, 'quantity' => 3]);

        // 0.10 + (0.20 * 3) = 0.70 exato
        $initial = $this->get(route('cart.index'))->viewData('cartSummary');
        $this->assertSame('0.70', $initial['total_amount']);

        // Alteração de preço em v1 + redução de estoque em v2 (3 no carrinho > 2 disponíveis)
        $p1->update(['base_price' => '15.50']);
        $v2->update(['stock_quantity' => 2]);

        $afterChange = $this->get(route('cart.index'))->viewData('cartSummary');

        // Nenhum item foi removido silenciosamente
        $this->assertSame(2, $afterChange['distinct_items_count']);
        $this->assertTrue($afterChange['has_issues']);
        $this->assertTrue($afterChange['has_blocking_issues']);
        $this->assertFalse($afterChange['can_checkout']);

        $itemsById = collect($afterChange['items'])->keyBy('variant_id');
        $this->assertTrue($itemsById[$v1->id]['price_changed']);
        $this->assertSame('0.10', $itemsById[$v1->id]['previous_unit_price']);
        $this->assertSame('15.50', $itemsById[$v1->id]['unit_price']);
        $this->assertSame('insufficient_stock', $itemsById[$v2->id]['status']);
        $this->assertSame('15.50', $afterChange['subtotal_amount']);

        // Soft delete em v2 mantém item visível marcando unavailable
        $v2->delete();
        $afterDelete = $this->get(route('cart.index'))->viewData('cartSummary');
        $this->assertSame(2, $afterDelete['distinct_items_count']);
        $this->assertSame('unavailable', collect($afterDelete['items'])->keyBy('variant_id')[$v2->id]['status']);
    }

    public function test_cart_preserves_zero_price_override_exact_decimal_math_session_isolation_and_avoids_n_plus_one(): void
    {
        $category = Category::factory()->create();
        $product = Product::factory()->for($category)->create(['base_price' => '250.00']);
        $zeroVariant = ProductVariant::factory()->for($product)->zeroPrice()->create(['stock_quantity' => 10]);
        $decimalVariant = ProductVariant::factory()->for($product)->withPriceOverride('0.10')->create(['stock_quantity' => 10]);
        $decimalVariant2 = ProductVariant::factory()->for($product)->withPriceOverride('0.20')->create(['stock_quantity' => 10]);

        $this->post(route('cart.items.store'), ['product_variant_id' => $zeroVariant->id, 'quantity' => 2]);
        $this->post(route('cart.items.store'), ['product_variant_id' => $decimalVariant->id, 'quantity' => 1]);
        $this->post(route('cart.items.store'), ['product_variant_id' => $decimalVariant2->id, 'quantity' => 1]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $response = $this->get(route('cart.index'));
        $cartQueries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $summary = $response->viewData('cartSummary');
        $zeroItem = collect($summary['items'])->firstWhere('variant_id', $zeroVariant->id);

        $this->assertSame('0.00', $zeroItem['unit_price']);
        $this->assertSame('0.00', $zeroItem['line_total']);
        $this->assertSame('0.30', $summary['subtotal_amount']);
        $this->assertSame('0.00', $summary['shipping_amount']);
        $this->assertSame('0.30', $summary['total_amount']);
        // 4 queries do CartService + até 2 queries de contexto global (store_settings + nav categories em cold cache)
        $this->assertLessThanOrEqual(6, $cartQueries);

        // Isolamento entre sessões (nova sessão vazia após flush)
        $this->flushSession();
        $isolated = $this->get(route('cart.index'))->viewData('cartSummary');
        $this->assertSame(0, $isolated['items_count']);
        $this->assertSame('0.00', $isolated['total_amount']);

        // Proteção contra mutações concorrentes: lock ativo bloqueia mutação simultânea limpa com ValidationException
        $sessionId = session()->getId();
        $lock = Cache::lock("cart:session:{$sessionId}", 10);
        $this->assertTrue($lock->get());

        try {
            $this->expectException(ValidationException::class);
            app(CartService::class)->add($decimalVariant->id, 1);
        } finally {
            $lock->release();
        }
    }
}

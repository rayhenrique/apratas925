<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\StoreSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Phase5CCatalogAndProductDetailTest extends TestCase
{
    use RefreshDatabase;

    public function test_editorial_catalog_renders_with_app_layout_filters_sorting_pagination_and_authenticated_footer(): void
    {
        config([
            'store.checkout.whatsapp_enabled' => true,
            'store.checkout.mercado_pago_enabled' => false,
        ]);

        StoreSetting::query()->create([
            'whatsapp_number' => '5511988887777',
            'free_shipping_label' => 'Frete Grátis para Todo o Brasil',
        ]);

        $customer = User::factory()->customer()->create();
        $rings = Category::query()->create([
            'name' => 'Anéis',
            'slug' => 'aneis',
            'description' => 'Anéis autorais em Prata 925.',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        for ($i = 1; $i <= 14; $i++) {
            $product = Product::query()->create([
                'category_id' => $rings->id,
                'name' => sprintf('Anel Editorial %02d', $i),
                'slug' => "anel-editorial-{$i}",
                'base_price' => (string) (100 + $i).'.00',
                'is_active' => true,
                'is_featured' => $i === 1,
            ]);

            ProductVariant::query()->create([
                'product_id' => $product->id,
                'label' => 'Aro 16',
                'sku' => sprintf('ANL-ED-%02d', $i),
                'price_override' => null,
                'stock_quantity' => 5,
                'is_active' => true,
            ]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->actingAs($customer)->get(route('products.index', [
            'categoria' => 'aneis',
            'ordenar' => 'menor_preco',
        ]));

        $queriesCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $response->assertOk();
        $response->assertSee('A. Pratas 925');
        $response->assertSee('Meus Pedidos');
        $response->assertSee(route('account.orders.index'), false);
        $response->assertSee('Paginação do catálogo');
        $response->assertSee('Anel Editorial 01');
        $response->assertSee('R$ 101,00');
        $response->assertSee('Limpar filtros');
        $response->assertDontSee('Mercado Pago');
        $response->assertDontSee('PIX');
        $this->assertLessThanOrEqual(12, $queriesCount);
    }

    public function test_editorial_catalog_renders_empty_state_with_prescribed_copy_and_whatsapp_fallback(): void
    {
        StoreSetting::query()->create([
            'whatsapp_number' => '5511988887777',
            'free_shipping_label' => 'Frete Grátis para Todo o Brasil',
        ]);

        $response = $this->get(route('products.index', ['q' => 'peca-inexistente-999']));

        $response->assertOk();
        $response->assertSee('Nenhum produto encontrado para os filtros informados.');
        $response->assertSee('Ver todo o catálogo');
        $response->assertSee('https://wa.me/5511988887777', false);
    }

    public function test_product_detail_handles_gallery_valid_images_fallback_price_zero_override_and_stock_states(): void
    {
        config([
            'store.checkout.whatsapp_enabled' => true,
            'store.checkout.mercado_pago_enabled' => false,
        ]);

        StoreSetting::query()->create([
            'whatsapp_number' => '5511988887777',
            'free_shipping_label' => 'Frete Grátis para Todo o Brasil',
        ]);

        $category = Category::query()->create([
            'name' => 'Brincos',
            'slug' => 'brincos',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $product = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Argola Polida Editorial',
            'slug' => 'argola-polida-editorial',
            'short_description' => 'Argola em Prata 925 com fecho click.',
            'description' => 'Detalhe completo da argola em Prata 925.',
            'material_purity' => '925',
            'base_price' => '150.00',
            'is_active' => true,
            'is_featured' => true,
        ]);

        ProductImage::query()->create([
            'product_id' => $product->id,
            'path' => 'products/argola-secundaria.jpg',
            'alt_text' => 'Argola ângulo lateral',
            'is_primary' => false,
            'sort_order' => 2,
        ]);

        ProductImage::query()->create([
            'product_id' => $product->id,
            'path' => 'products/argola-principal.jpg',
            'alt_text' => 'Argola ângulo principal',
            'is_primary' => true,
            'sort_order' => 1,
        ]);

        // Imagem com path traversal deve ser filtrada do galleryImages
        ProductImage::query()->create([
            'product_id' => $product->id,
            'path' => '../secret.jpg',
            'alt_text' => 'Inválida',
            'is_primary' => false,
            'sort_order' => 3,
        ]);

        // Variação 1 esgotada (aparece desabilitada)
        $soldOutVariant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'label' => '12mm',
            'sku' => 'ARG-12',
            'price_override' => '120.00',
            'stock_quantity' => 0,
            'is_active' => true,
        ]);

        // Variação 2 em estoque com price_override = 0.00 (não deve cair no base_price)
        $freeVariant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'label' => '18mm',
            'sku' => 'ARG-18',
            'price_override' => '0.00',
            'stock_quantity' => 3,
            'is_active' => true,
        ]);

        // Variação 3 em estoque com override maior
        $largeVariant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'label' => '25mm',
            'sku' => 'ARG-25',
            'price_override' => '189.90',
            'stock_quantity' => 6,
            'is_active' => true,
        ]);

        $response = $this->get(route('products.show', $product->slug));

        $response->assertOk();
        $response->assertSee('/storage/products/argola-principal.jpg', false);
        $response->assertSee('/storage/products/argola-secundaria.jpg', false);
        $response->assertDontSee('secret.jpg', false);
        $response->assertSee('Ver imagem 1 de 2', false);
        $response->assertSee('Ver imagem 2 de 2', false);
        $response->assertSee('R$ 0,00');
        $response->assertSee('R$ 189,90');
        $response->assertSee('SKU ARG-18');
        $response->assertSee('Últimas 3 unidades');
        $response->assertSee('Adicionar à sacola');
        $response->assertSee('Detalhe completo da argola em Prata 925.');
        $response->assertSee('https://wa.me/5511988887777', false);
        $response->assertDontSee('Mercado Pago');
        $response->assertDontSee('PIX');

        // Opção padrão marcada é a primeira em estoque ($freeVariant), enquanto $soldOutVariant está disabled
        $variantOptions = $response->viewData('variantOptions');
        $this->assertSame($freeVariant->id, $response->viewData('defaultVariantId'));
        $this->assertSame('0.00', $variantOptions->firstWhere('id', $freeVariant->id)['price']);
        $this->assertFalse($variantOptions->firstWhere('id', $soldOutVariant->id)['in_stock']);
        $this->assertStringContainsString('disabled', $response->getContent());

        // Sem JS: envio de formulário POST tradicional para o carrinho valida preço e estoque no servidor
        $this->post(route('cart.items.store'), [
            'product_variant_id' => $largeVariant->id,
            'quantity' => 2,
            'price' => '0.01',
        ])->assertRedirect(route('cart.index'));

        $cartSummary = $this->get(route('cart.index'))->viewData('cartSummary');
        $this->assertSame('379.80', $cartSummary['total_amount']);

        // Variação esgotada é bloqueada pelo servidor mesmo em requisição forjada
        $this->post(route('cart.items.store'), [
            'product_variant_id' => $soldOutVariant->id,
            'quantity' => 1,
        ])->assertSessionHasErrors('product_variant_id');
    }

    public function test_product_detail_handles_missing_images_sold_out_no_variants_and_worst_case_break_ui_data(): void
    {
        config([
            'store.checkout.whatsapp_enabled' => false,
            'store.checkout.mercado_pago_enabled' => false,
        ]);

        $category = Category::query()->create([
            'name' => 'Coleção Extensa & Prata <script>alert(1)</script> 925',
            'slug' => 'colecao-extensa',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $soldOut = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Colar Extraordinariamente Longo Sem Imagens <script>alert("xss")</script>',
            'slug' => 'colar-extenso-sem-imagens',
            'short_description' => null,
            'description' => null,
            'base_price' => '999999.99',
            'is_active' => true,
        ]);

        $soldOutResponse = $this->get(route('products.show', $soldOut->slug));
        $soldOutResponse->assertOk();
        $soldOutResponse->assertDontSee('<script>alert("xss")</script>', false);
        $soldOutResponse->assertDontSee('https://wa.me/', false);
        $soldOutResponse->assertSee('A.925');
        $soldOutResponse->assertSee('Produto esgotado no momento.');
        $soldOutResponse->assertSee('Nenhuma variação ativa cadastrada.');

        // Produto ativo em estoque com nome mínimo "A" e variação sem quebra de palavra
        $minimal = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'A',
            'slug' => 'a',
            'base_price' => '0.00',
            'is_active' => true,
        ]);

        ProductVariant::query()->create([
            'product_id' => $minimal->id,
            'label' => 'Numeracao-Unica-Sem-Quebra-De-Palavra-Para-Stress-Test',
            'sku' => 'MIN-01',
            'price_override' => null,
            'stock_quantity' => 10,
            'is_active' => true,
        ]);

        $minimalResponse = $this->get(route('products.show', $minimal->slug));
        $minimalResponse->assertOk();
        $minimalResponse->assertSee('R$ 0,00');
        $minimalResponse->assertSee('Disponível (10 em estoque)');
        $minimalResponse->assertSee('Outras peças em');
    }
}

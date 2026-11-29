<?php

namespace Tests\Feature;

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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Phase5EAdminPanelTest extends TestCase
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

    private function createSyntheticPng(string $filename = 'joia-teste.png'): UploadedFile
    {
        $tmp = tempnam(sys_get_temp_dir(), 'ap925_5e_');
        $this->assertNotFalse($tmp);
        $this->tempFiles[] = $tmp;

        $img = imagecreatetruecolor(240, 300);
        $this->assertInstanceOf(\GdImage::class, $img);
        $bg = imagecolorallocate($img, 245, 244, 240);
        imagefill($img, 0, 0, (int) $bg);
        imagepng($img, $tmp);
        unset($img);

        return new UploadedFile($tmp, $filename, 'image/png', null, true);
    }

    public function test_admin_layout_enforces_security_headers_no_og_no_gsap_and_authorization(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = User::factory()->customer()->create();

        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
        $this->actingAs($customer)->get(route('admin.dashboard'))->assertForbidden();

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));
        $response->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertSee('bg-ink text-surface', false)
            ->assertSee('Painel Administrativo')
            ->assertSee('Atalhos rápidos:')
            ->assertSee('<noscript>', false)
            ->assertDontSee('property="og:title"', false)
            ->assertDontSee('data-anim="', false);
    }

    public function test_admin_catalog_crud_filters_synthetic_image_upload_scope_bindings_and_delta_stock(): void
    {
        Storage::fake('public');
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        // Criar categoria
        $this->post(route('admin.categories.store'), [
            'name' => 'Anéis Autorais',
            'slug' => 'aneis-autorais',
            'description' => 'Coleção teste 5E',
            'sort_order' => 1,
            'is_active' => '1',
        ])->assertRedirect();

        $category = Category::query()->where('slug', 'aneis-autorais')->firstOrFail();

        $this->get(route('admin.categories.index', ['q' => 'Autorais']))
            ->assertOk()
            ->assertSee('Anéis Autorais');

        // Criar produto
        $this->post(route('admin.products.store'), [
            'category_id' => $category->id,
            'name' => 'Anel Liso Prata 925',
            'slug' => 'anel-liso-prata-925',
            'short_description' => 'Anel minimalista.',
            'description' => 'Acabamento polido em Prata 925.',
            'material_purity' => '925',
            'base_price' => '159.90',
            'is_active' => '1',
            'is_featured' => '1',
        ])->assertRedirect();

        $product = Product::query()->where('slug', 'anel-liso-prata-925')->firstOrFail();
        $otherProduct = Product::factory()->for($category)->create();

        // Upload sintético GD + preview metadata na tela de edição
        $this->post(route('admin.products.images.store', $product), [
            'image' => $this->createSyntheticPng(),
            'alt_text' => 'Anel Liso vista frontal',
            'sort_order' => 0,
            'is_primary' => '1',
        ])->assertRedirect(route('admin.products.edit', $product));

        $image = ProductImage::query()->where('product_id', $product->id)->firstOrFail();
        Storage::disk('public')->assertExists($image->path);

        // scopeBindings impede manipular imagem de outro produto
        $this->delete(route('admin.products.images.destroy', [$otherProduct, $image]))->assertNotFound();

        // Adicionar variação e ajustar estoque por delta explícito
        $this->post(route('admin.products.variants.store', $product), [
            'label' => 'Aro 16',
            'sku' => 'ANL-5E-16',
            'price_override' => '179.90',
            'stock_quantity' => 2,
            'is_active' => '1',
        ])->assertRedirect(route('admin.products.edit', $product));

        $variant = ProductVariant::query()->where('sku', 'ANL-5E-16')->firstOrFail();

        $this->post(route('admin.products.variants.adjust-stock', [$product, $variant]), [
            'direction' => 'increment',
            'quantity' => 5,
        ])->assertRedirect();
        $this->assertSame(7, $variant->fresh()->stock_quantity);

        $this->post(route('admin.products.variants.adjust-stock', [$product, $variant]), [
            'direction' => 'decrement',
            'quantity' => 4,
        ])->assertRedirect();
        $this->assertSame(3, $variant->fresh()->stock_quantity);

        // Tela de edição exibe seções organizadas, imagem e variação
        $this->get(route('admin.products.edit', $product))
            ->assertOk()
            ->assertSee('1. Informações')
            ->assertSee('2. Imagens (1)')
            ->assertSee('3. Variações')
            ->assertSee('Imagem Principal')
            ->assertSee('ANL-5E-16')
            ->assertSee('R$ 179,90');

        // Tela de variações com filtro de estoque baixo
        $this->get(route('admin.variants.index', ['stock' => 'low']))
            ->assertOk()
            ->assertSee('ANL-5E-16')
            ->assertSee('Ajuste Transacional (Delta)');
    }

    public function test_admin_orders_show_only_allowed_transitions_separate_notes_and_never_leak_tokens_or_credentials(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        StoreSetting::query()->create([
            'whatsapp_number' => '5511977776666',
            'free_shipping_label' => 'Frete Grátis para Todo o Brasil',
        ]);

        $rawHash = hash('sha256', 'secret-guest-token-value-5e');
        $order = Order::factory()->guest()->create([
            'order_number' => 'AP-2026-005555',
            'status' => OrderStatus::AwaitingWhatsApp,
            'notes' => 'Observação do comprador para entrega',
            'internal_notes' => 'Nota interna restrita equipe',
            'guest_token_hash' => $rawHash,
            'guest_token_expires_at' => now()->addDays(30),
        ]);

        OrderItem::query()->create([
            'order_id' => $order->id,
            'product_variant_id' => null,
            'product_name' => 'Brinco <script>alert(1)</script> Prata 925',
            'variant_label' => '18mm',
            'sku' => 'BR-5E-18',
            'unit_price' => '120.00',
            'quantity' => 1,
            'line_total' => '120.00',
        ]);

        // Status AwaitingWhatsApp: mostra Confirmar Pagamento e Cancelar Pedido; NÃO mostra Marcar como Enviado/Entregue nem hash
        $showPending = $this->get(route('admin.orders.show', $order));
        $showPending->assertOk()
            ->assertSee('Confirmar Pagamento')
            ->assertSee('Cancelar Pedido')
            ->assertSee('Observações do Cliente (Somente Leitura)')
            ->assertSee('Observação do comprador para entrega')
            ->assertSee('Notas Internas (Restritas à Administração)')
            ->assertSee('Nota interna restrita equipe')
            ->assertSee('Revogar Link de Acompanhamento Visitante')
            ->assertDontSee('Marcar como Enviado')
            ->assertDontSee('Marcar como Entregue')
            ->assertDontSee($rawHash)
            ->assertDontSee('<script>alert(1)</script>', false);

        // Avança para Paid -> agora mostra Marcar como Enviado e NÃO mostra Confirmar Pagamento nem Cancelar Pedido
        $this->post(route('admin.orders.confirm-payment', $order))
            ->assertRedirect(route('admin.orders.show', $order));

        $this->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('Marcar como Enviado')
            ->assertSee('Atualizar Rastreio')
            ->assertDontSee('Confirmar Pagamento')
            ->assertDontSee('Cancelar Pedido');

        // Configurações: atualiza e nunca exibe segredos ou tokens
        $this->get(route('admin.settings.edit'))
            ->assertOk()
            ->assertSee('5511977776666')
            ->assertSee('Desativado nesta etapa')
            ->assertDontSee('MERCADO_PAGO_ACCESS_TOKEN');

        $this->put(route('admin.settings.update'), [
            'whatsapp_number' => '5511966665555',
            'free_shipping_label' => 'Frete Grátis Nacional',
        ])->assertRedirect(route('admin.settings.edit'));

        $this->assertSame('5511966665555', StoreSetting::query()->firstOrFail()->whatsapp_number);
    }
}

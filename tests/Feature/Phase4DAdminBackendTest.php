<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Exceptions\Admin\AdminDomainException;
use App\Exceptions\Admin\InventoryException;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\Admin\InventoryService;
use App\Services\Admin\ProductImageService;
use App\Services\OrderService;
use App\Services\WhatsAppCheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Phase4DAdminBackendTest extends TestCase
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

    private function createRealImageUpload(
        string $format,
        string $clientFilename,
        int $width = 200,
        int $height = 200,
    ): UploadedFile {
        $tmpPath = tempnam(sys_get_temp_dir(), 'ap925_img_');
        $this->assertNotFalse($tmpPath);
        $this->tempFiles[] = $tmpPath;

        $image = imagecreatetruecolor($width, $height);
        $this->assertInstanceOf(\GdImage::class, $image);

        $bgColor = imagecolorallocate($image, 240, 240, 240);
        imagefill($image, 0, 0, (int) $bgColor);

        $mime = match ($format) {
            'jpg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => throw new \InvalidArgumentException("Unsupported format: {$format}"),
        };

        $written = match ($format) {
            'jpg' => imagejpeg($image, $tmpPath, 90),
            'png' => imagepng($image, $tmpPath),
            'webp' => imagewebp($image, $tmpPath, 90),
        };
        unset($image);

        $this->assertTrue($written);

        return new UploadedFile($tmpPath, $clientFilename, $mime, null, true);
    }

    private function createRawPayloadUpload(string $content, string $clientFilename, string $mime): UploadedFile
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'ap925_raw_');
        $this->assertNotFalse($tmpPath);
        $this->tempFiles[] = $tmpPath;

        file_put_contents($tmpPath, $content);

        return new UploadedFile($tmpPath, $clientFilename, $mime, null, true);
    }

    public function test_admin_routes_enforce_auth_admin_role_sensitive_headers_and_no_hard_delete_policies(): void
    {
        $customer = User::factory()->customer()->create();
        $admin = User::factory()->admin()->create();
        $category = Category::factory()->create();
        $product = Product::factory()->for($category)->create();
        $variant = ProductVariant::factory()->for($product)->create();
        $order = Order::factory()->guest()->create();
        $setting = StoreSetting::factory()->create();

        $adminGetRoutes = [
            route('admin.dashboard'),
            route('admin.categories.index'),
            route('admin.products.index'),
            route('admin.variants.index'),
            route('admin.orders.index'),
            route('admin.orders.show', $order),
            route('admin.settings.edit'),
        ];

        // Visitante -> login
        foreach ($adminGetRoutes as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
        $this->post(route('admin.categories.store'), ['name' => 'Teste'])->assertRedirect(route('login'));
        $this->put(route('admin.settings.update'), ['whatsapp_number' => '5511987654321', 'free_shipping_label' => 'Frete'])
            ->assertRedirect(route('login'));

        // Customer -> 403 em todas as rotas administrativas
        $this->actingAs($customer);
        foreach ($adminGetRoutes as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post(route('admin.categories.store'), ['name' => 'Bloqueada'])->assertForbidden();
        $this->post(route('admin.products.variants.adjust-stock', [$product, $variant]), [
            'direction' => 'increment',
            'quantity' => 1,
        ])->assertForbidden();
        $this->post(route('admin.orders.confirm-payment', $order))->assertForbidden();
        $this->put(route('admin.settings.update'), [
            'whatsapp_number' => '5511987654321',
            'free_shipping_label' => 'Frete Grátis',
        ])->assertForbidden();

        // Policies bloqueiam forceDelete em entidades de catálogo e delete/forceDelete em pedidos
        $this->assertFalse($admin->can('forceDelete', $category));
        $this->assertFalse($admin->can('forceDelete', $product));
        $this->assertFalse($admin->can('forceDelete', $variant));
        $this->assertFalse($admin->can('delete', $order));
        $this->assertFalse($admin->can('forceDelete', $order));
        $this->assertFalse($customer->can('view', $setting));
        $this->assertFalse($customer->can('update', $setting));
        $this->assertTrue($admin->can('update', $setting));

        // Admin -> 200 + headers sensíveis
        $this->actingAs($admin);
        foreach ($adminGetRoutes as $url) {
            $response = $this->get($url);
            $response->assertOk();
            $cacheControl = (string) $response->headers->get('Cache-Control');
            $this->assertStringContainsString('no-store', $cacheControl);
            $response->assertHeader('Referrer-Policy', 'no-referrer');
        }
    }

    public function test_dashboard_displays_real_metrics_for_products_low_stock_orders_and_confirmed_sales(): void
    {
        $admin = User::factory()->admin()->create();
        $category = Category::factory()->create();

        $activeProduct = Product::factory()->for($category)->create(['is_active' => true, 'is_featured' => true]);
        $inactiveProduct = Product::factory()->for($category)->inactive()->create();
        $trashedProduct = Product::factory()->for($category)->create();
        $trashedProduct->delete();

        ProductVariant::factory()->for($activeProduct)->create(['sku' => 'LOW-SKU-1', 'stock_quantity' => 2]);
        ProductVariant::factory()->for($activeProduct)->create(['sku' => 'ZERO-SKU-1', 'stock_quantity' => 0]);
        ProductVariant::factory()->for($inactiveProduct)->create(['sku' => 'OK-SKU-1', 'stock_quantity' => 15]);

        Order::factory()->create([
            'status' => OrderStatus::AwaitingWhatsApp,
            'total_amount' => '150.00',
        ]);
        Order::factory()->paid()->create([
            'total_amount' => '250.50',
        ]);
        Order::factory()->create([
            'status' => OrderStatus::Shipped,
            'total_amount' => '149.50',
        ]);
        Order::factory()->cancelled()->create([
            'total_amount' => '999.00',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));

        $response->assertOk()
            ->assertViewHas('metrics', function (array $metrics): bool {
                return $metrics['products']['total'] === 2
                    && $metrics['products']['active'] === 1
                    && $metrics['products']['inactive'] === 1
                    && $metrics['products']['trashed'] === 1
                    && $metrics['variants']['low_stock_count'] === 2
                    && $metrics['variants']['out_of_stock_count'] === 1
                    && $metrics['orders_by_status']['awaiting_whatsapp'] === 1
                    && $metrics['orders_by_status']['paid'] === 1
                    && $metrics['orders_by_status']['shipped'] === 1
                    && $metrics['orders_by_status']['cancelled'] === 1
                    && $metrics['confirmed_sales']['orders_count'] === 2
                    && $metrics['confirmed_sales']['total_revenue'] === '400.00';
            })
            ->assertSee('LOW-SKU-1')
            ->assertSee('400,00');
    }

    public function test_category_crud_enforces_unique_slug_referential_integrity_and_controlled_restore(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        // Criar categoria
        $this->post(route('admin.categories.store'), [
            'name' => 'Anéis Minimalistas',
            'slug' => '',
            'description' => 'Coleção Prata 925',
            'sort_order' => 1,
            'is_active' => '1',
        ])->assertRedirect();

        $category = Category::query()->where('slug', 'aneis-minimalistas')->firstOrFail();

        // Slug duplicado bloqueado
        $this->post(route('admin.categories.store'), [
            'name' => 'Outro Nome',
            'slug' => 'aneis-minimalistas',
            'sort_order' => 2,
            'is_active' => '1',
        ])->assertSessionHasErrors('slug');

        // Atualiza e alterna status
        $this->put(route('admin.categories.update', $category), [
            'name' => 'Anéis Prata 925',
            'slug' => 'aneis-prata-925',
            'description' => 'Atualizada',
            'sort_order' => 5,
            'is_active' => '0',
        ])->assertRedirect(route('admin.categories.edit', $category));

        $category->refresh();
        $this->assertFalse($category->is_active);
        $this->assertSame('aneis-prata-925', $category->slug);

        $this->patch(route('admin.categories.toggle-status', $category))->assertRedirect();
        $this->assertTrue($category->fresh()->is_active);

        // Bloqueia soft-delete se houver produto vinculado não excluído
        $product = Product::factory()->for($category)->create();
        $this->delete(route('admin.categories.destroy', $category))
            ->assertRedirect()
            ->assertSessionHasErrors('category');
        $this->assertNull($category->fresh()->deleted_at);

        // Após soft-delete do produto, permite soft-delete e restauração da categoria
        $this->delete(route('admin.products.destroy', $product))->assertRedirect();
        $this->delete(route('admin.categories.destroy', $category))->assertRedirect(route('admin.categories.index'));
        $this->assertSoftDeleted('categories', ['id' => $category->id]);

        // Restauração bloqueada enquanto categoria mãe estiver soft-deleted
        $this->post(route('admin.products.restore', $product->id))
            ->assertRedirect()
            ->assertSessionHasErrors('product');
        $this->assertSoftDeleted('products', ['id' => $product->id]);

        // Restaura categoria e depois produto
        $this->post(route('admin.categories.restore', $category->id))->assertRedirect();
        $this->assertNotSoftDeleted('categories', ['id' => $category->id]);

        $this->post(route('admin.products.restore', $product->id))->assertRedirect();
        $this->assertNotSoftDeleted('products', ['id' => $product->id]);
    }

    public function test_product_and_variant_crud_preserve_zero_price_order_history_and_atomic_inventory(): void
    {
        $admin = User::factory()->admin()->create();
        $category = Category::factory()->create();
        $this->actingAs($admin);

        // Cria produto com preço 0.00 válido
        $this->post(route('admin.products.store'), [
            'category_id' => $category->id,
            'name' => 'Brinde Prata 925',
            'slug' => 'brinde-prata-925',
            'material_purity' => '925',
            'base_price' => '0.00',
            'is_active' => '1',
            'is_featured' => '1',
        ])->assertRedirect();

        $product = Product::query()->where('slug', 'brinde-prata-925')->firstOrFail();
        $this->assertSame('0.00', $product->base_price);

        // Rejeita preço negativo
        $this->put(route('admin.products.update', $product), [
            'category_id' => $category->id,
            'name' => 'Brinde Prata 925',
            'slug' => 'brinde-prata-925',
            'material_purity' => '925',
            'base_price' => '-10.00',
            'is_active' => '1',
            'is_featured' => '0',
        ])->assertSessionHasErrors('base_price');

        // Cria variação com price_override = 0.00 e estoque 5
        $this->post(route('admin.products.variants.store', $product), [
            'label' => 'Único',
            'sku' => 'brinde-001',
            'price_override' => '0.00',
            'stock_quantity' => 5,
            'is_active' => '1',
        ])->assertRedirect(route('admin.products.edit', $product));

        $variant = ProductVariant::query()->where('sku', 'BRINDE-001')->firstOrFail();
        $this->assertSame('0.00', $variant->price_override);
        $this->assertSame(5, $variant->stock_quantity);

        // Update da variação nunca altera stock_quantity mesmo se enviado no payload
        $this->put(route('admin.products.variants.update', [$product, $variant]), [
            'label' => 'Tamanho Único',
            'sku' => 'BRINDE-001',
            'price_override' => '19.90',
            'stock_quantity' => 999,
            'is_active' => '1',
        ])->assertRedirect(route('admin.products.edit', $product));

        $variant->refresh();
        $this->assertSame('Tamanho Único', $variant->label);
        $this->assertSame('19.90', $variant->price_override);
        $this->assertSame(5, $variant->stock_quantity);

        // Ajuste explícito de estoque (+3 e -2 -> 6; -10 rejeitado sem alterar saldo)
        $this->post(route('admin.products.variants.adjust-stock', [$product, $variant]), [
            'direction' => 'increment',
            'quantity' => 3,
        ])->assertRedirect();
        $this->assertSame(8, $variant->fresh()->stock_quantity);

        $this->post(route('admin.products.variants.adjust-stock', [$product, $variant]), [
            'direction' => 'decrement',
            'quantity' => 2,
        ])->assertRedirect();
        $this->assertSame(6, $variant->fresh()->stock_quantity);

        $this->post(route('admin.products.variants.adjust-stock', [$product, $variant]), [
            'direction' => 'decrement',
            'quantity' => 10,
        ])->assertSessionHasErrors('stock');
        $this->assertSame(6, $variant->fresh()->stock_quantity);

        // Pedido persistido preserva snapshot mesmo após soft-delete da variação e do produto
        $order = app(OrderService::class)->createWhatsAppOrder([
            'customer_name' => 'Cliente Histórico',
            'customer_email' => 'hist@apratas925.test',
            'customer_phone' => '5511988887777',
            'shipping_zip' => '01310-100',
            'shipping_street' => 'Av Paulista',
            'shipping_number' => '100',
            'shipping_neighborhood' => 'Bela Vista',
            'shipping_city' => 'São Paulo',
            'shipping_state' => 'SP',
            'items' => [['variant_id' => $variant->id, 'quantity' => 1]],
        ]);
        $this->assertSame(5, $variant->fresh()->stock_quantity);

        $this->delete(route('admin.products.variants.destroy', [$product, $variant]))->assertRedirect();
        $this->assertSoftDeleted('product_variants', ['id' => $variant->id]);

        // Não permite ajuste de estoque em variação soft-deleted
        try {
            app(InventoryService::class)->incrementStock($variant->id, 1);
            $this->fail('Era esperada InventoryException para variação excluída.');
        } catch (InventoryException $exception) {
            $this->assertStringContainsString('excluída', $exception->getMessage());
        }

        /** @var OrderItem $item */
        $item = $order->items()->firstOrFail();
        $this->assertSame('BRINDE-001', $item->sku);
        $this->assertSame($variant->id, $item->productVariant?->id);

        // Cancela pedido e restaura estoque mesmo com a variação soft-deleted
        $this->post(route('admin.orders.cancel', $order), ['reason' => 'Cancelamento admin'])->assertRedirect();
        $this->assertSame(6, ProductVariant::withTrashed()->findOrFail($variant->id)->stock_quantity);

        // Soft-delete de produto e filtro no index
        $this->delete(route('admin.products.destroy', $product))->assertRedirect();
        $this->assertSoftDeleted('products', ['id' => $product->id]);

        $this->get(route('admin.products.index', ['trashed' => 'only']))
            ->assertOk()
            ->assertSee('Brinde Prata 925');
    }

    public function test_product_image_upload_validation_replacement_primary_invariant_and_rollback_safety(): void
    {
        Storage::fake('public');

        $admin = User::factory()->admin()->create();
        $category = Category::factory()->create();
        $product = Product::factory()->for($category)->create();
        $otherProduct = Product::factory()->for($category)->create();

        $this->actingAs($admin);

        // 1. Upload JPEG, PNG e WebP reais
        $jpgUpload = $this->createRealImageUpload('jpg', 'anel-frente.jpg');
        $pngUpload = $this->createRealImageUpload('png', 'anel-lado.png');
        $webpUpload = $this->createRealImageUpload('webp', 'anel-detalhe.webp');

        $this->post(route('admin.products.images.store', $product), [
            'image' => $jpgUpload,
            'alt_text' => 'Foto principal JPEG',
            'sort_order' => 1,
        ])->assertRedirect(route('admin.products.edit', $product));

        $this->post(route('admin.products.images.store', $product), [
            'image' => $pngUpload,
            'alt_text' => 'Foto secundária PNG',
            'sort_order' => 2,
        ])->assertRedirect(route('admin.products.edit', $product));

        $this->post(route('admin.products.images.store', $product), [
            'image' => $webpUpload,
            'alt_text' => 'Foto WebP principal',
            'is_primary' => '1',
            'sort_order' => 0,
        ])->assertRedirect(route('admin.products.edit', $product));

        $images = $product->images()->get();
        $this->assertCount(3, $images);

        $imageService = app(ProductImageService::class);
        foreach ($images as $img) {
            Storage::disk('public')->assertExists($img->path);
            $this->assertTrue($imageService->isManagedPath($img->path));
        }

        // Apenas uma imagem principal (WebP)
        $this->assertSame(1, $product->images()->where('is_primary', true)->count());
        $webpImage = $product->images()->where('alt_text', 'Foto WebP principal')->firstOrFail();
        $pngImage = $product->images()->where('alt_text', 'Foto secundária PNG')->firstOrFail();
        $this->assertTrue($webpImage->is_primary);

        // 2. Rejeita SVG e PHP executável disfarçado de JPG sem gravar arquivo no storage
        $filesBeforeRejection = count(Storage::disk('public')->allFiles());

        $svgFake = $this->createRawPayloadUpload('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'malicioso.svg', 'image/svg+xml');
        $this->post(route('admin.products.images.store', $product), ['image' => $svgFake])
            ->assertSessionHasErrors('image');

        $phpDisguised = $this->createRawPayloadUpload("<?php echo 'not-an-image'; ?>", 'script.jpg', 'image/jpeg');
        $this->post(route('admin.products.images.store', $product), ['image' => $phpDisguised])
            ->assertSessionHasErrors('image');

        $tooSmallImage = $this->createRealImageUpload('png', 'tiny.png', 40, 40);
        $this->post(route('admin.products.images.store', $product), ['image' => $tooSmallImage])
            ->assertSessionHasErrors('image');

        $this->assertSame($filesBeforeRejection, count(Storage::disk('public')->allFiles()));

        // 3. Substituição troca arquivo no storage após commit e remove antigo
        $oldWebpPath = $webpImage->path;
        $replacementJpg = $this->createRealImageUpload('jpg', 'nova-principal.jpg', 300, 300);

        $this->patch(route('admin.products.images.update', [$product, $webpImage]), [
            'image' => $replacementJpg,
            'alt_text' => 'Principal substituída',
            'sort_order' => 0,
        ])->assertRedirect(route('admin.products.edit', $product));

        $webpImage->refresh();
        $this->assertNotSame($oldWebpPath, $webpImage->path);
        Storage::disk('public')->assertMissing($oldWebpPath);
        Storage::disk('public')->assertExists($webpImage->path);

        // 4. IDOR / Binding cruzado entre produtos bloqueado (404) e falha na substituição preserva arquivo antigo
        $this->patch(route('admin.products.images.update', [$otherProduct, $webpImage]), [
            'alt_text' => 'Tentativa cruzada',
        ])->assertNotFound();

        $oldPngPath = $pngImage->path;
        $this->patch(route('admin.products.images.update', [$product, $pngImage]), [
            'image' => $this->createRawPayloadUpload('not-an-image-at-all', 'corrupt.png', 'image/png'),
        ])->assertSessionHasErrors('image');
        Storage::disk('public')->assertExists($oldPngPath);
        $this->assertSame($oldPngPath, $pngImage->fresh()->path);

        // 5. Excluir imagem principal promove automaticamente a próxima imagem ordenada
        $primaryPathToDelete = $webpImage->path;
        $this->delete(route('admin.products.images.destroy', [$product, $webpImage]))
            ->assertRedirect(route('admin.products.edit', $product));

        Storage::disk('public')->assertMissing($primaryPathToDelete);
        $this->assertSame(2, $product->images()->count());
        $this->assertSame(1, $product->images()->where('is_primary', true)->count());

        // 6. Rollback / falha ao tentar salvar imagem em produto excluído não deixa lixo no storage
        $product->delete();
        $filesCountBeforeDeletedProductUpload = count(Storage::disk('public')->allFiles());
        try {
            $imageService->store($product, $this->createRealImageUpload('jpg', 'rollback.jpg'));
            $this->fail('Era esperada exceção ao anexar imagem em produto excluído.');
        } catch (AdminDomainException $exception) {
            $this->assertStringContainsString('excluído', $exception->getMessage());
        }
        $this->assertSame($filesCountBeforeDeletedProductUpload, count(Storage::disk('public')->allFiles()));
    }

    public function test_admin_order_management_transitions_tracking_internal_notes_and_guest_token_revocation(): void
    {
        $admin = User::factory()->admin()->create();
        $category = Category::factory()->create();
        $product = Product::factory()->for($category)->create(['base_price' => '220.00']);
        $variant = ProductVariant::factory()->for($product)->create(['stock_quantity' => 3]);

        $orderService = app(OrderService::class);
        $order = $orderService->createWhatsAppOrder([
            'customer_name' => 'Helena Souza',
            'customer_email' => 'helena@apratas925.test',
            'customer_phone' => '5511977776666',
            'shipping_zip' => '01310-100',
            'shipping_street' => 'Av Paulista',
            'shipping_number' => '500',
            'shipping_neighborhood' => 'Bela Vista',
            'shipping_city' => 'São Paulo',
            'shipping_state' => 'SP',
            'notes' => 'Entregar na portaria',
            'items' => [['variant_id' => $variant->id, 'quantity' => 1]],
        ]);
        $guestToken = (string) $order->plainGuestToken();

        $this->actingAs($admin);

        // Detalhe do pedido separa notes de internal_notes e não expõe hash/token
        $showResponse = $this->get(route('admin.orders.show', $order));
        $showResponse->assertOk()
            ->assertSee('Entregar na portaria')
            ->assertDontSee((string) $order->guest_token_hash)
            ->assertDontSee($guestToken);

        // Bloqueia rastreio antes de pago
        $this->patch(route('admin.orders.update-tracking', $order), ['tracking_code' => 'BR123456'])
            ->assertRedirect()
            ->assertSessionHasErrors('tracking');

        // Atualiza notas internas sem alterar notes do cliente e sem expor ao visitante ou WhatsApp
        $this->patch(route('admin.orders.update-internal-notes', $order), [
            'internal_notes' => 'SEGREDO_INTERNO_CONFERIDO',
        ])->assertRedirect(route('admin.orders.show', $order));

        $order->refresh();
        $this->assertSame('Entregar na portaria', $order->notes);
        $this->assertSame('SEGREDO_INTERNO_CONFERIDO', $order->internal_notes);

        $guestPage = $this->get(route('orders.guest.show', ['token' => $guestToken]));
        $guestPage->assertOk()->assertDontSee('SEGREDO_INTERNO_CONFERIDO');

        $waMessage = app(WhatsAppCheckoutService::class)->buildMessage($order->load('items'));
        $this->assertStringNotContainsString('SEGREDO_INTERNO_CONFERIDO', $waMessage);

        // Confirma pagamento -> enviado -> rastreio -> entregue; bloqueia cancelamento pós-pago
        $this->post(route('admin.orders.confirm-payment', $order))->assertRedirect(route('admin.orders.show', $order));
        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
        $this->assertSame(2, $variant->fresh()->stock_quantity);

        $this->post(route('admin.orders.cancel', $order), ['reason' => 'Tentativa indevida'])
            ->assertSessionHasErrors('order');
        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);

        $this->post(route('admin.orders.mark-shipped', $order), ['tracking_code' => 'BR999888777'])
            ->assertRedirect(route('admin.orders.show', $order));
        $this->assertSame(OrderStatus::Shipped, $order->fresh()->status);
        $this->assertSame('BR999888777', $order->fresh()->tracking_code);

        $this->patch(route('admin.orders.update-tracking', $order), ['tracking_code' => 'BR999888999'])
            ->assertRedirect(route('admin.orders.show', $order));
        $this->assertSame('BR999888999', $order->fresh()->tracking_code);

        $this->post(route('admin.orders.mark-delivered', $order))
            ->assertRedirect(route('admin.orders.show', $order));
        $this->assertSame(OrderStatus::Delivered, $order->fresh()->status);

        // Revogação do token visitante invalida acesso público imediato
        $this->post(route('admin.orders.revoke-guest-token', $order))
            ->assertRedirect(route('admin.orders.show', $order));
        $this->assertNotNull($order->fresh()->guest_token_revoked_at);
        $this->get(route('orders.guest.show', ['token' => $guestToken]))->assertNotFound();

        // Bloqueia confirmação em reserva vencida via admin e restaura estoque
        $overdueOrder = $orderService->createWhatsAppOrder([
            'customer_name' => 'Marcos Lima',
            'customer_email' => 'marcos@apratas925.test',
            'customer_phone' => '5511966665555',
            'shipping_zip' => '01310-100',
            'shipping_street' => 'Av Paulista',
            'shipping_number' => '700',
            'shipping_neighborhood' => 'Bela Vista',
            'shipping_city' => 'São Paulo',
            'shipping_state' => 'SP',
            'items' => [['variant_id' => $variant->id, 'quantity' => 1]],
        ]);
        $this->assertSame(1, $variant->fresh()->stock_quantity);

        Order::query()->whereKey($overdueOrder->id)->update(['reserved_until' => now()->subMinute()]);
        $this->post(route('admin.orders.confirm-payment', $overdueOrder))
            ->assertRedirect()
            ->assertSessionHasErrors('order');
        $this->assertSame(OrderStatus::Cancelled, $overdueOrder->fresh()->status);
        $this->assertSame(2, $variant->fresh()->stock_quantity);
    }

    public function test_admin_can_update_store_settings_and_placeholders_are_blocked_in_production(): void
    {
        $admin = User::factory()->admin()->create();
        StoreSetting::factory()->create([
            'whatsapp_number' => '5511988881111',
            'free_shipping_label' => 'Frete Grátis Brasil',
        ]);

        $this->actingAs($admin);

        // Atualiza número válido brasileiro com formatação
        $this->put(route('admin.settings.update'), [
            'whatsapp_number' => '(11) 98765-4321',
            'free_shipping_label' => 'Frete Grátis em Todas as Joias',
        ])->assertSessionHasErrors('whatsapp_number'); // Exige DDI 55 explicitamente

        $this->put(route('admin.settings.update'), [
            'whatsapp_number' => '+55 (11) 98765-4321',
            'free_shipping_label' => 'Frete Grátis em Todas as Joias',
        ])->assertRedirect(route('admin.settings.edit'));

        $setting = StoreSetting::query()->firstOrFail();
        $this->assertSame('5511987654321', $setting->whatsapp_number);
        $this->assertSame('Frete Grátis em Todas as Joias', $setting->free_shipping_label);
        $this->assertFalse((bool) config('store.checkout.mercado_pago_enabled'));

        // Em produção, número placeholder é rejeitado (inclui CSRF token válido pois env=production ativa verificação CSRF)
        $this->get(route('admin.settings.edit'))->assertOk();
        $csrfToken = session()->token();

        $originalEnv = app()->environment();
        $this->app['env'] = 'production';
        try {
            $prodResponse = $this->from(route('admin.settings.edit'))
                ->put(route('admin.settings.update'), [
                    '_token' => $csrfToken,
                    'whatsapp_number' => '5511999999999',
                    'free_shipping_label' => 'Frete Grátis Produção',
                ]);

            $prodResponse->assertRedirect(route('admin.settings.edit'))
                ->assertSessionHasErrors('whatsapp_number');
        } finally {
            $this->app['env'] = $originalEnv;
        }

        $this->assertSame('5511987654321', $setting->fresh()->whatsapp_number);
    }
}

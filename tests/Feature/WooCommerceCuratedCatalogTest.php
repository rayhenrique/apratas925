<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class WooCommerceCuratedCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_selection_counts_each_row_once_and_applies_only_new_eligible_products_with_local_priority(): void
    {
        Storage::fake('public');
        $path = sys_get_temp_dir().'/'.Str::uuid();
        File::makeDirectory($path.'/2024', 0700, true);
        try {
            $this->writeExports($path);
            $options = ['--csv' => $path.'/wc.csv', '--xml' => $path.'/wc.xml', '--uploads' => $path, '--curated' => true];
            $selection = $this->import($options)['selection'];

            $this->assertSame(2, $selection['selected']);
            $this->assertSame(9, $selection['excluded']);
            $this->assertSame(4, $selection['review']);
            $this->assertSame([
                'venda_por_peso_ou_tabela' => 2,
                'material_nao_confirmado' => 1,
                'material_incompativel' => 1,
                'estoque_ausente' => 1,
                'estoque_zerado' => 1,
                'preco_zerado' => 1,
                'duplicidade_no_csv' => 2,
            ], $selection['excluded_by_reason']);
            $this->assertEquals(['Anéis' => 1, 'Colares' => 1], $selection['by_category']);
            $this->assertSame(5700, $selection['price_min_cents']);
            $this->assertSame(10990, $selection['price_max_cents']);
            $this->assertSame(1, $selection['products_with_local_image']);
            $this->assertSame(1, $selection['products_with_https_image_only']);
            $this->assertDatabaseCount('categories', 0);
            $this->assertDatabaseCount('woocommerce_imports', 0);

            $pilot = $options + ['--apply' => true, '--limit' => 1];
            $this->assertSame(1, $this->import($pilot + ['--skip-images' => true])['created']);
            $product = Product::sole();
            $variant = $product->variants()->sole();
            $this->assertSame('Colares', $product->category->name);
            $this->assertSame('Peso aproximado: 2,5 g. Mede 40 cm.', $product->description);
            $this->assertSame('109.90', $product->base_price);
            $this->assertSame('a-002', $variant->sku);
            $this->assertSame(12, $variant->stock_quantity);
            $this->assertFalse($product->is_active);
            $this->assertFalse($variant->is_active);
            $this->assertDatabaseHas('woocommerce_imports', ['legacy_id' => 2, 'product_id' => $product->id, 'curated' => true]);
            $this->assertSame(['COLAR + GARGANTILHAS'], json_decode(DB::table('woocommerce_imports')->value('category_paths'), true));
            $this->assertSame(['Peso (g)' => '2,50'], json_decode(DB::table('woocommerce_imports')->value('source_measurements'), true));

            $resume = $pilot + ['--resume' => true];
            $this->assertSame(1, $this->import($resume)['image_writes']);
            $this->assertSame(0, $this->import($resume)['image_writes']);
            $image = $product->images()->sole();
            Storage::disk('public')->delete($image->path);
            $product->update(['base_price' => '135.60']);
            $variant->update(['stock_quantity' => 9]);
            $this->assertSame(0, $this->import($resume)['image_writes']);
            $this->assertSame('135.60', $product->fresh()->base_price);
            $this->assertSame(9, $variant->fresh()->stock_quantity);
            $this->assertDatabaseCount('products', 1);

            ProductVariant::factory()->create(['sku' => 'A-001', 'stock_quantity' => 13]);
            $this->assertSame(1, $this->import($options)['selection']['excluded_by_reason']['conflito_catalogo_existente']);
            $this->assertSame(13, ProductVariant::where('sku', 'A-001')->sole()->stock_quantity);
        } finally {
            File::deleteDirectory($path);
        }
    }

    public function test_bulk_publication_authorizes_and_confirms_then_checks_each_selected_product(): void
    {
        Storage::fake('public');
        $first = $this->productForPublication();
        $second = $this->productForPublication();
        $noImage = $this->productForPublication(image: false);
        $noStock = $this->productForPublication(stock: 0);
        $noPrice = $this->productForPublication(overrides: ['base_price' => '0.00']);
        $wrongMaterial = $this->productForPublication(overrides: ['material_purity' => 'A confirmar']);
        $noCategory = $this->productForPublication(overrides: ['category_id' => Category::factory()->create(['is_active' => false])->id]);
        $notCurated = $this->productForPublication(curated: false);
        $changedSku = $this->productForPublication();
        $changedSku->variants()->update(['sku' => 'NEW-SKU']);
        $missingFile = $this->productForPublication();
        Storage::disk('public')->delete($missingFile->primaryImage->path);

        $route = route('admin.products.bulk-publish');
        $list = route('admin.products.index', ['curated' => '1']);
        $payload = ['product_ids' => [
            $first->id, $second->id, $noImage->id, $noStock->id, $noPrice->id, $wrongMaterial->id,
            $noCategory->id, $notCurated->id, $changedSku->id, $missingFile->id,
        ], 'confirm_publication' => '1'];
        $this->post($route, $payload)->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->post($route, $payload)->assertForbidden();
        $this->actingAs(User::factory()->admin()->create());

        $this->get($list)->assertOk()->assertSee('Publicar joias selecionadas')->assertSee($first->name)->assertDontSee($notCurated->name);
        $this->from('/favicon.ico')->post($route, ['product_ids' => $payload['product_ids']])
            ->assertRedirect($list)->assertSessionHasErrors('confirm_publication');
        $this->assertFalse($first->fresh()->is_active);
        $this->post($route.'?q=Anel&page=2', ['product_ids' => [$first->id]])
            ->assertRedirect(route('admin.products.index', ['curated' => '1', 'q' => 'Anel', 'page' => 2]));

        $this->from($list)->post($route, $payload)
            ->assertRedirect($list)
            ->assertSessionHas('status', 'Publicados: 2. Já ativos: 0. Pendentes: 8.')
            ->assertSessionHas('bulk_publication_failures', fn ($blocked) => count($blocked) === 8
                && $blocked[$noImage->id] === 'Adicione uma foto principal válida.'
                && $blocked[$noStock->id] === 'Informe um estoque positivo na variação.');

        $this->assertTrue($first->fresh()->is_active);
        $this->assertTrue($first->variants()->sole()->is_active);
        $this->assertTrue($second->fresh()->is_active);
        $this->assertSame(2, Product::query()->active()->count());
        $this->from('/favicon.ico')->post($route.'?q=Anel&page=2', $payload)
            ->assertRedirect(route('admin.products.index', ['curated' => '1', 'q' => 'Anel']))
            ->assertSessionHas('status', 'Publicados: 0. Já ativos: 2. Pendentes: 8.');

        $first->variants()->update(['is_active' => false]);
        $this->assertFalse($first->fresh()->isAvailableForSale());
        $this->post($route, ['product_ids' => [$first->id], 'confirm_publication' => '1'])
            ->assertSessionHas('bulk_publication_failures', [
                $first->id => 'Revise a variação inativa do produto já publicado.',
            ]);
        $this->assertTrue($first->fresh()->is_active);
        $this->assertFalse($first->variants()->sole()->is_active);
    }

    private function import(array $options): array
    {
        $status = Artisan::call('catalog:import-woocommerce', $options);
        $output = Artisan::output();
        $this->assertSame(0, $status, $output);

        return json_decode($output, true, flags: JSON_THROW_ON_ERROR);
    }

    private function writeExports(string $path): void
    {
        $csv = fopen($path.'/wc.csv', 'wb');
        fputcsv($csv, ['ID', 'Type', 'SKU', 'Name', 'Is featured?', 'Short description', 'Description', 'Stock', 'Regular price', 'Sale price', 'Categories', 'Images', 'Peso (g)'], ',', '"', '');
        $cases = [
            ['name' => 'Anel 1 de Prata 925', 'price' => '57', 'images' => 'https://legacy.example/remote.png'],
            ['name' => 'Colar de Prata 925', 'category' => 'COLAR + GARGANTILHAS', 'description' => 'Peso aproximado: 2,5 g. Mede 40 cm. Fale conosco no WhatsApp. Essa joia faz parte de um lote exclusivo de 15 peças.', 'weight' => '2,50'],
            ['description' => 'Medida 18 mm. Produto vendido no grama.'],
            ['description' => 'R$ 30,00 o grama.'],
            ['name' => 'Anel de material não declarado'],
            ['name' => 'Anel de aço banhado em prata 925'],
            ['stock' => ''],
            ['stock' => '0'],
            ['price' => '0,00'],
            ['stock' => '1500'],
            ['price' => '1400,00'],
            ['name' => 'Peça de Prata 925', 'category' => 'RIVIERAS'],
            ['sku' => 'DUPLICATE'],
            ['sku' => 'duplicate'],
            ['images' => ''],
        ];
        foreach ($cases as $index => $overrides) {
            $id = $index + 1;
            $data = array_replace([
                'id' => (string) $id, 'type' => 'simple', 'sku' => sprintf('a-%03d', $id), 'name' => "Joia $id de Prata 925",
                'featured' => '0', 'short' => '', 'description' => '', 'stock' => '12', 'price' => '109,90',
                'sale' => '', 'category' => 'ANEIS > ALIANÇA', 'images' => 'https://legacy.example/local.png', 'weight' => '',
            ], $overrides);
            fputcsv($csv, $data, ',', '"', '');
        }
        fclose($csv);

        File::put($path.'/wc.xml', <<<'XML'
            <rss version="2.0" xmlns:wp="http://wordpress.org/export/1.2/"><channel>
            <item><wp:post_type>attachment</wp:post_type><wp:attachment_url>https://legacy.example/remote.png</wp:attachment_url>
            <wp:postmeta><wp:meta_key>_wc_attachment_source</wp:meta_key><wp:meta_value>https://assets.rediredi.com/remote.png</wp:meta_value></wp:postmeta></item>
            <item><wp:post_type>attachment</wp:post_type><wp:attachment_url>https://legacy.example/local.png</wp:attachment_url>
            <wp:postmeta><wp:meta_key>_wp_attached_file</wp:meta_key><wp:meta_value>2024/local.png</wp:meta_value></wp:postmeta></item>
            </channel></rss>
            XML);
        imagepng(imagecreatetruecolor(120, 150), $path.'/2024/local.png');
    }

    private function productForPublication(array $overrides = [], bool $image = true, int $stock = 10, bool $curated = true): Product
    {
        $product = Product::factory()->create([
            'category_id' => Category::factory()->create(['is_active' => true])->id,
            'is_active' => false,
            'material_purity' => '925',
            'base_price' => '80.00',
            ...$overrides,
        ]);
        $variant = ProductVariant::factory()->for($product)->create(['is_active' => false, 'stock_quantity' => $stock, 'price_override' => null]);
        DB::table('woocommerce_imports')->insert([
            'legacy_id' => 10000 + $product->id, 'product_id' => $product->id, 'sku' => $variant->sku,
            'category_paths' => '["ANEIS"]', 'curated' => $curated,
        ]);
        if ($image) {
            $path = "products/{$product->id}/".Str::uuid().'.webp';
            $product->images()->create(['path' => $path, 'is_primary' => true, 'sort_order' => 0]);
            ob_start();
            imagewebp(imagecreatetruecolor(120, 150));
            Storage::disk('public')->put($path, ob_get_clean());
        }

        return $product;
    }
}

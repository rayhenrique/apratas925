<?php

namespace Tests\Feature;

use App\Exceptions\Admin\AdminDomainException;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Services\Admin\AdminCatalogService;
use App\Services\WooCommerceImageSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class WooCommerceImportTest extends TestCase
{
    use RefreshDatabase;

    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.Str::uuid();
        File::makeDirectory($this->directory.'/2024/10', 0700, true);
        $this->writeXml();
    }

    protected function tearDown(): void
    {
        if (isset($this->directory)) {
            File::deleteDirectory($this->directory);
        }

        parent::tearDown();
    }

    public function test_dry_run_then_apply_preserves_legacy_fields_skips_invalid_rows_and_leaves_existing_sku_untouched(): void
    {
        $existing = ProductVariant::factory()->create(['sku' => 'Taken-01', 'stock_quantity' => 42]);
        $this->writeCsv([
            $this->row(['name' => 'Anel de Prata 925', 'description' => '<p>Texto <b>legível</b></p><script>marker</script>[gallery ids="7"]']),
            $this->row(['id' => '2', 'sku' => 'No-stock', 'name' => 'Peça sem saldo', 'stock' => '']),
            $this->row(['id' => '3', 'sku' => 'Bad-price', 'name' => 'Peça com preço inválido', 'price' => '42,125']),
            $this->row(['id' => '4', 'sku' => 'taken-01', 'name' => 'Peça em conflito']),
            $this->row(['id' => '5', 'sku' => 'Ab-001', 'name' => 'Peça com SKU duplicado']),
        ]);

        $this->assertSame(0, Artisan::call('catalog:import-woocommerce', $this->importOptions()));
        $summary = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(1, $summary['eligible']);
        $this->assertSame(1, $summary['issues']['estoque_ausente']);
        $this->assertSame(1, $summary['issues']['preco_invalido_ou_precisao_excedida']);
        $this->assertDatabaseCount('woocommerce_imports', 0);

        $params = $this->importOptions(['--apply' => true, '--skip-images' => true, '--batch-size' => 2]);
        $this->artisan('catalog:import-woocommerce', $params)->assertSuccessful();

        $product = Product::where('slug', 'anel-original')->firstOrFail();
        $variant = $product->variants()->sole();
        $this->assertFalse($product->is_active);
        $this->assertTrue($product->is_featured);
        $this->assertFalse($variant->is_active);
        $this->assertFalse($product->category->is_active);
        $this->assertSame('Joias > Anéis', $product->category->name);
        $this->assertSame('Texto legível', $product->description);
        $this->assertSame('109.90', $product->base_price);
        $this->assertSame('Ab-001', $variant->sku);
        $this->assertSame(12, $variant->stock_quantity);
        $this->assertSame(['Joias > Anéis', 'Coleções'], json_decode(DB::table('woocommerce_imports')->value('category_paths'), true));

        $product->update(['base_price' => '123.45']);
        $variant->update(['stock_quantity' => 7]);
        $this->artisan('catalog:import-woocommerce', $params)->expectsOutputToContain('"created":0')->assertSuccessful();
        $this->assertDatabaseCount('woocommerce_imports', 1);
        $this->assertSame(42, $existing->fresh()->stock_quantity);
        $this->assertSame('123.45', $product->fresh()->base_price);
        $this->assertSame(7, $variant->fresh()->stock_quantity);
    }

    public function test_resume_adds_only_missing_local_images_and_restores_original_gallery_order(): void
    {
        $this->writeCsv([$this->row(['images' => 'https://legacy.example/main.png, https://legacy.example/side.png'])]);
        $this->createPng('side.png');
        $this->artisan('catalog:import-woocommerce', $this->importOptions(['--apply' => true]))
            ->expectsOutputToContain('"image_failures":1')
            ->assertFailed();

        $product = Product::sole();
        $side = $product->images()->sole();
        $this->assertTrue($side->is_primary);
        $this->assertSame(1, $side->sort_order);

        $this->createPng('main.png');
        $params = $this->importOptions(['--apply' => true, '--resume' => true]);
        $this->artisan('catalog:import-woocommerce', $params)->expectsOutputToContain('"image_writes":1')->assertSuccessful();
        $this->artisan('catalog:import-woocommerce', $params)->expectsOutputToContain('"image_writes":0')->assertSuccessful();

        $this->assertDatabaseCount('product_images', 2);
        $main = $product->primaryImage()->sole();
        $this->assertSame(0, $main->sort_order);
        $this->assertFalse($side->fresh()->is_primary);
        $path = Storage::disk('public')->path($main->path);
        [$width, $height, $type] = getimagesize($path);
        $this->assertSame([120, 160, IMAGETYPE_WEBP], [$width, $height, $type]);
        $this->assertGreaterThan(0, imagecolorat(imagecreatefromwebp($path), 0, 0) >> 24);
        Storage::disk('public')->delete($main->path);
        $this->artisan('catalog:import-woocommerce', $params)->assertSuccessful();
        $this->assertSame($main->id, ProductImage::where('path', $main->path)->sole()->id);
        Storage::disk('public')->assertExists($main->path);
    }

    public function test_rejects_dtd_and_unconfirmed_production_and_prevents_path_escape(): void
    {
        $this->writeCsv([$this->row()]);
        $xml = File::get($this->directory.'/export.xml');
        File::put($this->directory.'/export.xml', str_replace('<rss ', '<!DOCTYPE rss><rss ', $xml));
        $this->artisan('catalog:import-woocommerce', $this->importOptions(['--apply' => true]))
            ->expectsOutputToContain('DTD')
            ->assertFailed();
        $this->assertDatabaseCount('products', 0);

        $source = app(WooCommerceImageSource::class);
        $this->assertNull($source->localPath($this->directory.'/2024', '%2e%2e/export.xml'));
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('image_source_not_allowed');

        $this->app['env'] = 'production';
        try {
            $this->artisan('catalog:import-woocommerce', $this->importOptions(['--apply' => true, '--no-interaction' => true]))
                ->expectsOutputToContain('exige confirmação interativa')
                ->assertFailed();
        } finally {
            $this->app['env'] = 'testing';
        }

        $source->probe('https://different.example/main.png');
    }

    public function test_unconfirmed_material_is_flagged_and_cannot_be_published_without_review(): void
    {
        $this->writeCsv([$this->row(['name' => 'Pulseira de aço inox', 'description' => 'Valor conforme tabela vigente.'])]);
        $this->assertSame(0, Artisan::call('catalog:import-woocommerce', $this->importOptions(['--apply' => true])));
        $summary = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(1, $summary['issues']['material_possivelmente_incompativel']);
        $this->assertSame(1, $summary['issues']['possivel_venda_por_peso']);

        $product = Product::sole();
        $this->assertSame(AdminCatalogService::UNVERIFIED_MATERIAL, $product->material_purity);
        $this->expectException(AdminDomainException::class);

        app(AdminCatalogService::class)->toggleProductStatus($product);
    }

    private function importOptions(array $extra = []): array
    {
        return [
            '--csv' => $this->directory.'/products.csv',
            '--xml' => $this->directory.'/export.xml',
            '--uploads' => $this->directory,
            ...$extra,
        ];
    }

    private function row(array $data = []): array
    {
        return array_replace([
            'id' => '1', 'type' => 'simple', 'sku' => 'Ab-001', 'name' => 'Anel de Prata 925',
            'featured' => '1', 'short' => 'Joia', 'description' => 'Descrição completa',
            'stock' => '12', 'price' => '109,90', 'sale' => '',
            'categories' => 'Joias > Anéis, Coleções', 'images' => '',
        ], $data);
    }

    private function writeCsv(array $rows): void
    {
        $handle = fopen($this->directory.'/products.csv', 'wb');
        fputcsv($handle, ['ID', 'Type', 'SKU', 'Name', 'Is featured?', 'Short description', 'Description', 'Stock', 'Regular price', 'Sale price', 'Categories', 'Images'], ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($handle, $row, ',', '"', '');
        }
        fclose($handle);
    }

    private function writeXml(): void
    {
        File::put($this->directory.'/export.xml', <<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <rss version="2.0" xmlns:wp="http://wordpress.org/export/1.2/"><channel>
            <item><wp:post_id>1</wp:post_id><wp:post_type>product</wp:post_type><wp:post_name>anel-original</wp:post_name></item>
            <item>
                <wp:post_type>attachment</wp:post_type><wp:attachment_url>http://legacy.example/main.png</wp:attachment_url>
                <wp:postmeta><wp:meta_key>_wp_attached_file</wp:meta_key><wp:meta_value>2024/10/main.png</wp:meta_value></wp:postmeta>
                <wp:postmeta><wp:meta_key>_wc_attachment_source</wp:meta_key><wp:meta_value>https://different.example/main.png</wp:meta_value></wp:postmeta>
            </item>
            <item>
                <wp:post_type>attachment</wp:post_type><wp:attachment_url>http://legacy.example/side.png</wp:attachment_url>
                <wp:postmeta><wp:meta_key>_wp_attached_file</wp:meta_key><wp:meta_value>2024/10/side.png</wp:meta_value></wp:postmeta>
            </item>
            </channel></rss>
            XML);
    }

    private function createPng(string $name): void
    {
        $image = imagecreatetruecolor(120, 160);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 20, 50, 90, 80));
        imagepng($image, $this->directory.'/2024/10/'.$name);
    }
}

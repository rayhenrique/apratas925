<?php

namespace Tests\Feature;

use App\Exceptions\Admin\ProductImageException;
use App\Models\Product;
use App\Services\Admin\ProductImageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class WooCommerceImageRecoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_reported_slots_are_recovered_without_changing_product_or_existing_primary(): void
    {
        Storage::fake('public');
        $directory = sys_get_temp_dir().'/'.Str::uuid();
        File::makeDirectory($directory);
        try {
            $product = Product::factory()->create(['is_active' => false, 'base_price' => '97.50']);
            $product->variants()->create(['sku' => 'ABC-1', 'label' => 'Padrão', 'stock_quantity' => 7, 'is_active' => false]);
            DB::table('woocommerce_imports')->insert(['legacy_id' => 1, 'product_id' => $product->id, 'sku' => 'ABC-1', 'category_paths' => '[]', 'curated' => true]);
            $media = app(ProductImageService::class);
            $existing = $media->importPath($product, 'legacy.example/current.png');
            $primary = $product->images()->create(['path' => $existing, 'sort_order' => 1, 'is_primary' => true, 'alt_text' => 'Legenda revisada']);
            $options = $this->exports($directory);
            Storage::disk('public')->put($existing, File::get($directory.'/local.png'));
            $checksum = hash_file('sha256', Storage::disk('public')->path($existing));

            $result = $this->recover($options);
            $this->assertSame(1, $result['recoverable']);
            $this->assertDatabaseCount('product_images', 1);

            $result = $this->recover($options + ['--apply' => true]);
            $this->assertSame(1, $result['recovered']);
            $image = $product->images()->where('sort_order', 0)->sole();
            $blob = Storage::disk('public')->path($image->path);
            $this->assertSame([1600, 200, IMAGETYPE_WEBP], array_slice(getimagesize($blob), 0, 3));
            $this->assertGreaterThan(0, imagecolorat(imagecreatefromwebp($blob), 0, 0) >> 24);
            $this->assertSame($primary->id, $product->primaryImage()->sole()->id);
            $this->assertSame('Legenda revisada', $primary->fresh()->alt_text);
            $this->assertSame($checksum, hash_file('sha256', Storage::disk('public')->path($existing)));
            $this->assertFalse($product->fresh()->is_active);
            $this->assertSame('97.50', $product->fresh()->base_price);
            $this->assertSame(7, $product->variants()->sole()->stock_quantity);
            $this->assertSame(1, $this->recover($options + ['--apply' => true])['preserved']);
            $this->assertDatabaseCount('product_images', 2);

            $product->images()->create(['path' => 'products/'.$product->id.'/manual.webp', 'sort_order' => 3, 'is_primary' => false]);
            $image->delete();
            Storage::disk('public')->delete($image->path);
            $this->assertSame(['image_gallery_manually_changed' => 1], $this->recover($options + ['--apply' => true])['reasons']);
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_recovery_enforces_mime_and_size_without_altering_default_limit(): void
    {
        $media = app(ProductImageService::class);
        $fake = UploadedFile::fake()->createWithContent('invalid.jpg', 'Dados que não são uma imagem.');
        try {
            $media->validateUploadedImage($fake, recovery: true);
            $this->fail('O MIME real precisa ser verificado.');
        } catch (ProductImageException $exception) {
            $this->assertSame('image_format', $exception->imageReason());
        }
        $image = UploadedFile::fake()->image('large.png', 120, 120);
        $handle = fopen($image->getPathname(), 'r+b');
        ftruncate($handle, 6 * 1024 * 1024);
        clearstatcache(true, $image->getPathname());
        try {
            $media->validateUploadedImage($image);
            $this->fail('O limite padrão deve continuar abaixo de 6 MiB.');
        } catch (ProductImageException $exception) {
            $this->assertSame('image_bytes', $exception->imageReason());
        }
        $this->assertSame('image_bytes', $media->validateUploadedImage($image, recovery: true)['legacy_reason']);
        ftruncate($handle, 17 * 1024 * 1024);
        fclose($handle);
        clearstatcache(true, $image->getPathname());
        $this->expectExceptionCode(ProductImageException::BYTES);
        $media->validateUploadedImage($image, recovery: true);
    }

    private function recover(array $options): array
    {
        $exit = Artisan::call('catalog:recover-woocommerce-images', $options);
        $output = Artisan::output();
        $this->assertSame(0, $exit, $output);

        return json_decode($output, true, flags: JSON_THROW_ON_ERROR);
    }

    private function exports(string $directory): array
    {
        $csv = fopen($directory.'/source.csv', 'wb');
        fputcsv($csv, ['ID', 'Type', 'SKU', 'Name', 'Is featured?', 'Short description', 'Description', 'Stock', 'Regular price', 'Sale price', 'Categories', 'Images'], ',', '"', '');
        fputcsv($csv, ['1', 'simple', 'ABC-1', 'Anel de Prata 925', '0', '', '', '7', '97.50', '', 'ANEIS',
            'https://legacy.example/failed.png, https://legacy.example/current.png, https://legacy.example/other.png'], ',', '"', '');
        fclose($csv);
        File::put($directory.'/source.xml', <<<'XML'
            <rss version="2.0" xmlns:wp="http://wordpress.org/export/1.2/"><channel>
            <item><wp:post_type>attachment</wp:post_type><wp:attachment_url>https://legacy.example/failed.png</wp:attachment_url>
            <wp:postmeta><wp:meta_key>_wp_attached_file</wp:meta_key><wp:meta_value>local.png</wp:meta_value></wp:postmeta></item>
            </channel></rss>
            XML);
        File::put($directory.'/failures.jsonl', json_encode(['row' => 1, 'legacy_id' => 1, 'sku' => 'ABC-1', 'position' => 0, 'code' => 'image_transfer_63'])."\n");
        $png = imagecreatetruecolor(2000, 250);
        imagealphablending($png, false);
        imagesavealpha($png, true);
        imagefill($png, 0, 0, imagecolorallocatealpha($png, 50, 75, 100, 70));
        imagepng($png, $directory.'/local.png');

        return ['--csv' => $directory.'/source.csv', '--xml' => $directory.'/source.xml', '--report' => $directory.'/failures.jsonl', '--uploads' => $directory];
    }
}

<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class AdminProductImageBatchTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_creates_product_with_ordered_images_selected_primary_and_proportional_webp(): void
    {
        $disk = Storage::fake('public');
        $this->actingAs(User::factory()->admin()->create());
        $category = Category::factory()->create();

        $this->post(route('admin.products.store'), $this->fields($category) + [
            'images' => [
                UploadedFile::fake()->image('frente.png', 2800, 1400),
                UploadedFile::fake()->image('verso.jpg', 400, 300),
            ],
            'image_count' => 2,
            'primary_image' => 1,
        ])->assertSessionHasNoErrors();

        $product = Product::query()->where('slug', 'brinco-luz')->firstOrFail();
        $images = $product->images()->orderBy('sort_order')->get();
        $this->assertCount(2, $images);
        $this->assertSame([false, true], $images->pluck('is_primary')->all());
        $this->assertSame([2400, 1200, IMAGETYPE_WEBP], array_slice(getimagesizefromstring($disk->get($images[0]->path)), 0, 3));
        $this->assertSame([400, 300, IMAGETYPE_WEBP], array_slice(getimagesizefromstring($disk->get($images[1]->path)), 0, 3));
    }

    public function test_edit_appends_photos_and_only_replaces_the_existing_primary_when_selected(): void
    {
        $disk = Storage::fake('public');
        $this->actingAs(User::factory()->admin()->create());
        $product = Product::factory()->create();
        $original = ProductImage::factory()->for($product)->create(['is_primary' => true, 'sort_order' => 4]);
        $disk->put($original->path, 'foto anterior');
        $fields = $this->fields($product->category);

        $this->put(route('admin.products.update', $product), $fields + [
            'images' => [UploadedFile::fake()->image('nova.jpg', 300, 300)],
        ])->assertSessionHasNoErrors();

        $this->assertTrue($original->fresh()->is_primary);
        $this->assertSame([4, 5], $product->images()->orderBy('sort_order')->pluck('sort_order')->all());

        $this->put(route('admin.products.update', $product), $fields + [
            'images' => [UploadedFile::fake()->image('principal.jpg', 300, 300)],
            'primary_image' => 0,
        ])->assertSessionHasNoErrors();

        $this->assertFalse($original->fresh()->is_primary);
        $this->assertSame(6, $product->primaryImage()->firstOrFail()->sort_order);
        $this->assertSame('foto anterior', $disk->get($original->path));
    }

    public function test_invalid_later_file_rolls_back_product_creation_and_removes_first_file(): void
    {
        $disk = Storage::fake('public');
        $this->actingAs(User::factory()->admin()->create());
        $category = Category::factory()->create();

        $this->post(route('admin.products.store'), $this->fields($category) + [
            'images' => [
                UploadedFile::fake()->image('primeira.jpg', 300, 300),
                UploadedFile::fake()->createWithContent('fraude.png', 'conteúdo que não é imagem'),
            ],
        ])->assertSessionHasErrors('images.1');

        $this->assertDatabaseMissing('products', ['slug' => 'brinco-luz']);
        $this->assertDatabaseCount('product_images', 0);
        $this->assertSame([], $disk->allFiles('products'));
    }

    public function test_storage_failure_keeps_previous_product_and_gallery(): void
    {
        $disk = Storage::fake('public');
        $this->actingAs(User::factory()->admin()->create());
        $product = Product::factory()->create(['name' => 'Nome original']);
        $original = ProductImage::factory()->for($product)->create(['is_primary' => true]);
        $disk->put($original->path, 'foto anterior');

        $storage = Mockery::mock(Filesystem::class);
        $storage->expects('put')->twice()->andReturnUsing($disk->put(...), static fn (): bool => false);
        $storage->allows('exists')->andReturnUsing($disk->exists(...));
        $storage->allows('delete')->andReturnUsing($disk->delete(...));
        Storage::shouldReceive('disk')->with('public')->andReturn($storage);

        $this->put(route('admin.products.update', $product), $this->fields($product->category) + [
            'images' => [
                UploadedFile::fake()->image('primeira.jpg', 300, 300),
                UploadedFile::fake()->image('segunda.jpg', 300, 300),
            ],
            'primary_image' => 0,
        ])->assertSessionHasErrors('images.1');

        $this->assertSame('Nome original', $product->fresh()->name);
        $this->assertTrue($original->fresh()->is_primary);
        $this->assertSame([$original->path], $disk->allFiles('products'));
    }

    public function test_batch_limits_primary_index_and_permissions_are_validated_before_saving(): void
    {
        Storage::fake('public');
        $fields = $this->fields(Category::factory()->create());
        $this->actingAs(User::factory()->create());
        $this->post(route('admin.products.store'), $fields + [
            'images' => [UploadedFile::fake()->image('foto.jpg')],
        ])->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        config(['store.images.batch_max_files' => 1]);
        $this->post(route('admin.products.store'), $fields + [
            'images' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
        ])->assertSessionHasErrors('images');

        config(['store.images.batch_max_files' => 8, 'store.images.batch_max_kb' => 5]);
        $this->post(route('admin.products.store'), $fields + [
            'images' => [UploadedFile::fake()->image('a.jpg')->size(3), UploadedFile::fake()->image('b.jpg')->size(3)],
        ])->assertSessionHasErrors('images');

        $this->post(route('admin.products.store'), $fields + [
            'images' => [UploadedFile::fake()->image('foto.jpg')],
            'primary_image' => 7,
            'image_count' => 2,
        ])->assertSessionHasErrors(['primary_image', 'image_count']);
        $this->assertDatabaseMissing('products', ['slug' => 'brinco-luz']);
    }

    /** @return array<string, mixed> */
    private function fields(Category $category): array
    {
        return [
            'category_id' => $category->id,
            'name' => 'Brinco Luz',
            'slug' => 'brinco-luz',
            'material_purity' => '925',
            'base_price' => '49.90',
            'is_active' => '0',
        ];
    }
}

<?php

namespace Tests\Feature;

use App\Enums\CheckoutChannel;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentTransaction;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\StoreSetting;
use App\Models\User;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Phase2ModelsAndFactoriesTest extends TestCase
{
    use RefreshDatabase;

    public function test_soft_deletes_trait_is_applied_exclusively_to_category_product_and_product_variant(): void
    {
        $softDeletable = [
            Category::class,
            Product::class,
            ProductVariant::class,
        ];

        $nonSoftDeletable = [
            User::class,
            ProductImage::class,
            Order::class,
            OrderItem::class,
            PaymentTransaction::class,
            StoreSetting::class,
        ];

        foreach ($softDeletable as $modelClass) {
            $this->assertContains(
                SoftDeletes::class,
                class_uses_recursive($modelClass),
                "{$modelClass} deve usar SoftDeletes."
            );
        }

        foreach ($nonSoftDeletable as $modelClass) {
            $this->assertNotContains(
                SoftDeletes::class,
                class_uses_recursive($modelClass),
                "{$modelClass} não deve usar SoftDeletes."
            );
        }
    }

    public function test_user_role_is_protected_against_mass_assignment(): void
    {
        $created = User::create([
            'name' => 'Tentativa Escalação',
            'email' => 'escalacao@apratas925.test',
            'phone' => '5511999990001',
            'password' => 'SenhaForte!925#2026',
            'role' => UserRole::Admin->value,
        ]);

        $created->refresh();
        $this->assertSame(UserRole::Customer, $created->role);
        $this->assertTrue($created->isCustomer());
        $this->assertFalse($created->isAdmin());
        $this->assertTrue(Hash::check('SenhaForte!925#2026', $created->password));

        $created->fill(['role' => UserRole::Admin->value])->save();
        $created->refresh();
        $this->assertSame(UserRole::Customer, $created->role);

        // Atribuição explícita e factory admin funcionam normalmente
        $created->role = UserRole::Admin;
        $created->save();
        $this->assertTrue($created->fresh()->isAdmin());

        $factoryAdmin = User::factory()->admin()->create();
        $this->assertSame(UserRole::Admin, $factoryAdmin->role);
        $this->assertTrue($factoryAdmin->isAdmin());
    }

    public function test_eloquent_relationships_and_typed_casts_work_across_all_models(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->create(['is_active' => true, 'sort_order' => 2]);
        $product = Product::factory()->featured()->for($category)->create(['base_price' => '259.90']);
        $secondaryImage = ProductImage::factory()->for($product)->create(['sort_order' => 2]);
        $primaryImage = ProductImage::factory()->primary()->for($product)->create();
        $variant = ProductVariant::factory()->for($product)->create([
            'price_override' => '239.50',
            'stock_quantity' => 7,
        ]);

        $order = Order::factory()->for($user)->viaWhatsApp()->paid()->create([
            'subtotal_amount' => '479.00',
            'shipping_amount' => '0.00',
            'total_amount' => '479.00',
        ]);

        $orderItem = OrderItem::factory()->for($order)->for($variant, 'productVariant')->create([
            'product_name' => $product->name,
            'variant_label' => $variant->label,
            'sku' => $variant->sku,
            'unit_price' => '239.50',
            'quantity' => 2,
            'line_total' => '479.00',
        ]);

        $transaction = PaymentTransaction::factory()
            ->for($order)
            ->approved('MP-12345678')
            ->withPayload(['id' => 12345678, 'status' => 'approved'])
            ->create(['amount' => '479.00']);

        $setting = StoreSetting::factory()->create();

        // Relacionamentos ida e volta
        $this->assertTrue($category->products->contains($product));
        $this->assertTrue($product->category->is($category));
        $this->assertCount(2, $product->images);
        $this->assertTrue($product->primaryImage->is($primaryImage));
        $this->assertFalse($product->primaryImage->is($secondaryImage));
        $this->assertTrue($primaryImage->product->is($product));
        $this->assertTrue($product->variants->contains($variant));
        $this->assertTrue($variant->product->is($product));
        $this->assertTrue($variant->orderItems->contains($orderItem));

        $this->assertTrue($user->orders->contains($order));
        $this->assertTrue($order->user->is($user));
        $this->assertTrue($order->items->contains($orderItem));
        $this->assertTrue($orderItem->order->is($order));
        $this->assertTrue($orderItem->productVariant->is($variant));
        $this->assertTrue($order->paymentTransactions->contains($transaction));
        $this->assertTrue($transaction->order->is($order));

        // Casts e enums
        $this->assertIsBool($category->is_active);
        $this->assertIsInt($category->sort_order);
        $this->assertSame('259.90', $product->base_price);
        $this->assertIsBool($product->is_featured);
        $this->assertSame('239.50', $variant->price_override);
        $this->assertIsInt($variant->stock_quantity);
        $this->assertSame(CheckoutChannel::WhatsApp, $order->checkout_channel);
        $this->assertSame('WhatsApp', $order->checkout_channel->label());
        $this->assertSame(OrderStatus::Paid, $order->status);
        $this->assertSame('Pago', $order->status->label());
        $this->assertSame('0.00', $order->shipping_amount);
        $this->assertSame('479.00', $order->total_amount);
        $this->assertSame('479.00', $orderItem->line_total);
        $this->assertIsArray($transaction->payload);
        $this->assertSame(12345678, $transaction->payload['id']);
        $this->assertNotNull($transaction->processed_at);
        $this->assertSame('5511987654321', $setting->whatsapp_number);
    }

    public function test_effective_price_uses_override_preserves_decimal_precision_and_zero_price(): void
    {
        $product = Product::factory()->create([
            'base_price' => '12345678.95',
        ]);

        $inheritedVariant = ProductVariant::factory()->for($product)->create([
            'price_override' => null,
        ]);

        $overriddenVariant = ProductVariant::factory()->for($product)->withPriceOverride('987654.32')->create();
        $zeroPriceVariant = ProductVariant::factory()->for($product)->zeroPrice()->create();

        $this->assertSame('12345678.95', $inheritedVariant->fresh('product')->effective_price);
        $this->assertSame('987654.32', $overriddenVariant->fresh('product')->effective_price);
        $this->assertSame('0.00', $zeroPriceVariant->fresh('product')->effective_price);
        $this->assertNotSame('12345678.95', $zeroPriceVariant->fresh('product')->effective_price);
    }

    public function test_reusable_scopes_and_commercial_availability_enforce_active_hierarchy_and_avoid_n_plus_one(): void
    {
        $activeCategory = Category::factory()->create(['is_active' => true, 'sort_order' => 1]);
        $inactiveCategory = Category::factory()->inactive()->create(['sort_order' => 2]);
        $deletedCategory = Category::factory()->create(['is_active' => true, 'sort_order' => 3]);
        $deletedCategory->delete();

        $sellableProduct = Product::factory()->featured()->for($activeCategory)->create(['is_active' => true]);
        $sellableVariant = ProductVariant::factory()->for($sellableProduct)->create([
            'is_active' => true,
            'stock_quantity' => 3,
        ]);

        $outOfStockVariant = ProductVariant::factory()->for($sellableProduct)->outOfStock()->create();
        $inactiveVariant = ProductVariant::factory()->for($sellableProduct)->inactive()->create(['stock_quantity' => 10]);
        $deletedVariant = ProductVariant::factory()->for($sellableProduct)->create(['stock_quantity' => 10]);
        $deletedVariant->delete();

        $inactiveProduct = Product::factory()->inactive()->for($activeCategory)->create();
        $variantOnInactiveProduct = ProductVariant::factory()->for($inactiveProduct)->create(['stock_quantity' => 10]);

        $deletedProduct = Product::factory()->for($activeCategory)->create();
        $variantOnDeletedProduct = ProductVariant::factory()->for($deletedProduct)->create(['stock_quantity' => 10]);
        $deletedProduct->delete();

        $productOnInactiveCat = Product::factory()->for($inactiveCategory)->create();
        $variantOnInactiveCat = ProductVariant::factory()->for($productOnInactiveCat)->create(['stock_quantity' => 10]);

        $productOnDeletedCat = Product::factory()->for($deletedCategory)->create();
        $variantOnDeletedCat = ProductVariant::factory()->for($productOnDeletedCat)->create(['stock_quantity' => 10]);

        // Scopes de Category, Product, ProductVariant e Order
        $this->assertSame([$activeCategory->id], Category::active()->ordered()->pluck('id')->all());
        $this->assertSame([$sellableProduct->id], Product::availableForSale()->pluck('id')->all());
        $this->assertSame([$sellableProduct->id], Product::active()->featured()->pluck('id')->all());
        $this->assertSame([$sellableVariant->id], ProductVariant::availableForSale()->pluck('id')->all());
        $this->assertSame([$sellableVariant->id], ProductVariant::availableForSale(3)->pluck('id')->all());
        $this->assertSame([], ProductVariant::availableForSale(4)->pluck('id')->all());

        // Checagem de instância com eager loading sem queries N+1
        $loadedVariants = ProductVariant::with('product.category')
            ->withTrashed()
            ->whereIn('id', [
                $sellableVariant->id,
                $outOfStockVariant->id,
                $inactiveVariant->id,
                $deletedVariant->id,
                $variantOnInactiveProduct->id,
                $variantOnDeletedProduct->id,
                $variantOnInactiveCat->id,
                $variantOnDeletedCat->id,
            ])
            ->get()
            ->keyBy('id');

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->assertTrue($loadedVariants[$sellableVariant->id]->isAvailableForSale(1));
        $this->assertTrue($loadedVariants[$sellableVariant->id]->isAvailableForSale(3));
        $this->assertFalse($loadedVariants[$sellableVariant->id]->isAvailableForSale(4));
        $this->assertFalse($loadedVariants[$sellableVariant->id]->isAvailableForSale(0));

        $this->assertFalse($loadedVariants[$outOfStockVariant->id]->isAvailableForSale());
        $this->assertFalse($loadedVariants[$inactiveVariant->id]->isAvailableForSale());
        $this->assertFalse($loadedVariants[$deletedVariant->id]->isAvailableForSale());
        $this->assertFalse($loadedVariants[$variantOnInactiveProduct->id]->isAvailableForSale());
        $this->assertFalse($loadedVariants[$variantOnDeletedProduct->id]->isAvailableForSale());
        $this->assertFalse($loadedVariants[$variantOnInactiveCat->id]->isAvailableForSale());
        $this->assertFalse($loadedVariants[$variantOnDeletedCat->id]->isAvailableForSale());

        $this->assertCount(0, DB::getQueryLog());
        DB::disableQueryLog();

        $loadedProduct = Product::with(['category', 'variants'])->findOrFail($sellableProduct->id);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->assertTrue($loadedProduct->isAvailableForSale(3));
        $this->assertFalse($loadedProduct->isAvailableForSale(4));
        $this->assertCount(0, DB::getQueryLog());
        DB::disableQueryLog();

        // Scopes de Order e ProductImage
        $waOrder = Order::factory()->viaWhatsApp()->create();
        $mpOrder = Order::factory()->viaMercadoPago()->paid()->create();

        $this->assertSame([$waOrder->id], Order::byChannel(CheckoutChannel::WhatsApp)->pluck('id')->all());
        $this->assertSame([$mpOrder->id], Order::withStatus(OrderStatus::Paid)->pluck('id')->all());
    }

    public function test_order_history_is_preserved_after_variant_soft_delete_and_force_delete(): void
    {
        $variant = ProductVariant::factory()->create([
            'label' => 'Aro 16',
            'sku' => 'AP-HIST-001',
        ]);

        $order = Order::factory()->guest()->create([
            'order_number' => 'AP-000999',
        ]);

        $orderItem = OrderItem::factory()->for($order)->for($variant, 'productVariant')->create([
            'product_name' => 'Anel Histórico Prata 925',
            'variant_label' => 'Aro 16',
            'sku' => 'AP-HIST-001',
            'unit_price' => '189.90',
            'quantity' => 1,
            'line_total' => '189.90',
        ]);

        // Soft delete da variação preserva relação via withTrashed() e snapshot do item
        $variant->delete();

        $freshItem = OrderItem::with('productVariant')->findOrFail($orderItem->id);
        $this->assertNotNull($freshItem->productVariant);
        $this->assertTrue($freshItem->productVariant->trashed());
        $this->assertSame('AP-HIST-001', $freshItem->sku);
        $this->assertSame('189.90', $freshItem->line_total);

        // Force delete define product_variant_id como null (FK nullOnDelete), mantendo snapshot
        $variant->forceDelete();

        $freshItemAfterForce = OrderItem::findOrFail($orderItem->id);
        $this->assertNull($freshItemAfterForce->product_variant_id);
        $this->assertNull($freshItemAfterForce->productVariant);
        $this->assertSame('Anel Histórico Prata 925', $freshItemAfterForce->product_name);
        $this->assertSame('Aro 16', $freshItemAfterForce->variant_label);
        $this->assertSame('AP-HIST-001', $freshItemAfterForce->sku);
        $this->assertSame('189.90', $freshItemAfterForce->line_total);
    }

    public function test_all_factories_and_states_create_valid_records(): void
    {
        $user = User::factory()->unverified()->create();
        $category = Category::factory()->inactive()->create();
        $product = Product::factory()->featured()->create();
        $image = ProductImage::factory()->primary()->create();
        $variant = ProductVariant::factory()->outOfStock()->create();
        $order = Order::factory()->shipped()->create();
        $item = OrderItem::factory()->withoutVariant()->create();
        $tx = PaymentTransaction::factory()->rejected()->create();
        $setting = StoreSetting::factory()->create();

        $this->assertNull($user->email_verified_at);
        $this->assertFalse($category->is_active);
        $this->assertTrue($product->is_featured);
        $this->assertTrue($image->is_primary);
        $this->assertSame(0, $variant->stock_quantity);
        $this->assertSame(OrderStatus::Shipped, $order->status);
        $this->assertNull($item->product_variant_id);
        $this->assertSame('rejected', $tx->status);
        $this->assertSame('Frete Grátis para Todo o Brasil', $setting->free_shipping_label);
    }
}

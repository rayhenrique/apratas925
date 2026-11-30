<?php

use App\Http\Controllers\Account\OrderController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Admin\CategoryController as AdminCategoryController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\HelpController as AdminHelpController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\ProductController as AdminProductController;
use App\Http\Controllers\Admin\ProductImageController as AdminProductImageController;
use App\Http\Controllers\Admin\ProductVariantController as AdminProductVariantController;
use App\Http\Controllers\Admin\ReleaseController as AdminReleaseController;
use App\Http\Controllers\Admin\StoreSettingController as AdminStoreSettingController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\DesignSystemController;
use App\Http\Controllers\GuestOrderController;
use App\Http\Controllers\HelpController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LegalPageController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\StorefrontAudienceController;
use App\Http\Middleware\CollectStorefrontAudience;
use App\Services\LegalDocuments;
use Illuminate\Support\Facades\Route;

Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');

Route::middleware(CollectStorefrontAudience::class)->group(function (): void {
    Route::get('/', HomeController::class)->name('home');
    Route::get('/produtos', [ProductController::class, 'index'])->name('products.index');
    Route::get('/produtos/{slug}', [ProductController::class, 'show'])->name('products.show');
    Route::get('/ajuda', HelpController::class)->name('help.index');

    foreach (array_keys(LegalDocuments::PAGES) as $slug) {
        Route::get('/'.$slug, LegalPageController::class)->defaults('document', $slug)->name('legal.'.$slug);
    }
});

Route::post('/estatisticas/whatsapp', StorefrontAudienceController::class)
    ->middleware('throttle:audience-whatsapp')
    ->name('audience.whatsapp');

Route::get('/carrinho', [CartController::class, 'index'])->name('cart.index');
Route::post('/carrinho/itens', [CartController::class, 'store'])
    ->middleware('throttle:cart-mutations')
    ->block(lockSeconds: 10, waitSeconds: 10)
    ->name('cart.items.store');
Route::patch('/carrinho/itens/{variantId}', [CartController::class, 'update'])
    ->whereNumber('variantId')
    ->middleware('throttle:cart-mutations')
    ->block(lockSeconds: 10, waitSeconds: 10)
    ->name('cart.items.update');
Route::delete('/carrinho/itens/{variantId}', [CartController::class, 'destroy'])
    ->whereNumber('variantId')
    ->middleware('throttle:cart-mutations')
    ->block(lockSeconds: 10, waitSeconds: 10)
    ->name('cart.items.destroy');
Route::delete('/carrinho', [CartController::class, 'clear'])
    ->middleware('throttle:cart-mutations')
    ->block(lockSeconds: 10, waitSeconds: 10)
    ->name('cart.clear');

Route::middleware('sensitive.headers')->group(function (): void {
    Route::get('/checkout', [CheckoutController::class, 'create'])
        ->middleware('throttle:checkout-page')
        ->block(lockSeconds: 10, waitSeconds: 10)
        ->name('checkout.index');

    Route::post('/checkout', [CheckoutController::class, 'store'])
        ->middleware('throttle:checkout-submissions')
        ->block(lockSeconds: 10, waitSeconds: 10)
        ->name('checkout.store');

    Route::get('/pedidos/acompanhar/{token}', [GuestOrderController::class, 'show'])
        ->where('token', '[A-Za-z0-9_-]{1,128}')
        ->middleware('throttle:guest-order-lookup')
        ->name('orders.guest.show');
});

Route::middleware(['guest', 'sensitive.headers'])->group(function (): void {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:auth-login')
        ->name('login.store');

    Route::get('/cadastro', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/cadastro', [RegisteredUserController::class, 'store'])
        ->middleware('throttle:auth-register')
        ->name('register.store');

    Route::get('/esqueci-minha-senha', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');
    Route::post('/esqueci-minha-senha', [PasswordResetLinkController::class, 'store'])
        ->middleware('throttle:auth-password-reset')
        ->name('password.email');

    Route::get('/redefinir-senha/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');
    Route::post('/redefinir-senha', [NewPasswordController::class, 'store'])
        ->middleware('throttle:auth-password-reset')
        ->name('password.store');
});

Route::middleware(['auth', 'sensitive.headers'])->group(function (): void {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    Route::get('/minha-conta/pedidos', [OrderController::class, 'index'])->name('account.orders.index');
    Route::get('/minha-conta/pedidos/{order}', [OrderController::class, 'show'])->name('account.orders.show');
});

Route::middleware(['auth', 'admin', 'sensitive.headers'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function (): void {
        Route::get('/', DashboardController::class)->name('dashboard');

        // Categorias (soft delete + restauração controlada; sem exclusão física)
        Route::get('/categorias', [AdminCategoryController::class, 'index'])->name('categories.index');
        Route::get('/categorias/criar', [AdminCategoryController::class, 'create'])->name('categories.create');
        Route::post('/categorias', [AdminCategoryController::class, 'store'])->name('categories.store');
        Route::get('/categorias/{category}/editar', [AdminCategoryController::class, 'edit'])
            ->whereNumber('category')
            ->name('categories.edit');
        Route::put('/categorias/{category}', [AdminCategoryController::class, 'update'])
            ->whereNumber('category')
            ->name('categories.update');
        Route::patch('/categorias/{category}/alternar-status', [AdminCategoryController::class, 'toggleStatus'])
            ->whereNumber('category')
            ->name('categories.toggle-status');
        Route::delete('/categorias/{category}', [AdminCategoryController::class, 'destroy'])
            ->whereNumber('category')
            ->name('categories.destroy');
        Route::post('/categorias/{categoryId}/restaurar', [AdminCategoryController::class, 'restore'])
            ->whereNumber('categoryId')
            ->name('categories.restore');

        // Produtos (soft delete + restauração controlada; sem exclusão física)
        Route::get('/produtos', [AdminProductController::class, 'index'])->name('products.index');
        Route::get('/produtos/criar', [AdminProductController::class, 'create'])->name('products.create');
        Route::post('/produtos', [AdminProductController::class, 'store'])->name('products.store');
        Route::post('/produtos/publicar-em-lote', [AdminProductController::class, 'bulkPublish'])->name('products.bulk-publish');
        Route::get('/produtos/{product}/editar', [AdminProductController::class, 'edit'])
            ->whereNumber('product')
            ->name('products.edit');
        Route::put('/produtos/{product}', [AdminProductController::class, 'update'])
            ->whereNumber('product')
            ->name('products.update');
        Route::patch('/produtos/{product}/alternar-status', [AdminProductController::class, 'toggleStatus'])
            ->whereNumber('product')
            ->name('products.toggle-status');
        Route::delete('/produtos/{product}', [AdminProductController::class, 'destroy'])
            ->whereNumber('product')
            ->name('products.destroy');
        Route::post('/produtos/{productId}/restaurar', [AdminProductController::class, 'restore'])
            ->whereNumber('productId')
            ->name('products.restore');

        // Imagens de produto (escopo amarrado ao produto)
        Route::scopeBindings()->group(function (): void {
            Route::post('/produtos/{product}/imagens', [AdminProductImageController::class, 'store'])
                ->whereNumber('product')
                ->name('products.images.store');
            Route::patch('/produtos/{product}/imagens/{image}', [AdminProductImageController::class, 'update'])
                ->whereNumber(['product', 'image'])
                ->name('products.images.update');
            Route::patch('/produtos/{product}/imagens/{image}/principal', [AdminProductImageController::class, 'setPrimary'])
                ->whereNumber(['product', 'image'])
                ->name('products.images.set-primary');
            Route::delete('/produtos/{product}/imagens/{image}', [AdminProductImageController::class, 'destroy'])
                ->whereNumber(['product', 'image'])
                ->name('products.images.destroy');
        });

        // Variações e ajuste transacional de estoque
        Route::get('/variacoes', [AdminProductVariantController::class, 'index'])->name('variants.index');
        Route::scopeBindings()->group(function (): void {
            Route::post('/produtos/{product}/variacoes', [AdminProductVariantController::class, 'store'])
                ->whereNumber('product')
                ->name('products.variants.store');
            Route::put('/produtos/{product}/variacoes/{variant}', [AdminProductVariantController::class, 'update'])
                ->whereNumber(['product', 'variant'])
                ->name('products.variants.update');
            Route::post('/produtos/{product}/variacoes/{variant}/ajustar-estoque', [AdminProductVariantController::class, 'adjustStock'])
                ->whereNumber(['product', 'variant'])
                ->name('products.variants.adjust-stock');
            Route::delete('/produtos/{product}/variacoes/{variant}', [AdminProductVariantController::class, 'destroy'])
                ->whereNumber(['product', 'variant'])
                ->name('products.variants.destroy');
        });
        Route::post('/produtos/{productId}/variacoes/{variantId}/restaurar', [AdminProductVariantController::class, 'restore'])
            ->whereNumber(['productId', 'variantId'])
            ->name('products.variants.restore');

        // Pedidos (transições via OrderService; sem exclusão física)
        Route::get('/pedidos', [AdminOrderController::class, 'index'])->name('orders.index');
        Route::get('/pedidos/{order}', [AdminOrderController::class, 'show'])
            ->whereNumber('order')
            ->name('orders.show');
        Route::post('/pedidos/{order}/confirmar-pagamento', [AdminOrderController::class, 'confirmPayment'])
            ->whereNumber('order')
            ->name('orders.confirm-payment');
        Route::post('/pedidos/{order}/cancelar', [AdminOrderController::class, 'cancel'])
            ->whereNumber('order')
            ->name('orders.cancel');
        Route::post('/pedidos/{order}/marcar-enviado', [AdminOrderController::class, 'markShipped'])
            ->whereNumber('order')
            ->name('orders.mark-shipped');
        Route::post('/pedidos/{order}/marcar-entregue', [AdminOrderController::class, 'markDelivered'])
            ->whereNumber('order')
            ->name('orders.mark-delivered');
        Route::patch('/pedidos/{order}/rastreio', [AdminOrderController::class, 'updateTracking'])
            ->whereNumber('order')
            ->name('orders.update-tracking');
        Route::patch('/pedidos/{order}/notas-internas', [AdminOrderController::class, 'updateInternalNotes'])
            ->whereNumber('order')
            ->name('orders.update-internal-notes');
        Route::post('/pedidos/{order}/revogar-token-visitante', [AdminOrderController::class, 'revokeGuestToken'])
            ->whereNumber('order')
            ->name('orders.revoke-guest-token');

        // Usuários (admin e customer; sem SoftDeletes e sem exclusão com pedidos vinculados)
        Route::get('/usuarios', [AdminUserController::class, 'index'])->name('users.index');
        Route::get('/usuarios/criar', [AdminUserController::class, 'create'])->name('users.create');
        Route::post('/usuarios', [AdminUserController::class, 'store'])->name('users.store');
        Route::get('/usuarios/{user}', [AdminUserController::class, 'show'])
            ->whereNumber('user')
            ->name('users.show');
        Route::get('/usuarios/{user}/editar', [AdminUserController::class, 'edit'])
            ->whereNumber('user')
            ->name('users.edit');
        Route::put('/usuarios/{user}', [AdminUserController::class, 'update'])
            ->whereNumber('user')
            ->name('users.update');
        Route::delete('/usuarios/{user}', [AdminUserController::class, 'destroy'])
            ->whereNumber('user')
            ->name('users.destroy');

        // Configurações da loja (WhatsApp + frete grátis)
        Route::get('/configuracoes', [AdminStoreSettingController::class, 'edit'])->name('settings.edit');
        Route::put('/configuracoes', [AdminStoreSettingController::class, 'update'])->name('settings.update');
        Route::put('/configuracoes/audiencia', [AdminStoreSettingController::class, 'updateAudience'])->name('settings.audience.update');

        // Suporte, Manual do Sistema e Controle de Versões
        Route::get('/ajuda', [AdminHelpController::class, 'index'])->name('help.index');
        Route::get('/manual', [AdminHelpController::class, 'manual'])->name('manual.index');
        Route::get('/versoes', [AdminReleaseController::class, 'index'])->name('releases.index');
        Route::post('/versoes/reconhecer', [AdminReleaseController::class, 'acknowledge'])->name('releases.acknowledge');
    });

if (app()->environment(['local', 'testing'])) {
    Route::get('/_design-system', DesignSystemController::class)->name('design-system.showcase');
}

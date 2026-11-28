<?php

use App\Http\Controllers\Account\OrderController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\GuestOrderController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ProductController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

Route::get('/produtos', [ProductController::class, 'index'])->name('products.index');
Route::get('/produtos/{slug}', [ProductController::class, 'show'])->name('products.show');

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

Route::middleware('guest')->group(function (): void {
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
    });

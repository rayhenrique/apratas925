<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Services\CartService;
use Database\Seeders\StoreSettingSeeder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(CartService $cartService): View
    {
        $categories = Category::query()
            ->active()
            ->withCount(['products' => fn (Builder $query): Builder => $query->active()])
            ->ordered()
            ->orderBy('id')
            ->get();

        $featuredProducts = Product::query()
            ->active()
            ->featured()
            ->whereHas('category', fn (Builder $query): Builder => $query->active())
            ->with([
                'category',
                'primaryImage',
                'variants' => fn (HasMany $query) => $query->active()->orderBy('id'),
            ])
            ->orderByDesc('id')
            ->limit(8)
            ->get();

        $storeSettings = StoreSetting::query()->orderBy('id')->first() ?? new StoreSetting([
            'whatsapp_number' => (string) config('store.whatsapp_number', ''),
            'free_shipping_label' => (string) config('store.free_shipping_label', 'Frete Grátis para Todo o Brasil'),
        ]);

        $heroProduct = $featuredProducts->first(fn (Product $product): bool => $product->primaryImage !== null)
            ?? $featuredProducts->first();

        return view('home', [
            'categories' => $categories,
            'featuredProducts' => $featuredProducts,
            'heroProduct' => $heroProduct,
            'storeSettings' => $storeSettings,
            'cartSummary' => $cartService->summary(),
            'whatsappConciergeUrl' => $this->buildConciergeWhatsappUrl($storeSettings),
            'mercadoPagoEnabled' => (bool) config('store.checkout.mercado_pago_enabled', false),
        ]);
    }

    private function buildConciergeWhatsappUrl(StoreSetting $storeSettings): ?string
    {
        if (! (bool) config('store.checkout.whatsapp_enabled', true)) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', (string) $storeSettings->whatsapp_number) ?? '';

        if (preg_match('/^[1-9]\d{11,14}$/', $digits) !== 1) {
            return null;
        }

        if (app()->environment('production') && StoreSettingSeeder::isPlaceholderWhatsapp($digits)) {
            return null;
        }

        $message = 'Olá! Gostaria de ajuda para escolher uma joia em Prata 925 na A. Pratas 925.';

        return 'https://wa.me/'.$digits.'?text='.rawurlencode($message);
    }
}

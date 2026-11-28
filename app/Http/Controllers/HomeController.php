<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Services\CartService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(CartService $cartService): View
    {
        $categories = Category::query()
            ->active()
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

        $storeSettings = StoreSetting::query()->first() ?? new StoreSetting([
            'whatsapp_number' => (string) config('store.whatsapp_number', ''),
            'free_shipping_label' => (string) config('store.free_shipping_label', 'Frete Grátis para Todo o Brasil'),
        ]);

        return view('home', [
            'categories' => $categories,
            'featuredProducts' => $featuredProducts,
            'storeSettings' => $storeSettings,
            'cartSummary' => $cartService->summary(),
        ]);
    }
}

<?php

namespace App\Http\Controllers;

use App\Http\Requests\Catalog\ProductCatalogRequest;
use App\Models\Category;
use App\Models\Product;
use App\Services\CartService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function index(ProductCatalogRequest $request, CartService $cartService): View
    {
        $searchTerm = $request->escapedSearchTerm();
        $categorySlug = $request->categorySlug();
        $sort = $request->sortOption();

        $categories = Category::query()
            ->active()
            ->ordered()
            ->orderBy('id')
            ->get();

        $query = Product::query()
            ->active()
            ->whereHas('category', fn (Builder $categoryQuery): Builder => $categoryQuery->active())
            ->with([
                'category',
                'primaryImage',
                'variants' => fn (HasMany $variantQuery) => $variantQuery->active()->orderBy('id'),
            ]);

        if ($categorySlug !== null) {
            $query->whereHas(
                'category',
                fn (Builder $categoryQuery): Builder => $categoryQuery->active()->where('slug', $categorySlug)
            );
        }

        if ($searchTerm !== null) {
            $like = "%{$searchTerm}%";

            $query->where(function (Builder $searchQuery) use ($like): void {
                $searchQuery->where('name', 'like', $like)
                    ->orWhere('short_description', 'like', $like)
                    ->orWhere('description', 'like', $like)
                    ->orWhereHas(
                        'category',
                        fn (Builder $categoryQuery): Builder => $categoryQuery->active()->where('name', 'like', $like)
                    )
                    ->orWhereHas(
                        'variants',
                        fn (Builder $variantQuery): Builder => $variantQuery->active()->where('sku', 'like', $like)
                    );
            });
        }

        match ($sort) {
            'recentes' => $query->orderByDesc('id'),
            'menor_preco' => $query->orderBy('base_price')->orderBy('id'),
            'maior_preco' => $query->orderByDesc('base_price')->orderBy('id'),
            'nome' => $query->orderBy('name')->orderBy('id'),
            default => $query->orderByDesc('is_featured')->orderByDesc('id'),
        };

        $products = $query->paginate(12)->withQueryString();

        return view('products.index', [
            'products' => $products,
            'categories' => $categories,
            'filters' => [
                'q' => $request->validated('q'),
                'categoria' => $categorySlug,
                'ordenar' => $sort,
            ],
            'cartSummary' => $cartService->summary(),
        ]);
    }

    public function show(string $slug, CartService $cartService): View
    {
        $product = Product::query()
            ->active()
            ->where('slug', $slug)
            ->whereHas('category', fn (Builder $categoryQuery): Builder => $categoryQuery->active())
            ->with([
                'category',
                'images',
                'primaryImage',
                'variants' => fn (HasMany $variantQuery) => $variantQuery->active()->orderBy('id'),
            ])
            ->firstOrFail();

        return view('products.show', [
            'product' => $product,
            'cartSummary' => $cartService->summary(),
        ]);
    }
}

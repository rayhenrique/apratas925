<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\Admin\AdminDomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ProductIndexRequest;
use App\Http\Requests\Admin\StoreProductRequest;
use App\Http\Requests\Admin\UpdateProductRequest;
use App\Models\Category;
use App\Models\Product;
use App\Services\Admin\AdminCatalogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function __construct(
        private readonly AdminCatalogService $catalogService,
    ) {}

    public function index(ProductIndexRequest $request): View
    {
        $this->authorize('viewAny', Product::class);

        $filters = $request->validated();

        return view('admin.products.index', [
            'products' => $this->catalogService->paginateProducts($filters),
            'categories' => Category::query()->ordered()->get(),
            'filters' => $filters,
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Product::class);

        return view('admin.products.create', [
            'categories' => Category::query()->ordered()->get(),
        ]);
    }

    public function store(StoreProductRequest $request): RedirectResponse
    {
        $this->authorize('create', Product::class);

        try {
            $product = $this->catalogService->createProduct($request->validated());
        } catch (AdminDomainException $exception) {
            return redirect()
                ->back()
                ->withInput()
                ->withErrors(['product' => $exception->getMessage()]);
        }

        return redirect()
            ->route('admin.products.edit', $product)
            ->with('status', 'Produto criado com sucesso. Agora você pode adicionar imagens e variações.');
    }

    public function edit(Product $product): View
    {
        $this->authorize('update', $product);

        $product->load([
            'category' => fn ($query) => $query->withTrashed(),
            'images' => fn ($query) => $query->ordered(),
            'variants' => fn ($query) => $query->withTrashed()->orderBy('id'),
        ]);

        return view('admin.products.edit', [
            'product' => $product,
            'categories' => Category::query()->ordered()->get(),
        ]);
    }

    public function update(UpdateProductRequest $request, Product $product): RedirectResponse
    {
        $this->authorize('update', $product);

        try {
            $this->catalogService->updateProduct($product, $request->validated());
        } catch (AdminDomainException $exception) {
            return redirect()
                ->back()
                ->withInput()
                ->withErrors(['product' => $exception->getMessage()]);
        }

        return redirect()
            ->route('admin.products.edit', $product)
            ->with('status', 'Produto atualizado com sucesso.');
    }

    public function toggleStatus(Product $product): RedirectResponse
    {
        $this->authorize('update', $product);

        try {
            $updated = $this->catalogService->toggleProductStatus($product);
        } catch (AdminDomainException $exception) {
            return redirect()
                ->back()
                ->withErrors(['product' => $exception->getMessage()]);
        }

        return redirect()
            ->back()
            ->with('status', $updated->is_active ? 'Produto ativado.' : 'Produto desativado.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        $this->authorize('delete', $product);

        $this->catalogService->softDeleteProduct($product);

        return redirect()
            ->route('admin.products.index')
            ->with('status', 'Produto movido para a lixeira. Histórico de pedidos preservado.');
    }

    public function restore(int $productId): RedirectResponse
    {
        $product = Product::onlyTrashed()->findOrFail($productId);
        $this->authorize('restore', $product);

        try {
            $this->catalogService->restoreProduct($product->id);
        } catch (AdminDomainException $exception) {
            return redirect()
                ->back()
                ->withErrors(['product' => $exception->getMessage()]);
        }

        return redirect()
            ->route('admin.products.edit', $product)
            ->with('status', 'Produto restaurado com sucesso.');
    }
}

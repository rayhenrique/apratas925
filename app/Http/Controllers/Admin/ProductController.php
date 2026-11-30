<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\Admin\AdminDomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BulkPublishProductRequest;
use App\Http\Requests\Admin\ProductIndexRequest;
use App\Http\Requests\Admin\StoreProductRequest;
use App\Http\Requests\Admin\UpdateProductRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\Admin\AdminCatalogService;
use App\Services\Admin\CuratedCatalogPublicationService;
use App\Services\Admin\ProductImageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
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
        $products = $this->catalogService->paginateProducts($filters);

        return view('admin.products.index', [
            'products' => $products,
            'categories' => Category::query()->ordered()->get(),
            'filters' => $filters,
            'bulkPublishUrl' => route('admin.products.bulk-publish', [
                ...Arr::only($filters, BulkPublishProductRequest::RETURN_FILTERS),
                'page' => $products->currentPage(),
            ]),
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Product::class);

        return view('admin.products.create', [
            'categories' => Category::query()->ordered()->get(),
            'imageLimits' => ProductImageService::batchLimits(),
        ]);
    }

    public function bulkPublish(BulkPublishProductRequest $request, CuratedCatalogPublicationService $publication): RedirectResponse
    {
        $result = $publication->publish($request->validated('product_ids'));

        return redirect()->to($request->selectionUrl())
            ->with('status', "Publicados: {$result['published']}. Já ativos: {$result['already_active']}. Pendentes: ".count($result['blocked']).'.')
            ->with('bulk_publication_failures', $result['blocked']);
    }

    public function store(StoreProductRequest $request): RedirectResponse
    {
        $this->authorize('create', Product::class);
        $data = $request->validated();
        if (! empty($data['images'])) {
            $this->authorize('create', ProductImage::class);
        }

        try {
            $product = $this->catalogService->createProduct($data);
        } catch (AdminDomainException $exception) {
            return redirect()
                ->back()
                ->withInput()
                ->withErrors(['product' => $exception->getMessage()]);
        }

        return redirect()
            ->route('admin.products.edit', $product)
            ->with('status', 'Produto criado com sucesso. Você já pode cadastrar as variações.');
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
            'imageLimits' => ProductImageService::batchLimits(),
        ]);
    }

    public function update(UpdateProductRequest $request, Product $product): RedirectResponse
    {
        $this->authorize('update', $product);
        $data = $request->validated();
        if (! empty($data['images'])) {
            $this->authorize('manageImages', $product);
            $this->authorize('create', ProductImage::class);
        }

        try {
            $this->catalogService->updateProduct($product, $data);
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

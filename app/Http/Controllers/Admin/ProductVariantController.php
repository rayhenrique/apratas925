<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\Admin\AdminDomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdjustVariantStockRequest;
use App\Http\Requests\Admin\StoreProductVariantRequest;
use App\Http\Requests\Admin\UpdateProductVariantRequest;
use App\Http\Requests\Admin\VariantIndexRequest;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Admin\AdminCatalogService;
use App\Services\Admin\InventoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ProductVariantController extends Controller
{
    public function __construct(
        private readonly AdminCatalogService $catalogService,
        private readonly InventoryService $inventoryService,
    ) {}

    public function index(VariantIndexRequest $request): View
    {
        $this->authorize('viewAny', ProductVariant::class);

        $filters = $request->validated();

        return view('admin.variants.index', [
            'variants' => $this->catalogService->paginateVariants($filters),
            'products' => Product::query()->orderBy('name')->get(['id', 'name']),
            'filters' => $filters,
            'lowStockThreshold' => max(1, (int) config('store.admin.low_stock_threshold', 3)),
        ]);
    }

    public function store(StoreProductVariantRequest $request, Product $product): RedirectResponse
    {
        $this->authorize('create', ProductVariant::class);

        try {
            $this->catalogService->createVariant($product, $request->validated());
        } catch (AdminDomainException $exception) {
            return redirect()
                ->back()
                ->withInput()
                ->withErrors(['variant' => $exception->getMessage()]);
        }

        return redirect()
            ->route('admin.products.edit', $product)
            ->with('status', 'Variação cadastrada com sucesso.');
    }

    public function update(
        UpdateProductVariantRequest $request,
        Product $product,
        ProductVariant $variant,
    ): RedirectResponse {
        $this->authorize('update', $variant);

        try {
            $this->catalogService->updateVariant($product, $variant, $request->validated());
        } catch (AdminDomainException $exception) {
            return redirect()
                ->back()
                ->withInput()
                ->withErrors(['variant' => $exception->getMessage()]);
        }

        return redirect()
            ->route('admin.products.edit', $product)
            ->with('status', 'Dados da variação atualizados com sucesso.');
    }

    public function adjustStock(
        AdjustVariantStockRequest $request,
        Product $product,
        ProductVariant $variant,
    ): RedirectResponse {
        $this->authorize('adjustStock', $variant);

        $validated = $request->validated();
        $quantity = (int) $validated['quantity'];

        try {
            $updated = $validated['direction'] === 'increment'
                ? $this->inventoryService->incrementStock($variant, $quantity)
                : $this->inventoryService->decrementStock($variant, $quantity);
        } catch (AdminDomainException $exception) {
            return redirect()
                ->back()
                ->withErrors(['stock' => $exception->getMessage()]);
        }

        return redirect()
            ->back()
            ->with('status', "Estoque de [{$updated->sku}] atualizado para {$updated->stock_quantity} unidade(s).");
    }

    public function destroy(Product $product, ProductVariant $variant): RedirectResponse
    {
        $this->authorize('delete', $variant);

        $this->catalogService->softDeleteVariant($product, $variant);

        return redirect()
            ->route('admin.products.edit', $product)
            ->with('status', 'Variação movida para a lixeira. Histórico dos pedidos preservado.');
    }

    public function restore(int $productId, int $variantId): RedirectResponse
    {
        $variant = ProductVariant::onlyTrashed()
            ->where('product_id', $productId)
            ->findOrFail($variantId);

        $this->authorize('restore', $variant);

        try {
            $this->catalogService->restoreVariant($productId, $variant->id);
        } catch (AdminDomainException $exception) {
            return redirect()
                ->back()
                ->withErrors(['variant' => $exception->getMessage()]);
        }

        return redirect()
            ->route('admin.products.edit', $productId)
            ->with('status', 'Variação restaurada com sucesso.');
    }
}

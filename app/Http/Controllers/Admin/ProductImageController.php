<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\Admin\ProductImageException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreProductImageRequest;
use App\Http\Requests\Admin\UpdateProductImageRequest;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\Admin\ProductImageService;
use Illuminate\Http\RedirectResponse;

class ProductImageController extends Controller
{
    public function __construct(
        private readonly ProductImageService $imageService,
    ) {}

    public function store(StoreProductImageRequest $request, Product $product): RedirectResponse
    {
        $this->authorize('manageImages', $product);
        $this->authorize('create', ProductImage::class);

        $validated = $request->validated();

        try {
            $this->imageService->store($product, $request->file('image'), [
                'alt_text' => $validated['alt_text'] ?? null,
                'is_primary' => $validated['is_primary'] ?? false,
                'sort_order' => $validated['sort_order'] ?? null,
            ]);
        } catch (ProductImageException $exception) {
            return redirect()
                ->back()
                ->withErrors(['image' => $exception->getMessage()]);
        }

        return redirect()
            ->route('admin.products.edit', $product)
            ->with('status', 'Imagem enviada e vinculada ao produto.');
    }

    public function update(
        UpdateProductImageRequest $request,
        Product $product,
        ProductImage $image,
    ): RedirectResponse {
        $this->authorize('manageImages', $product);
        $this->authorize('update', $image);

        try {
            $this->imageService->update(
                $product,
                $image,
                $request->validated(),
                $request->file('image'),
            );
        } catch (ProductImageException $exception) {
            return redirect()
                ->back()
                ->withErrors(['image' => $exception->getMessage()]);
        }

        return redirect()
            ->route('admin.products.edit', $product)
            ->with('status', 'Imagem atualizada com sucesso.');
    }

    public function setPrimary(Product $product, ProductImage $image): RedirectResponse
    {
        $this->authorize('manageImages', $product);
        $this->authorize('update', $image);

        try {
            $this->imageService->setPrimary($product, $image);
        } catch (ProductImageException $exception) {
            return redirect()
                ->back()
                ->withErrors(['image' => $exception->getMessage()]);
        }

        return redirect()
            ->route('admin.products.edit', $product)
            ->with('status', 'Imagem principal definida com sucesso.');
    }

    public function destroy(Product $product, ProductImage $image): RedirectResponse
    {
        $this->authorize('manageImages', $product);
        $this->authorize('delete', $image);

        try {
            $this->imageService->delete($product, $image);
        } catch (ProductImageException $exception) {
            return redirect()
                ->back()
                ->withErrors(['image' => $exception->getMessage()]);
        }

        return redirect()
            ->route('admin.products.edit', $product)
            ->with('status', 'Imagem removida com sucesso.');
    }
}

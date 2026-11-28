<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\Admin\AdminDomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CategoryIndexRequest;
use App\Http\Requests\Admin\StoreCategoryRequest;
use App\Http\Requests\Admin\UpdateCategoryRequest;
use App\Models\Category;
use App\Services\Admin\AdminCatalogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class CategoryController extends Controller
{
    public function __construct(
        private readonly AdminCatalogService $catalogService,
    ) {}

    public function index(CategoryIndexRequest $request): View
    {
        $this->authorize('viewAny', Category::class);

        $filters = $request->validated();

        return view('admin.categories.index', [
            'categories' => $this->catalogService->paginateCategories($filters),
            'filters' => $filters,
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Category::class);

        return view('admin.categories.create');
    }

    public function store(StoreCategoryRequest $request): RedirectResponse
    {
        $this->authorize('create', Category::class);

        $category = $this->catalogService->createCategory($request->validated());

        return redirect()
            ->route('admin.categories.edit', $category)
            ->with('status', 'Categoria criada com sucesso.');
    }

    public function edit(Category $category): View
    {
        $this->authorize('update', $category);

        return view('admin.categories.edit', [
            'category' => $category->loadCount('products'),
        ]);
    }

    public function update(UpdateCategoryRequest $request, Category $category): RedirectResponse
    {
        $this->authorize('update', $category);

        $this->catalogService->updateCategory($category, $request->validated());

        return redirect()
            ->route('admin.categories.edit', $category)
            ->with('status', 'Categoria atualizada com sucesso.');
    }

    public function toggleStatus(Category $category): RedirectResponse
    {
        $this->authorize('update', $category);

        $updated = $this->catalogService->toggleCategoryStatus($category);

        return redirect()
            ->back()
            ->with('status', $updated->is_active ? 'Categoria ativada.' : 'Categoria desativada.');
    }

    public function destroy(Category $category): RedirectResponse
    {
        $this->authorize('delete', $category);

        try {
            $this->catalogService->softDeleteCategory($category);
        } catch (AdminDomainException $exception) {
            return redirect()
                ->back()
                ->withErrors(['category' => $exception->getMessage()]);
        }

        return redirect()
            ->route('admin.categories.index')
            ->with('status', 'Categoria movida para a lixeira com sucesso.');
    }

    public function restore(int $categoryId): RedirectResponse
    {
        $category = Category::onlyTrashed()->findOrFail($categoryId);
        $this->authorize('restore', $category);

        $this->catalogService->restoreCategory($category->id);

        return redirect()
            ->route('admin.categories.index', ['trashed' => 'with'])
            ->with('status', 'Categoria restaurada com sucesso.');
    }
}

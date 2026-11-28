@extends('layouts.admin')

@section('title', 'Editar Produto — Administração A. Pratas 925')

@section('content')
    <div class="mb-4 flex items-center justify-between">
        <h1 class="text-xl font-medium">Editar Produto: {{ $product->name }}</h1>
        <a href="{{ route('admin.products.index') }}" class="text-sm underline">Voltar</a>
    </div>

    <form method="POST" action="{{ route('admin.products.update', $product) }}" class="space-y-4 rounded border border-[#E8E6E1] bg-white p-6 text-sm">
        @csrf
        @method('PUT')

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="category_id" class="mb-1 block font-medium">Categoria</label>
                <select id="category_id" name="category_id" required class="w-full rounded border border-[#E8E6E1] px-3 py-1.5">
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected((string) old('category_id', $product->category_id) === (string) $category->id)>
                            {{ $category->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="material_purity" class="mb-1 block font-medium">Pureza do Material</label>
                <input id="material_purity" type="text" name="material_purity" value="{{ old('material_purity', $product->material_purity) }}" required class="w-full rounded border border-[#E8E6E1] px-3 py-1.5">
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="name" class="mb-1 block font-medium">Nome</label>
                <input id="name" type="text" name="name" value="{{ old('name', $product->name) }}" required class="w-full rounded border border-[#E8E6E1] px-3 py-1.5">
            </div>

            <div>
                <label for="slug" class="mb-1 block font-medium">Slug</label>
                <input id="slug" type="text" name="slug" value="{{ old('slug', $product->slug) }}" required class="w-full rounded border border-[#E8E6E1] px-3 py-1.5">
            </div>
        </div>

        <div>
            <label for="short_description" class="mb-1 block font-medium">Descrição Curta</label>
            <input id="short_description" type="text" name="short_description" value="{{ old('short_description', $product->short_description) }}" class="w-full rounded border border-[#E8E6E1] px-3 py-1.5">
        </div>

        <div>
            <label for="description" class="mb-1 block font-medium">Descrição Completa</label>
            <textarea id="description" name="description" rows="4" class="w-full rounded border border-[#E8E6E1] px-3 py-1.5">{{ old('description', $product->description) }}</textarea>
        </div>

        <div class="flex flex-wrap items-center gap-6">
            <div>
                <label for="base_price" class="mb-1 block font-medium">Preço Base (R$)</label>
                <input id="base_price" type="text" name="base_price" value="{{ old('base_price', $product->base_price) }}" required class="w-40 rounded border border-[#E8E6E1] px-3 py-1.5">
            </div>

            <label class="mt-4 inline-flex items-center gap-2">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $product->is_active))>
                <span>Produto ativo</span>
            </label>

            <label class="mt-4 inline-flex items-center gap-2">
                <input type="hidden" name="is_featured" value="0">
                <input type="checkbox" name="is_featured" value="1" @checked(old('is_featured', $product->is_featured))>
                <span>Produto em destaque</span>
            </label>
        </div>

        <button type="submit" class="rounded bg-[#141414] px-4 py-2 text-white">Salvar Produto</button>
    </form>

    <section class="mt-6 rounded border border-[#E8E6E1] bg-white p-6 text-sm">
        <h2 class="mb-4 text-base font-medium">Imagens do Produto (JPEG, PNG ou WebP)</h2>

        <form method="POST" action="{{ route('admin.products.images.store', $product) }}" enctype="multipart/form-data"
              class="mb-6 flex flex-wrap items-end gap-3 rounded border border-[#E8E6E1] p-4">
            @csrf
            <div>
                <label class="mb-1 block text-xs font-medium">Arquivo</label>
                <input type="file" name="image" accept="image/jpeg,image/png,image/webp" required>
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium">Texto alternativo (alt)</label>
                <input type="text" name="alt_text" class="rounded border border-[#E8E6E1] px-2.5 py-1">
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium">Ordem</label>
                <input type="number" name="sort_order" min="0" class="w-20 rounded border border-[#E8E6E1] px-2.5 py-1">
            </div>
            <label class="inline-flex items-center gap-1.5">
                <input type="hidden" name="is_primary" value="0">
                <input type="checkbox" name="is_primary" value="1">
                <span>Principal</span>
            </label>
            <button type="submit" class="rounded bg-[#141414] px-3 py-1.5 text-white">Enviar Imagem</button>
        </form>

        @if ($product->images->isEmpty())
            <p class="text-[#52525B]">Nenhuma imagem cadastrada.</p>
        @else
            <div class="space-y-3">
                @foreach ($product->images as $image)
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded border border-[#E8E6E1] p-3">
                        <div class="flex items-center gap-3">
                            <img src="{{ $image->publicUrl() }}" alt="{{ $image->alt_text ?? $product->name }}" class="h-14 w-14 rounded object-cover">
                            <div>
                                <p class="text-xs text-[#52525B]">{{ $image->path }}</p>
                                <p class="text-xs">Ordem: {{ $image->sort_order }} · {{ $image->is_primary ? 'Imagem Principal' : 'Secundária' }}</p>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <form method="POST" action="{{ route('admin.products.images.update', [$product, $image]) }}" enctype="multipart/form-data" class="flex flex-wrap items-center gap-2">
                                @csrf
                                @method('PATCH')
                                <input type="text" name="alt_text" value="{{ $image->alt_text }}" placeholder="Alt" class="w-32 rounded border border-[#E8E6E1] px-2 py-1 text-xs">
                                <input type="number" name="sort_order" value="{{ $image->sort_order }}" min="0" class="w-16 rounded border border-[#E8E6E1] px-2 py-1 text-xs">
                                <input type="file" name="image" accept="image/jpeg,image/png,image/webp" class="text-xs">
                                <button type="submit" class="rounded border border-[#E8E6E1] px-2 py-1 text-xs">Atualizar</button>
                            </form>

                            @if (! $image->is_primary)
                                <form method="POST" action="{{ route('admin.products.images.set-primary', [$product, $image]) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="rounded border border-[#E8E6E1] px-2 py-1 text-xs">Tornar principal</button>
                                </form>
                            @endif

                            <form method="POST" action="{{ route('admin.products.images.destroy', [$product, $image]) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="text-xs text-red-700 underline">Remover</button>
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </section>

    <section class="mt-6 rounded border border-[#E8E6E1] bg-white p-6 text-sm">
        <h2 class="mb-4 text-base font-medium">Variações e Estoque Disponível</h2>

        <form method="POST" action="{{ route('admin.products.variants.store', $product) }}"
              class="mb-6 flex flex-wrap items-end gap-3 rounded border border-[#E8E6E1] p-4">
            @csrf
            <div>
                <label class="mb-1 block text-xs font-medium">Numeração / Variação</label>
                <input type="text" name="label" required class="rounded border border-[#E8E6E1] px-2.5 py-1">
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium">SKU</label>
                <input type="text" name="sku" required class="rounded border border-[#E8E6E1] px-2.5 py-1">
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium">Preço específico (opcional)</label>
                <input type="text" name="price_override" class="w-28 rounded border border-[#E8E6E1] px-2.5 py-1">
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium">Estoque inicial</label>
                <input type="number" name="stock_quantity" value="0" min="0" class="w-24 rounded border border-[#E8E6E1] px-2.5 py-1">
            </div>
            <label class="inline-flex items-center gap-1.5">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" checked>
                <span>Ativa</span>
            </label>
            <button type="submit" class="rounded bg-[#141414] px-3 py-1.5 text-white">Adicionar Variação</button>
        </form>

        @if ($product->variants->isEmpty())
            <p class="text-[#52525B]">Nenhuma variação cadastrada.</p>
        @else
            <div class="space-y-3">
                @foreach ($product->variants as $variant)
                    <div class="rounded border border-[#E8E6E1] p-4">
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <p class="font-medium">
                                    {{ $variant->label }} · SKU: {{ $variant->sku }}
                                    @if ($variant->trashed())
                                        <span class="text-xs text-red-700">(Na lixeira)</span>
                                    @endif
                                </p>
                                <p class="text-xs text-[#52525B]">
                                    Estoque disponível: <strong>{{ $variant->stock_quantity }}</strong> unidade(s)
                                </p>
                            </div>

                            @if ($variant->trashed())
                                <form method="POST" action="{{ route('admin.products.variants.restore', [$product->id, $variant->id]) }}">
                                    @csrf
                                    <button type="submit" class="underline">Restaurar variação</button>
                                </form>
                            @else
                                <div class="flex flex-wrap items-center gap-2">
                                    <form method="POST" action="{{ route('admin.products.variants.adjust-stock', [$product, $variant]) }}" class="flex items-center gap-1.5">
                                        @csrf
                                        <select name="direction" class="rounded border border-[#E8E6E1] px-2 py-1 text-xs">
                                            <option value="increment">+ Entrada</option>
                                            <option value="decrement">- Saída</option>
                                        </select>
                                        <input type="number" name="quantity" value="1" min="1" class="w-20 rounded border border-[#E8E6E1] px-2 py-1 text-xs">
                                        <button type="submit" class="rounded bg-[#141414] px-2.5 py-1 text-xs text-white">Ajustar Estoque</button>
                                    </form>

                                    <form method="POST" action="{{ route('admin.products.variants.destroy', [$product, $variant]) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-xs text-red-700 underline">Excluir</button>
                                    </form>
                                </div>
                            @endif
                        </div>

                        @if (! $variant->trashed())
                            <form method="POST" action="{{ route('admin.products.variants.update', [$product, $variant]) }}" class="flex flex-wrap items-center gap-2 text-xs">
                                @csrf
                                @method('PUT')
                                <input type="text" name="label" value="{{ $variant->label }}" required class="rounded border border-[#E8E6E1] px-2 py-1">
                                <input type="text" name="sku" value="{{ $variant->sku }}" required class="rounded border border-[#E8E6E1] px-2 py-1">
                                <input type="text" name="price_override" value="{{ $variant->price_override }}" placeholder="Preço específico" class="w-28 rounded border border-[#E8E6E1] px-2 py-1">
                                <label class="inline-flex items-center gap-1">
                                    <input type="hidden" name="is_active" value="0">
                                    <input type="checkbox" name="is_active" value="1" @checked($variant->is_active)>
                                    <span>Ativa</span>
                                </label>
                                <button type="submit" class="rounded border border-[#E8E6E1] px-2.5 py-1">Salvar Variação</button>
                            </form>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </section>
@endsection
